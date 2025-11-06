<?php

namespace SwooleWS\Repositories;

use SwooleWS\Database\Connection;
use PDO;
use PDOException;

/**
 * Repositorio para acceso a la tabla players
 */
class PlayerRepository
{
    use DatabaseRepositoryTrait;

    public function __construct(Connection $db)
    {
        $this->db = $db;
    }

    /**
     * Buscar jugador por username
     */
    public function findByUsername(string $username): ?array
    {
        try {
            return $this->executeWithReconnect(function ($pdo) use ($username) {
                $stmt = $pdo->prepare("SELECT * FROM players WHERE username = :username LIMIT 1");
                $stmt->execute(['username' => $username]);
                $result = $stmt->fetch(PDO::FETCH_ASSOC);
                return $result ?: null;
            });
        } catch (PDOException $e) {
            error_log("Error finding player by username: " . $e->getMessage());
            return null;
        }
    }

    /**
     * Buscar jugador por email
     */
    public function findByEmail(string $email): ?array
    {
        try {
            return $this->executeWithReconnect(function ($pdo) use ($email) {
                $stmt = $pdo->prepare("SELECT * FROM players WHERE email = :email LIMIT 1");
                $stmt->execute(['email' => $email]);
                $result = $stmt->fetch(PDO::FETCH_ASSOC);
                return $result ?: null;
            });
        } catch (PDOException $e) {
            error_log("Error finding player by email: " . $e->getMessage());
            return null;
        }
    }

    /**
     * Buscar jugador por ID
     */
    public function findById(string $id): ?array
    {
        try {
            return $this->executeWithReconnect(function ($pdo) use ($id) {
                $stmt = $pdo->prepare("SELECT * FROM players WHERE id = :id LIMIT 1");
                $stmt->execute(['id' => $id]);
                $result = $stmt->fetch(PDO::FETCH_ASSOC);
                return $result ?: null;
            });
        } catch (PDOException $e) {
            error_log("Error finding player by id: " . $e->getMessage());
            return null;
        }
    }

    /**
     * Crear nuevo jugador
     */
    public function create(string $id, string $username, string $passwordHash, ?string $email = null): bool
    {
        try {
            return $this->executeWithReconnect(function ($pdo) use ($id, $username, $passwordHash, $email) {
                $stmt = $pdo->prepare("
                    INSERT INTO players (id, username, password_hash, email)
                    VALUES (:id, :username, :password_hash, :email)
                ");
                
                return $stmt->execute([
                    'id' => $id,
                    'username' => $username,
                    'password_hash' => $passwordHash,
                    'email' => $email
                ]);
            });
        } catch (PDOException $e) {
            error_log("Error creating player: " . $e->getMessage());
            return false;
        }
    }

    /**
     * Verificar si un username ya existe
     */
    public function usernameExists(string $username): bool
    {
        return $this->findByUsername($username) !== null;
    }

    /**
     * Verificar si un email ya existe
     */
    public function emailExists(string $email): bool
    {
        if (empty($email)) {
            return false;
        }
        return $this->findByEmail($email) !== null;
    }
}

