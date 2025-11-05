<?php

namespace SwooleWS\Managers;

use Swoole\WebSocket\Server;

/**
 * Gestión de salas/mapas
 */
class RoomManager
{
    private array $rooms = []; // roomId => RoomState

    public function joinRoom(string $roomId, string $playerId, int $fd): void
    {
        if (!isset($this->rooms[$roomId])) {
            $this->rooms[$roomId] = [
                'roomId' => $roomId,
                'mapId' => $roomId,
                'players' => [],
                'createdAt' => time(),
                'lastActivity' => time(),
            ];
        }
        
        $this->rooms[$roomId]['players'][$playerId] = $fd;
        $this->rooms[$roomId]['lastActivity'] = time();
    }

    public function leaveRoom(string $roomId, string $playerId): void
    {
        if (isset($this->rooms[$roomId])) {
            unset($this->rooms[$roomId]['players'][$playerId]);
            $this->rooms[$roomId]['lastActivity'] = time();
            
            // Eliminar sala si está vacía
            if (empty($this->rooms[$roomId]['players'])) {
                unset($this->rooms[$roomId]);
            }
        }
    }

    public function getRoomState(string $roomId): array
    {
        if (!isset($this->rooms[$roomId])) {
            return ['players' => []];
        }
        
        return [
            'players' => array_keys($this->rooms[$roomId]['players']),
        ];
    }

    public function broadcastToRoom(string $roomId, int $excludeFd, array $message, ?Server $server = null): void
    {
        if (!isset($this->rooms[$roomId]) || !$server) {
            return;
        }
        
        $messageJson = json_encode($message);
        
        foreach ($this->rooms[$roomId]['players'] as $playerId => $fd) {
            if ($fd !== $excludeFd && $server->isEstablished($fd)) {
                $server->push($fd, $messageJson);
            }
        }
    }

    public function getPlayerRoom(string $playerId): ?string
    {
        foreach ($this->rooms as $roomId => $room) {
            if (isset($room['players'][$playerId])) {
                return $roomId;
            }
        }
        
        return null;
    }
}

