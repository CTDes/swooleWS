<?php

namespace SwooleWS\Cache;

/**
 * Gestión de estado de jugadores en Redis
 * 
 * Estructura en Redis:
 * - Hash: player:{playerId}:state -> {roomId, tileX, tileY, facing, hp, maxHp, level, experience, ...}
 * - TTL: 1 hora (se renueva con actividad)
 */
class PlayerStateCache
{
    private RedisConnection $redis;
    private const PLAYER_STATE_PREFIX = 'player:';
    private const PLAYER_STATE_SUFFIX = ':state';
    private const PLAYER_TTL = 3600; // 1 hora (se renueva con actividad)

    public function __construct(RedisConnection $redis)
    {
        $this->redis = $redis;
    }

    /**
     * Obtener instancia de Redis (para operaciones avanzadas como keys())
     */
    public function getRedis()
    {
        return $this->redis->getRedis();
    }

    /**
     * Obtener clave Redis para el estado de un jugador
     */
    private function getStateKey(string $playerId): string
    {
        return self::PLAYER_STATE_PREFIX . $playerId . self::PLAYER_STATE_SUFFIX;
    }

    /**
     * Guardar estado completo del jugador
     */
    public function saveState(string $playerId, array $state): bool
    {
        $redis = $this->redis->getRedis();
        
        // Preparar datos para Redis (solo campos relevantes)
        $data = [
            'playerId' => $playerId,
            'roomId' => $state['roomId'] ?? '',
            'tileX' => (string)($state['position']['tileX'] ?? 0),
            'tileY' => (string)($state['position']['tileY'] ?? 0),
            'facing' => $state['facing'] ?? 'down',
            'hp' => (string)($state['stats']['hp'] ?? 100),
            'maxHp' => (string)($state['stats']['maxHp'] ?? 100),
            'level' => (string)($state['stats']['level'] ?? 1),
            'experience' => (string)($state['stats']['experience'] ?? 0),
            'lastActivity' => (string)($state['lastActivity'] ?? time()),
            'lastSavedAt' => (string)($state['lastSavedAt'] ?? time()),
        ];

        $key = $this->getStateKey($playerId);
        $result = $redis->hMSet($key, $data);
        
        // Renovar TTL
        $redis->expire($key, self::PLAYER_TTL);
        
        return $result;
    }

    /**
     * Cargar estado del jugador desde Redis
     */
    public function loadState(string $playerId): ?array
    {
        $redis = $this->redis->getRedis();
        $key = $this->getStateKey($playerId);
        
        $data = $redis->hGetAll($key);
        
        if (empty($data)) {
            return null;
        }

        // Convertir de Redis a formato interno
        return [
            'playerId' => $data['playerId'] ?? $playerId,
            'roomId' => $data['roomId'] ?? '',
            'position' => [
                'tileX' => (int)($data['tileX'] ?? 0),
                'tileY' => (int)($data['tileY'] ?? 0),
            ],
            'facing' => $data['facing'] ?? 'down',
            'stats' => [
                'hp' => (int)($data['hp'] ?? 100),
                'maxHp' => (int)($data['maxHp'] ?? 100),
                'level' => (int)($data['level'] ?? 1),
                'experience' => (int)($data['experience'] ?? 0),
            ],
            'lastActivity' => (int)($data['lastActivity'] ?? time()),
            'lastSavedAt' => (int)($data['lastSavedAt'] ?? time()),
        ];
    }

    /**
     * Actualizar solo la posición del jugador
     */
    public function updatePosition(string $playerId, int $tileX, int $tileY): bool
    {
        $redis = $this->redis->getRedis();
        $key = $this->getStateKey($playerId);
        
        $result = $redis->hMSet($key, [
            'tileX' => (string)$tileX,
            'tileY' => (string)$tileY,
            'lastActivity' => (string)time(),
        ]);
        
        // Renovar TTL
        $redis->expire($key, self::PLAYER_TTL);
        
        return $result;
    }

    /**
     * Actualizar solo el mapa del jugador
     */
    public function updateMap(string $playerId, string $roomId): bool
    {
        $redis = $this->redis->getRedis();
        $key = $this->getStateKey($playerId);
        
        $result = $redis->hMSet($key, [
            'roomId' => $roomId,
            'lastActivity' => (string)time(),
        ]);
        
        // Renovar TTL
        $redis->expire($key, self::PLAYER_TTL);
        
        return $result;
    }

    /**
     * Actualizar dirección del jugador
     */
    public function updateFacing(string $playerId, string $facing): bool
    {
        $redis = $this->redis->getRedis();
        $key = $this->getStateKey($playerId);
        
        $result = $redis->hSet($key, 'facing', $facing);
        
        // Renovar TTL
        $redis->expire($key, self::PLAYER_TTL);
        
        return $result !== false;
    }

    /**
     * Actualizar stats del jugador
     */
    public function updateStats(string $playerId, array $stats): bool
    {
        $redis = $this->redis->getRedis();
        $key = $this->getStateKey($playerId);
        
        $data = [];
        if (isset($stats['hp'])) {
            $data['hp'] = (string)$stats['hp'];
        }
        if (isset($stats['maxHp'])) {
            $data['maxHp'] = (string)$stats['maxHp'];
        }
        if (isset($stats['level'])) {
            $data['level'] = (string)$stats['level'];
        }
        if (isset($stats['experience'])) {
            $data['experience'] = (string)$stats['experience'];
        }
        
        if (empty($data)) {
            return false;
        }
        
        $result = $redis->hMSet($key, $data);
        
        // Renovar TTL
        $redis->expire($key, self::PLAYER_TTL);
        
        return $result;
    }

    /**
     * Eliminar estado del jugador (al desconectar definitivamente)
     */
    public function deleteState(string $playerId): bool
    {
        $redis = $this->redis->getRedis();
        $key = $this->getStateKey($playerId);
        
        return $redis->del($key) > 0;
    }

    /**
     * Verificar si existe estado del jugador
     */
    public function exists(string $playerId): bool
    {
        $redis = $this->redis->getRedis();
        $key = $this->getStateKey($playerId);
        
        return $redis->exists($key) > 0;
    }
}

