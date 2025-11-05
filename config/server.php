<?php

return [
    'host' => $_ENV['WS_HOST'] ?? '0.0.0.0',
    'port' => (int)($_ENV['WS_PORT'] ?? 9501),
    
    'swoole' => [
        'worker_num' => (int)($_ENV['SWOOLE_WORKER_NUM'] ?? 4),
        'task_worker_num' => (int)($_ENV['SWOOLE_TASK_WORKER_NUM'] ?? 2),
        'max_connection' => (int)($_ENV['SWOOLE_MAX_CONNECTION'] ?? 10000),
        'heartbeat_idle_time' => 60,
        'heartbeat_check_interval' => 30,
        'enable_coroutine' => true,
        'log_level' => \SWOOLE_LOG_INFO,
        'websocket_compression' => false,
        'open_websocket_close_frame' => false,
        'open_websocket_ping_frame' => false,
        'open_websocket_pong_frame' => false,
    ],
    
    'rate_limiting' => [
        'move' => [
            'max_requests' => 10,
            'time_window' => 1, // segundos
        ],
        'chat' => [
            'max_requests' => 3,
            'time_window' => 1, // segundos
        ],
    ],
    
    'auto_save_interval' => 30, // segundos
    'connection_cleanup_interval' => 60, // segundos
];

