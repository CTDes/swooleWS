<?php

namespace SwooleWS\Repositories;

use SwooleWS\Database\Connection;
use PDO;
use PDOException;

/**
 * Repositorio para acceso a la tabla player_data
 */
class PlayerDataRepository
{
    use DatabaseRepositoryTrait;

    public function __construct(Connection $db)
    {
        $this->db = $db;
    }

    /**
     * Crear datos iniciales del jugador
     */
    public function createInitial(string $playerId, ?string $initialMap = null, ?int $tileX = null, ?int $tileY = null): bool
    {
        // Si no se proporcionan valores, usar defaults de config
        if ($initialMap === null || $tileX === null || $tileY === null) {
            $mapConfig = require __DIR__ . '/../../config/maps.php';
            $initialMap = $initialMap ?? $mapConfig['default_map'];
            $tileX = $tileX ?? $mapConfig['default_spawn']['x'];
            $tileY = $tileY ?? $mapConfig['default_spawn']['y'];
        }
        
        try {
            return $this->executeWithReconnect(function ($pdo) use ($playerId, $initialMap, $tileX, $tileY) {
                $stmt = $pdo->prepare("
                    INSERT INTO player_data (
                        player_id, current_map, tile_x, tile_y, 
                        hp, max_hp, level, experience, facing
                    )
                    VALUES (
                        :player_id, :current_map, :tile_x, :tile_y,
                        :hp, :max_hp, :level, :experience, :facing
                    )
                ");
                
                $initialHp = 100;
                $initialMaxHp = 100;
                
                return $stmt->execute([
                    'player_id' => $playerId,
                    'current_map' => $initialMap,
                    'tile_x' => $tileX,
                    'tile_y' => $tileY,
                    'hp' => $initialHp,
                    'max_hp' => $initialMaxHp,
                    'level' => 1,
                    'experience' => 0,
                    'facing' => 'down'
                ]);
            });
        } catch (PDOException $e) {
            error_log("Error creating initial player data: " . $e->getMessage());
            return false;
        }
    }

    /**
     * Obtener datos del jugador
     */
    public function findByPlayerId(string $playerId): ?array
    {
        try {
            return $this->executeWithReconnect(function ($pdo) use ($playerId) {
                $stmt = $pdo->prepare("SELECT * FROM player_data WHERE player_id = :player_id LIMIT 1");
                $stmt->execute(['player_id' => $playerId]);
                $result = $stmt->fetch(PDO::FETCH_ASSOC);
                return $result ?: null;
            });
        } catch (PDOException $e) {
            error_log("Error finding player data: " . $e->getMessage());
            return null;
        }
    }

    /**
     * Actualizar datos del jugador
     */
    public function update(string $playerId, array $data): bool
    {
        try {
            return $this->executeWithReconnect(function ($pdo) use ($playerId, $data) {
                $allowedFields = ['current_map', 'tile_x', 'tile_y', 'hp', 'max_hp', 'level', 'experience', 'facing'];
                $updates = [];
                $params = ['player_id' => $playerId];
                
                foreach ($allowedFields as $field) {
                    if (isset($data[$field])) {
                        $updates[] = "{$field} = :{$field}";
                        $params[$field] = $data[$field];
                    }
                }
                
                if (empty($updates)) {
                    return false;
                }
                
                $sql = "UPDATE player_data SET " . implode(', ', $updates) . " WHERE player_id = :player_id";
                $stmt = $pdo->prepare($sql);
                
                return $stmt->execute($params);
            });
        } catch (PDOException $e) {
            error_log("Error updating player data: " . $e->getMessage());
            return false;
        }
    }

    /**
     * Actualizar múltiples jugadores en una transacción (batch update)
     * 
     * @param array $playersData Array de ['playerId' => string, 'data' => array]
     * @return array ['saved' => int, 'errors' => int]
     */
    public function updateBatch(array $playersData): array
    {
        if (empty($playersData)) {
            return ['saved' => 0, 'errors' => 0];
        }

        $saved = 0;
        $errors = 0;

        try {
            return $this->executeWithReconnect(function ($pdo) use ($playersData, &$saved, &$errors) {
                $allowedFields = ['current_map', 'tile_x', 'tile_y', 'hp', 'max_hp', 'level', 'experience', 'facing'];
                
                // Iniciar transacción
                $pdo->beginTransaction();
                
                try {
                    foreach ($playersData as $item) {
                        $playerId = $item['playerId'];
                        $data = $item['data'];
                        
                        $updates = [];
                        $params = ['player_id' => $playerId];
                        
                        foreach ($allowedFields as $field) {
                            if (isset($data[$field])) {
                                $updates[] = "{$field} = :{$field}";
                                $params[$field] = $data[$field];
                            }
                        }
                        
                        if (empty($updates)) {
                            continue;
                        }
                        
                        $sql = "UPDATE player_data SET " . implode(', ', $updates) . " WHERE player_id = :player_id";
                        $stmt = $pdo->prepare($sql);
                        
                        if ($stmt->execute($params)) {
                            $saved++;
                        } else {
                            $errors++;
                        }
                    }
                    
                    // Commit transacción
                    $pdo->commit();
                    
                    return ['saved' => $saved, 'errors' => $errors];
                } catch (PDOException $e) {
                    // Rollback en caso de error
                    $pdo->rollBack();
                    throw $e;
                }
            });
        } catch (PDOException $e) {
            error_log("Error in batch update: " . $e->getMessage());
            return ['saved' => $saved, 'errors' => count($playersData)];
        }
    }
}

