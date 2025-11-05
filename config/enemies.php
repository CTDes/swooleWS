<?php

return [
    'encounter_rate' => [
        'default' => 0.1, // 10% de probabilidad por paso
        'grass' => 0.15,
        'water' => 0.05,
    ],
    
    'levels' => [
        'min' => 1,
        'max' => 100,
    ],
    
    'experience' => [
        'base_multiplier' => 1.0,
        'level_difference_bonus' => 0.1, // 10% extra por nivel de diferencia
    ],
];

