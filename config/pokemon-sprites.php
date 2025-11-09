<?php

/**
 * Configuración de recursos de sprites de Pokémon
 * 
 * Este archivo define qué sprites genéricos y spritesheets deben ser
 * precargados por Phaser cuando el jugador se conecta.
 * 
 * Estos recursos se envían en el mensaje CONNECTED del WebSocket.
 * 
 * Formato:
 * 'category' => [
 *     'urls' => [
 *         'http://sprites-service:3001/sprites/path/to/sprite.png',
 *         ...
 *     ],
 *     'description' => 'Descripción de la categoría'
 * ]
 * 
 * NOTA: Las URLs deben apuntar al microservicio de sprites.
 * En desarrollo local: http://localhost:3001/sprites/...
 * En producción: http://sprites-service:3001/sprites/...
 */

return [
    // Sprites genéricos que se usan frecuentemente
    'common' => [
        'urls' => [
            // Sprites de jugador (placeholder - ajustar según tu implementación)
            // '/sprites/data/trainers/player.png',
            
            // Sprites de NPCs comunes
            // '/sprites/data/trainers/npc1.png',
            // '/sprites/data/trainers/npc2.png',
        ],
        'description' => 'Sprites comunes que se usan en todo el juego'
    ],
    
    // Spritesheets para animaciones
    'spritesheets' => [
        'urls' => [
            // Ejemplo de spritesheet de jugador caminando
            // '/sprites/data/characters/player-walk.png',
            
            // Spritesheets de efectos
            // '/sprites/data/effects/battle-effects.png',
        ],
        'description' => 'Spritesheets para animaciones y efectos'
    ],
    
    // Sprites de Pokémon iniciales o comunes
    'starter_pokemon' => [
        'urls' => [
            // Ejemplo: sprites de los 3 iniciales de Gen 1
            // '/sprites/data/pokemon/gen8/bulbasaur.png',
            // '/sprites/data/pokemon/gen8/charmander.png',
            // '/sprites/data/pokemon/gen8/squirtle.png',
        ],
        'description' => 'Sprites de Pokémon iniciales o muy comunes'
    ],
    
    // Configuración del servicio de sprites
    'service' => [
        // URL base del microservicio de sprites
        // En desarrollo: http://localhost:3001
        // En producción: http://sprites-service:3001 (interno) o tu dominio público
        'base_url' => $_ENV['SPRITES_SERVICE_URL'] ?? 'http://localhost:3001',
        
        // Prefijo para las rutas de sprites
        'sprites_prefix' => '/sprites',
    ],
];

