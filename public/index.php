<?php

/**
 * Entry point para HTTP REST API
 * Router simple para enrutar requests a los endpoints correspondientes
 */

require_once __DIR__ . '/../vendor/autoload.php';

// Cargar variables de entorno
if (file_exists(__DIR__ . '/../.env')) {
    $dotenv = Dotenv\Dotenv::createImmutable(__DIR__ . '/../');
    $dotenv->load();
}

// Obtener ruta
$requestUri = $_SERVER['REQUEST_URI'] ?? '/';
$path = parse_url($requestUri, PHP_URL_PATH);

// Enrutar a endpoints específicos
if (strpos($path, '/api/auth') === 0) {
    // Endpoints de autenticación
    require_once __DIR__ . '/api/auth.php';
    exit;
}

if (strpos($path, '/api/maps') === 0) {
    // Endpoints de mapas
    require_once __DIR__ . '/api/maps.php';
    exit;
}

if (strpos($path, '/assets/tiles/') === 0) {
    // Servir assets estáticos (tilesets)
    require_once __DIR__ . '/api/assets.php';
    exit;
}

// Si es la raíz, mostrar información de la API
if ($path === '/' || $path === '/api') {
    header('Content-Type: application/json');
    echo json_encode([
        'name' => 'SwooleWS API',
        'version' => '1.0.0',
        'status' => 'running',
        'endpoints' => [
            '/api/auth/register' => 'POST - Register new player',
            '/api/auth/login' => 'POST - Login and get token',
            '/api/auth/logout' => 'POST - Logout (requires Authorization header)',
            '/api/maps/list' => 'GET - List available maps (requires Authorization)',
            '/api/maps/{mapName}' => 'GET - Download map JSON (requires Authorization)',
            '/api/player/profile' => 'GET - Get player profile (coming soon)',
        ],
        'websocket' => [
            'url' => 'ws://' . ($_SERVER['HTTP_HOST'] ?? 'localhost') . ':9501',
            'note' => 'Connect to WebSocket server for game interactions'
        ]
    ], JSON_PRETTY_PRINT);
    exit;
}

// 404 para rutas no encontradas
http_response_code(404);
header('Content-Type: application/json');
echo json_encode([
    'success' => false,
    'message' => 'Endpoint not found'
]);

