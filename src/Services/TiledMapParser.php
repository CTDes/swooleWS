<?php

namespace SwooleWS\Services;

/**
 * Parser de mapas Tiled (JSON)
 */
class TiledMapParser
{
    private array $cache = []; // Cache de mapas parseados
    private array $collisionCache = []; // Cache de mapas de colisiones combinados [mapId => [width => int, height => int, collisionMap => bool[][]]]

    public function parse(string $mapId): array
    {
        if (isset($this->cache[$mapId])) {
            return $this->cache[$mapId];
        }

        $mapPath = __DIR__ . '/../../maps/' . $mapId . '.json';
        
        if (!file_exists($mapPath)) {
            throw new \RuntimeException("Map not found: {$mapId}");
        }

        $json = file_get_contents($mapPath);
        $map = json_decode($json, true);

        if (json_last_error() !== JSON_ERROR_NONE) {
            throw new \RuntimeException("Invalid JSON in map: {$mapId}");
        }

        $this->cache[$mapId] = $map;
        
        return $map;
    }

    /**
     * Obtiene todas las capas de colisiones de un mapa
     * 
     * @param string $mapId
     * @return array Array de capas con name === "Collisions"
     */
    public function getCollisionLayers(string $mapId): array
    {
        $map = $this->parse($mapId);
        $collisionLayers = [];
        
        foreach ($map['layers'] ?? [] as $layer) {
            if ($layer['name'] === 'Collisions' && ($layer['type'] ?? '') === 'tilelayer') {
                $collisionLayers[] = $layer;
            }
        }
        
        return $collisionLayers;
    }

    /**
     * Genera y cachea el mapa de colisiones combinado de todas las capas "Collisions"
     * 
     * @param string $mapId
     * @return array ['width' => int, 'height' => int, 'collisionMap' => bool[][]]
     */
    public function getCombinedCollisionMap(string $mapId): array
    {
        // Si ya está cacheado, retornarlo
        if (isset($this->collisionCache[$mapId])) {
            return $this->collisionCache[$mapId];
        }

        $collisionLayers = $this->getCollisionLayers($mapId);
        
        // Si no hay capas de colisiones, crear un mapa vacío (todo walkable)
        if (empty($collisionLayers)) {
            $map = $this->parse($mapId);
            $width = $map['width'] ?? 0;
            $height = $map['height'] ?? 0;
            
            $collisionMap = [];
            for ($y = 0; $y < $height; $y++) {
                $collisionMap[$y] = array_fill(0, $width, false); // false = walkable
            }
            
            $this->collisionCache[$mapId] = [
                'width' => $width,
                'height' => $height,
                'collisionMap' => $collisionMap
            ];
            
            return $this->collisionCache[$mapId];
        }

        // Usar la primera capa como referencia para dimensiones
        $firstLayer = $collisionLayers[0];
        $width = $firstLayer['width'] ?? 0;
        $height = $firstLayer['height'] ?? 0;
        
        // Inicializar mapa de colisiones (todo walkable por defecto)
        $collisionMap = [];
        for ($y = 0; $y < $height; $y++) {
            $collisionMap[$y] = array_fill(0, $width, false); // false = walkable
        }

        // Combinar todas las capas de colisiones (OR lógico)
        foreach ($collisionLayers as $layer) {
            $layerWidth = $layer['width'] ?? $width;
            $layerHeight = $layer['height'] ?? $height;
            $data = $layer['data'] ?? [];
            
            // Procesar cada tile de la capa
            for ($y = 0; $y < $layerHeight && $y < $height; $y++) {
                for ($x = 0; $x < $layerWidth && $x < $width; $x++) {
                    $index = $y * $layerWidth + $x;
                    $tileValue = $data[$index] ?? 0;
                    
                    // Si hay un tile (valor != 0), es colisión
                    if ($tileValue !== 0) {
                        $collisionMap[$y][$x] = true; // true = colisión
                    }
                }
            }
        }

        // Cachear el resultado
        $this->collisionCache[$mapId] = [
            'width' => $width,
            'height' => $height,
            'collisionMap' => $collisionMap
        ];
        
        return $this->collisionCache[$mapId];
    }

    /**
     * Verifica si un tile es walkable
     * 
     * @param string $mapId
     * @param int $tileX
     * @param int $tileY
     * @return bool true si es walkable, false si hay colisión
     */
    public function isTileWalkable(string $mapId, int $tileX, int $tileY): bool
    {
        try {
            $collisionData = $this->getCombinedCollisionMap($mapId);
            $width = $collisionData['width'];
            $height = $collisionData['height'];
            $collisionMap = $collisionData['collisionMap'];
            
            // Validar coordenadas
            if ($tileX < 0 || $tileX >= $width || $tileY < 0 || $tileY >= $height) {
                error_log("Tile out of bounds: map={$mapId}, tileX={$tileX}, tileY={$tileY}, width={$width}, height={$height}");
                return false; // Fuera de límites = no walkable
            }
            
            $hasCollision = $collisionMap[$tileY][$tileX];
            error_log("Tile check: map={$mapId}, tileX={$tileX}, tileY={$tileY}, hasCollision=" . ($hasCollision ? 'true' : 'false'));
            
            // Retornar el valor opuesto (collisionMap tiene true=colisión, false=walkable)
            return !$hasCollision;
            
        } catch (\Exception $e) {
            error_log("Exception in isTileWalkable: " . $e->getMessage());
            // En caso de error, retornar false (más seguro)
            return false;
        }
    }
}

