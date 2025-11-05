<?php

namespace SwooleWS\Managers;

/**
 * Rate limiting por conexión
 */
class RateLimiter
{
    private array $limits = []; // fd => ['moves' => [...], 'chat' => [...]]

    public function checkMove(int $fd): bool
    {
        $limit = 10; // 10 movimientos por segundo
        $window = 1; // ventana de 1 segundo
        
        if (!isset($this->limits[$fd]['moves'])) {
            $this->limits[$fd]['moves'] = [
                'count' => 0,
                'windowStart' => time(),
            ];
        }
        
        $current = $this->limits[$fd]['moves'];
        
        // Resetear si la ventana expiró
        if (time() - $current['windowStart'] >= $window) {
            $current['count'] = 0;
            $current['windowStart'] = time();
        }
        
        // Verificar límite
        if ($current['count'] >= $limit) {
            return false;
        }
        
        $current['count']++;
        $this->limits[$fd]['moves'] = $current;
        
        return true;
    }

    public function checkChat(int $fd): bool
    {
        $limit = 10; // 10 mensajes por minuto
        $window = 60; // ventana de 60 segundos
        
        if (!isset($this->limits[$fd]['chat'])) {
            $this->limits[$fd]['chat'] = [
                'count' => 0,
                'windowStart' => time(),
            ];
        }
        
        $current = $this->limits[$fd]['chat'];
        
        // Resetear si la ventana expiró
        if (time() - $current['windowStart'] >= $window) {
            $current['count'] = 0;
            $current['windowStart'] = time();
        }
        
        // Verificar límite
        if ($current['count'] >= $limit) {
            return false;
        }
        
        $current['count']++;
        $this->limits[$fd]['chat'] = $current;
        
        return true;
    }

    public function remove(int $fd): void
    {
        unset($this->limits[$fd]);
    }
}

