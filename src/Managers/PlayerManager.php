<?php

namespace SwooleWS\Managers;

use SwooleWS\Database\Connection;

/**
 * Gestión de estado de jugadores
 */
class PlayerManager
{
    private Connection $db;
    private array $players = []; // playerId => PlayerState

    public function __construct(Connection $db)
    {
        $this->db = $db;
    }

    public function loadPlayer(string $playerId): array
    {
        // Si ya está en memoria, retornarlo
        if (isset($this->players[$playerId])) {
            return $this->players[$playerId];
        }
        
        // TODO: Cargar desde base de datos
        // Por ahora, retornar estado por defecto
        $this->players[$playerId] = [
            'playerId' => $playerId,
            'username' => 'Player_' . substr($playerId, 0, 8),
            'roomId' => 'route1_csv',
            'position' => ['tileX' => 15, 'tileY' => 5],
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

