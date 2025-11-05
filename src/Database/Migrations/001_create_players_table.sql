-- Migración: Crear tabla players
-- Descripción: Tabla principal de usuarios/jugadores
-- Fecha: 2025-11-05

CREATE TABLE IF NOT EXISTS players (
    id VARCHAR(36) PRIMARY KEY COMMENT 'UUID v4 del jugador',
    username VARCHAR(50) UNIQUE NOT NULL COMMENT 'Nombre de usuario único',
    password_hash VARCHAR(255) NOT NULL COMMENT 'Hash de la contraseña (bcrypt/argon2)',
    email VARCHAR(255) UNIQUE COMMENT 'Email del jugador (opcional)',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP COMMENT 'Fecha de creación',
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP COMMENT 'Fecha de última actualización',
    INDEX idx_username (username),
    INDEX idx_email (email)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Tabla de jugadores';

