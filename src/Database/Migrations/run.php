<?php
/**
 * Script para ejecutar migraciones manualmente
 * 
 * Uso:
 *   docker-compose exec app php src/Database/Migrations/run.php
 * 
 * Este script ejecuta todas las migraciones SQL en orden alfabético.
 * Las migraciones también se ejecutan automáticamente al iniciar MySQL
 * por primera vez (via docker-entrypoint-initdb.d).
 */

// Cargar variables de entorno
$envFile = __DIR__ . '/../../.env';
$config = [
    'DB_HOST' => 'mysql',
    'DB_PORT' => 3306,
    'DB_DATABASE' => 'swoolews',
    'DB_USERNAME' => 'swoolews',
    'DB_PASSWORD' => 'swoolews',
];

if (file_exists($envFile)) {
    $lines = file($envFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    foreach ($lines as $line) {
        $line = trim($line);
        if (empty($line) || strpos($line, '#') === 0) continue;
        if (strpos($line, '=') === false) continue;
        list($key, $value) = explode('=', $line, 2);
        $key = trim($key);
        $value = trim($value);
        // Remover comillas si existen
        $value = trim($value, '"\'');
        $config[$key] = $value;
    }
}

// Conectar a la base de datos usando PDO directamente
try {
    $host = $config['DB_HOST'] ?? 'mysql';
    $port = (int)($config['DB_PORT'] ?? 3306);
    $database = $config['DB_DATABASE'] ?? 'swoolews';
    $username = $config['DB_USERNAME'] ?? 'swoolews';
    $password = $config['DB_PASSWORD'] ?? 'swoolews';
    
    $dsn = "mysql:host={$host};port={$port};dbname={$database};charset=utf8mb4";
    $pdo = new PDO($dsn, $username, $password, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);
    
    echo "✓ Conectado a la base de datos\n";
    echo "  Base de datos: $database\n";
    echo "  Host: $host:$port\n\n";
} catch (PDOException $e) {
    echo "✗ Error al conectar a la base de datos: " . $e->getMessage() . "\n";
    exit(1);
}

// Obtener todos los archivos SQL en orden
$migrationDir = __DIR__;
$files = glob($migrationDir . '/*.sql');
sort($files); // Asegurar orden alfabético

if (empty($files)) {
    echo "✗ No se encontraron archivos de migración (.sql) en: $migrationDir\n";
    exit(1);
}

echo "Encontradas " . count($files) . " migraciones:\n\n";

// Ejecutar cada migración
$successCount = 0;
$errorCount = 0;

foreach ($files as $file) {
    $filename = basename($file);
    echo "Ejecutando: $filename ... ";
    
    try {
        $sql = file_get_contents($file);
        
        if (empty(trim($sql))) {
            echo "⚠ SKIP (archivo vacío)\n";
            continue;
        }
        
        // Ejecutar SQL
        $pdo->exec($sql);
        
        echo "✓ OK\n";
        $successCount++;
    } catch (PDOException $e) {
        // Ignorar errores de "tabla ya existe" si es la primera vez
        if (strpos($e->getMessage(), 'already exists') !== false) {
            echo "⚠ SKIP (tabla ya existe)\n";
            $successCount++;
        } else {
            echo "✗ ERROR\n";
            echo "  " . $e->getMessage() . "\n";
            $errorCount++;
        }
    }
}

echo "\n";
echo "════════════════════════════════════════\n";
echo "Resumen:\n";
echo "  ✓ Exitosas: $successCount\n";
if ($errorCount > 0) {
    echo "  ✗ Errores: $errorCount\n";
}
echo "════════════════════════════════════════\n";

if ($errorCount > 0) {
    exit(1);
}

echo "\n✓ Todas las migraciones se ejecutaron correctamente\n";

