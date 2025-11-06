<?php

return [
    'directory' => __DIR__ . '/../maps',
    'extension' => '.json',
    
    'default_map' => '3.1',
    'default_spawn' => [
        'x' => 6,
        'y' => 8,
    ],
    
    'map_properties' => [
        'encounter_rate' => 'encounter_rate', // Nombre de la propiedad en Tiled
        'spawn_x' => 'spawn_x',
        'spawn_y' => 'spawn_y',
        'enemy_type' => 'enemy_type',
    ],
    
    'collision_layer' => 'collision', // Nombre de la capa de colisiones en Tiled
    
    'cache' => [
        'enabled' => true,
        'ttl' => 3600, // segundos (1 hora)
    ],
];

