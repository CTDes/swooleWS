<?php

/**
 * Script para generar tokens JWT de prueba
 * 
 * Uso: php scripts/generate-test-token.php [playerId]
 */

require_once __DIR__ . '/../vendor/autoload.php';

use Firebase\JWT\JWT;
use Firebase\JWT\Key;

// Cargar variables de entorno
if (file_exists(__DIR__ . '/../.env')) {
    $dotenv = Dotenv\Dotenv::createImmutable(__DIR__ . '/../');
    $dotenv->load();
}

$playerId = $argv[1] ?? 'test_player_' . uniqid();
$secret = $_ENV['JWT_SECRET'] ?? 'default-secret-change-in-production';
$expiration = (int)($_ENV['JWT_EXPIRATION'] ?? 86400);

$payload = [
    'playerId' => $playerId,
    'jti' => uniqid('', true),
    'iat' => time(),
    'exp' => time() + $expiration,
];

$token = JWT::encode($payload, $secret, 'HS256');

echo "Token generado para playerId: {$playerId}\n";
echo "Token: {$token}\n";
echo "\n";
echo "Puedes usar este token en Postman o en el cliente Phaser:\n";
echo "\n";
echo "{\n";
echo "  \"type\": \"CONNECT\",\n";
echo "  \"payload\": {\n";
echo "    \"sessionToken\": \"{$token}\"\n";
echo "  }\n";
echo "}\n";
echo "\n";
echo "Token expira en: " . date('Y-m-d H:i:s', time() + $expiration) . "\n";

