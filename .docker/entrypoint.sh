#!/bin/bash
set -e

# Verificar que las dependencias estén instaladas
if [ ! -d "vendor" ] || [ ! -f "vendor/autoload.php" ]; then
    echo "Installing Composer dependencies..."
    composer install --optimize-autoloader --no-interaction
fi

# Regenerar autoloader por si acaso
if [ -d "vendor" ]; then
    echo "Regenerating autoloader..."
    composer dump-autoload --optimize --no-interaction || true
fi

# Ejecutar el comando original
exec "$@"

