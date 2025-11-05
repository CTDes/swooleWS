<?php

namespace SwooleWS\Cache;

/**
 * Gestión de lista negra de tokens JWT en Redis
 */
class TokenBlacklist
{
    private RedisConnection $redis;
    private const KEY_PREFIX = 'token:blacklist:';

    public function __construct(RedisConnection $redis)
    {
        $this->redis = $redis;
    }

    /**
     * Agregar token a lista negra
     */
    public function add(string $token, int $expiresAt): bool
    {
        $redis = $this->redis->getRedis();
        $key = $this->getKey($token);
        
        $ttl = max(0, $expiresAt - time());
        
        return $redis->setex($key, $ttl, '1');
    }

    /**
     * Verificar si token está en lista negra
     */
    public function isBlacklisted(string $token): bool
    {
        $redis = $this->redis->getRedis();
        $key = $this->getKey($token);
        
        return (bool)$redis->exists($key);
    }

    /**
     * Remover token de lista negra
     */
    public function remove(string $token): bool
    {
        $redis = $this->redis->getRedis();
        $key = $this->getKey($token);
        
        return (bool)$redis->del($key);
    }

    /**
     * Obtener key de Redis para el token
     */
    private function getKey(string $token): string
    {
        // Usar hash del token como key (más seguro que el token completo)
        return self::KEY_PREFIX . hash('sha256', $token);
    }
}

