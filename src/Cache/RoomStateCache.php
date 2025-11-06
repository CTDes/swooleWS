<?php

namespace SwooleWS\Cache;

/**
 * Gestión de estado de salas en Redis
 * 
 * Estructura en Redis:
 * - Set: room:{roomId}:players -> {playerId1, playerId2, ...}
 * - Hash: room:{roomId}:player:{playerId} -> {fd: int, joinedAt: timestamp}
 * - Hash: room:{roomId}:meta -> {createdAt: timestamp, lastActivity: timestamp}
 */
class RoomStateCache
{
    private RedisConnection $redis;
    private const ROOM_PLAYERS_PREFIX = 'room:';
    private const ROOM_PLAYERS_SUFFIX = ':players';
    private const ROOM_PLAYER_PREFIX = 'room:';
    private const ROOM_PLAYER_SUFFIX = ':player:';
    private const ROOM_META_PREFIX = 'room:';
    private const ROOM_META_SUFFIX = ':meta';
    private const ROOM_TTL = 86400; // 24 horas (las salas vacías se limpian automáticamente)

    public function __construct(RedisConnection $redis)
    {
        $this->redis = $redis;
    }

    /**
     * Agregar jugador a una sala
     */
    public function addPlayer(string $roomId, string $playerId, int $fd, int $workerId): bool
    {
        $redis = $this->redis->getRedis();
        
        // Usar pipeline para operaciones atómicas
        $pipe = $redis->pipeline();
        
        // Agregar playerId al set de jugadores
        $pipe->sAdd($this->getPlayersKey($roomId), $playerId);
        
        // Guardar información del jugador (fd, workerId y timestamp)
        $playerData = [
            'fd' => (string)$fd,
            'workerId' => (string)$workerId,
            'joinedAt' => (string)time(),
        ];
        $pipe->hMSet($this->getPlayerKey($roomId, $playerId), $playerData);
        
        // Actualizar metadatos de la sala
        $metaKey = $this->getMetaKey($roomId);
        if (!$redis->exists($metaKey)) {
            // Primera vez que se crea la sala
            $pipe->hMSet($metaKey, [
                'createdAt' => (string)time(),
                'lastActivity' => (string)time(),
            ]);
        } else {
            // Solo actualizar lastActivity
            $pipe->hSet($metaKey, 'lastActivity', (string)time());
        }
        
        // Establecer TTL para auto-limpieza
        $pipe->expire($this->getPlayersKey($roomId), self::ROOM_TTL);
        $pipe->expire($this->getPlayerKey($roomId, $playerId), self::ROOM_TTL);
        $pipe->expire($metaKey, self::ROOM_TTL);
        
        $results = $pipe->exec();
        
        return $results !== false;
    }

    /**
     * Remover jugador de una sala
     */
    public function removePlayer(string $roomId, string $playerId): bool
    {
        $redis = $this->redis->getRedis();
        
        $pipe = $redis->pipeline();
        
        // Remover playerId del set
        $pipe->sRem($this->getPlayersKey($roomId), $playerId);
        
        // Eliminar información del jugador
        $pipe->del($this->getPlayerKey($roomId, $playerId));
        
        // Actualizar lastActivity
        $metaKey = $this->getMetaKey($roomId);
        if ($redis->exists($metaKey)) {
            $pipe->hSet($metaKey, 'lastActivity', (string)time());
        }
        
        $results = $pipe->exec();
        
        // Verificar si la sala quedó vacía
        $playerCount = $redis->sCard($this->getPlayersKey($roomId));
        if ($playerCount === 0) {
            // Eliminar metadatos de la sala vacía
            $redis->del($metaKey);
        }
        
        return $results !== false;
    }

    /**
     * Obtener todos los playerIds en una sala
     */
    public function getPlayers(string $roomId): array
    {
        $redis = $this->redis->getRedis();
        $players = $redis->sMembers($this->getPlayersKey($roomId));
        
        return $players !== false ? $players : [];
    }

    /**
     * Obtener información de un jugador en una sala
     */
    public function getPlayerInfo(string $roomId, string $playerId): ?array
    {
        $redis = $this->redis->getRedis();
        $info = $redis->hGetAll($this->getPlayerKey($roomId, $playerId));
        
        if (empty($info)) {
            return null;
        }
        
        return [
            'fd' => (int)($info['fd'] ?? 0),
            'workerId' => (int)($info['workerId'] ?? -1),
            'joinedAt' => (int)($info['joinedAt'] ?? 0),
        ];
    }

    /**
     * Actualizar fd y workerId de un jugador (útil para reconexiones)
     */
    public function updatePlayerFd(string $roomId, string $playerId, int $fd, int $workerId): bool
    {
        $redis = $this->redis->getRedis();
        $pipe = $redis->pipeline();
        $pipe->hSet($this->getPlayerKey($roomId, $playerId), 'fd', (string)$fd);
        $pipe->hSet($this->getPlayerKey($roomId, $playerId), 'workerId', (string)$workerId);
        $results = $pipe->exec();
        return $results !== false;
    }

    /**
     * Verificar si un jugador está en una sala
     */
    public function isPlayerInRoom(string $roomId, string $playerId): bool
    {
        $redis = $this->redis->getRedis();
        return $redis->sIsMember($this->getPlayersKey($roomId), $playerId);
    }

    /**
     * Obtener metadatos de una sala
     */
    public function getRoomMeta(string $roomId): ?array
    {
        $redis = $this->redis->getRedis();
        $meta = $redis->hGetAll($this->getMetaKey($roomId));
        
        if (empty($meta)) {
            return null;
        }
        
        return [
            'createdAt' => (int)($meta['createdAt'] ?? 0),
            'lastActivity' => (int)($meta['lastActivity'] ?? 0),
        ];
    }

    /**
     * Verificar si una sala existe
     */
    public function roomExists(string $roomId): bool
    {
        $redis = $this->redis->getRedis();
        return $redis->exists($this->getPlayersKey($roomId)) > 0;
    }

    /**
     * Obtener todas las salas activas (útil para debugging/admin)
     */
    public function getAllRooms(): array
    {
        $redis = $this->redis->getRedis();
        $pattern = $this->getPlayersKey('*');
        $keys = $redis->keys($pattern);
        
        $rooms = [];
        foreach ($keys as $key) {
            // Extraer roomId del key: "room:{roomId}:players"
            if (preg_match('/^room:(.+):players$/', $key, $matches)) {
                $rooms[] = $matches[1];
            }
        }
        
        return $rooms;
    }

    /**
     * Limpiar una sala completamente (útil para testing/admin)
     */
    public function clearRoom(string $roomId): bool
    {
        $redis = $this->redis->getRedis();
        
        // Obtener todos los jugadores primero
        $players = $this->getPlayers($roomId);
        
        $pipe = $redis->pipeline();
        
        // Eliminar set de jugadores
        $pipe->del($this->getPlayersKey($roomId));
        
        // Eliminar información de cada jugador
        foreach ($players as $playerId) {
            $pipe->del($this->getPlayerKey($roomId, $playerId));
        }
        
        // Eliminar metadatos
        $pipe->del($this->getMetaKey($roomId));
        
        $results = $pipe->exec();
        
        return $results !== false;
    }

    /**
     * Obtener key para el set de jugadores de una sala
     */
    private function getPlayersKey(string $roomId): string
    {
        return self::ROOM_PLAYERS_PREFIX . $roomId . self::ROOM_PLAYERS_SUFFIX;
    }

    /**
     * Obtener key para la información de un jugador en una sala
     */
    private function getPlayerKey(string $roomId, string $playerId): string
     {
        return self::ROOM_PLAYERS_PREFIX . $roomId . self::ROOM_PLAYER_SUFFIX . $playerId;
    }

    /**
     * Obtener key para los metadatos de una sala
     */
    private function getMetaKey(string $roomId): string
    {
        return self::ROOM_META_PREFIX . $roomId . self::ROOM_META_SUFFIX;
    }
}

