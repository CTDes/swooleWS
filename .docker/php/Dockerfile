FROM php:8.2-fpm

# Instalar dependencias del sistema
RUN apt-get update && apt-get install -y \
    git \
    curl \
    libonig-dev \
    libxml2-dev \
    libzip-dev \
    zlib1g-dev \
    zip \
    unzip \
    && docker-php-ext-install -j$(nproc) pdo_mysql mbstring exif pcntl zip \
    && apt-get clean \
    && rm -rf /var/lib/apt/lists/*

# Instalar Swoole con soporte para zlib (necesario para websocket_compression)
# zlib1g-dev ya está instalado arriba, Swoole lo detectará automáticamente
# Responder "no" a todas las opciones para mantener la instalación mínima
RUN printf "no\nno\nno\nno\nno\nno\nno\nno\nno\nno\nno\nno\nno\nno\nno\n" | pecl install swoole \
    && docker-php-ext-enable swoole

# Instalar Redis extension
RUN pecl install redis \
    && docker-php-ext-enable redis

# Instalar Composer
COPY --from=composer:latest /usr/bin/composer /usr/bin/composer

# Configurar directorio de trabajo
WORKDIR /var/www/html

# Copiar archivos de composer primero (para cache de Docker)
COPY composer.json ./

# Instalar dependencias de composer
# Para desarrollo, instalamos todas las dependencias (incluyendo dev)
RUN composer install --optimize-autoloader --no-interaction --no-scripts

# Copiar entrypoint primero
COPY .docker/entrypoint.sh /usr/local/bin/entrypoint.sh
RUN chmod +x /usr/local/bin/entrypoint.sh

# Copiar resto de archivos
COPY . .

# Permisos
RUN chown -R www-data:www-data /var/www/html \
    && chmod -R 755 /var/www/html

EXPOSE 9501 8080

ENTRYPOINT ["/usr/local/bin/entrypoint.sh"]
CMD ["php", "src/Server.php"]

