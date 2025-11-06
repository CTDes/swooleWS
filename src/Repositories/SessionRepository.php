<?php

namespace SwooleWS\Repositories;

use SwooleWS\Database\Connection;
use PDO;
use PDOException;

/**
 * Repositorio para acceso a la tabla player_sessions (historial)
 */
class SessionRepository
{
    use DatabaseRepositoryTrait;

    public function __construct(Connection $db)
    {
        $this->db = $db;
    }

    /**
     * Crear nueva sesión en el historial
     */
    public function create(string $sessionId, string $playerId, string $token, int $expiresAt): bool
    {
        try {
            return $this->executeWithReconnect(function ($pdo) use ($sessionId, $playerId, $token, $expiresAt) {
                $stmt = $pdo->prepare("
                    INSERT INTO player_sessions (id, player_id, token, expires_at)
                    VALUES (:id, :player_id, :token, FROM_UNIXTIME(:expires_at))
                ");
                
                return $stmt->execute([
                    'id' => $sessionId,
                    'player_id' => $playerId,
                    'token' => $token,
                    'expires_at' => $expiresAt
                ]);
            });
        } catch (PDOException $e) {
            error_log("Error creating session: " . $e->getMessage());
            return false;
        }
    }

    /**
     * Buscar sesión por token
     */
    public function findByToken(string $token): ?array
    {
        try {
            return $this->executeWithReconnect(function ($pdo) use ($token) {
                $stmt = $pdo->prepare("SELECT * FROM player_sessions WHERE token = :token LIMIT 1");
                $stmt->execute(['token' => $token]);
                $result = $stmt->fetch(PDO::FETCH_ASSOC);
                return $result ?: null;
            });
        } catch (PDOException $e) {
            error_log("Error finding session by token: " . $e->getMessage());
            return null;
        }
    }

    /**
     * Invalidar sesión (marcar como expirada manualmente si es necesario)
     */
    public function invalidate(string $token): bool
    {
        try {
            $pdo = $this->db->getPdo();
            // En realidad, no invalidamos aquí, solo guardamos el historial
            // La invalidación real se hace con Redis blacklist
            return true;
        } catch (PDOException $e) {
            error_log("Error invalidating session: " . $e->getMessage());
            return false;
        }
    }

    /**
     * Obtener sesiones activas de un jugador (no expiradas)
     */
    public function getActiveSessionsByPlayerId(string $playerId): array
    {
        try {
            return $this->executeWithReconnect(function ($pdo) use ($playerId) {
                $stmt = $pdo->prepare("
                    SELECT * FROM player_sessions 
                    WHERE player_id = :player_id 
                    AND expires_at > NOW()
                    ORDER BY created_at DESC
                ");
                $stmt->execute(['player_id' => $playerId]);
                return $stmt->fetchAll(PDO::FETCH_ASSOC);
            });
        } catch (PDOException $e) {
            error_log("Error getting active sessions: " . $e->getMessage());
            return [];
        }
    }
}

