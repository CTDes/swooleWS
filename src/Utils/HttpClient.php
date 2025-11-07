<?php

namespace SwooleWS\Utils;

use Swoole\Coroutine\Http\Client;

/**
 * Cliente HTTP para comunicarse con servicios externos
 * Usa Swoole Coroutine para requests asíncronos
 */
class HttpClient
{
    private string $baseUrl;
    private int $timeout;

    public function __construct(string $baseUrl, int $timeout = 5)
    {
        $this->baseUrl = rtrim($baseUrl, '/');
        $this->timeout = $timeout;
    }

    /**
     * Realizar petición GET
     * @param string $path
     * @param array $headers
     * @return array|null
     */
    public function get(string $path, array $headers = []): ?array
    {
        $url = $this->baseUrl . '/' . ltrim($path, '/');
        $parsedUrl = parse_url($url);
        
        $host = $parsedUrl['host'] ?? 'localhost';
        $port = $parsedUrl['port'] ?? 80;
        $path = $parsedUrl['path'] ?? '/';
        if (isset($parsedUrl['query'])) {
            $path .= '?' . $parsedUrl['query'];
        }
        $ssl = isset($parsedUrl['scheme']) && $parsedUrl['scheme'] === 'https';
        
        if ($ssl) {
            $port = $port === 80 ? 443 : $port;
        }

        $client = new Client($host, $port, $ssl);
        $client->set([
            'timeout' => $this->timeout,
        ]);
        
        // Añadir headers
        foreach ($headers as $key => $value) {
            $client->setHeaders([$key => $value]);
        }
        
        $client->get($path);
        
        $statusCode = $client->getStatusCode();
        $body = $client->getBody();
        
        $client->close();
        
        if ($statusCode !== 200) {
            return null;
        }
        
        $data = json_decode($body, true);
        return $data;
    }

    /**
     * Realizar petición POST
     * @param string $path
     * @param array $data
     * @param array $headers
     * @return array|null
     */
    public function post(string $path, array $data = [], array $headers = []): ?array
    {
        $url = $this->baseUrl . '/' . ltrim($path, '/');
        $parsedUrl = parse_url($url);
        
        $host = $parsedUrl['host'] ?? 'localhost';
        $port = $parsedUrl['port'] ?? 80;
        $path = $parsedUrl['path'] ?? '/';
        $ssl = isset($parsedUrl['scheme']) && $parsedUrl['scheme'] === 'https';
        
        if ($ssl) {
            $port = $port === 80 ? 443 : $port;
        }

        $client = new Client($host, $port, $ssl);
        $client->set([
            'timeout' => $this->timeout,
        ]);
        
        // Headers por defecto
        $defaultHeaders = [
            'Content-Type' => 'application/json',
        ];
        
        foreach (array_merge($defaultHeaders, $headers) as $key => $value) {
            $client->setHeaders([$key => $value]);
        }
        
        $client->post($path, json_encode($data));
        
        $statusCode = $client->getStatusCode();
        $body = $client->getBody();
        
        $client->close();
        
        if ($statusCode !== 200) {
            return null;
        }
        
        $data = json_decode($body, true);
        return $data;
    }
}

