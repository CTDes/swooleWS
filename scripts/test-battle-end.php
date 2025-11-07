<?php

/**
 * Script CLI para simular el final de una batalla
 * 
 * Uso: 
 *   php scripts/test-battle-end.php <battleId> <winner> [experienceGained] [playerId]
 * 
 * Ejemplos:
 *   php scripts/test-battle-end.php battle_123 player 50
 *   php scripts/test-battle-end.php battle_123 enemy
 *   php scripts/test-battle-end.php battle_123 fled
 *   php scripts/test-battle-end.php battle_123 player 50 player123  (con playerId específico)
 */

require_once __DIR__ . '/../vendor/autoload.php';

use Swoole\Coroutine\Http\Client;
use Firebase\JWT\JWT;

// Cargar variables de entorno
if (file_exists(__DIR__ . '/../.env')) {
    $dotenv = Dotenv\Dotenv::createImmutable(__DIR__ . '/../');
    $dotenv->load();
}

// Validar argumentos
if ($argc < 3) {
    echo "❌ Uso incorrecto\n";
    echo "Uso: php scripts/test-battle-end.php <battleId> <winner> [experienceGained] [targetPlayerId]\n";
    echo "\n";
    echo "Parámetros:\n";
    echo "  battleId        - ID de la batalla (del ENCOUNTER_TRIGGERED)\n";
    echo "  winner          - 'player' | 'enemy' | 'fled'\n";
    echo "  experienceGained - (opcional) Experiencia ganada (solo si winner='player', default: 50)\n";
    echo "  targetPlayerId  - (opcional) ID del jugador que recibirá BATTLE_ENDED\n";
    echo "                     Si no se especifica, se usa el playerId del script (no recomendado)\n";
    echo "\n";
    echo "Ejemplos:\n";
    echo "  php scripts/test-battle-end.php battle_123 player 50 player123  (RECOMENDADO: especificar targetPlayerId)\n";
    echo "  php scripts/test-battle-end.php battle_123 enemy player123\n";
    echo "  php scripts/test-battle-end.php battle_123 fled player123\n";
    exit(1);
}

$battleId = $argv[1];
$winner = $argv[2];
$experienceGained = (int)($argv[3] ?? 50);
$targetPlayerId = $argv[4] ?? null;
$playerId = 'test_player_' . uniqid(); // PlayerId para el script (solo para autenticación)

// Validar winner
if (!in_array($winner, ['player', 'enemy', 'fled'])) {
    echo "❌ Error: winner debe ser 'player', 'enemy' o 'fled'\n";
    exit(1);
}

$host = '127.0.0.1';
$port = 9501;

echo "🔌 Conectando a WebSocket {$host}:{$port}...\n";

Co\run(function () use ($host, $port, $playerId, $battleId, $winner, $experienceGained, $targetPlayerId) {
    $client = new Client($host, $port);
    $client->set([
        'timeout' => 5,
    ]);
    
    // Conectar
    $connected = $client->upgrade('/');
    
    if (!$connected) {
        echo "❌ Error: No se pudo conectar al servidor WebSocket\n";
        echo "   Asegúrate de que el servidor esté corriendo en {$host}:{$port}\n";
        exit(1);
    }
    
    echo "✅ Conectado al servidor\n";
    
    // Generar token temporal para autenticación
    $secret = $_ENV['JWT_SECRET'] ?? 'default-secret-change-in-production';
    $token = JWT::encode([
        'playerId' => $playerId,
        'jti' => uniqid('', true),
        'iat' => time(),
        'exp' => time() + 3600,
    ], $secret, 'HS256');
    
    // Autenticarse primero
    echo "🔐 Autenticando como {$playerId}...\n";
    $connectMessage = json_encode([
        'type' => 'CONNECT',
        'payload' => [
            'sessionToken' => $token
        ]
    ]);
    
    $client->push($connectMessage);
    
    // Esperar respuesta de CONNECT (puede haber INFO primero)
    $connected = false;
    $maxAttempts = 5;
    $attempts = 0;
    
    while (!$connected && $attempts < $maxAttempts) {
        $response = $client->recv(2);
        if ($response) {
            $data = json_decode($response->data, true);
            if ($data && $data['type'] === 'CONNECTED') {
                echo "✅ Autenticado correctamente\n\n";
                $connected = true;
            } elseif ($data && $data['type'] === 'ERROR') {
                echo "❌ Error de autenticación: {$data['payload']['message']}\n";
                $client->close();
                exit(1);
            } elseif ($data && $data['type'] === 'INFO') {
                // Ignorar mensajes INFO (bienvenida)
                $attempts++;
                continue;
            }
        } else {
            $attempts++;
            if ($attempts >= $maxAttempts) {
                echo "⚠️  Timeout esperando respuesta de CONNECT\n";
                $client->close();
                exit(1);
            }
        }
    }
    
    if (!$connected) {
        echo "❌ No se pudo autenticar después de {$maxAttempts} intentos\n";
        $client->close();
        exit(1);
    }
    
    // Enviar mensaje BATTLE_TEST_END
    $message = [
        'type' => 'BATTLE_TEST_END',
        'payload' => [
            'battleId' => $battleId,
            'winner' => $winner,
        ]
    ];
    
    if ($winner === 'player' && $experienceGained > 0) {
        $message['payload']['experienceGained'] = $experienceGained;
    }
    
    // Si se especificó targetPlayerId, añadirlo al payload
    if ($targetPlayerId) {
        $message['payload']['targetPlayerId'] = $targetPlayerId;
        echo "🎯 Enviando BATTLE_ENDED a jugador: {$targetPlayerId}\n";
    } else {
        echo "⚠️  No se especificó targetPlayerId - el mensaje se enviará al script (no al cliente Phaser)\n";
        echo "   Usa: php scripts/test-battle-end.php {$battleId} {$winner} {$experienceGained} <targetPlayerId>\n\n";
    }
    
    $messageJson = json_encode($message);
    echo "📤 Enviando mensaje:\n";
    echo json_encode($message, JSON_PRETTY_PRINT) . "\n\n";
    
    $client->push($messageJson);
    
    // Esperar respuesta BATTLE_ENDED (puede haber otros mensajes antes)
    echo "⏳ Esperando respuesta del servidor...\n";
    
    $battleEnded = false;
    $maxAttempts = 5;
    $attempts = 0;
    
    while (!$battleEnded && $attempts < $maxAttempts) {
        $response = $client->recv(2);
        if ($response) {
            $data = json_decode($response->data, true);
            
            if ($data && isset($data['type'])) {
                if ($data['type'] === 'BATTLE_ENDED') {
                    echo "✅ Batalla terminada exitosamente!\n\n";
                    echo "📨 Respuesta del servidor:\n";
                    echo json_encode($data, JSON_PRETTY_PRINT) . "\n";
                    $battleEnded = true;
                } else {
                    // Ignorar otros mensajes (PLAYER_MOVED, etc.)
                    $attempts++;
                    continue;
                }
            } else {
                echo "📨 Respuesta recibida:\n";
                echo $response->data . "\n";
                $attempts++;
            }
        } else {
            $attempts++;
            if ($attempts >= $maxAttempts) {
                echo "⚠️  No se recibió respuesta BATTLE_ENDED después de {$maxAttempts} intentos\n";
                echo "   (El mensaje puede haberse procesado, verifica los logs del servidor)\n";
            }
        }
    }
    
    $client->close();
    echo "\n🔌 Desconectado\n";
});

