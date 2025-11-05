<?php

namespace SwooleWS\Services;

use SwooleWS\Services\TiledMapParser;

/**
 * Servicio de mapas
 */
class MapService
{
    private TiledMapParser $tiledParser;

    public function __construct(TiledMapParser $tiledParser)
    {
        $this->tiledParser = $tiledParser;
    }

    public function mapExists(string $mapId): bool
    {
        $mapPath = __DIR__ . '/../../maps/' . $mapId . '.json';
        return file_exists($mapPath);
    }

    public function isWalkable(string $mapId, int $tileX, int $tileY): bool
    {
        if (!$this->mapExists($mapId)) {
            return false;
        }
        
        return $this->tiledParser->isTileWalkable($mapId, $tileX, $tileY);
    }

    public function getSpawnPoint(string $mapId): array
    {
        $mapConfig = require __DIR__ . '/../../config/maps.php';
        
        try {
            $map = $this->tiledParser->parse($mapId);
            
            // Buscar propiedades del mapa
            $properties = $map['properties'] ?? [];
            foreach ($properties as $prop) {
                if ($prop['name'] === 'spawn_x') {
                    $spawnX = (int)$prop['value'];
                }
                if ($prop['name'] === 'spawn_y') {
                    $spawnY = (int)$prop['value'];
                }
            }
            
            if (isset($spawnX) && isset($spawnY)) {
                return ['tileX' => $spawnX, 'tileY' => $spawnY];
            }
        } catch (\Exception $e) {
            // Si falla, usar defaults
        }
        
        // Valores por defecto
        $defaults = $mapConfig['default_spawn'];
        return ['tileX' => $defaults['x'], 'tileY' => $defaults['y']];
    }
    
    public function validateMovement(string $mapId, int $fromX, int $fromY, int $toX, int $toY): bool
    {
        // Validar distancia (máximo 1 tile en cualquier dirección - Manhattan distance)
        $distance = abs($toX - $fromX) + abs($toY - $fromY);
        if ($distance > 1) {
            return false;
        }
        
        // Validar que el mapa existe
        if (!$this->mapExists($mapId)) {
            return false;
        }
        
        // Validar que el destino sea caminable (esto ya valida coordenadas internamente)
        return $this->isWalkable($mapId, $toX, $toY);
    }
}

