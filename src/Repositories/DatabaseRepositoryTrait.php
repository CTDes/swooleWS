<?php

namespace SwooleWS\Repositories;

use SwooleWS\Database\Connection;
use PDOException;

/**
 * Trait para manejar reconexión automática en repositorios
 */
trait DatabaseRepositoryTrait
{
    protected Connection $db;

    /**
     * Ejecutar una operación de base de datos con reconexión automática
     * 
     * @param callable $operation Función que recibe PDO y retorna el resultado
     * @return mixed Resultado de la operación o null si falla
     */
    protected function executeWithReconnect(callable $operation)
    {
        try {
            $pdo = $this->db->getPdo();
            return $operation($pdo);
        } catch (PDOException $e) {
            // Si es error de conexión, reconectar y reintentar una vez
            if ($this->db->isConnectionError($e)) {
                error_log("Connection lost, reconnecting...");
                $this->db->reconnect();
                
                try {
                    $pdo = $this->db->getPdo();
                    return $operation($pdo);
                } catch (PDOException $e2) {
                    error_log("Error after reconnect: " . $e2->getMessage());
                    throw $e2;
                }
            }
            
            throw $e;
        }
    }
}

