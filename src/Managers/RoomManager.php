<?php

namespace SwooleWS\Managers;

use Swoole\WebSocket\Server;
use SwooleWS\Cache\RoomStateCache;

/**
 * Gestión de salas/mapas
 * Usa Redis para compartir estado entre workers
 */
class RoomManager
{
    private RoomStateCache $roomCache;
    private PlayerManager $playerManager;

    public function __construct(PlayerManager $playerManager, RoomStateCache $roomCache)
    {
        $this->playerManager = $playerManager;
        $this->roomCache = $roomCache;
    }

    public function joinRoom(string $roomId, string $playerId, int $fd, int $workerId): void
    {
        // Verificar si el jugador ya está en la sala (reconexión)
        if ($this->roomCache->isPlayerInRoom($roomId, $playerId)) {
            // Actualizar fd y workerId (pueden haber cambiado en reconexión)
            $this->roomCache->updatePlayerFd($roomId, $playerId, $fd, $workerId);
        } else {
            // Agregar jugador a la sala en Redis
            $this->roomCache->addPlayer($roomId, $playerId, $fd, $workerId);
        }
    }

    public function leaveRoom(string $roomId, string $playerId): void
    {
        // Remover jugador de Redis
        $this->roomCache->removePlayer($roomId, $playerId);
    }

    public function getRoomState(string $roomId): array
    {
        // Verificar si la sala existe en Redis
        if (!$this->roomCache->roomExists($roomId)) {
            return ['players' => []];
        }
        
        // Obtener todos los playerIds de la sala desde Redis
        $playerIds = $this->roomCache->getPlayers($roomId);
        
        $players = [];
        foreach ($playerIds as $playerId) {
            $playerData = $this->playerManager->loadPlayer($playerId);
            $players[] = [
                'playerId' => $playerId,
                'username' => $playerData['username'] ?? 'Player_' . substr($playerId, 0, 8),
                'position' => $playerData['position'] ?? ['tileX' => 0, 'tileY' => 0],
                'facing' => $playerData['facing'] ?? 'down',
            ];
        }
        
        return [
            'players' => $players,
        ];
    }

    /**
     * Broadcast a todos los jugadores de una sala (incluyendo todos los workers)
     * Usa sendMessage para notificar a todos los workers
     */
    public function broadcastToRoom(string $roomId, int $excludeFd, array $message, ?Server $server = null): void
    {
        if (!$this->roomCache->roomExists($roomId) || !$server) {
            return;
        }
        
        // Preparar datos del mensaje
        $messageData = [
            'type' => 'broadcast_room',
            'roomId' => $roomId,
            'excludeFd' => $excludeFd,
            'message' => $message,
        ];
        
        // Obtener el número de workers y enviar mensaje a cada uno
        $currentWorkerId = $server->worker_id;
        $workerNum = $server->setting['worker_num'] ?? 4;
        
        // Procesar broadcast en el worker actual directamente
        $this->processBroadcastTask($roomId, $excludeFd, $message, $server);
        
        // Enviar mensaje a los otros workers
        for ($workerId = 0; $workerId < $workerNum; $workerId++) {
            if ($workerId !== $currentWorkerId) {
                $server->sendMessage($messageData, $workerId);
            }
        }
    }

    /**
     * Procesar broadcast en un worker específico
     * Este método se llama desde onPipeMessage() en cada worker
     */
    public function processBroadcastTask(string $roomId, int $excludeFd, array $message, Server $server): void
    {
        if (!$this->roomCache->roomExists($roomId)) {
            return;
        }
        
        // Obtener el workerId actual
        $currentWorkerId = $server->worker_id;
        
        $messageJson = json_encode($message);
        
        // Obtener todos los jugadores de la sala desde Redis
        $playerIds = $this->roomCache->getPlayers($roomId);
        
        foreach ($playerIds as $playerId) {
            $playerInfo = $this->roomCache->getPlayerInfo($roomId, $playerId);
            
            if (!$playerInfo) {
                continue;
            }
            
            $fd = $playerInfo['fd'];
            $playerWorkerId = $playerInfo['workerId'];
            
            // Solo enviar a jugadores que están en este worker
            // y excluir el fd especificado
            if ($playerWorkerId === $currentWorkerId && $fd !== $excludeFd && $server->isEstablished($fd)) {
                $server->push($fd, $messageJson);
            }
        }
    }

    public function getPlayerRoom(string $playerId): ?string
    {
        // Buscar en todas las salas activas
        $rooms = $this->roomCache->getAllRooms();
        
        foreach ($rooms as $roomId) {
            if ($this->roomCache->isPlayerInRoom($roomId, $playerId)) {
                return $roomId;
            }
        }
        
        return null;
    }
}

