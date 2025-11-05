<?php

namespace SwooleWS\Cache;

use Redis;
use RedisException;

/**
 * Conexión a Redis
 */
class RedisConnection
{
    private ?Redis $redis = null;
    private string $host;
    private int $port;
    private string $password;
    private int $database;

    public function __construct()
    {
        $this->host = $_ENV['REDIS_HOST'] ?? 'redis';
        $this->port = (int)($_ENV['REDIS_PORT'] ?? 6379);
        $this->password = $_ENV['REDIS_PASSWORD'] ?? '';
        $this->database = (int)($_ENV['REDIS_DATABASE'] ?? 0);
    }

    public function getRedis(): Redis
    {
        if ($this->redis === null) {
            $this->redis = new Redis();
            
            try {
                $connected = $this->redis->connect($this->host, $this->port);
                
                if (!$connected) {
                    throw new \RuntimeException("Failed to connect to Redis");
                }
                
                if (!empty($this->password)) {
                    $this->redis->auth($this->password);
                }
                
                $this->redis->select($this->database);
            } catch (RedisException $e) {
                throw new \RuntimeException("Redis connection failed: " . $e->getMessage());
            }
        }
        
        return $this->redis;
    }
}

