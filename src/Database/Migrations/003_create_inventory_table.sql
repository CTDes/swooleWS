-- Migración: Crear tabla inventory
-- Descripción: Inventario de items de los jugadores
-- Fecha: 2025-11-05
-- Dependencias: players
-- Nota: Constraint único en (player_id, item_id) para evitar duplicados, quantity almacena la cantidad

CREATE TABLE IF NOT EXISTS inventory (
    id INT AUTO_INCREMENT PRIMARY KEY COMMENT 'ID interno autoincremental',
    player_id VARCHAR(36) NOT NULL COMMENT 'ID del jugador (FK a players)',
    item_id VARCHAR(50) NOT NULL COMMENT 'ID del item',
    quantity INT NOT NULL DEFAULT 1 COMMENT 'Cantidad de items',
    FOREIGN KEY (player_id) REFERENCES players(id) ON DELETE CASCADE,
    INDEX idx_player (player_id),
    INDEX idx_item (item_id),
    UNIQUE KEY unique_player_item (player_id, item_id) COMMENT 'Un jugador solo puede tener una entrada por item'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Inventario de jugadores';

