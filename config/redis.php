<?php

return [
    'enabled' => filter_var($_ENV['REDIS_ENABLED'] ?? true, FILTER_VALIDATE_BOOLEAN),
    
    'connection' => [
        'host' => $_ENV['REDIS_HOST'] ?? 'redis',
        'port' => (int)($_ENV['REDIS_PORT'] ?? 6379),
        'password' => $_ENV['REDIS_PASSWORD'] ?? null,
        'database' => (int)($_ENV['REDIS_DATABASE'] ?? 0),
        'timeout' => 2.0,
        'read_timeout' => 2.0,
    ],
    
    'prefix' => $_ENV['REDIS_PREFIX'] ?? 'swoolews:',
    
    'keys' => [
        'token_blacklist' => 'blacklist:token:',
        'session' => 'session:',
        'room_state' => 'room:state:',
        'map_cache' => 'map:cache:',
    ],
];

