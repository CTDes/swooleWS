-- Migración: Crear tabla player_sessions
-- Descripción: Historial de sesiones de jugadores (para auditoría y tracking)
-- Fecha: 2025-11-05
-- Dependencias: players
-- Nota: Esta tabla almacena el historial de sesiones. La validación activa de tokens se hace con JWT + Redis blacklist

CREATE TABLE IF NOT EXISTS player_sessions (
    id VARCHAR(36) PRIMARY KEY COMMENT 'UUID de la sesión',
    player_id VARCHAR(36) NOT NULL COMMENT 'ID del jugador (FK a players)',
    token VARCHAR(255) UNIQUE NOT NULL COMMENT 'Token JWT de la sesión',
    expires_at TIMESTAMP NOT NULL COMMENT 'Fecha de expiración del token',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP COMMENT 'Fecha de creación de la sesión',
    FOREIGN KEY (player_id) REFERENCES players(id) ON DELETE CASCADE,
    INDEX idx_token (token),
    INDEX idx_player (player_id),
    INDEX idx_expires (expires_at) COMMENT 'Índice para limpiar sesiones expiradas'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Historial de sesiones de jugadores';

