<?php

namespace SwooleWS;

use Swoole\WebSocket\Server as SwooleServer;
use Swoole\Http\Request;
use Swoole\Timer;
use SwooleWS\Bootstrap;
use SwooleWS\Managers\ConnectionManager;
use SwooleWS\Managers\RoomManager;
use SwooleWS\Managers\PlayerManager;
use SwooleWS\Handlers\MessageHandler;
use SwooleWS\Utils\Logger;

/**
 * Servidor WebSocket principal
 */
class Server
{
    private SwooleServer $server;
    private ConnectionManager $connectionManager;
    private RoomManager $roomManager;
    private PlayerManager $playerManager;
    private MessageHandler $messageHandler;
    private Logger $logger;
    private string $host;
    private int $port;

    public function __construct(?string $host = null, ?int $port = null)
    {
        $serverConfig = require __DIR__ . '/../config/server.php';
        $this->host = $host ?? $serverConfig['host'];
        $this->port = $port ?? $serverConfig['port'];
        $this->server = new SwooleServer($this->host, $this->port);
        
        $this->logger = new Logger();
        
        // Inicializar Bootstrap
        $bootstrap = new Bootstrap();
        $bootstrap->initialize();
        
        // Inicializar Managers
        $this->connectionManager = $bootstrap->getConnectionManager();
        $this->roomManager = $bootstrap->getRoomManager();
        $this->playerManager = $bootstrap->getPlayerManager();
        $this->messageHandler = $bootstrap->getMessageHandler();
        
        $this->setupHandlers();
        $this->setupTimers();
    }

    private function setupHandlers(): void
    {
        $this->server->on('start', [$this, 'onStart']);
        $this->server->on('workerStart', [$this, 'onWorkerStart']);
        $this->server->on('open', [$this, 'onOpen']);
        $this->server->on('message', [$this, 'onMessage']);
        $this->server->on('close', [$this, 'onClose']);
        $this->server->on('task', [$this, 'onTask']);
        $this->server->on('finish', [$this, 'onFinish']);
    }

    private function setupTimers(): void
    {
        // En Swoole 6, los timers se configuran después de que el servidor inicia
        // Los moveremos a onWorkerStart
    }

    public function onStart(SwooleServer $server): void
    {
        $this->logger->info("Server started on {$this->host}:{$this->port}");
    }

    public function onWorkerStart(SwooleServer $server, int $workerId): void
    {
        $this->logger->info("Worker #{$workerId} started");
        
        // Solo configurar timers en el worker principal (workerId 0)
        if ($workerId === 0) {
            $serverConfig = require __DIR__ . '/../config/server.php';
            $autoSaveInterval = ($serverConfig['auto_save_interval'] ?? 30) * 1000; // ms
            $cleanupInterval = ($serverConfig['connection_cleanup_interval'] ?? 60) * 1000; // ms
            
            // Timer para guardado automático
            Timer::tick($autoSaveInterval, function () {
                $this->playerManager->autoSaveAll();
            });
            
            // Timer para limpiar conexiones muertas
            Timer::tick($cleanupInterval, function () {
                $this->connectionManager->cleanupDeadConnections($this->server);
            });
        }
    }

    public function onOpen(SwooleServer $server, Request $request): void
    {
        $fd = $request->fd;
        $this->logger->info("New connection: fd={$fd}");
        
        // Registrar conexión sin autenticar (será autenticada con CONNECT)
        $this->connectionManager->register($fd, null);
        
        // Enviar mensaje de bienvenida
        $server->push($fd, json_encode([
            'type' => 'INFO',
            'payload' => [
                'message' => 'Connected to server. Please send CONNECT message with token.',
                'version' => '1.0.0'
            ]
        ]));
    }

    public function onMessage(SwooleServer $server, $frame): void
    {
        $fd = $frame->fd;
        $data = json_decode($frame->data, true);
        
        if (!$data || !isset($data['type'])) {
            $errorMsg = json_last_error() !== JSON_ERROR_NONE 
                ? "JSON decode error: " . json_last_error_msg()
                : "Missing 'type' field";
            
            $this->logger->warning("Invalid message format from fd={$fd}: {$errorMsg}");
            $server->push($fd, json_encode([
                'type' => 'ERROR',
                'payload' => [
                    'code' => 'INVALID_MESSAGE',
                    'message' => $errorMsg
                ]
            ]));
            return;
        }

        $playerId = $this->connectionManager->getPlayerId($fd);
        $type = $data['type'] ?? '';
        
        // Manejar PING directamente (heartbeat)
        if ($type === 'PING') {
            $this->connectionManager->updatePing($fd);
            
            if ($server->isEstablished($fd)) {
                $pongResponse = json_encode([
                    'type' => 'PONG',
                    'payload' => ['timestamp' => time()]
                ]);
                $server->push($fd, $pongResponse);
            }
            return;
        }
        
        // Enrutar otros mensajes al handler correspondiente
        $this->messageHandler->handle($server, $fd, $playerId, $data);
    }

    public function onClose(SwooleServer $server, int $fd): void
    {
        $this->logger->info("Connection closed: fd={$fd}");
        
        $playerId = $this->connectionManager->getPlayerId($fd);
        
        if ($playerId) {
            $roomId = $this->playerManager->getCurrentRoom($playerId);
            
            // Remover de sala
            if ($roomId) {
                $this->roomManager->leaveRoom($roomId, $playerId);
                
                // Notificar a otros jugadores
                $this->roomManager->broadcastToRoom($roomId, $fd, [
                    'type' => 'PLAYER_LEFT',
                    'payload' => ['playerId' => $playerId]
                ]);
            }
            
            // Guardar estado
            $this->playerManager->savePlayer($playerId);
        }
        
        $this->connectionManager->unregister($fd);
    }

    public function onTask(SwooleServer $server, int $taskId, int $workerId, $data): void
    {
        $this->logger->debug("Task #{$taskId} started in worker #{$workerId}");
        
        // Procesar tareas asíncronas (persistencia, etc.)
        // TODO: Implementar procesamiento de tareas
    }

    public function onFinish(SwooleServer $server, int $taskId, $data): void
    {
        $this->logger->debug("Task #{$taskId} finished");
    }

    public function start(): void
    {
        $serverConfig = require __DIR__ . '/../config/server.php';
        $swooleConfig = $serverConfig['swoole'];
        
        $this->server->set($swooleConfig);
        $this->logger->info("Server configuration loaded");
        $this->logger->info("Starting server on {$this->host}:{$this->port}...");
        
        $this->server->start();
    }
}

// Ejecutar servidor si se llama directamente
if (php_sapi_name() === 'cli') {
    // Cargar autoloader de Composer
    require_once __DIR__ . '/../vendor/autoload.php';
    
    // Cargar variables de entorno
    if (file_exists(__DIR__ . '/../.env')) {
        $dotenv = \Dotenv\Dotenv::createImmutable(__DIR__ . '/../');
        $dotenv->load();
    }
    
    $server = new Server();
    $server->start();
}

