<?php

namespace SwooleWS\Managers;

use SwooleWS\Database\Connection;
use SwooleWS\Services\MapService;
use SwooleWS\Repositories\PlayerDataRepository;
use SwooleWS\Cache\PlayerStateCache;
use SwooleWS\Cache\RoomStateCache;

/**
 * Gestión de estado de jugadores
 * Usa Redis como fuente de verdad compartida entre workers
 */
class PlayerManager
{
    private Connection $db;
    private MapService $mapService;
    private PlayerDataRepository $playerDataRepository;
    private PlayerStateCache $playerStateCache;
    private RoomStateCache $roomStateCache;

    public function __construct(
        Connection $db,
        MapService $mapService,
        PlayerDataRepository $playerDataRepository,
        PlayerStateCache $playerStateCache,
        RoomStateCache $roomStateCache
    ) {
        $this->db = $db;
        $this->mapService = $mapService;
        $this->playerDataRepository = $playerDataRepository;
        $this->playerStateCache = $playerStateCache;
        $this->roomStateCache = $roomStateCache;
    }

    public function loadPlayer(string $playerId): array
    {
        // Intentar cargar desde Redis primero (más rápido y compartido)
        $state = $this->playerStateCache->loadState($playerId);
        
        if ($state) {
            // Estado existe en Redis, validar mapa y retornar
            $roomId = $state['roomId'];
            if (!$this->mapService->mapExists($roomId)) {
                // Mapa inválido, resetear a default
                $mapConfig = require __DIR__ . '/../../config/maps.php';
                $defaultMap = $mapConfig['default_map'];
                $defaultSpawn = $mapConfig['default_spawn'];
                
                error_log("WARNING: Player {$playerId} has invalid map '{$roomId}' in Redis. Resetting to default map '{$defaultMap}'");
                
                $state['roomId'] = $defaultMap;
                $state['position'] = ['tileX' => $defaultSpawn['x'], 'tileY' => $defaultSpawn['y']];
                $this->playerStateCache->saveState($playerId, $state);
            }
            
            // Añadir campos adicionales que no están en Redis
            return $this->enrichPlayerState($playerId, $state);
        }
        
        // No existe en Redis, intentar cargar desde MySQL
        $playerData = $this->playerDataRepository->findByPlayerId($playerId);
        
        // Cargar configuración por defecto
        $mapConfig = require __DIR__ . '/../../config/maps.php';
        $defaultMap = $mapConfig['default_map'];
        $defaultSpawn = $mapConfig['default_spawn'];
        
        if ($playerData) {
            // Datos existentes en BD
            $roomId = $playerData['current_map'];
            $position = ['tileX' => (int)$playerData['tile_x'], 'tileY' => (int)$playerData['tile_y']];
            $facing = $playerData['facing'] ?? 'down';
            
            // Validar que el mapa existe
            if (!$this->mapService->mapExists($roomId)) {
                error_log("WARNING: Player {$playerId} has invalid map '{$roomId}' in database. Resetting to default map '{$defaultMap}'");
                $roomId = $defaultMap;
                $position = ['tileX' => $defaultSpawn['x'], 'tileY' => $defaultSpawn['y']];
            }
            
            $state = [
                'playerId' => $playerId,
                'roomId' => $roomId,
                'position' => $position,
                'facing' => $facing,
                'stats' => [
                    'hp' => (int)$playerData['hp'],
                    'maxHp' => (int)$playerData['max_hp'],
                    'level' => (int)$playerData['level'],
                    'experience' => (int)$playerData['experience'],
                ],
                'lastActivity' => time(),
                'lastSavedAt' => strtotime($playerData['last_saved_at'] ?? 'now'),
            ];
        } else {
            // No existe en BD, crear datos iniciales
            $roomId = $defaultMap;
            $position = ['tileX' => $defaultSpawn['x'], 'tileY' => $defaultSpawn['y']];
            
            // Validar que el mapa por defecto existe
            if (!$this->mapService->mapExists($roomId)) {
                error_log("WARNING: Default map '{$roomId}' does not exist. Using fallback.");
            }
            
            // Crear registro inicial en BD
            $this->playerDataRepository->createInitial($playerId, $roomId, $position['tileX'], $position['tileY']);
            
            $state = [
                'playerId' => $playerId,
                'roomId' => $roomId,
                'position' => $position,
                'facing' => 'down',
                'stats' => [
                    'hp' => 100,
                    'maxHp' => 100,
                    'level' => 1,
                    'experience' => 0,
                ],
                'lastActivity' => time(),
                'lastSavedAt' => time(),
            ];
        }
        
        // Guardar en Redis para próximas consultas
        $this->playerStateCache->saveState($playerId, $state);
        
        return $this->enrichPlayerState($playerId, $state);
    }
    
    /**
     * Añadir campos adicionales al estado del jugador (no persistentes)
     */
    private function enrichPlayerState(string $playerId, array $state): array
    {
        return array_merge($state, [
            'username' => 'Player_' . substr($playerId, 0, 8),
            'isInBattle' => false,
            'battleId' => null,
            'isInTrade' => false,
            'tradeId' => null,
            'partyId' => null,
        ]);
    }
    
    /**
     * Validar y corregir mapa del jugador si no existe
     * 
     * @param string $playerId
     * @return void
     */
    public function validatePlayerMap(string $playerId): void
    {
        $state = $this->playerStateCache->loadState($playerId);
        
        if (!$state) {
            return;
        }
        
        $roomId = $state['roomId'] ?? null;
        
        if ($roomId && !$this->mapService->mapExists($roomId)) {
            // Mapa no existe, resetear a defaults
            $mapConfig = require __DIR__ . '/../../config/maps.php';
            $defaultMap = $mapConfig['default_map'];
            $defaultSpawn = $mapConfig['default_spawn'];
            
            error_log("WARNING: Player {$playerId} has invalid map '{$roomId}'. Resetting to default map '{$defaultMap}'");
            
            $state['roomId'] = $defaultMap;
            $state['position'] = ['tileX' => $defaultSpawn['x'], 'tileY' => $defaultSpawn['y']];
            $this->playerStateCache->saveState($playerId, $state);
        }
    }

    public function savePlayer(string $playerId): void
    {
        // Cargar estado actual desde Redis
        $state = $this->playerStateCache->loadState($playerId);
        
        if (!$state) {
            return;
        }
        
        // Actualizar lastSavedAt en Redis
        $state['lastSavedAt'] = time();
        $this->playerStateCache->saveState($playerId, $state);
        
        // Persistir en MySQL (backup definitivo)
        $data = [
            'current_map' => $state['roomId'],
            'tile_x' => $state['position']['tileX'],
            'tile_y' => $state['position']['tileY'],
            'hp' => $state['stats']['hp'],
            'max_hp' => $state['stats']['maxHp'],
            'level' => $state['stats']['level'],
            'experience' => $state['stats']['experience'],
            'facing' => $state['facing'] ?? 'down',
        ];
        
        $success = $this->playerDataRepository->update($playerId, $data);
        
        if (!$success) {
            error_log("WARNING: Failed to save player data to MySQL for playerId: {$playerId}");
        }
    }

    public function updatePosition(string $playerId, int $tileX, int $tileY): void
    {
        // Actualizar directamente en Redis
        $this->playerStateCache->updatePosition($playerId, $tileX, $tileY);
    }

    public function getCurrentRoom(string $playerId): ?string
    {
        $state = $this->playerStateCache->loadState($playerId);
        return $state['roomId'] ?? null;
    }

    public function updateMap(string $playerId, string $mapId): void
    {
        // Actualizar directamente en Redis
        $this->playerStateCache->updateMap($playerId, $mapId);
    }

    public function updateFacing(string $playerId, string $facing): void
    {
        // Actualizar directamente en Redis
        $this->playerStateCache->updateFacing($playerId, $facing);
    }

    public function setInBattle(string $playerId, bool $inBattle, ?string $battleId = null): void
    {
        // isInBattle y battleId no se persisten en Redis (son temporales)
        // Se manejan en memoria o en BattleManager
        // Esta función se mantiene por compatibilidad pero no hace nada persistente
    }

    /**
     * Auto-save optimizado: solo guarda jugadores con cambios, en batches
     * Este método se ejecuta en task workers para no bloquear workers principales
     * 
     * @return array ['saved' => int, 'skipped' => int, 'errors' => int]
     */
    public function autoSaveAll(): array
    {
        // Obtener todos los jugadores activos desde las salas (más eficiente que keys())
        // Solo guardamos jugadores que están actualmente conectados y en alguna sala
        $allRooms = $this->roomStateCache->getAllRooms();
        
        if (empty($allRooms)) {
            return ['saved' => 0, 'skipped' => 0, 'errors' => 0];
        }
        
        $playerIds = [];
        
        // Recopilar todos los playerIds únicos de todas las salas
        foreach ($allRooms as $roomId) {
            $roomPlayers = $this->roomStateCache->getPlayers($roomId);
            $playerIds = array_merge($playerIds, $roomPlayers);
        }
        
        // Eliminar duplicados
        $playerIds = array_unique($playerIds);
        
        if (empty($playerIds)) {
            return ['saved' => 0, 'skipped' => 0, 'errors' => 0];
        }
        
        // Preparar datos para batch update (solo jugadores con cambios)
        $playersToSave = [];
        $skipped = 0;
        $currentTime = time();
        
        foreach ($playerIds as $playerId) {
            $state = $this->playerStateCache->loadState($playerId);
            
            if (!$state) {
                continue;
            }
            
            // Solo guardar si hay cambios (lastActivity > lastSavedAt)
            // O si nunca se ha guardado (lastSavedAt = 0 o muy antiguo)
            $lastSavedAt = $state['lastSavedAt'] ?? 0;
            $lastActivity = $state['lastActivity'] ?? $currentTime;
            
            // Si no hay actividad desde el último guardado, saltar
            if ($lastSavedAt > 0 && $lastActivity <= $lastSavedAt) {
                $skipped++;
                continue;
            }
            
            // Preparar datos para guardar
            $playersToSave[] = [
                'playerId' => $playerId,
                'data' => [
                    'current_map' => $state['roomId'],
                    'tile_x' => $state['position']['tileX'],
                    'tile_y' => $state['position']['tileY'],
                    'hp' => $state['stats']['hp'],
                    'max_hp' => $state['stats']['maxHp'],
                    'level' => $state['stats']['level'],
                    'experience' => $state['stats']['experience'],
                    'facing' => $state['facing'] ?? 'down',
                ],
                'state' => $state, // Para actualizar lastSavedAt después
            ];
        }
        
        if (empty($playersToSave)) {
            return ['saved' => 0, 'skipped' => $skipped, 'errors' => 0];
        }
        
        // Guardar en batches (máximo 50 jugadores por batch para no sobrecargar)
        $batchSize = 50;
        $batches = array_chunk($playersToSave, $batchSize);
        $totalSaved = 0;
        $totalErrors = 0;
        
        foreach ($batches as $batch) {
            // Preparar datos para el batch
            $batchData = array_map(function ($item) {
                return [
                    'playerId' => $item['playerId'],
                    'data' => $item['data'],
                ];
            }, $batch);
            
            // Guardar batch en MySQL
            $result = $this->playerDataRepository->updateBatch($batchData);
            $totalSaved += $result['saved'];
            $totalErrors += $result['errors'];
            
            // Actualizar lastSavedAt en Redis para los jugadores guardados exitosamente
            // Como usamos transacciones, si el batch se guardó exitosamente, todos se guardaron
            if ($result['saved'] > 0) {
                $savedTime = time();
                foreach ($batch as $item) {
                    $state = $item['state'];
                    $state['lastSavedAt'] = $savedTime;
                    $this->playerStateCache->saveState($item['playerId'], $state);
                }
            }
        }
        
        if ($totalSaved > 0 || $totalErrors > 0 || $skipped > 0) {
            error_log("Auto-save completed: {$totalSaved} saved, {$skipped} skipped (no changes), {$totalErrors} errors");
        }
        
        return [
            'saved' => $totalSaved,
            'skipped' => $skipped,
            'errors' => $totalErrors,
        ];
    }
}

