<?php

namespace SwooleWS\Services;

use SwooleWS\Database\Connection;
use SwooleWS\Cache\TokenBlacklist;
use Firebase\JWT\JWT;
use Firebase\JWT\Key;

/**
 * Servicio de autenticación
 */
class AuthService
{
    private Connection $db;
    private TokenBlacklist $tokenBlacklist;
    private string $secret;

    public function __construct(Connection $db, TokenBlacklist $tokenBlacklist)
    {
        $this->db = $db;
        $this->tokenBlacklist = $tokenBlacklist;
        $this->secret = $_ENV['JWT_SECRET'] ?? 'default-secret-change-in-production';
    }

    public function login(string $username, string $password): array
    {
        // TODO: Implementar login real
        return [
            'success' => false,
            'message' => 'Login not implemented yet'
        ];
    }

    public function register(string $username, string $password, string $email): array
    {
        // TODO: Implementar registro real
        return [
            'success' => false,
            'message' => 'Register not implemented yet'
        ];
    }

    public function validateToken(string $token): ?string
    {
        try {
            // Decodificar JWT
            $decoded = JWT::decode($token, new Key($this->secret, 'HS256'));
            
            // Verificar lista negra
            if ($this->tokenBlacklist->isBlacklisted($token)) {
                return null;
            }
            
            return $decoded->playerId ?? null;
        } catch (\Exception $e) {
            return null;
        }
    }

    public function generateToken(string $playerId): string
    {
        $expiration = (int)($_ENV['JWT_EXPIRATION'] ?? 86400);
        
        $payload = [
            'playerId' => $playerId,
            'jti' => uniqid('', true), // JWT ID único
            'iat' => time(),
            'exp' => time() + $expiration,
        ];
        
        return JWT::encode($payload, $this->secret, 'HS256');
    }

    public function invalidateToken(string $token): void
    {
        try {
            $decoded = JWT::decode($token, new Key($this->secret, 'HS256'));
            $expiresAt = $decoded->exp ?? time();
            
            $this->tokenBlacklist->add($token, $expiresAt);
        } catch (\Exception $e) {
            // Token inválido, no hacer nada
        }
    }
}

