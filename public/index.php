<?php

/**
 * Entry point para HTTP REST API
 */

require_once __DIR__ . '/../vendor/autoload.php';

// Cargar variables de entorno
if (file_exists(__DIR__ . '/../.env')) {
    $dotenv = Dotenv\Dotenv::createImmutable(__DIR__ . '/../');
    $dotenv->load();
}

// TODO: Implementar router HTTP para REST API
// Por ahora, solo mostrar información

header('Content-Type: application/json');

echo json_encode([
    'name' => 'SwooleWS API',
    'version' => '1.0.0',
    'status' => 'running',
    'endpoints' => [
        '/api/auth/register' => 'POST - Register new player',
        '/api/auth/login' => 'POST - Login and get token',
        '/api/player/profile' => 'GET - Get player profile',
    ],
    'websocket' => [
        'url' => 'ws://' . ($_SERVER['HTTP_HOST'] ?? 'localhost') . ':9501',
        'note' => 'Connect to WebSocket server for game interactions'
    ]
], JSON_PRETTY_PRINT);

