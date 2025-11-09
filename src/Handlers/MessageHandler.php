<?php

namespace SwooleWS\Handlers;

use Swoole\WebSocket\Server;
use SwooleWS\Managers\ConnectionManager;
use SwooleWS\Managers\PlayerManager;
use SwooleWS\Managers\RoomManager;
use SwooleWS\Managers\RateLimiter;

/**
 * Router principal de mensajes WebSocket
 */
class MessageHandler
{
    private ConnectionManager $connectionManager;
    private PlayerManager $playerManager;
    private RoomManager $roomManager;
    private RateLimiter $rateLimiter;
    private array $services;

    public function __construct(
        ConnectionManager $connectionManager,
        PlayerManager $playerManager,
        RoomManager $roomManager,
        RateLimiter $rateLimiter,
        array $services
    ) {
        $this->connectionManager = $connectionManager;
        $this->playerManager = $playerManager;
        $this->roomManager = $roomManager;
        $this->rateLimiter = $rateLimiter;
        $this->services = $services;
    }

    public function handle(Server $server, int $fd, ?string $playerId, array $data): void
    {
        $type = $data['type'] ?? '';
        $payload = $data['payload'] ?? [];

        // Manejar CONNECT (autenticación)
        if ($type === 'CONNECT') {
            $this->handleConnect($server, $fd, $payload);
            return;
        }

        // Todos los demás mensajes requieren autenticación
        if (!$playerId) {
            // Intentar obtener playerId de nuevo (por si acaso hay un problema de sincronización)
            $playerId = $this->connectionManager->getPlayerId($fd);
            
            if (!$playerId) {
                $server->push($fd, json_encode([
                    'type' => 'ERROR',
                    'payload' => [
                        'code' => 'UNAUTHORIZED',
                        'message' => 'You must connect first. Please send CONNECT message with sessionToken.'
                    ]
                ]));
                return;
            }
        }

        // Enrutar mensajes autenticados
        switch ($type) {
            case 'MOVE':
                $this->handleMove($server, $fd, $playerId, $payload);
                break;
            case 'CHANGE_MAP':
                $this->handleChangeMap($server, $fd, $playerId, $payload);
                break;
            case 'BATTLE_ACTION':
                $this->handleBattleAction($server, $fd, $playerId, $payload);
                break;
            case 'BATTLE_TEST_END':
                $this->handleBattleTestEnd($server, $fd, $playerId, $payload);
                break;
            case 'CHAT_MESSAGE':
                $this->handleChatMessage($server, $fd, $playerId, $payload);
                break;
            default:
                $server->push($fd, json_encode([
                    'type' => 'ERROR',
                    'payload' => [
                        'code' => 'UNKNOWN_MESSAGE_TYPE',
                        'message' => "Unknown message type: {$type}"
                    ]
                ]));
        }
    }


    private function handleConnect(Server $server, int $fd, array $payload): void
    {
        $sessionToken = $payload['sessionToken'] ?? '';
        
        if (empty($sessionToken)) {
            $server->push($fd, json_encode([
                'type' => 'ERROR',
                'payload' => [
                    'code' => 'INVALID_CONNECT',
                    'message' => 'sessionToken is required'
                ]
            ]));
            return;
        }
        
        // Validar token usando AuthService
        $authService = $this->services['auth'] ?? null;
        if (!$authService) {
            $server->push($fd, json_encode([
                'type' => 'ERROR',
                'payload' => [
                    'code' => 'SERVER_ERROR',
                    'message' => 'Authentication service not available'
                ]
            ]));
            return;
        }
        
        $playerId = $authService->validateToken($sessionToken);
        
        if (!$playerId) {
            $server->push($fd, json_encode([
                'type' => 'ERROR',
                'payload' => [
                    'code' => 'AUTHENTICATION_FAILED',
                    'message' => 'Invalid or expired token'
                ]
            ]));
            return;
        }
        
        // Autenticar conexión
        $this->connectionManager->authenticate($fd, $playerId);
        
        // Verificar que la autenticación fue exitosa
        $verifiedPlayerId = $this->connectionManager->getPlayerId($fd);
        if ($verifiedPlayerId !== $playerId) {
            $server->push($fd, json_encode([
                'type' => 'ERROR',
                'payload' => [
                    'code' => 'AUTHENTICATION_FAILED',
                    'message' => 'Failed to authenticate connection'
                ]
            ]));
            return;
        }
        
        // Log para debugging
        error_log("CONNECT successful: fd={$fd}, playerId={$playerId}, verified={$verifiedPlayerId}");
        
        // Cargar estado del jugador
        $playerData = $this->playerManager->loadPlayer($playerId);
        
        // Validar que el mapa del jugador existe
        $this->playerManager->validatePlayerMap($playerId);
        $playerData = $this->playerManager->loadPlayer($playerId); // Recargar después de validación
        
        // Obtener workerId actual
        $workerId = $server->worker_id;
        
        // Unir a sala
        $roomId = $playerData['roomId'];
        $this->roomManager->joinRoom($roomId, $playerId, $fd, $workerId);
        
        // Enviar estado inicial
        $roomState = $this->roomManager->getRoomState($roomId);
        
        // Cargar recursos de sprites para precargar
        $resources = $this->loadSpriteResources();
        
        $server->push($fd, json_encode([
            'type' => 'CONNECTED',
            'payload' => [
                'playerId' => $playerId,
                'currentMap' => $roomId,
                'position' => $playerData['position'],
                'roomState' => $roomState,
                'resources' => $resources
            ]
        ]));
        
        // Notificar a otros jugadores
        $this->roomManager->broadcastToRoom($roomId, $fd, [
            'type' => 'PLAYER_JOINED',
            'payload' => [
                'playerId' => $playerId,
                'username' => $playerData['username'],
                'position' => $playerData['position']
            ]
        ], $server);
    }

    private function handleMove(Server $server, int $fd, string $playerId, array $payload): void
    {
        // Rate limiting
        if (!$this->rateLimiter->checkMove($fd)) {
            $server->push($fd, json_encode([
                'type' => 'ERROR',
                'payload' => [
                    'code' => 'RATE_LIMIT_EXCEEDED',
                    'message' => 'Too many move requests'
                ]
            ]));
            return;
        }

        $direction = $payload['direction'] ?? '';
        $tileX = (int)($payload['tileX'] ?? 0);
        $tileY = (int)($payload['tileY'] ?? 0);

        // Obtener estado actual del jugador
        $playerData = $this->playerManager->loadPlayer($playerId);
        $currentRoom = $playerData['roomId'] ?? null;
        $currentPos = $playerData['position'] ?? ['tileX' => 0, 'tileY' => 0];
        
        if (!$currentRoom) {
            $server->push($fd, json_encode([
                'type' => 'ERROR',
                'payload' => [
                    'code' => 'INVALID_STATE',
                    'message' => 'Player not in a room'
                ]
            ]));
            return;
        }
        
        // Validar movimiento usando MapService
        $mapService = $this->services['map'] ?? null;
        if (!$mapService) {
            $server->push($fd, json_encode([
                'type' => 'ERROR',
                'payload' => [
                    'code' => 'SERVER_ERROR',
                    'message' => 'Map service not available'
                ]
            ]));
            return;
        }
        
        // Debug: Log información del movimiento
        error_log("MOVE attempt: playerId={$playerId}, map={$currentRoom}, from=({$currentPos['tileX']},{$currentPos['tileY']}), to=({$tileX},{$tileY})");
        
        // Validar que el mapa existe
        if (!$mapService->mapExists($currentRoom)) {
            $server->push($fd, json_encode([
                'type' => 'ERROR',
                'payload' => [
                    'code' => 'MAP_NOT_FOUND',
                    'message' => "Map '{$currentRoom}' not found"
                ]
            ]));
            return;
        }
        
        // Validar movimiento
        if (!$mapService->validateMovement($currentRoom, $currentPos['tileX'], $currentPos['tileY'], $tileX, $tileY)) {
            // Verificar qué falló específicamente
            $distance = abs($tileX - $currentPos['tileX']) + abs($tileY - $currentPos['tileY']);
            $isWalkable = $mapService->isWalkable($currentRoom, $tileX, $tileY);
            
            $reason = 'unknown';
            if ($distance > 1) {
                $reason = "distance too far ({$distance} tiles, max 1)";
            } elseif (!$isWalkable) {
                $reason = 'collision or out of bounds';
            }
            
            error_log("MOVE failed: {$reason}");
            
            $server->push($fd, json_encode([
                'type' => 'ERROR',
                'payload' => [
                    'code' => 'INVALID_MOVEMENT',
                    'message' => "Cannot move to that position ({$reason})"
                ]
            ]));
            return;
        }
        
        // Verificar si la tile destino es un trigger de transición
        $transitionService = $this->services['transition'] ?? null;
        $hasTransition = false;
        
        if ($transitionService) {
            $trigger = $transitionService->getTriggerAtPosition($currentRoom, $tileX, $tileY);
            
            if ($trigger) {
                // Calcular dirección del movimiento
                $moveDirection = $this->calculateMoveDirection(
                    $currentPos['tileX'],
                    $currentPos['tileY'],
                    $tileX,
                    $tileY
                );
                
                // Verificar si el trigger tiene restricción de dirección
                $triggerDirection = $trigger['triggerDirection'] ?? null;
                if ($triggerDirection !== null && $moveDirection !== $triggerDirection) {
                    // El trigger requiere una dirección específica y el movimiento no coincide
                    error_log("TRIGGER SKIPPED: map={$currentRoom}, position=({$tileX},{$tileY}), trigger={$trigger['tileID']}, requiredDirection={$triggerDirection}, actualDirection={$moveDirection}");
                    // Continuar con movimiento normal (no activar transición)
                } else {
                    error_log("TRIGGER DETECTED: map={$currentRoom}, position=({$tileX},{$tileY}), trigger={$trigger['tileID']}, destination={$trigger['destinationMap']}, direction={$moveDirection}");
                    // Activar transición de mapa
                    $hasTransition = true;
                    $transitionService->handleTransition($server, $fd, $playerId, $trigger);
                    return; // No enviar MOVE_CONFIRMED, se enviará MAP_CHANGED
                }
            } else {
                // Debug: verificar si hay trigger en posición actual (por si el cliente envía posición incorrecta)
                $currentTrigger = $transitionService->getTriggerAtPosition($currentRoom, $currentPos['tileX'], $currentPos['tileY']);
                if ($currentTrigger) {
                    error_log("WARNING: Trigger found at CURRENT position ({$currentPos['tileX']},{$currentPos['tileY']}) but not at DESTINATION ({$tileX},{$tileY})");
                }
            }
        }
        
        // Actualizar posición
        $this->playerManager->updatePosition($playerId, $tileX, $tileY);
        
        // Actualizar dirección si se proporciona
        if (!empty($direction)) {
            $this->playerManager->updateFacing($playerId, $direction);
        }
        
        // Verificar encuentro SOLO si no hubo transición
        // (las transiciones tienen prioridad y no generan encuentros)
        if (!$hasTransition) {
            $encounterService = $this->services['encounter'] ?? null;
            if ($encounterService) {
                error_log("[MOVE] Verificando encuentro: playerId={$playerId}, map={$currentRoom}, position=({$tileX},{$tileY})");
                $encounter = $encounterService->checkEncounter($playerId, $currentRoom, $tileX, $tileY);
                
                if ($encounter) {
                    // Generar battleId único
                    $battleId = uniqid('battle_', true);
                    
                    error_log("[MOVE] ✓ ENCUENTRO TRIGGERED: playerId={$playerId}, battleId={$battleId}, pokemon={$encounter['pokemon']}, level={$encounter['level']}");
                    
                    // Enviar evento de encuentro al jugador
                    $server->push($fd, json_encode([
                        'type' => 'ENCOUNTER_TRIGGERED',
                        'payload' => [
                            'battleId' => $battleId,
                            'pokemon' => $encounter['pokemon'],
                            'level' => $encounter['level'],
                            'locationArea' => $encounter['locationArea'],
                        ]
                    ]));
                    
                    // No enviar MOVE_CONFIRMED aquí, el encuentro lo reemplaza
                    return;
                } else {
                    error_log("[MOVE] No hay encuentro: playerId={$playerId}, map={$currentRoom}, position=({$tileX},{$tileY})");
                }
            }
        } else {
            error_log("[MOVE] Encuentro omitido (hay transición): playerId={$playerId}, map={$currentRoom}, position=({$tileX},{$tileY})");
        }
        
        // Broadcast a otros jugadores
        $this->roomManager->broadcastToRoom($currentRoom, $fd, [
            'type' => 'PLAYER_MOVED',
            'payload' => [
                'playerId' => $playerId,
                'position' => ['tileX' => $tileX, 'tileY' => $tileY],
                'facing' => $direction ?: $playerData['facing'] ?? 'down'
            ]
        ], $server);
        
        // Confirmar movimiento al jugador
        $server->push($fd, json_encode([
            'type' => 'MOVE_CONFIRMED',
            'payload' => [
                'position' => ['tileX' => $tileX, 'tileY' => $tileY],
                'facing' => $direction ?: $playerData['facing'] ?? 'down'
            ]
        ]));
    }

    /**
     * Calcular dirección del movimiento basado en coordenadas
     * 
     * @param int $fromX
     * @param int $fromY
     * @param int $toX
     * @param int $toY
     * @return string "up", "down", "left", "right"
     */
    private function calculateMoveDirection(int $fromX, int $fromY, int $toX, int $toY): string
    {
        $deltaX = $toX - $fromX;
        $deltaY = $toY - $fromY;
        
        // Priorizar movimiento vertical si hay cambio en Y
        if ($deltaY < 0) {
            return 'up';
        } elseif ($deltaY > 0) {
            return 'down';
        } elseif ($deltaX < 0) {
            return 'left';
        } elseif ($deltaX > 0) {
            return 'right';
        }
        
        // Si no hay movimiento (no debería pasar), retornar 'down' por defecto
        return 'down';
    }

    private function handleChangeMap(Server $server, int $fd, string $playerId, array $payload): void
    {
        // Cambio de mapa manual deshabilitado - solo se permite mediante triggers
        $server->push($fd, json_encode([
            'type' => 'ERROR',
            'payload' => [
                'code' => 'CHANGE_MAP_DISABLED',
                'message' => 'Map changes are only allowed through transition triggers. Move to a transition tile to change maps.'
            ]
        ]));
    }

    private function handleBattleAction(Server $server, int $fd, string $playerId, array $payload): void
    {
        // TODO: Implementar acciones de batalla
        $server->push($fd, json_encode([
            'type' => 'ERROR',
            'payload' => [
                'code' => 'NOT_IMPLEMENTED',
                'message' => 'Battle actions not implemented yet'
            ]
        ]));
    }

    /**
     * Handler para testing: Simula el final de una batalla
     * Solo para desarrollo/testing - NO usar en producción
     */
    private function handleBattleTestEnd(Server $server, int $fd, string $playerId, array $payload): void
    {
        $battleId = $payload['battleId'] ?? uniqid('battle_', true);
        $winner = $payload['winner'] ?? 'player'; // 'player' | 'enemy' | 'fled'
        
        // Si se especifica targetPlayerId, usar ese jugador; si no, usar el que envió el mensaje
        $targetPlayerId = $payload['targetPlayerId'] ?? $playerId;
        
        // Buscar el fd del jugador objetivo
        $targetFd = $this->connectionManager->getFd($targetPlayerId);
        
        if (!$targetFd) {
            error_log("[BATTLE_TEST] Error: Jugador {$targetPlayerId} no está conectado");
            $server->push($fd, json_encode([
                'type' => 'ERROR',
                'payload' => [
                    'code' => 'PLAYER_NOT_CONNECTED',
                    'message' => "Jugador {$targetPlayerId} no está conectado"
                ]
            ]));
            return;
        }
        
        // Obtener stats actuales del jugador objetivo
        $playerData = $this->playerManager->loadPlayer($targetPlayerId);
        $currentHp = $playerData['hp'] ?? 100;
        $maxHp = $playerData['maxHp'] ?? 100;
        $level = $playerData['level'] ?? 1;
        $experience = $playerData['experience'] ?? 0;
        
        // Calcular experiencia ganada (solo si ganó)
        $experienceGained = 0;
        if ($winner === 'player') {
            $experienceGained = $payload['experienceGained'] ?? 50;
            $experience += $experienceGained;
            
            // Simular pérdida de HP (10% del max)
            $currentHp = max(1, $currentHp - (int)($maxHp * 0.1));
        } elseif ($winner === 'enemy') {
            // Si perdió, reducir HP significativamente
            $currentHp = max(1, (int)($maxHp * 0.3));
        }
        
        error_log("[BATTLE_TEST] Simulando final de batalla: targetPlayerId={$targetPlayerId}, battleId={$battleId}, winner={$winner}, targetFd={$targetFd}");
        
        // Enviar evento BATTLE_ENDED al jugador objetivo
        $server->push($targetFd, json_encode([
            'type' => 'BATTLE_ENDED',
            'payload' => [
                'battleId' => $battleId,
                'winner' => $winner,
                'experienceGained' => $experienceGained,
                'playerStats' => [
                    'hp' => $currentHp,
                    'maxHp' => $maxHp,
                    'level' => $level,
                    'experience' => $experience
                ]
            ]
        ]));
        
        // Confirmar al script que se envió
        if ($fd !== $targetFd) {
            $server->push($fd, json_encode([
                'type' => 'INFO',
                'payload' => [
                    'message' => "BATTLE_ENDED enviado a jugador {$targetPlayerId}"
                ]
            ]));
        }
    }

    private function handleChatMessage(Server $server, int $fd, string $playerId, array $payload): void
    {
        // Rate limiting
        if (!$this->rateLimiter->checkChat($fd)) {
            $server->push($fd, json_encode([
                'type' => 'ERROR',
                'payload' => [
                    'code' => 'RATE_LIMIT_EXCEEDED',
                    'message' => 'Too many chat messages'
                ]
            ]));
            return;
        }

        $message = $payload['message'] ?? '';
        
        // TODO: Validar y filtrar mensaje
        
        // Broadcast a sala
        $roomId = $this->playerManager->getCurrentRoom($playerId);
        if ($roomId) {
            $playerData = $this->playerManager->loadPlayer($playerId);
            $this->roomManager->broadcastToRoom($roomId, -1, [
                'type' => 'CHAT_MESSAGE_RECEIVED',
                'payload' => [
                    'playerId' => $playerId,
                    'username' => $playerData['username'],
                    'message' => $message,
                    'timestamp' => time()
                ]
            ], $server);
        }
    }

    /**
     * Cargar recursos de sprites desde la configuración
     * 
     * @return array Lista de URLs de recursos a precargar
     */
    private function loadSpriteResources(): array
    {
        $configPath = __DIR__ . '/../../config/pokemon-sprites.php';
        
        if (!file_exists($configPath)) {
            error_log("WARNING: pokemon-sprites.php config file not found");
            return [
                'common' => [],
                'spritesheets' => [],
                'starter_pokemon' => [],
                'service' => [
                    'base_url' => $_ENV['SPRITES_SERVICE_URL'] ?? 'http://localhost:3001',
                    'sprites_prefix' => '/sprites'
                ]
            ];
        }
        
        $config = require $configPath;
        $baseUrl = $config['service']['base_url'] ?? 'http://localhost:3001';
        $spritesPrefix = $config['service']['sprites_prefix'] ?? '/sprites';
        
        // Construir URLs completas para cada categoría
        $resources = [
            'common' => [],
            'spritesheets' => [],
            'starter_pokemon' => []
        ];
        
        // Procesar cada categoría
        foreach (['common', 'spritesheets', 'starter_pokemon'] as $category) {
            if (isset($config[$category]['urls']) && is_array($config[$category]['urls'])) {
                foreach ($config[$category]['urls'] as $url) {
                    // Si la URL ya es completa (empieza con http), usarla tal cual
                    // Si es relativa (empieza con /), construirla con base_url
                    if (strpos($url, 'http') === 0) {
                        $resources[$category][] = $url;
                    } else {
                        // Asegurar que la URL relativa empiece con /
                        $relativePath = (strpos($url, '/') === 0) ? $url : '/' . $url;
                        $resources[$category][] = rtrim($baseUrl, '/') . $spritesPrefix . $relativePath;
                    }
                }
            }
        }
        
        // Agregar información del servicio
        $resources['service'] = [
            'base_url' => $baseUrl,
            'sprites_prefix' => $spritesPrefix
        ];
        
        return $resources;
    }
}

