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
        if ($this->pdo === null) {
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
        
        return $this->pdo;
    }
}

