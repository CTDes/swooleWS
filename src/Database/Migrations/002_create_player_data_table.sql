-- Migración: Crear tabla player_data
-- Descripción: Datos de juego del jugador (posición, stats, progreso)
-- Fecha: 2025-11-05
-- Dependencias: players

CREATE TABLE IF NOT EXISTS player_data (
    player_id VARCHAR(36) PRIMARY KEY COMMENT 'ID del jugador (FK a players)',
    current_map VARCHAR(50) NOT NULL COMMENT 'ID del mapa actual',
    tile_x INT NOT NULL COMMENT 'Coordenada X en tiles',
    tile_y INT NOT NULL COMMENT 'Coordenada Y en tiles',
    hp INT NOT NULL COMMENT 'Puntos de vida actuales',
    max_hp INT NOT NULL COMMENT 'Puntos de vida máximos',
    level INT NOT NULL DEFAULT 1 COMMENT 'Nivel del jugador',
    experience INT NOT NULL DEFAULT 0 COMMENT 'Experiencia acumulada',
    facing ENUM('up', 'down', 'left', 'right') DEFAULT 'down' COMMENT 'Dirección que mira el jugador',
    last_saved_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP COMMENT 'Última vez que se guardó',
    FOREIGN KEY (player_id) REFERENCES players(id) ON DELETE CASCADE,
    INDEX idx_map (current_map)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Datos de juego del jugador';

