<?php

/**
 * Endpoints de autenticación
 * 
 * POST /api/auth/register - Registrar nuevo jugador
 * POST /api/auth/login - Iniciar sesión
 * POST /api/auth/logout - Cerrar sesión
 */

require_once __DIR__ . '/../../vendor/autoload.php';

// Cargar variables de entorno
if (file_exists(__DIR__ . '/../../.env')) {
    $dotenv = Dotenv\Dotenv::createImmutable(__DIR__ . '/../../');
    $dotenv->load();
}

use SwooleWS\Database\Connection;
use SwooleWS\Cache\RedisConnection;
use SwooleWS\Cache\TokenBlacklist;
use SwooleWS\Services\AuthService;

// Configurar headers
header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization');

// Manejar preflight OPTIONS
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit;
}

// Solo aceptar POST
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode([
        'success' => false,
        'message' => 'Method not allowed. Use POST.'
    ]);
    exit;
}

// Obtener ruta
$requestUri = $_SERVER['REQUEST_URI'] ?? '';
$path = parse_url($requestUri, PHP_URL_PATH);

// Obtener body JSON (puede estar vacío para algunos endpoints)
$input = file_get_contents('php://input');
$data = [];

if (!empty($input)) {
    $data = json_decode($input, true);
    
    if (json_last_error() !== JSON_ERROR_NONE) {
        http_response_code(400);
        echo json_encode([
            'success' => false,
            'message' => 'Invalid JSON in request body'
        ]);
        exit;
    }
}

try {
    // Inicializar servicios
    $db = new Connection();
    $redis = new RedisConnection();
    $tokenBlacklist = new TokenBlacklist($redis);
    $authService = new AuthService($db, $tokenBlacklist);

    // Enrutar según el path
    if ($path === '/api/auth/register' || strpos($path, '/api/auth/register') === 0) {
        // POST /api/auth/register
        $username = $data['username'] ?? '';
        $password = $data['password'] ?? '';
        $email = $data['email'] ?? null;

        $result = $authService->register($username, $password, $email);
        
        if ($result['success']) {
            http_response_code(201);
        } else {
            http_response_code(400);
        }
        
        echo json_encode($result);
        
    } elseif ($path === '/api/auth/login' || strpos($path, '/api/auth/login') === 0) {
        // POST /api/auth/login
        $username = $data['username'] ?? '';
        $password = $data['password'] ?? '';

        $result = $authService->login($username, $password);
        
        if ($result['success']) {
            http_response_code(200);
        } else {
            http_response_code(401);
        }
        
        echo json_encode($result);
        
    } elseif ($path === '/api/auth/logout' || strpos($path, '/api/auth/logout') === 0) {
        // POST /api/auth/logout
        $authHeader = $_SERVER['HTTP_AUTHORIZATION'] ?? '';
        
        // Extraer token del header "Authorization: Bearer <token>"
        $token = null;
        if (preg_match('/Bearer\s+(.*)$/i', $authHeader, $matches)) {
            $token = $matches[1];
        } else {
            // También aceptar token en el body
            $token = $data['token'] ?? null;
        }

        if (empty($token)) {
            http_response_code(401);
            echo json_encode([
                'success' => false,
                'message' => 'Token is required'
            ]);
            exit;
        }

        $result = $authService->logout($token);
        http_response_code(200);
        echo json_encode($result);
        
    } else {
        http_response_code(404);
        echo json_encode([
            'success' => false,
            'message' => 'Endpoint not found'
        ]);
    }
    
} catch (Exception $e) {
    error_log("Error in auth endpoint: " . $e->getMessage());
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'message' => 'Internal server error'
    ]);
}

