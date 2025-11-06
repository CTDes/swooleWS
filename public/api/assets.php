<?php

/**
 * Endpoint para servir assets estáticos (tilesets)
 * 
 * GET /assets/tiles/{filename} - Descargar PNG, TSX, etc. (con autenticación)
 */

require_once __DIR__ . '/../../vendor/autoload.php';

// Cargar variables de entorno
if (file_exists(__DIR__ . '/../../.env')) {
    $dotenv = Dotenv\Dotenv::createImmutable(__DIR__ . '/../../');
    $dotenv->load();
}

use SwooleWS\Database\Connection;
use SwooleWS\Cache\RedisConnection;
use SwooleWS\Cache\TokenBlacklist;
use SwooleWS\Services\AuthService;

// Obtener ruta
$requestUri = $_SERVER['REQUEST_URI'] ?? '';
$path = parse_url($requestUri, PHP_URL_PATH);

// Solo aceptar GET
if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    http_response_code(405);
    header('Content-Type: application/json');
    echo json_encode([
        'error' => 'Method not allowed',
        'message' => 'Only GET method is allowed'
    ]);
    exit;
}

// Autenticación JWT
function authenticateRequest(): ?string
{
    $authHeader = $_SERVER['HTTP_AUTHORIZATION'] ?? '';
    
    // Extraer token del header "Authorization: Bearer <token>"
    $token = null;
    if (preg_match('/Bearer\s+(.*)$/i', $authHeader, $matches)) {
        $token = $matches[1];
    }
    
    if (empty($token)) {
        return null;
    }
    
    try {
        $db = new Connection();
        $redis = new RedisConnection();
        $tokenBlacklist = new TokenBlacklist($redis);
        $authService = new AuthService($db, $tokenBlacklist);
        
        $playerId = $authService->validateToken($token);
        return $playerId;
    } catch (\Exception $e) {
        error_log("Auth error in assets endpoint: " . $e->getMessage());
        return null;
    }
}

// Obtener tipo MIME basado en extensión
function getMimeType(string $filePath): string
{
    $extension = strtolower(pathinfo($filePath, PATHINFO_EXTENSION));
    
    $mimeTypes = [
        'png' => 'image/png',
        'jpg' => 'image/jpeg',
        'jpeg' => 'image/jpeg',
        'gif' => 'image/gif',
        'tsx' => 'text/xml',
        'xml' => 'text/xml',
        'json' => 'application/json',
    ];
    
    return $mimeTypes[$extension] ?? 'application/octet-stream';
}

// Normalizar rutas de imágenes en archivos TSX
function normalizeTsxImagePaths(string $tsxContent): string
{
    // Buscar atributos source en elementos <image>
    // Ejemplo: <image source="Path0.png" ... />
    $pattern = '/<image\s+([^>]*source=["\'])([^"\']+)(["\'][^>]*)/i';
    
    return preg_replace_callback($pattern, function ($matches) {
        $before = $matches[1];
        $imagePath = $matches[2];
        $after = $matches[3];
        
        // Extraer solo el nombre del archivo
        $filename = basename($imagePath);
        
        // Si ya empieza con /assets/tiles/, dejarlo como está
        if (strpos($imagePath, '/assets/tiles/') === 0) {
            return $matches[0];
        }
        
        // Convertir a /assets/tiles/filename
        $normalizedPath = '/assets/tiles/' . $filename;
        
        return $before . $normalizedPath . $after;
    }, $tsxContent);
}

try {
    // Autenticar request
    $playerId = authenticateRequest();
    
    if (!$playerId) {
        http_response_code(401);
        header('Content-Type: application/json');
        echo json_encode([
            'error' => 'Unauthorized',
            'message' => 'Invalid or missing authentication token'
        ]);
        exit;
    }
    
    // Extraer nombre del archivo de la ruta /assets/tiles/filename
    if (!preg_match('#^/assets/tiles/(.+)$#', $path, $matches)) {
        http_response_code(400);
        header('Content-Type: application/json');
        echo json_encode([
            'error' => 'Invalid path',
            'message' => 'Invalid asset path format'
        ]);
        exit;
    }
    
    $filename = $matches[1];
    // Prevenir path traversal
    if (strpos($filename, '..') !== false || strpos($filename, '/') !== false) {
        http_response_code(400);
        header('Content-Type: application/json');
        echo json_encode([
            'error' => 'Invalid path',
            'message' => 'Path traversal not allowed'
        ]);
        exit;
    }
    
    // Construir ruta al archivo
    $baseDir = dirname(dirname(__DIR__));
    $assetsDir = $baseDir . '/assets/tiles/';
    $filePath = $assetsDir . $filename;
    
    if (!file_exists($filePath) || !is_file($filePath)) {
        http_response_code(404);
        header('Content-Type: application/json');
        echo json_encode([
            'error' => 'Asset not found',
            'message' => "Asset '{$filename}' does not exist"
        ]);
        exit;
    }
    
    // Determinar tipo MIME
    $mimeType = getMimeType($filePath);
    
    // Configurar headers
    header('Content-Type: ' . $mimeType);
    header('Cache-Control: public, max-age=3600');
    header('Access-Control-Allow-Origin: *');
    
    // Leer y servir el archivo
    $content = file_get_contents($filePath);
    
    // Si es TSX, normalizar rutas de imágenes
    if (pathinfo($filename, PATHINFO_EXTENSION) === 'tsx') {
        $content = normalizeTsxImagePaths($content);
    }
    
    http_response_code(200);
    echo $content;
    
} catch (\Exception $e) {
    error_log("Error in assets endpoint: " . $e->getMessage());
    http_response_code(500);
    header('Content-Type: application/json');
    echo json_encode([
        'error' => 'Internal server error',
        'message' => 'An error occurred while processing the request'
    ]);
}

