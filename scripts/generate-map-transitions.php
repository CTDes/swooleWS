#!/usr/bin/env php
<?php

/**
 * Script para generar cache de transiciones y encuentros de mapas en Redis
 * 
 * Escanea todos los mapas en maps/ y extrae:
 * - Triggers de la layer "Transitions"
 * - Tiles de layers de encuentros (configuradas en layers-encounters.php)
 * 
 * Valida que todos los triggers sean correctos y los guarda en Redis
 * 
 * Uso:
 *   php scripts/generate-map-transitions.php [--force] [--map=mapId]
 * 
 * Opciones:
 *   --force    Regenerar todo aunque ya exista
 *   --map=ID   Solo procesar un mapa específico
 */

require __DIR__ . '/../vendor/autoload.php';

use SwooleWS\Cache\RedisConnection;
use SwooleWS\Cache\MapTransitionCache;
use SwooleWS\Cache\MapEncounterCache;
use SwooleWS\Services\TiledMapParser;
use SwooleWS\Services\MapService;
use SwooleWS\Services\MapTransitionService;

// Cargar variables de entorno
$dotenv = Dotenv\Dotenv::createImmutable(__DIR__ . '/..');
$dotenv->load();

// Parsear argumentos
$force = in_array('--force', $argv);
$mapFilter = null;
foreach ($argv as $arg) {
    if (strpos($arg, '--map=') === 0) {
        $mapFilter = substr($arg, 6);
    }
}

// Inicializar servicios
$redis = new RedisConnection();
$transitionCache = new MapTransitionCache($redis);
$encounterCache = new MapEncounterCache($redis);
$tiledParser = new TiledMapParser();
$mapService = new MapService($tiledParser);

// Cargar configuración de layers de encuentros
$encounterLayersConfig = require __DIR__ . '/../config/layers-encounters.php';

// Crear servicio de transiciones (necesitamos solo para extraer triggers)
// Usamos un servicio temporal sin todas las dependencias
class TemporaryTransitionService
{
    private TiledMapParser $tiledParser;

    public function __construct(TiledMapParser $tiledParser)
    {
        $this->tiledParser = $tiledParser;
    }

    public function extractTriggersFromMap(string $mapId): array
    {
        try {
            $map = $this->tiledParser->parse($mapId);
        } catch (\Exception $e) {
            throw new \RuntimeException("Failed to parse map {$mapId}: " . $e->getMessage());
        }

        $triggers = [];
        $tileWidth = $map['tilewidth'] ?? 16;
        $tileHeight = $map['tileheight'] ?? 16;

        // Buscar layer "Transitions" de tipo objectgroup
        foreach ($map['layers'] ?? [] as $layer) {
            if (($layer['type'] ?? '') !== 'objectgroup') {
                continue;
            }

            if (($layer['name'] ?? '') !== 'Transitions') {
                continue;
            }

            // Procesar objetos en la layer
            if (!isset($layer['objects']) || !is_array($layer['objects'])) {
                continue;
            }

            foreach ($layer['objects'] as $object) {
                $destinationMap = null;
                $destinationTileID = null;
                $tileID = null;
                $triggerDirection = null; // Opcional: dirección desde la que debe venir el jugador

                // Extraer propiedades del objeto
                if (isset($object['properties']) && is_array($object['properties'])) {
                    foreach ($object['properties'] as $prop) {
                        if ($prop['name'] === 'destinationMap') {
                            $destinationMap = $prop['value'];
                        }
                        if ($prop['name'] === 'destinationTileID') {
                            $destinationTileID = $prop['value'];
                        }
                        if ($prop['name'] === 'tileID') {
                            $tileID = $prop['value'];
                        }
                        if ($prop['name'] === 'triggerDirection') {
                            $triggerDirection = $prop['value'];
                        }
                    }
                }

                // Validar que tiene todas las propiedades requeridas
                if (!$destinationMap || !$destinationTileID || !$tileID) {
                    throw new \RuntimeException(
                        "Incomplete transition object in map {$mapId}. " .
                        "Missing required properties: destinationMap, destinationTileID, or tileID"
                    );
                }

                // Convertir coordenadas de píxeles a tiles
                // En Tiled, cuando un objeto está "snap to grid", las coordenadas pueden estar
                // en el borde del tile. Si el objeto está en tile 0, las coordenadas pueden ser
                // 0 o tileWidth/tileHeight dependiendo de la alineación. Ajustamos solo cuando
                // está en el borde de la tile 0 (coordenada = tileWidth/tileHeight y floor() = 0).
                
                // Para X: calcular tileX normal
                $rawTileX = $object['x'] / $tileWidth;
                $tileX = (int)floor($rawTileX);
                
                // Ajustar si está exactamente en x = tileWidth (borde entre tile 0 y tile 1)
                // En este caso, debería ser tile 0, no tile 1
                if ($object['x'] == $tileWidth && $tileX == 1) {
                    $tileX = 0;
                }
                
                // Para Y: calcular tileY normal
                $rawTileY = $object['y'] / $tileHeight;
                $tileY = (int)floor($rawTileY);
                
                // Ajustar si está exactamente en y = tileHeight (borde entre tile 0 y tile 1)
                // En este caso, debería ser tile 0, no tile 1
                if ($object['y'] == $tileHeight && $tileY == 1) {
                    $tileY = 0;
                }
                
                // Ajustar coordenadas si están fuera de bounds (puede pasar cuando el objeto está en el borde)
                $mapWidth = $map['width'] ?? 0;
                $mapHeight = $map['height'] ?? 0;
                if ($tileX >= $mapWidth) {
                    $tileX = $mapWidth - 1;
                }
                if ($tileY >= $mapHeight) {
                    $tileY = $mapHeight - 1;
                }
                if ($tileY < 0) {
                    $tileY = 0;
                }

                $triggers[] = [
                    'tileX' => $tileX,
                    'tileY' => $tileY,
                    'tileID' => $tileID,
                    'destinationMap' => $destinationMap,
                    'destinationTileID' => $destinationTileID,
                    'triggerDirection' => $triggerDirection // null si no se especifica (funciona desde cualquier dirección)
                ];
            }
        }

        // Validar máximo 4 triggers
        if (count($triggers) > 4) {
            throw new \RuntimeException(
                "Map {$mapId} has more than 4 triggers (" . count($triggers) . "). Maximum is 4."
            );
        }

        return $triggers;
    }
}

$transitionService = new TemporaryTransitionService($tiledParser);

/**
 * Extraer tiles de encuentros de un mapa
 * 
 * @param string $mapId
 * @param array $encounterLayersConfig Configuración de layers de encuentros
 * @param TiledMapParser $tiledParser
 * @return array Array de tiles con estructura: ['tileX' => int, 'tileY' => int, 'layerName' => string, 'probability' => float]
 */
function extractEncounterTilesFromMap(string $mapId, array $encounterLayersConfig, TiledMapParser $tiledParser): array
{
    try {
        $map = $tiledParser->parse($mapId);
    } catch (\Exception $e) {
        throw new \RuntimeException("Failed to parse map {$mapId}: " . $e->getMessage());
    }

    $encounterTiles = [];
    $processedPositions = []; // Para detectar solapamientos: "x,y" => "layerName"
    
    // Obtener dimensiones del mapa
    $mapWidth = $map['width'] ?? 0;
    $mapHeight = $map['height'] ?? 0;
    
    // Procesar cada layer del mapa
    foreach ($map['layers'] ?? [] as $layer) {
        // Solo procesar layers de tipo tilelayer
        if (($layer['type'] ?? '') !== 'tilelayer') {
            continue;
        }
        
        $layerName = $layer['name'] ?? '';
        
        // Verificar si esta layer está configurada para encuentros
        if (!isset($encounterLayersConfig[$layerName])) {
            continue;
        }
        
        $layerConfig = $encounterLayersConfig[$layerName];
        $probability = $layerConfig['probability'] ?? 0.10;
        
        // Obtener datos de la layer
        $layerData = $layer['data'] ?? [];
        $layerWidth = $layer['width'] ?? $mapWidth;
        $layerHeight = $layer['height'] ?? $mapHeight;
        
        // Procesar cada tile de la layer
        for ($y = 0; $y < $layerHeight && $y < $mapHeight; $y++) {
            for ($x = 0; $x < $layerWidth && $x < $mapWidth; $x++) {
                $index = $y * $layerWidth + $x;
                $tileValue = $layerData[$index] ?? 0;
                
                // Si hay un tile (valor != 0), es una tile de encuentro
                if ($tileValue !== 0) {
                    $positionKey = "{$x},{$y}";
                    
                    // Verificar solapamiento
                    if (isset($processedPositions[$positionKey])) {
                        $existingLayer = $processedPositions[$positionKey];
                        throw new \RuntimeException(
                            "Map {$mapId}: Tile at ({$x}, {$y}) is in multiple encounter layers: '{$existingLayer}' and '{$layerName}'. " .
                            "Encounter layers must not overlap."
                        );
                    }
                    
                    // Guardar la tile
                    $encounterTiles[] = [
                        'tileX' => $x,
                        'tileY' => $y,
                        'layerName' => $layerName,
                        'probability' => $probability
                    ];
                    
                    $processedPositions[$positionKey] = $layerName;
                }
            }
        }
    }
    
    return $encounterTiles;
}

// Obtener directorio de mapas
$mapsConfig = require __DIR__ . '/../config/maps.php';
$mapsDir = $mapsConfig['directory'];
$extension = $mapsConfig['extension'];

// Obtener lista de mapas
$mapFiles = glob($mapsDir . '/*' . $extension);
$maps = [];

foreach ($mapFiles as $file) {
    $mapId = basename($file, $extension);
    
    // Si hay filtro, solo procesar ese mapa
    if ($mapFilter && $mapId !== $mapFilter) {
        continue;
    }
    
    $maps[] = $mapId;
}

if (empty($maps)) {
    echo "No maps found to process.\n";
    exit(1);
}

echo "Processing " . count($maps) . " map(s)...\n\n";

// Limpiar cache si es force
if ($force) {
    echo "Clearing existing transitions cache...\n";
    $transitionCache->clearAllTriggers();
    echo "Clearing existing encounters cache...\n";
    $encounterCache->clearAllEncounterTiles();
    echo "Cache cleared.\n\n";
}

$errors = [];
$warnings = [];
$processed = 0;

// Procesar cada mapa
foreach ($maps as $mapId) {
    echo "Processing map: {$mapId}\n";
    
    $mapProcessed = false;
    
    // ===== PROCESAR TRANSICIONES =====
    $shouldProcessTransitions = $force || !$transitionCache->hasTriggers($mapId);
    
    if ($shouldProcessTransitions) {
        try {
            // Extraer triggers
            $triggers = $transitionService->extractTriggersFromMap($mapId);
            
            if (!empty($triggers)) {
                echo "  → Found " . count($triggers) . " transition trigger(s)\n";
                
                // Validar cada trigger
                foreach ($triggers as $trigger) {
                    // Validar que el mapa destino existe
                    if (!$mapService->mapExists($trigger['destinationMap'])) {
                        $errors[] = "Map {$mapId}: Destination map '{$trigger['destinationMap']}' does not exist";
                        continue;
                    }
                    
                    // Validar que el spawn point es válido (usando destinationTileID)
                    // Esto se valida buscando el trigger en el mapa destino
                    $targetMap = $trigger['destinationMap'];
                    $destinationTileID = $trigger['destinationTileID'];
                    
                    // Intentar extraer triggers del mapa destino para validar
                    try {
                        $targetTriggers = $transitionService->extractTriggersFromMap($targetMap);
                        $found = false;
                        foreach ($targetTriggers as $targetTrigger) {
                            if ($targetTrigger['tileID'] === $destinationTileID) {
                                $found = true;
                                // Validar que el spawn point es walkable
                                if (!$mapService->isWalkable($targetMap, $targetTrigger['tileX'], $targetTrigger['tileY'])) {
                                    $errors[] = "Map {$mapId}: Spawn point ({$targetTrigger['tileX']}, {$targetTrigger['tileY']}) in destination map '{$targetMap}' is not walkable";
                                }
                                break;
                            }
                        }
                        if (!$found) {
                            // No es error fatal, usará spawn point por defecto
                            $warnings[] = "Map {$mapId}: destinationTileID '{$destinationTileID}' not found in map '{$targetMap}', will use default spawn point";
                        }
                    } catch (\Exception $e) {
                        // Si no se puede parsear el mapa destino, es un error
                        $errors[] = "Map {$mapId}: Cannot validate destination map '{$targetMap}': " . $e->getMessage();
                    }
                }
                
                // Si no hay errores, guardar en Redis
                if (empty($errors)) {
                    if ($transitionCache->saveTriggers($mapId, $triggers)) {
                        echo "  → Transitions saved to Redis\n";
                        $mapProcessed = true;
                    } else {
                        $errors[] = "Map {$mapId}: Failed to save transitions to Redis";
                        echo "  → FAILED to save transitions to Redis\n";
                    }
                } else {
                    echo "  → ERRORS FOUND in transitions, NOT SAVING\n";
                }
            } else {
                echo "  → No transitions found\n";
            }
        } catch (\Exception $e) {
            $errors[] = "Map {$mapId} (transitions): " . $e->getMessage();
            echo "  → ERROR processing transitions: " . $e->getMessage() . "\n";
        }
    } else {
        echo "  → Transitions already cached, skipping (use --force to regenerate)\n";
    }
    
    // ===== PROCESAR ENCUENTROS =====
    $shouldProcessEncounters = $force || !$encounterCache->hasEncounterTiles($mapId);
    
    if ($shouldProcessEncounters) {
        try {
            // Extraer tiles de encuentros
            $encounterTiles = extractEncounterTilesFromMap($mapId, $encounterLayersConfig, $tiledParser);
            
            if (!empty($encounterTiles)) {
                echo "  → Found " . count($encounterTiles) . " encounter tile(s)\n";
                
                // Agrupar por layer para mostrar estadísticas
                $tilesByLayer = [];
                foreach ($encounterTiles as $tile) {
                    $layerName = $tile['layerName'];
                    if (!isset($tilesByLayer[$layerName])) {
                        $tilesByLayer[$layerName] = [
                            'count' => 0,
                            'probability' => $tile['probability']
                        ];
                    }
                    $tilesByLayer[$layerName]['count']++;
                }
                
                foreach ($tilesByLayer as $layerName => $stats) {
                    $count = $stats['count'];
                    $probability = $stats['probability'];
                    echo "    - Layer '{$layerName}': {$count} tile(s) (probability: " . ($probability * 100) . "%)\n";
                }
                
                // Guardar en Redis
                if ($encounterCache->saveEncounterTiles($mapId, $encounterTiles)) {
                    echo "  → Encounters saved to Redis\n";
                    $mapProcessed = true;
                } else {
                    $errors[] = "Map {$mapId}: Failed to save encounters to Redis";
                    echo "  → FAILED to save encounters to Redis\n";
                }
            } else {
                echo "  → No encounter tiles found\n";
            }
        } catch (\Exception $e) {
            $errors[] = "Map {$mapId} (encounters): " . $e->getMessage();
            echo "  → ERROR processing encounters: " . $e->getMessage() . "\n";
        }
    } else {
        echo "  → Encounters already cached, skipping (use --force to regenerate)\n";
    }
    
    if ($mapProcessed) {
        $processed++;
    }
    
    echo "\n";
}

// Resumen
echo "========================================\n";
echo "Summary:\n";
echo "  Processed: {$processed} map(s)\n";
echo "  Warnings: " . count($warnings) . "\n";
echo "  Errors: " . count($errors) . "\n";
echo "========================================\n";

if (!empty($warnings)) {
    echo "\nWarnings:\n";
    foreach ($warnings as $warning) {
        echo "  ⚠️  {$warning}\n";
    }
}

if (!empty($errors)) {
    echo "\nErrors:\n";
    foreach ($errors as $error) {
        echo "  ❌ {$error}\n";
    }
    echo "\n❌ Script failed due to errors. Please fix them and try again.\n";
    exit(1);
}

if ($processed === 0) {
    echo "\n⚠️  No maps were processed.\n";
    exit(0);
}

echo "\n✅ Successfully processed {$processed} map(s).\n";
exit(0);

