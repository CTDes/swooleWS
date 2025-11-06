<?php

namespace SwooleWS\Database;

use PDO;
use PDOException;

/**
 * Conexión a base de datos MySQL
 */
class Connection
{
    private ?PDO $pdo = null;
    private string $host;
    private int $port;
    private string $database;
    private string $username;
    private string $password;

    public function __construct()
    {
        $this->host = $_ENV['DB_HOST'] ?? 'mysql';
        $this->port = (int)($_ENV['DB_PORT'] ?? 3306);
        $this->database = $_ENV['DB_DATABASE'] ?? 'swoolews';
        $this->username = $_ENV['DB_USERNAME'] ?? 'swoolews';
        $this->password = $_ENV['DB_PASSWORD'] ?? 'swoolews';
    }

    public function getPdo(): PDO
    {
        // Si no hay conexión o está muerta, crear/recrear
        if ($this->pdo === null || !$this->isConnected()) {
            $this->connect();
        }
        
        return $this->pdo;
    }

    /**
     * Crear nueva conexión a la base de datos
     */
    private function connect(): void
    {
        $dsn = "mysql:host={$this->host};port={$this->port};dbname={$this->database};charset=utf8mb4";
        
        try {
            $this->pdo = new PDO($dsn, $this->username, $this->password, [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES => false,
            ]);
        } catch (PDOException $e) {
            throw new \RuntimeException("Database connection failed: " . $e->getMessage());
        }
    }

    /**
     * Verificar si la conexión está activa
     */
    private function isConnected(): bool
    {
        if ($this->pdo === null) {
            return false;
        }
        
        try {
            // Intentar un ping simple
            $this->pdo->query('SELECT 1');
            return true;
        } catch (PDOException $e) {
            // Si falla, la conexión está muerta
            return false;
        }
    }

    /**
     * Verificar si un error PDO indica que la conexión está muerta
     */
    public function isConnectionError(PDOException $e): bool
    {
        $message = $e->getMessage();
        $code = $e->getCode();
        
        // Errores que indican conexión muerta
        return (
            strpos($message, 'gone away') !== false ||
            strpos($message, 'Connection lost') !== false ||
            strpos($message, 'server has gone away') !== false ||
            $code === '2006' || // MySQL error code for "server has gone away"
            (strpos($code, 'HY000') !== false && strpos($message, '2006') !== false)
        );
    }

    /**
     * Forzar reconexión (útil después de errores)
     */
    public function reconnect(): void
    {
        $this->pdo = null;
        $this->connect();
    }
}

