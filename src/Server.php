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
    private Bootstrap $bootstrap;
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
        
        // Agregar listener HTTP en puerto 8080
        $httpPort = (int)($_ENV['HTTP_PORT'] ?? 8080);
        $this->server->addListener($this->host, $httpPort, SWOOLE_SOCK_TCP);
        
        // Inicializar Bootstrap
        $this->bootstrap = new Bootstrap();
        $this->bootstrap->initialize();
        
        // Inicializar Managers
        $this->connectionManager = $this->bootstrap->getConnectionManager();
        $this->roomManager = $this->bootstrap->getRoomManager();
        $this->playerManager = $this->bootstrap->getPlayerManager();
        $this->messageHandler = $this->bootstrap->getMessageHandler();
        
        $this->setupHandlers();
        $this->setupTimers();
    }

    private function setupHandlers(): void
    {
        $this->server->on('start', [$this, 'onStart']);
        $this->server->on('workerStart', [$this, 'onWorkerStart']);
        $this->server->on('request', [$this, 'onRequest']); // Handler para HTTP
        $this->server->on('open', [$this, 'onOpen']);
        $this->server->on('message', [$this, 'onMessage']);
        $this->server->on('close', [$this, 'onClose']);
        $this->server->on('task', [$this, 'onTask']);
        $this->server->on('finish', [$this, 'onFinish']);
        $this->server->on('pipeMessage', [$this, 'onPipeMessage']); // Para comunicación entre workers
    }

    private function setupTimers(): void
    {
        // En Swoole 6, los timers se configuran después de que el servidor inicia
        // Los moveremos a onWorkerStart
    }

    public function onStart(SwooleServer $server): void
    {
        $httpPort = (int)($_ENV['HTTP_PORT'] ?? 8080);
        $this->logger->info("Server started on {$this->host}:{$this->port} (WebSocket)");
        $this->logger->info("HTTP server started on {$this->host}:{$httpPort} (REST API)");
    }

    public function onWorkerStart(SwooleServer $server, int $workerId): void
    {
        $this->logger->info("Worker #{$workerId} started");
        
        // Solo configurar timers en el worker principal (workerId 0)
        if ($workerId === 0) {
            $serverConfig = require __DIR__ . '/../config/server.php';
            $autoSaveInterval = ($serverConfig['auto_save_interval'] ?? 30) * 1000; // ms
            $cleanupInterval = ($serverConfig['connection_cleanup_interval'] ?? 60) * 1000; // ms
            
            // Timer para guardado automático (envía a task worker para no bloquear)
            Timer::tick($autoSaveInterval, function () {
                // Enviar tarea a task worker (no bloquea el worker principal)
                $this->server->task([
                    'type' => 'auto_save_all',
                ]);
            });
            
            // Timer para limpiar conexiones muertas
            Timer::tick($cleanupInterval, function () {
                $this->connectionManager->cleanupDeadConnections($this->server);
            });
        }
    }

    /**
     * Handler para peticiones HTTP (REST API)
     */
    public function onRequest($request, $response): void
    {
        // Configurar headers CORS
        $response->header('Content-Type', 'application/json');
        $response->header('Access-Control-Allow-Origin', '*');
        $response->header('Access-Control-Allow-Methods', 'GET, POST, PUT, DELETE, OPTIONS');
        $response->header('Access-Control-Allow-Headers', 'Content-Type, Authorization');
        
        // Manejar preflight OPTIONS
        if ($request->server['request_method'] === 'OPTIONS') {
            $response->status(200);
            $response->end();
            return;
        }
        
        // Obtener ruta
        $path = $request->server['request_uri'] ?? '/';
        $path = parse_url($path, PHP_URL_PATH) ?? '/';
        
        // Enrutar a endpoints específicos
        if (strpos($path, '/api/auth') === 0) {
            // Endpoints de autenticación
            $this->handleAuthRequest($request, $response, $path);
            return;
        }
        
        if (strpos($path, '/api/maps') === 0) {
            // Endpoints de mapas
            $this->handleMapsRequest($request, $response, $path);
            return;
        }
        
        if (strpos($path, '/assets/tiles/') === 0) {
            // Servir assets estáticos (tilesets)
            $this->handleAssetsRequest($request, $response, $path);
            return;
        }
        
        // Si es la raíz, mostrar información de la API
        if ($path === '/' || $path === '/api') {
            $response->status(200);
            $response->end(json_encode([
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
                    'url' => 'ws://' . ($request->header['host'] ?? 'localhost') . ':9501',
                    'note' => 'Connect to WebSocket server for game interactions'
                ]
            ], JSON_PRETTY_PRINT));
            return;
        }
        
        // 404 para rutas no encontradas
        $response->status(404);
        $response->end(json_encode([
            'success' => false,
            'message' => 'Endpoint not found'
        ]));
    }

    /**
     * Manejar peticiones de autenticación
     */
    private function handleAuthRequest($request, $response, string $path): void
    {
        // Obtener body JSON
        $input = $request->rawContent();
        $data = [];
        
        if (!empty($input)) {
            $data = json_decode($input, true);
            
            if (json_last_error() !== JSON_ERROR_NONE) {
                $response->status(400);
                $response->end(json_encode([
                    'success' => false,
                    'message' => 'Invalid JSON in request body'
                ]));
                return;
            }
        }
        
        try {
            // Obtener servicios del bootstrap
            $services = $this->bootstrap->getServices();
            $authService = $services['auth'] ?? null;
            
            if (!$authService) {
                throw new \RuntimeException('AuthService not available');
            }
            
            // Enrutar según el path
            if ($path === '/api/auth/register' || strpos($path, '/api/auth/register') === 0) {
                // POST /api/auth/register
                if ($request->server['request_method'] !== 'POST') {
                    $response->status(405);
                    $response->end(json_encode([
                        'success' => false,
                        'message' => 'Method not allowed. Use POST.'
                    ]));
                    return;
                }
                
                $username = $data['username'] ?? '';
                $password = $data['password'] ?? '';
                $email = $data['email'] ?? null;

                $result = $authService->register($username, $password, $email);
                
                if ($result['success']) {
                    $response->status(201);
                } else {
                    $response->status(400);
                }
                
                $response->end(json_encode($result));
                
            } elseif ($path === '/api/auth/login' || strpos($path, '/api/auth/login') === 0) {
                // POST /api/auth/login
                if ($request->server['request_method'] !== 'POST') {
                    $response->status(405);
                    $response->end(json_encode([
                        'success' => false,
                        'message' => 'Method not allowed. Use POST.'
                    ]));
                    return;
                }
                
                $username = $data['username'] ?? '';
                $password = $data['password'] ?? '';

                $result = $authService->login($username, $password);
                
                if ($result['success']) {
                    $response->status(200);
                } else {
                    $response->status(401);
                }
                
                $response->end(json_encode($result));
                
            } elseif ($path === '/api/auth/logout' || strpos($path, '/api/auth/logout') === 0) {
                // POST /api/auth/logout
                if ($request->server['request_method'] !== 'POST') {
                    $response->status(405);
                    $response->end(json_encode([
                        'success' => false,
                        'message' => 'Method not allowed. Use POST.'
                    ]));
                    return;
                }
                
                $authHeader = $request->header['authorization'] ?? '';
                
                // Extraer token del header "Authorization: Bearer <token>"
                $token = null;
                if (preg_match('/Bearer\s+(.*)$/i', $authHeader, $matches)) {
                    $token = $matches[1];
                } else {
                    // También aceptar token en el body
                    $token = $data['token'] ?? null;
                }

                if (empty($token)) {
                    $response->status(401);
                    $response->end(json_encode([
                        'success' => false,
                        'message' => 'Token is required'
                    ]));
                    return;
                }

                $result = $authService->logout($token);
                $response->status(200);
                $response->end(json_encode($result));
                
            } else {
                $response->status(404);
                $response->end(json_encode([
                    'success' => false,
                    'message' => 'Endpoint not found'
                ]));
            }
            
        } catch (\Exception $e) {
            $this->logger->error("Error in auth endpoint: " . $e->getMessage());
            $response->status(500);
            $response->end(json_encode([
                'success' => false,
                'message' => 'Internal server error'
            ]));
        }
    }

    /**
     * Manejar peticiones de mapas
     */
    private function handleMapsRequest($request, $response, string $path): void
    {
        // Solo aceptar GET
        if ($request->server['request_method'] !== 'GET') {
            $response->status(405);
            $response->end(json_encode([
                'error' => 'Method not allowed',
                'message' => 'Only GET method is allowed'
            ]));
            return;
        }

        try {
            // Autenticar request
            $authHeader = $request->header['authorization'] ?? '';
            $token = null;
            
            if (preg_match('/Bearer\s+(.*)$/i', $authHeader, $matches)) {
                $token = $matches[1];
            }
            
            if (empty($token)) {
                $response->status(401);
                $response->end(json_encode([
                    'error' => 'Unauthorized',
                    'message' => 'Invalid or missing authentication token'
                ]));
                return;
            }
            
            // Validar token
            $services = $this->bootstrap->getServices();
            $authService = $services['auth'] ?? null;
            
            if (!$authService) {
                throw new \RuntimeException('AuthService not available');
            }
            
            $playerId = $authService->validateToken($token);
            
            if (!$playerId) {
                $response->status(401);
                $response->end(json_encode([
                    'error' => 'Unauthorized',
                    'message' => 'Invalid or expired token'
                ]));
                return;
            }
            
            // Enrutar según el path
            if ($path === '/api/maps/list' || strpos($path, '/api/maps/list') === 0) {
                // GET /api/maps/list
                // Calcular ruta absoluta al directorio maps
                // Desde src/Server.php, dirname(__DIR__) = /var/www/html
                $baseDir = dirname(__DIR__);
                $mapsDir = $baseDir . '/maps/';
                $maps = [];
                
                if (is_dir($mapsDir)) {
                    $files = scandir($mapsDir);
                    
                    foreach ($files as $file) {
                        // Omitir . y ..
                        if ($file === '.' || $file === '..') {
                            continue;
                        }
                        
                        // Solo archivos JSON
                        $extension = pathinfo($file, PATHINFO_EXTENSION);
                        if (strtolower($extension) !== 'json') {
                            continue;
                        }
                        
                        $filePath = $mapsDir . '/' . $file;
                        $mapName = pathinfo($file, PATHINFO_FILENAME); // Sin extensión
                        $version = $this->getMapVersion($filePath);
                        
                        $maps[] = [
                            'name' => $mapName,
                            'version' => $version,
                            'filename' => $file
                        ];
                    }
                }
                
                $response->status(200);
                $response->end(json_encode([
                    'maps' => $maps
                ]));
                
            } elseif (preg_match('#^/api/maps/([^/]+)$#', $path, $matches)) {
                // GET /api/maps/{mapName}
                $mapName = $matches[1];
                $mapFile = $this->findMapFile($mapName);
                
                if (!$mapFile) {
                    $response->status(404);
                    $response->end(json_encode([
                        'error' => 'Map not found',
                        'message' => "Map '{$mapName}' does not exist"
                    ]));
                    return;
                }
                
                // Leer y devolver el JSON del mapa
                $mapJson = file_get_contents($mapFile);
                
                // Validar que sea JSON válido
                $map = json_decode($mapJson, true);
                if (json_last_error() !== JSON_ERROR_NONE) {
                    $response->status(500);
                    $response->end(json_encode([
                        'error' => 'Internal server error',
                        'message' => 'Invalid map file format'
                    ]));
                    return;
                }
                
                // Normalizar rutas de tilesets antes de servir
                $map = $this->normalizeMapTilesetPaths($map);
                
                $response->status(200);
                $response->end(json_encode($map));
                
            } else {
                $response->status(404);
                $response->end(json_encode([
                    'error' => 'Not found',
                    'message' => 'Endpoint not found'
                ]));
            }
            
        } catch (\Exception $e) {
            $this->logger->error("Error in maps endpoint: " . $e->getMessage());
            $response->status(500);
            $response->end(json_encode([
                'error' => 'Internal server error',
                'message' => 'An error occurred while processing the request'
            ]));
        }
    }

    /**
     * Normalizar nombre de mapa (si viene sin sufijo _csv, agregarlo)
     */
    private function normalizeMapName(string $mapName): string
    {
        // Remover extensión .json si existe
        $mapName = preg_replace('/\.json$/', '', $mapName);
        
        // Si no termina en _csv, agregarlo
        if (!preg_match('/_csv$/', $mapName)) {
            $mapName .= '_csv';
        }
        
        return $mapName;
    }

    /**
     * Obtener versión del mapa desde el JSON de Tiled
     */
    private function getMapVersion(string $mapPath): string
    {
        if (!file_exists($mapPath)) {
            return '1.0.0';
        }
        
        $json = file_get_contents($mapPath);
        $map = json_decode($json, true);
        
        if (json_last_error() !== JSON_ERROR_NONE) {
            return '1.0.0';
        }
        
        // El campo version está en el nivel raíz del JSON de Tiled
        return $map['version'] ?? '1.0.0';
    }

    /**
     * Buscar archivo de mapa (intenta con y sin sufijo)
     */
    private function findMapFile(string $baseName): ?string
    {
        // Desde src/Server.php, dirname(__DIR__) = /var/www/html
        $baseDir = dirname(__DIR__);
        $mapsDir = $baseDir . '/maps/';
        
        // Primero intentar con el nombre normalizado
        $normalized = $this->normalizeMapName($baseName);
        $filePath = $mapsDir . '/' . $normalized . '.json';
        
        if (file_exists($filePath)) {
            return $filePath;
        }
        
        // Si no existe, intentar con el nombre original
        $filePath = $mapsDir . '/' . $baseName . '.json';
        if (file_exists($filePath)) {
            return $filePath;
        }
        
        return null;
    }

    /**
     * Normalizar rutas de tilesets en el JSON del mapa
     * Convierte rutas relativas o absolutas incorrectas a /assets/tiles/...
     */
    private function normalizeMapTilesetPaths(array $map): array
    {
        if (!isset($map['tilesets']) || !is_array($map['tilesets'])) {
            return $map;
        }
        
        foreach ($map['tilesets'] as &$tileset) {
            // Normalizar imagen embebida
            if (isset($tileset['image'])) {
                $imagePath = $tileset['image'];
                $filename = basename($imagePath);
                // Extraer solo el nombre del archivo y convertir a /assets/tiles/
                $tileset['image'] = '/assets/tiles/' . $filename;
            }
            
            // Normalizar source (TSX externo)
            if (isset($tileset['source'])) {
                $sourcePath = $tileset['source'];
                $filename = basename($sourcePath);
                // Extraer solo el nombre del archivo y convertir a /assets/tiles/
                $tileset['source'] = '/assets/tiles/' . $filename;
            }
        }
        
        return $map;
    }

    /**
     * Servir assets estáticos (tilesets: PNG, TSX)
     */
    private function handleAssetsRequest($request, $response, string $path): void
    {
        // Solo aceptar GET
        if ($request->server['request_method'] !== 'GET') {
            $response->status(405);
            $response->end(json_encode([
                'error' => 'Method not allowed',
                'message' => 'Only GET method is allowed'
            ]));
            return;
        }

        try {
            // Autenticar request
            $authHeader = $request->header['authorization'] ?? '';
            $token = null;
            
            if (preg_match('/Bearer\s+(.*)$/i', $authHeader, $matches)) {
                $token = $matches[1];
            }
            
            if (empty($token)) {
                $response->status(401);
                $response->end(json_encode([
                    'error' => 'Unauthorized',
                    'message' => 'Invalid or missing authentication token'
                ]));
                return;
            }
            
            // Validar token
            $services = $this->bootstrap->getServices();
            $authService = $services['auth'] ?? null;
            
            if (!$authService) {
                throw new \RuntimeException('AuthService not available');
            }
            
            $playerId = $authService->validateToken($token);
            
            if (!$playerId) {
                $response->status(401);
                $response->end(json_encode([
                    'error' => 'Unauthorized',
                    'message' => 'Invalid or expired token'
                ]));
                return;
            }
            
            // Extraer nombre del archivo de la ruta /assets/tiles/filename
            if (!preg_match('#^/assets/tiles/(.+)$#', $path, $matches)) {
                $response->status(400);
                $response->end(json_encode([
                    'error' => 'Invalid path',
                    'message' => 'Invalid asset path format'
                ]));
                return;
            }
            
            $filename = $matches[1];
            // Prevenir path traversal
            if (strpos($filename, '..') !== false || strpos($filename, '/') !== false) {
                $response->status(400);
                $response->end(json_encode([
                    'error' => 'Invalid path',
                    'message' => 'Path traversal not allowed'
                ]));
                return;
            }
            
            // Construir ruta al archivo
            $baseDir = dirname(__DIR__);
            $assetsDir = $baseDir . '/assets/tiles/';
            $filePath = $assetsDir . $filename;
            
            if (!file_exists($filePath) || !is_file($filePath)) {
                $response->status(404);
                $response->end(json_encode([
                    'error' => 'Asset not found',
                    'message' => "Asset '{$filename}' does not exist"
                ]));
                return;
            }
            
            // Determinar tipo MIME
            $mimeType = $this->getMimeType($filePath);
            
            // Configurar headers
            $response->header('Content-Type', $mimeType);
            $response->header('Cache-Control', 'public, max-age=3600');
            
            // Leer y servir el archivo
            $content = file_get_contents($filePath);
            
            // Si es TSX, normalizar rutas de imágenes
            if (pathinfo($filename, PATHINFO_EXTENSION) === 'tsx') {
                $content = $this->normalizeTsxImagePaths($content);
            }
            
            $response->status(200);
            $response->end($content);
            
        } catch (\Exception $e) {
            $this->logger->error("Error in assets endpoint: " . $e->getMessage());
            $response->status(500);
            $response->end(json_encode([
                'error' => 'Internal server error',
                'message' => 'An error occurred while processing the request'
            ]));
        }
    }

    /**
     * Obtener tipo MIME basado en extensión del archivo
     */
    private function getMimeType(string $filePath): string
    {
        $extension = strtolower(pathinfo($filePath, PATHINFO_EXTENSION));
        
        $mimeTypes = [
            'png' => 'image/png',
            'jpg' => 'image/jpeg',
            'jpeg' => 'image/jpeg',
            'gif' => 'image/gif',
            'tsx' => 'text/xml',
            'xml' => 'text/xml',
            'json' => 'application/json',
        ];
        
        return $mimeTypes[$extension] ?? 'application/octet-stream';
    }

    /**
     * Normalizar rutas de imágenes en archivos TSX
     */
    private function normalizeTsxImagePaths(string $tsxContent): string
    {
        // Buscar atributos source en elementos <image>
        // Ejemplo: <image source="Path0.png" ... />
        $pattern = '/<image\s+([^>]*source=["\'])([^"\']+)(["\'][^>]*)/i';
        
        return preg_replace_callback($pattern, function ($matches) {
            $before = $matches[1];
            $imagePath = $matches[2];
            $after = $matches[3];
            
            // Extraer solo el nombre del archivo
            $filename = basename($imagePath);
            
            // Si ya empieza con /assets/tiles/, dejarlo como está
            if (strpos($imagePath, '/assets/tiles/') === 0) {
                return $matches[0];
            }
            
            // Convertir a /assets/tiles/filename
            $normalizedPath = '/assets/tiles/' . $filename;
            
            return $before . $normalizedPath . $after;
        }, $tsxContent);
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
                ], $server);
            }
            
            // Guardar estado
            $this->playerManager->savePlayer($playerId);
        }
        
        $this->connectionManager->unregister($fd);
    }

    public function onTask(SwooleServer $server, int $taskId, int $workerId, $data): void
    {
        $this->logger->debug("Task #{$taskId} started in task worker #{$workerId}");
        
        // Procesar diferentes tipos de tasks
        if (is_array($data) && isset($data['type'])) {
            switch ($data['type']) {
                case 'auto_save_all':
                    // Auto-save de jugadores (se ejecuta en task worker, no bloquea workers principales)
                    try {
                        $result = $this->playerManager->autoSaveAll();
                        $this->logger->info("Auto-save task completed: {$result['saved']} saved, {$result['skipped']} skipped, {$result['errors']} errors");
                    } catch (\Exception $e) {
                        $this->logger->error("Auto-save task failed: " . $e->getMessage());
                    }
                    break;
                
                case 'broadcast_room':
                    // Broadcast a una sala (se ejecuta en cada worker)
                    if (isset($data['roomId'], $data['excludeFd'], $data['message'])) {
                        $this->roomManager->processBroadcastTask(
                            $data['roomId'],
                            $data['excludeFd'],
                            $data['message'],
                            $server
                        );
                    }
                    break;
                
                // Aquí se pueden agregar más tipos de tasks en el futuro
                // case 'persist_player':
                //     ...
                //     break;
            }
        }
    }

    public function onFinish(SwooleServer $server, int $taskId, $data): void
    {
        $this->logger->debug("Task #{$taskId} finished");
    }

    /**
     * Handler para mensajes entre workers (pipeMessage)
     * Se ejecuta en cada worker cuando recibe un mensaje de otro worker
     */
    public function onPipeMessage(SwooleServer $server, int $srcWorkerId, $data): void
    {
        $this->logger->debug("Pipe message received from worker #{$srcWorkerId}");
        
        // Procesar diferentes tipos de mensajes
        if (is_array($data) && isset($data['type'])) {
            switch ($data['type']) {
                case 'broadcast_room':
                    // Broadcast a una sala (se ejecuta en cada worker)
                    if (isset($data['roomId'], $data['excludeFd'], $data['message'])) {
                        $this->roomManager->processBroadcastTask(
                            $data['roomId'],
                            $data['excludeFd'],
                            $data['message'],
                            $server
                        );
                    }
                    break;
                
                // Aquí se pueden agregar más tipos de mensajes en el futuro
            }
        }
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

