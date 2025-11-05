<?php

namespace SwooleWS\Managers;

/**
 * Gestión de batallas activas
 */
class BattleManager
{
    private array $battles = []; // battleId => BattleState

    public function createBattle(string $battleId, string $playerId, array $enemy): string
    {
        $this->battles[$battleId] = [
            'battleId' => $battleId,
            'playerId' => $playerId,
            'enemy' => $enemy,
            'turn' => 1,
            'playerHp' => 100,
            'enemyHp' => $enemy['hp'] ?? 50,
            'isFinished' => false,
            'winner' => null,
            'createdAt' => time(),
            'lastActionAt' => time(),
        ];
        
        return $battleId;
    }

    public function getBattle(string $battleId): ?array
    {
        return $this->battles[$battleId] ?? null;
    }

    public function removeBattle(string $battleId): void
    {
        unset($this->battles[$battleId]);
    }
}

