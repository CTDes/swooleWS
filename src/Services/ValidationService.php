<?php

namespace SwooleWS\Services;

/**
 * Servicio de validación
 */
class ValidationService
{
    public function validateMove(array $data): bool
    {
        // TODO: Implementar validación
        return true;
    }

    public function validatePosition(int $tileX, int $tileY, string $mapId): bool
    {
        // TODO: Implementar validación
        return true;
    }

    public function sanitizeString(string $input): string
    {
        return htmlspecialchars(strip_tags($input), ENT_QUOTES, 'UTF-8');
    }
}

