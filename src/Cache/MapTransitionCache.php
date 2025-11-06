<?php

namespace SwooleWS\Cache;

/**
 * Cache de triggers de transición de mapas en Redis
 * 
 * Estructura en Redis:
 * - Hash: map:transitions:{mapId} -> {positionKey: JSON(trigger)}
 * - Hash: map:transitions:by_tileid:{mapId} -> {tileID: JSON(trigger)}
 * - Set: map:transitions:all_maps -> {mapId1, mapId2, ...}
 */
class MapTransitionCache
{
    private RedisConnection $redis;
    private const TRANSITIONS_PREFIX = 'map:transitions:';
    private const BY_TILEID_PREFIX = 'map:transitions:by_tileid:';
    private const ALL_MAPS_KEY = 'map:transitions:all_maps';

    public function __construct(RedisConnection $redis)
    {
        $this->redis = $redis;
    }

    /**
     * Guardar triggers de un mapa en Redis
     * 
     * @param string $mapId
     * @param array $triggers Array de triggers con estructura:
     *   [
     *     'tileX' => int,
     *     'tileY' => int,
     *     'tileID' => string,
     *     'destinationMap' => string,
     *     'destinationTileID' => string
     *   ]
     * @return bool
     */
    public function saveTriggers(string $mapId, array $triggers): bool
    {
        $redis = $this->redis->getRedis();
        
        try {
            $pipe = $redis->pipeline();
            
            // Key para triggers por posición
            $positionKey = self::TRANSITIONS_PREFIX . $mapId;
            
            // Key para triggers por tileID
            $tileIdKey = self::BY_TILEID_PREFIX . $mapId;
            
            // Limpiar datos anteriores
            $pipe->del($positionKey);
            $pipe->del($tileIdKey);
            
            // Guardar cada trigger
            foreach ($triggers as $trigger) {
                $triggerJson = json_encode($trigger);
                $positionKeyValue = "{$trigger['tileX']},{$trigger['tileY']}";
                
                // Guardar por posición
                $pipe->hSet($positionKey, $positionKeyValue, $triggerJson);
                
                // Guardar por tileID
                $pipe->hSet($tileIdKey, $trigger['tileID'], $triggerJson);
            }
            
            // Agregar mapa a la lista de mapas con triggers
            $pipe->sAdd(self::ALL_MAPS_KEY, $mapId);
            
            $results = $pipe->exec();
            
            return $results !== false;
        } catch (\Exception $e) {
            error_log("Error saving map transitions to Redis: " . $e->getMessage());
            return false;
        }
    }

    /**
     * Obtener trigger en una posición específica
     * 
     * @param string $mapId
     * @param int $tileX
     * @param int $tileY
     * @return array|null
     */
    public function getTriggerAtPosition(string $mapId, int $tileX, int $tileY): ?array
    {
        $redis = $this->redis->getRedis();
        
        try {
            $key = self::TRANSITIONS_PREFIX . $mapId;
            $positionKey = "{$tileX},{$tileY}";
            $triggerJson = $redis->hGet($key, $positionKey);
            
            if ($triggerJson === false) {
                return null;
            }
            
            $trigger = json_decode($triggerJson, true);
            return $trigger ?: null;
        } catch (\Exception $e) {
            error_log("Error getting trigger from Redis: " . $e->getMessage());
            return null;
        }
    }

    /**
     * Obtener trigger por tileID
     * 
     * @param string $mapId
     * @param string $tileID
     * @return array|null
     */
    public function getTriggerByTileID(string $mapId, string $tileID): ?array
    {
        $redis = $this->redis->getRedis();
        
        try {
            $key = self::BY_TILEID_PREFIX . $mapId;
            $triggerJson = $redis->hGet($key, $tileID);
            
            if ($triggerJson === false) {
                return null;
            }
            
            $trigger = json_decode($triggerJson, true);
            return $trigger ?: null;
        } catch (\Exception $e) {
            error_log("Error getting trigger by tileID from Redis: " . $e->getMessage());
            return null;
        }
    }

    /**
     * Obtener todos los mapas que tienen triggers
     * 
     * @return array
     */
    public function getAllMapsWithTriggers(): array
    {
        $redis = $this->redis->getRedis();
        
        try {
            $maps = $redis->sMembers(self::ALL_MAPS_KEY);
            return $maps !== false ? $maps : [];
        } catch (\Exception $e) {
            error_log("Error getting all maps with triggers: " . $e->getMessage());
            return [];
        }
    }

    /**
     * Limpiar todos los triggers (útil para regenerar)
     * 
     * @return bool
     */
    public function clearAllTriggers(): bool
    {
        $redis = $this->redis->getRedis();
        
        try {
            // Obtener todos los mapas
            $maps = $this->getAllMapsWithTriggers();
            
            $pipe = $redis->pipeline();
            
            // Eliminar todos los hashes de triggers
            foreach ($maps as $mapId) {
                $pipe->del(self::TRANSITIONS_PREFIX . $mapId);
                $pipe->del(self::BY_TILEID_PREFIX . $mapId);
            }
            
            // Eliminar set de mapas
            $pipe->del(self::ALL_MAPS_KEY);
            
            $results = $pipe->exec();
            
            return $results !== false;
        } catch (\Exception $e) {
            error_log("Error clearing all triggers: " . $e->getMessage());
            return false;
        }
    }

    /**
     * Verificar si un mapa tiene triggers guardados
     * 
     * @param string $mapId
     * @return bool
     */
    public function hasTriggers(string $mapId): bool
    {
        $redis = $this->redis->getRedis();
        
        try {
            $key = self::TRANSITIONS_PREFIX . $mapId;
            return $redis->exists($key) > 0;
        } catch (\Exception $e) {
            return false;
        }
    }
}

