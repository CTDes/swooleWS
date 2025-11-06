<?php

/**
 * Endpoints de mapas
 * 
 * GET /api/maps/list - Lista de mapas disponibles con versiones
 * GET /api/maps/{mapName} - Descargar mapa específico (formato Tiled)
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

// Configurar headers
header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization');

// Manejar preflight OPTIONS
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit;
}

// Solo aceptar GET
if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    http_response_code(405);
    echo json_encode([
        'error' => 'Method not allowed',
        'message' => 'Only GET method is allowed'
    ]);
    exit;
}

// Obtener ruta
$requestUri = $_SERVER['REQUEST_URI'] ?? '';
$path = parse_url($requestUri, PHP_URL_PATH);

// Normalizar nombre de mapa (si viene sin sufijo _csv, agregarlo)
function normalizeMapName(string $mapName): string
{
    // Remover extensión .json si existe
    $mapName = preg_replace('/\.json$/', '', $mapName);
    
    // Si no termina en _csv, agregarlo
    if (!preg_match('/_csv$/', $mapName)) {
        $mapName .= '_csv';
    }
    
    return $mapName;
}

// Obtener versión del mapa desde el JSON de Tiled
function getMapVersion(string $mapPath): string
{
    if (!file_exists($mapPath)) {
        return '1.0.0';
    }
    
    $json = file_get_contents($mapPath);
    $map = json_decode($json, true);
    
    if (json_last_error() !== JSON_ERROR_NONE) {
        return '1.0.0';
    }
    
    // El campo version está en el nivel raíz del JSON de Tiled
    return $map['version'] ?? '1.0.0';
}

// Normalizar rutas de tilesets en el JSON del mapa
function normalizeMapTilesetPaths(array $map): array
{
    if (!isset($map['tilesets']) || !is_array($map['tilesets'])) {
        return $map;
    }
    
    foreach ($map['tilesets'] as &$tileset) {
        // Normalizar imagen embebida
        if (isset($tileset['image'])) {
            $imagePath = $tileset['image'];
            $filename = basename($imagePath);
            // Extraer solo el nombre del archivo y convertir a /assets/tiles/
            $tileset['image'] = '/assets/tiles/' . $filename;
        }
        
        // Normalizar source (TSX externo)
        if (isset($tileset['source'])) {
            $sourcePath = $tileset['source'];
            $filename = basename($sourcePath);
            // Extraer solo el nombre del archivo y convertir a /assets/tiles/
            $tileset['source'] = '/assets/tiles/' . $filename;
        }
    }
    
    return $map;
}

// Buscar archivo de mapa (intenta con y sin sufijo)
function findMapFile(string $baseName): ?string
{
    $baseDir = dirname(dirname(__DIR__));
    $mapsDir = $baseDir . '/maps/';
    
    // Primero intentar con el nombre normalizado
    $normalized = normalizeMapName($baseName);
    $filePath = $mapsDir . '/' . $normalized . '.json';
    
    if (file_exists($filePath)) {
        return $filePath;
    }
    
    // Si no existe, intentar con el nombre original
    $filePath = $mapsDir . '/' . $baseName . '.json';
    if (file_exists($filePath)) {
        return $filePath;
    }
    
    return null;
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
        error_log("Auth error in maps endpoint: " . $e->getMessage());
        return null;
    }
}

try {
    // Autenticar request
    $playerId = authenticateRequest();
    
    if (!$playerId) {
        http_response_code(401);
        echo json_encode([
            'error' => 'Unauthorized',
            'message' => 'Invalid or missing authentication token'
        ]);
        exit;
    }
    
    // Enrutar según el path
    if ($path === '/api/maps/list' || strpos($path, '/api/maps/list') === 0) {
        // GET /api/maps/list
        // Calcular ruta absoluta al directorio maps
        $baseDir = dirname(dirname(__DIR__));
        $mapsDir = $baseDir . '/maps/';
        $maps = [];
        
        if (is_dir($mapsDir)) {
            $files = scandir($mapsDir);
            
            foreach ($files as $file) {
                // Omitir . y ..
                if ($file === '.' || $file === '..') {
                    continue;
                }
                
                // Solo archivos JSON
                $extension = pathinfo($file, PATHINFO_EXTENSION);
                if (strtolower($extension) !== 'json') {
                    continue;
                }
                
                $filePath = $mapsDir . '/' . $file;
                $mapName = pathinfo($file, PATHINFO_FILENAME); // Sin extensión
                $version = getMapVersion($filePath);
                
                $maps[] = [
                    'name' => $mapName,
                    'version' => $version,
                    'filename' => $file
                ];
            }
        }
        
        http_response_code(200);
        echo json_encode([
            'maps' => $maps
        ]);
        
    } elseif (preg_match('#^/api/maps/([^/]+)$#', $path, $matches)) {
        // GET /api/maps/{mapName}
        $mapName = $matches[1];
        $mapFile = findMapFile($mapName);
        
        if (!$mapFile) {
            http_response_code(404);
            echo json_encode([
                'error' => 'Map not found',
                'message' => "Map '{$mapName}' does not exist"
            ]);
            exit;
        }
        
        // Leer y devolver el JSON del mapa
        $mapJson = file_get_contents($mapFile);
        
        // Validar que sea JSON válido
        $map = json_decode($mapJson, true);
        if (json_last_error() !== JSON_ERROR_NONE) {
            http_response_code(500);
            echo json_encode([
                'error' => 'Internal server error',
                'message' => 'Invalid map file format'
            ]);
            exit;
        }
        
        // Normalizar rutas de tilesets antes de servir
        $map = normalizeMapTilesetPaths($map);
        
        http_response_code(200);
        echo json_encode($map);
        
    } else {
        http_response_code(404);
        echo json_encode([
            'error' => 'Not found',
            'message' => 'Endpoint not found'
        ]);
    }
    
} catch (\Exception $e) {
    error_log("Error in maps endpoint: " . $e->getMessage());
    http_response_code(500);
    echo json_encode([
        'error' => 'Internal server error',
        'message' => 'An error occurred while processing the request'
    ]);
}

