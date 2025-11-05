<?php

namespace SwooleWS\Services;

use SwooleWS\Database\Connection;

/**
 * Servicio de inventario
 */
class InventoryService
{
    private Connection $db;

    public function __construct(Connection $db)
    {
        $this->db = $db;
    }

    // TODO: Implementar métodos
}

