<?php

namespace SwooleWS\Managers;

/**
 * Gestión de intercambios
 */
class TradeManager
{
    private array $trades = []; // tradeId => TradeState

    public function createTrade(string $tradeId, string $player1Id, string $player2Id): void
    {
        $this->trades[$tradeId] = [
            'tradeId' => $tradeId,
            'player1Id' => $player1Id,
            'player2Id' => $player2Id,
            'player1Items' => [],
            'player2Items' => [],
            'player1Confirmed' => false,
            'player2Confirmed' => false,
            'status' => 'pending',
            'createdAt' => time(),
        ];
    }

    public function getTrade(string $tradeId): ?array
    {
        return $this->trades[$tradeId] ?? null;
    }

    public function removeTrade(string $tradeId): void
    {
        unset($this->trades[$tradeId]);
    }
}

