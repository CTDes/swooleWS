<?php

/**
 * Configuración de layers que disparan encuentros
 * 
 * Este archivo define qué layers de los mapas Tiled pueden generar encuentros
 * y su probabilidad de encuentro.
 * 
 * Formato:
 * 'layerName' => [
 *     'probability' => float (0.0 - 1.0), // Probabilidad de encuentro en esta layer
 * ]
 * 
 * NOTA: Las layers de encuentros NO deben solaparse (una tile solo puede pertenecer a una layer de encuentros)
 * 
 * Ejemplo:
 * 'Grass' => [
 *     'probability' => 0.10, // 10% de probabilidad
 * ],
 */

return [
    // Layer de hierba - probabilidad de encuentro del 10%
    'Grass' => [
        'probability' => 0.10,
    ],
    
    // Puedes añadir más layers según necesites
    // 'Water' => [
    //     'probability' => 0.15, // 15% de probabilidad en agua
    // ],
];

