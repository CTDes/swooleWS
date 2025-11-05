<?php

namespace SwooleWS\Managers;

use Swoole\WebSocket\Server;

/**
 * Gestión de conexiones WebSocket
 */
class ConnectionManager
{
    private array $connections = []; // fd => playerId
    private array $players = []; // playerId => fd

    public function register(int $fd, ?string $playerId): void
    {
        $this->connections[$fd] = [
            'playerId' => $playerId,
            'connectedAt' => time(),
            'lastPing' => time(),
            'isAuthenticated' => $playerId !== null,
        ];
        
        if ($playerId) {
            $this->players[$playerId] = $fd;
        }
    }

    public function unregister(int $fd): void
    {
        $playerId = $this->connections[$fd]['playerId'] ?? null;
        
        unset($this->connections[$fd]);
        
        if ($playerId) {
            unset($this->players[$playerId]);
        }
    }

    public function getPlayerId(int $fd): ?string
    {
        return $this->connections[$fd]['playerId'] ?? null;
    }

    public function getFd(string $playerId): ?int
    {
        return $this->players[$playerId] ?? null;
    }

    public function updatePing(int $fd): void
    {
        if (isset($this->connections[$fd])) {
            $this->connections[$fd]['lastPing'] = time();
        }
    }

    public function cleanupDeadConnections(Server $server): void
    {
        $currentTime = time();
        $timeout = 60; // 60 segundos sin ping
        
        foreach ($this->connections as $fd => $connection) {
            if ($currentTime - $connection['lastPing'] > $timeout) {
                $server->close($fd);
            }
        }
    }

    public function authenticate(int $fd, string $playerId): void
    {
        // Si la conexión no existe, crearla primero
        if (!isset($this->connections[$fd])) {
            $this->register($fd, $playerId);
            return;
        }
        
        // Actualizar la conexión existente
        $this->connections[$fd]['playerId'] = $playerId;
        $this->connections[$fd]['isAuthenticated'] = true;
        $this->players[$playerId] = $fd;
    }
}

