<?php

namespace SwooleWS\Services;

use SwooleWS\Database\Connection;
use SwooleWS\Cache\TokenBlacklist;
use SwooleWS\Repositories\PlayerRepository;
use SwooleWS\Repositories\PlayerDataRepository;
use SwooleWS\Repositories\SessionRepository;
use Firebase\JWT\JWT;
use Firebase\JWT\Key;

/**
 * Servicio de autenticación
 */
class AuthService
{
    private Connection $db;
    private TokenBlacklist $tokenBlacklist;
    private PlayerRepository $playerRepository;
    private PlayerDataRepository $playerDataRepository;
    private SessionRepository $sessionRepository;
    private string $secret;

    public function __construct(Connection $db, TokenBlacklist $tokenBlacklist)
    {
        $this->db = $db;
        $this->tokenBlacklist = $tokenBlacklist;
        $this->playerRepository = new PlayerRepository($db);
        $this->playerDataRepository = new PlayerDataRepository($db);
        $this->sessionRepository = new SessionRepository($db);
        $this->secret = $_ENV['JWT_SECRET'] ?? 'default-secret-change-in-production';
    }

    /**
     * Generar UUID v4
     */
    private function generateUuid(): string
    {
        // Generar UUID v4 manualmente usando random_bytes
        $data = random_bytes(16);
        $data[6] = chr(ord($data[6]) & 0x0f | 0x40); // version 4
        $data[8] = chr(ord($data[8]) & 0x3f | 0x80); // variant
        
        return sprintf(
            '%08s-%04s-%04s-%04s-%12s',
            bin2hex(substr($data, 0, 4)),
            bin2hex(substr($data, 4, 2)),
            bin2hex(substr($data, 6, 2)),
            bin2hex(substr($data, 8, 2)),
            bin2hex(substr($data, 10, 6))
        );
    }

    /**
     * Validar formato de email
     */
    private function validateEmail(?string $email): bool
    {
        if (empty($email)) {
            return true; // Email es opcional
        }
        return filter_var($email, FILTER_VALIDATE_EMAIL) !== false;
    }

    /**
     * Validar formato de username
     */
    private function validateUsername(string $username): bool
    {
        // Username debe tener entre 3 y 50 caracteres, solo alfanuméricos y guiones bajos
        return preg_match('/^[a-zA-Z0-9_]{3,50}$/', $username) === 1;
    }

    /**
     * Validar formato de password
     */
    private function validatePassword(string $password): bool
    {
        // Password debe tener al menos 6 caracteres
        return strlen($password) >= 6;
    }

    public function register(string $username, string $password, ?string $email = null): array
    {
        // Validar entrada
        if (!$this->validateUsername($username)) {
            return [
                'success' => false,
                'message' => 'Username must be 3-50 characters and contain only letters, numbers, and underscores'
            ];
        }

        if (!$this->validatePassword($password)) {
            return [
                'success' => false,
                'message' => 'Password must be at least 6 characters'
            ];
        }

        if (!$this->validateEmail($email)) {
            return [
                'success' => false,
                'message' => 'Invalid email format'
            ];
        }

        // Verificar si username ya existe
        if ($this->playerRepository->usernameExists($username)) {
            return [
                'success' => false,
                'message' => 'Username already exists'
            ];
        }

        // Verificar si email ya existe (si se proporcionó)
        if (!empty($email) && $this->playerRepository->emailExists($email)) {
            return [
                'success' => false,
                'message' => 'Email already registered'
            ];
        }

        // Generar ID del jugador
        $playerId = $this->generateUuid();

        // Hash de la contraseña
        $passwordHash = password_hash($password, PASSWORD_BCRYPT, ['cost' => 12]);

        // Crear jugador en la base de datos
        if (!$this->playerRepository->create($playerId, $username, $passwordHash, $email)) {
            return [
                'success' => false,
                'message' => 'Failed to create player account'
            ];
        }

        // Crear datos iniciales del jugador
        if (!$this->playerDataRepository->createInitial($playerId)) {
            // Si falla, intentar eliminar el jugador creado (rollback parcial)
            // Por ahora solo logueamos el error
            error_log("Warning: Player created but initial data failed for playerId: $playerId");
        }

        // Generar token JWT
        $token = $this->generateToken($playerId);
        $expiration = (int)($_ENV['JWT_EXPIRATION'] ?? 86400);

        // Guardar sesión en historial
        $sessionId = $this->generateUuid();
        $this->sessionRepository->create($sessionId, $playerId, $token, time() + $expiration);

        return [
            'success' => true,
            'message' => 'Registration successful',
            'data' => [
                'playerId' => $playerId,
                'username' => $username,
                'token' => $token,
                'expiresIn' => $expiration
            ]
        ];
    }

    public function login(string $username, string $password): array
    {
        // Validar entrada
        if (empty($username) || empty($password)) {
            return [
                'success' => false,
                'message' => 'Username and password are required'
            ];
        }

        // Buscar jugador
        $player = $this->playerRepository->findByUsername($username);
        
        if (!$player) {
            // Por seguridad, no revelar si el username existe o no
            return [
                'success' => false,
                'message' => 'Invalid username or password'
            ];
        }

        // Verificar contraseña
        if (!password_verify($password, $player['password_hash'])) {
            return [
                'success' => false,
                'message' => 'Invalid username or password'
            ];
        }

        // Generar token JWT
        $playerId = $player['id'];
        $token = $this->generateToken($playerId);
        $expiration = (int)($_ENV['JWT_EXPIRATION'] ?? 86400);

        // Guardar sesión en historial
        $sessionId = $this->generateUuid();
        $this->sessionRepository->create($sessionId, $playerId, $token, time() + $expiration);

        return [
            'success' => true,
            'message' => 'Login successful',
            'data' => [
                'playerId' => $playerId,
                'username' => $player['username'],
                'token' => $token,
                'expiresIn' => $expiration
            ]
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

    /**
     * Cerrar sesión (logout)
     */
    public function logout(string $token): array
    {
        // Invalidar token agregándolo a la lista negra
        $this->invalidateToken($token);
        
        return [
            'success' => true,
            'message' => 'Logout successful'
        ];
    }
}

