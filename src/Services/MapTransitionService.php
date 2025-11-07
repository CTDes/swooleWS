<?php

namespace SwooleWS\Services;

use Swoole\WebSocket\Server;
use SwooleWS\Cache\MapTransitionCache;
use SwooleWS\Managers\PlayerManager;
use SwooleWS\Managers\RoomManager;

/**
 * Servicio para manejar transiciones de mapas mediante triggers
 */
class MapTransitionService
{
    private MapTransitionCache $transitionCache;
    private MapService $mapService;
    private PlayerManager $playerManager;
    private RoomManager $roomManager;
    private TiledMapParser $tiledParser;

    public function __construct(
        MapTransitionCache $transitionCache,
        MapService $mapService,
        PlayerManager $playerManager,
        RoomManager $roomManager,
        TiledMapParser $tiledParser
    ) {
        $this->transitionCache = $transitionCache;
        $this->mapService = $mapService;
        $this->playerManager = $playerManager;
        $this->roomManager = $roomManager;
        $this->tiledParser = $tiledParser;
    }

    /**
     * Extraer triggers de transición de un mapa
     * 
     * @param string $mapId
     * @return array Array de triggers
     */
    public function extractTriggersFromMap(string $mapId): array
    {
        try {
            $map = $this->tiledParser->parse($mapId);
        } catch (\Exception $e) {
            throw new \RuntimeException("Failed to parse map {$mapId}: " . $e->getMessage());
        }

        $triggers = [];
        $tileWidth = $map['tilewidth'] ?? 16;
        $tileHeight = $map['tileheight'] ?? 16;

        // Buscar layer "Transitions" de tipo objectgroup
        foreach ($map['layers'] ?? [] as $layer) {
            if (($layer['type'] ?? '') !== 'objectgroup') {
                continue;
            }

            if (($layer['name'] ?? '') !== 'Transitions') {
                continue;
            }

            // Procesar objetos en la layer
            if (!isset($layer['objects']) || !is_array($layer['objects'])) {
                continue;
            }

            foreach ($layer['objects'] as $object) {
                $destinationMap = null;
                $destinationTileID = null;
                $tileID = null;

                // Extraer propiedades del objeto
                if (isset($object['properties']) && is_array($object['properties'])) {
                    foreach ($object['properties'] as $prop) {
                        if ($prop['name'] === 'destinationMap') {
                            $destinationMap = $prop['value'];
                        }
                        if ($prop['name'] === 'destinationTileID') {
                            $destinationTileID = $prop['value'];
                        }
                        if ($prop['name'] === 'tileID') {
                            $tileID = $prop['value'];
                        }
                    }
                }

                // Validar que tiene todas las propiedades requeridas
                if (!$destinationMap || !$destinationTileID || !$tileID) {
                    throw new \RuntimeException(
                        "Incomplete transition object in map {$mapId}. " .
                        "Missing required properties: destinationMap, destinationTileID, or tileID"
                    );
                }

                // Convertir coordenadas de píxeles a tiles
                // En Tiled, cuando un objeto está "snap to grid", las coordenadas pueden estar
                // en el borde del tile. Si el objeto está en tile 0, las coordenadas pueden ser
                // 0 o tileWidth/tileHeight dependiendo de la alineación. Ajustamos para ambos ejes.
                
                // Para X: si x es múltiplo exacto de tileWidth y no es 0, podría ser el borde
                // entre tiles. En ese caso, restamos 1 para obtener la tile correcta.
                $rawTileX = $object['x'] / $tileWidth;
                if ($object['x'] > 0 && $object['x'] % $tileWidth == 0) {
                    // Está exactamente en el borde entre tiles, usar la tile anterior
                    $tileX = (int)($rawTileX - 1);
                } else {
                    $tileX = (int)floor($rawTileX);
                }
                
                // Para Y: si y es múltiplo exacto de tileHeight y no es 0, podría ser el borde
                // entre tiles. En ese caso, restamos 1 para obtener la tile correcta.
                $rawTileY = $object['y'] / $tileHeight;
                if ($object['y'] > 0 && $object['y'] % $tileHeight == 0) {
                    // Está exactamente en el borde entre tiles, usar la tile anterior
                    $tileY = (int)($rawTileY - 1);
                } else {
                    $tileY = (int)floor($rawTileY);
                }
                
                // Ajustar coordenadas si están fuera de bounds (puede pasar cuando el objeto está en el borde)
                $mapWidth = $map['width'] ?? 0;
                $mapHeight = $map['height'] ?? 0;
                if ($tileX >= $mapWidth) {
                    $tileX = $mapWidth - 1;
                }
                if ($tileY >= $mapHeight) {
                    $tileY = $mapHeight - 1;
                }
                if ($tileY < 0) {
                    $tileY = 0;
                }

                $triggers[] = [
                    'tileX' => $tileX,
                    'tileY' => $tileY,
                    'tileID' => $tileID,
                    'destinationMap' => $destinationMap,
                    'destinationTileID' => $destinationTileID
                ];
            }
        }

        // Validar máximo 4 triggers
        if (count($triggers) > 4) {
            throw new \RuntimeException(
                "Map {$mapId} has more than 4 triggers (" . count($triggers) . "). Maximum is 4."
            );
        }

        return $triggers;
    }

    /**
     * Encontrar spawn point en mapa destino usando destinationTileID
     * 
     * @param string $targetMap
     * @param string $destinationTileID
     * @return array|null ['tileX' => int, 'tileY' => int] o null si no se encuentra
     */
    public function findSpawnPointByTileID(string $targetMap, string $destinationTileID): ?array
    {
        $trigger = $this->transitionCache->getTriggerByTileID($targetMap, $destinationTileID);

        if ($trigger) {
            return [
                'tileX' => $trigger['tileX'],
                'tileY' => $trigger['tileY']
            ];
        }

        // Si no se encuentra, usar spawn point por defecto del mapa
        return $this->mapService->getSpawnPoint($targetMap);
    }

    /**
     * Verificar si hay un trigger en una posición específica
     * 
     * @param string $mapId
     * @param int $tileX
     * @param int $tileY
     * @return array|null
     */
    public function getTriggerAtPosition(string $mapId, int $tileX, int $tileY): ?array
    {
        return $this->transitionCache->getTriggerAtPosition($mapId, $tileX, $tileY);
    }

    /**
     * Manejar transición de mapa completa
     * 
     * @param Server $server
     * @param int $fd
     * @param string $playerId
     * @param array $trigger
     * @return void
     */
    public function handleTransition(Server $server, int $fd, string $playerId, array $trigger): void
    {
        $targetMap = $trigger['destinationMap'];
        $destinationTileID = $trigger['destinationTileID'];

        // Validar que el mapa destino existe
        if (!$this->mapService->mapExists($targetMap)) {
            error_log("ERROR: Target map '{$targetMap}' does not exist for player {$playerId}");
            $server->push($fd, json_encode([
                'type' => 'ERROR',
                'payload' => [
                    'code' => 'MAP_NOT_FOUND',
                    'message' => "Target map '{$targetMap}' does not exist"
                ]
            ]));
            return;
        }

        // Encontrar spawn point en mapa destino
        $spawnPoint = $this->findSpawnPointByTileID($targetMap, $destinationTileID);

        if (!$spawnPoint) {
            error_log("ERROR: Spawn point not found for destinationTileID '{$destinationTileID}' in map '{$targetMap}'");
            $spawnPoint = $this->mapService->getSpawnPoint($targetMap);
        }

        // Obtener sala actual y nueva sala
        $currentRoom = $this->playerManager->getCurrentRoom($playerId);
        if (!$currentRoom) {
            error_log("ERROR: Player {$playerId} is not in any room");
            return;
        }

        $newRoom = $targetMap; // El roomId es el mapId

        // Remover jugador de sala actual
        $this->roomManager->leaveRoom($currentRoom, $playerId);

        // Notificar a otros jugadores en sala anterior
        $this->roomManager->broadcastToRoom($currentRoom, $fd, [
            'type' => 'PLAYER_LEFT',
            'payload' => ['playerId' => $playerId]
        ], $server);

        // Actualizar estado del jugador
        $this->playerManager->updateMap($playerId, $targetMap);
        $this->playerManager->updatePosition($playerId, $spawnPoint['tileX'], $spawnPoint['tileY']);

        // Obtener workerId actual
        $workerId = $server->worker_id;

        // Unir jugador a nueva sala
        $this->roomManager->joinRoom($newRoom, $playerId, $fd, $workerId);

        // Obtener estado de la nueva sala
        $roomState = $this->roomManager->getRoomState($newRoom);

        // Obtener datos del jugador para username y facing
        $playerData = $this->playerManager->loadPlayer($playerId);

        // Enviar MAP_CHANGED al jugador
        $server->push($fd, json_encode([
            'type' => 'MAP_CHANGED',
            'payload' => [
                'mapId' => $targetMap,
                'spawnPoint' => [
                    'tileX' => $spawnPoint['tileX'],
                    'tileY' => $spawnPoint['tileY']
                ],
                'roomState' => $roomState
            ]
        ]));

        // Notificar a otros jugadores en nueva sala
        $this->roomManager->broadcastToRoom($newRoom, $fd, [
            'type' => 'PLAYER_JOINED',
            'payload' => [
                'playerId' => $playerId,
                'username' => $playerData['username'] ?? 'Player_' . substr($playerId, 0, 8),
                'position' => [
                    'tileX' => $spawnPoint['tileX'],
                    'tileY' => $spawnPoint['tileY']
                ],
                'facing' => $playerData['facing'] ?? 'down'
            ]
        ], $server);
    }
}

