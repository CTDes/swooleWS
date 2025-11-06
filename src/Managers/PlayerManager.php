<?php

namespace SwooleWS\Managers;

use SwooleWS\Database\Connection;
use SwooleWS\Services\MapService;

/**
 * Gestión de estado de jugadores
 */
class PlayerManager
{
    private Connection $db;
    private MapService $mapService;
    private array $players = []; // playerId => PlayerState

    public function __construct(Connection $db, MapService $mapService)
    {
        $this->db = $db;
        $this->mapService = $mapService;
    }

    public function loadPlayer(string $playerId): array
    {
        // Si ya está en memoria, retornarlo
        if (isset($this->players[$playerId])) {
            return $this->players[$playerId];
        }
        
        // Cargar configuración por defecto
        $mapConfig = require __DIR__ . '/../../config/maps.php';
        $defaultMap = $mapConfig['default_map'];
        $defaultSpawn = $mapConfig['default_spawn'];
        
        // TODO: Cargar desde base de datos
        // Por ahora, retornar estado por defecto
        $roomId = $defaultMap;
        $position = ['tileX' => $defaultSpawn['x'], 'tileY' => $defaultSpawn['y']];
        
        // Validar que el mapa por defecto existe
        if (!$this->mapService->mapExists($roomId)) {
            error_log("WARNING: Default map '{$roomId}' does not exist. Using fallback.");
            // Si el mapa por defecto no existe, usar el primero disponible o mantener valores
        }
        
        $this->players[$playerId] = [
            'playerId' => $playerId,
            'username' => 'Player_' . substr($playerId, 0, 8),
            'roomId' => $roomId,
            'position' => $position,
            'facing' => 'down',
            'stats' => [
                'hp' => 100,
                'maxHp' => 100,
                'level' => 1,
                'experience' => 0,
            ],
            'isInBattle' => false,
            'battleId' => null,
            'isInTrade' => false,
            'tradeId' => null,
            'partyId' => null,
            'lastActivity' => time(),
            'lastSavedAt' => time(),
        ];
        
        return $this->players[$playerId];
    }
    
    /**
     * Validar y corregir mapa del jugador si no existe
     * 
     * @param string $playerId
     * @return void
     */
    public function validatePlayerMap(string $playerId): void
    {
        if (!isset($this->players[$playerId])) {
            return;
        }
        
        $roomId = $this->players[$playerId]['roomId'] ?? null;
        
        if ($roomId && !$this->mapService->mapExists($roomId)) {
            // Mapa no existe, resetear a defaults
            $mapConfig = require __DIR__ . '/../../config/maps.php';
            $defaultMap = $mapConfig['default_map'];
            $defaultSpawn = $mapConfig['default_spawn'];
            
            error_log("WARNING: Player {$playerId} has invalid map '{$roomId}'. Resetting to default map '{$defaultMap}'");
            
            $this->players[$playerId]['roomId'] = $defaultMap;
            $this->players[$playerId]['position'] = ['tileX' => $defaultSpawn['x'], 'tileY' => $defaultSpawn['y']];
        }
    }

    public function savePlayer(string $playerId): void
    {
        // TODO: Persistir en base de datos
        if (isset($this->players[$playerId])) {
            $this->players[$playerId]['lastSavedAt'] = time();
        }
    }

    public function updatePosition(string $playerId, int $tileX, int $tileY): void
    {
        if (isset($this->players[$playerId])) {
            $this->players[$playerId]['position'] = ['tileX' => $tileX, 'tileY' => $tileY];
            $this->players[$playerId]['lastActivity'] = time();
        }
    }

    public function getCurrentRoom(string $playerId): ?string
    {
        return $this->players[$playerId]['roomId'] ?? null;
    }

    public function updateMap(string $playerId, string $mapId): void
    {
        if (isset($this->players[$playerId])) {
            $this->players[$playerId]['roomId'] = $mapId;
            $this->players[$playerId]['lastActivity'] = time();
        }
    }

    public function setInBattle(string $playerId, bool $inBattle, ?string $battleId = null): void
    {
        if (isset($this->players[$playerId])) {
            $this->players[$playerId]['isInBattle'] = $inBattle;
            $this->players[$playerId]['battleId'] = $battleId;
        }
    }

    public function autoSaveAll(): void
    {
        foreach ($this->players as $playerId => $player) {
            $this->savePlayer($playerId);
        }
    }
}

