<?php

namespace SwooleWS\Cache;

/**
 * Cache de tiles de encuentros de mapas en Redis
 * 
 * Estructura en Redis:
 * - Hash: map:encounters:{mapId} -> {positionKey: JSON(encounterInfo)}
 * - Set: map:encounters:all_maps -> {mapId1, mapId2, ...}
 * 
 * encounterInfo contiene:
 * - layerName: nombre de la layer
 * - probability: probabilidad de encuentro (0.0 - 1.0)
 */
class MapEncounterCache
{
    private RedisConnection $redis;
    private const ENCOUNTERS_PREFIX = 'map:encounters:';
    private const ALL_MAPS_KEY = 'map:encounters:all_maps';

    public function __construct(RedisConnection $redis)
    {
        $this->redis = $redis;
    }

    /**
     * Guardar tiles de encuentros de un mapa en Redis
     * 
     * @param string $mapId
     * @param array $encounterTiles Array de tiles con estructura:
     *   [
     *     'tileX' => int,
     *     'tileY' => int,
     *     'layerName' => string,
     *     'probability' => float
     *   ]
     * @return bool
     */
    public function saveEncounterTiles(string $mapId, array $encounterTiles): bool
    {
        $redis = $this->redis->getRedis();
        
        try {
            $pipe = $redis->pipeline();
            
            // Key para tiles de encuentros por posición
            $positionKey = self::ENCOUNTERS_PREFIX . $mapId;
            
            // Limpiar datos anteriores
            $pipe->del($positionKey);
            
            // Guardar cada tile
            foreach ($encounterTiles as $tile) {
                $tileJson = json_encode([
                    'layerName' => $tile['layerName'],
                    'probability' => $tile['probability']
                ]);
                $positionKeyValue = "{$tile['tileX']},{$tile['tileY']}";
                
                // Guardar por posición
                $pipe->hSet($positionKey, $positionKeyValue, $tileJson);
            }
            
            // Agregar mapa a la lista de mapas con tiles de encuentros
            if (!empty($encounterTiles)) {
                $pipe->sAdd(self::ALL_MAPS_KEY, $mapId);
            }
            
            $results = $pipe->exec();
            
            return $results !== false;
        } catch (\Exception $e) {
            error_log("Error saving map encounter tiles to Redis: " . $e->getMessage());
            return false;
        }
    }

    /**
     * Obtener información de encuentro en una posición específica
     * 
     * @param string $mapId
     * @param int $tileX
     * @param int $tileY
     * @return array|null Array con 'layerName' y 'probability', o null si no hay encuentro
     */
    public function getEncounterAtPosition(string $mapId, int $tileX, int $tileY): ?array
    {
        $redis = $this->redis->getRedis();
        
        try {
            $key = self::ENCOUNTERS_PREFIX . $mapId;
            $positionKey = "{$tileX},{$tileY}";
            $tileJson = $redis->hGet($key, $positionKey);
            
            if ($tileJson === false) {
                return null;
            }
            
            $tile = json_decode($tileJson, true);
            return $tile ?: null;
        } catch (\Exception $e) {
            error_log("Error getting encounter tile from Redis: " . $e->getMessage());
            return null;
        }
    }

    /**
     * Verificar si una posición tiene una tile de encuentro
     * 
     * @param string $mapId
     * @param int $tileX
     * @param int $tileY
     * @return bool
     */
    public function hasEncounterAtPosition(string $mapId, int $tileX, int $tileY): bool
    {
        return $this->getEncounterAtPosition($mapId, $tileX, $tileY) !== null;
    }

    /**
     * Obtener todos los mapas que tienen tiles de encuentros
     * 
     * @return array
     */
    public function getAllMapsWithEncounters(): array
    {
        $redis = $this->redis->getRedis();
        
        try {
            $maps = $redis->sMembers(self::ALL_MAPS_KEY);
            return $maps !== false ? $maps : [];
        } catch (\Exception $e) {
            error_log("Error getting all maps with encounters: " . $e->getMessage());
            return [];
        }
    }

    /**
     * Limpiar todos los tiles de encuentros (útil para regenerar)
     * 
     * @return bool
     */
    public function clearAllEncounterTiles(): bool
    {
        $redis = $this->redis->getRedis();
        
        try {
            // Obtener todos los mapas
            $maps = $this->getAllMapsWithEncounters();
            
            $pipe = $redis->pipeline();
            
            // Eliminar todos los hashes de tiles de encuentros
            foreach ($maps as $mapId) {
                $pipe->del(self::ENCOUNTERS_PREFIX . $mapId);
            }
            
            // Eliminar set de mapas
            $pipe->del(self::ALL_MAPS_KEY);
            
            $results = $pipe->exec();
            
            return $results !== false;
        } catch (\Exception $e) {
            error_log("Error clearing all encounter tiles: " . $e->getMessage());
            return false;
        }
    }

    /**
     * Verificar si un mapa tiene tiles de encuentros guardados
     * 
     * @param string $mapId
     * @return bool
     */
    public function hasEncounterTiles(string $mapId): bool
    {
        $redis = $this->redis->getRedis();
        
        try {
            $key = self::ENCOUNTERS_PREFIX . $mapId;
            return $redis->exists($key) > 0;
        } catch (\Exception $e) {
            return false;
        }
    }
}

