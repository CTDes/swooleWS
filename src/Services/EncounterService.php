<?php

namespace SwooleWS\Services;

/**
 * Servicio de encuentros
 */
class EncounterService
{
    private MapService $mapService;

    public function __construct(MapService $mapService)
    {
        $this->mapService = $mapService;
    }

    public function checkEncounter(string $playerId, string $mapId, int $tileX, int $tileY): ?array
    {
        // TODO: Implementar lógica de encuentros
        return null;
    }
}

