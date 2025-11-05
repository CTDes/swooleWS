<?php

namespace SwooleWS\Managers;

/**
 * Gestión de grupos/parties
 */
class PartyManager
{
    private array $parties = []; // partyId => PartyState

    public function createParty(string $partyId, string $leaderId): void
    {
        $this->parties[$partyId] = [
            'partyId' => $partyId,
            'leaderId' => $leaderId,
            'members' => [$leaderId],
            'invitations' => [],
            'maxMembers' => 6,
            'createdAt' => time(),
        ];
    }

    public function getParty(string $partyId): ?array
    {
        return $this->parties[$partyId] ?? null;
    }

    public function removeParty(string $partyId): void
    {
        unset($this->parties[$partyId]);
    }
}

