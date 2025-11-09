# SwooleWS - Backend Multijugador para Juego Phaser

Backend multijugador en tiempo real desarrollado con Swoole para un juego estilo Pokémon.

## 🚀 Características

- ✅ Conexión WebSocket persistente
- ✅ Sincronización de posiciones en tiempo real
- ✅ Gestión de salas dinámicas (una sala por mapa)
- ✅ Sistema de batallas PvE con autoridad del servidor
- ✅ Sistema híbrido de enemigos (privados y compartidos)
- ✅ Chat por sala
- ✅ Sistema de intercambio (trade) entre jugadores
- ✅ Sistema de grupos/parties
- ✅ Autenticación JWT con lista negra en Redis
- ✅ Mapas exportados desde Tiled (JSON)

## 📋 Requisitos

- Docker y Docker Compose
- PHP 8.2+ (con Swoole 5.0+)
- MySQL 8.0+
- Redis 7.0+

## 🛠️ Instalación

1. **Clonar el repositorio**
```bash
git clone <repository-url>
cd SwooleWS
```

2. **Configurar variables de entorno**
```bash
cp .env.example .env
# Editar .env con tus configuraciones
```

3. **Levantar servicios con Docker**
```bash
docker-compose up -d
```

4. **Instalar dependencias PHP**
```bash
docker-compose exec app composer install
```

5. **Ejecutar migraciones de base de datos**
```bash
# Las migraciones se ejecutan automáticamente al iniciar MySQL
# O manualmente:
docker-compose exec app php src/Database/Migrations/run.php
```

## 🎮 Uso

### Iniciar el servidor

```bash
docker-compose up app
```

El servidor estará disponible en:
- **WebSocket**: `ws://localhost:9501`
- **HTTP REST API**: `http://localhost:8080`
- **Showdown Service**: `http://localhost:3000` (batallas Pokémon)
- **Sprites Service**: `http://localhost:3001` (sprites de Pokémon)

### Probar el servidor

Ver la [documentación de testing](./TESTING.md) para guías detalladas sobre cómo probar el servidor con Postman, wscat, y otras herramientas.

## 📁 Estructura del Proyecto

```
SwooleWS/
├── src/              # Código fuente
├── tests/            # Tests
├── maps/             # Mapas exportados de Tiled (JSON)
├── config/           # Configuraciones
├── public/           # Archivos públicos (HTTP API)
├── showdown-service/ # Microservicio Node.js para batallas Pokémon
├── sprites-service/   # Microservicio Node.js para servir sprites
└── .docker/          # Configuración Docker
```

## 📚 Documentación

- [Especificación Técnica](./MULTIPLAYER_BACKEND_SPEC.md)
- [Arquitectura e Implementación](./ARCHITECTURE_AND_IMPLEMENTATION.md)
- [Guía de Testing](./TESTING.md)
- [Sistema de Transiciones de Mapas](./MAP_TRANSITION_TRIGGERS_SPEC.md)
- [Guía de Integración Phaser](./PHASER_MAP_TRANSITIONS.md)
- [Configuración del Servicio de Sprites](./SPRITES_SERVICE_SETUP.md)

## 🧪 Testing

```bash
# Ejecutar tests unitarios
docker-compose exec app composer test

# Ejecutar tests con coverage
docker-compose exec app composer test:coverage
```

## 📝 Desarrollo

### Agregar un nuevo mapa

1. Exportar mapa desde Tiled en formato JSON
2. Guardar en `maps/{mapId}.json`
3. El servidor lo cargará automáticamente

### Estructura de mapa Tiled

Ver [ARCHITECTURE_AND_IMPLEMENTATION.md](./ARCHITECTURE_AND_IMPLEMENTATION.md) para detalles sobre el formato esperado.

### Generar transiciones de mapas

El sistema de transiciones de mapas utiliza triggers definidos en una layer "Transitions" en Tiled. Después de agregar o modificar mapas con triggers, debes ejecutar el script de generación:

```bash
# Procesar todos los mapas
docker-compose exec app php scripts/generate-map-transitions.php

# Regenerar todo (forzar actualización)
docker-compose exec app php scripts/generate-map-transitions.php --force

# Procesar solo un mapa específico
docker-compose exec app php scripts/generate-map-transitions.php --map=3.0
```

**Requisitos para triggers de transición:**
- Layer de tipo "objectgroup" con nombre "Transitions"
- Cada objeto debe tener las propiedades:
  - `destinationMap`: ID del mapa destino
  - `destinationTileID`: ID del trigger destino (para bidireccionalidad)
  - `tileID`: ID único del trigger en el mapa actual
- Máximo 4 triggers por mapa

El script valida todos los triggers y falla si encuentra errores. Ver [MAP_TRANSITION_TRIGGERS_SPEC.md](./MAP_TRANSITION_TRIGGERS_SPEC.md) para más detalles.

### Configurar el servicio de sprites

El servicio de sprites sirve archivos estáticos desde el repositorio oficial de Smogon. Para configurarlo:

```bash
# Clonar el repositorio de sprites (requiere varios GB de espacio)
cd sprites-service
./setup-sprites.sh

# O manualmente:
git clone https://github.com/smogon/sprites.git sprites
```

Luego configura los recursos genéricos en `config/pokemon-sprites.php` y reinicia el servicio:

```bash
docker-compose restart sprites-service
```

Ver [SPRITES_SERVICE_SETUP.md](./SPRITES_SERVICE_SETUP.md) para más detalles.

## 🔧 Configuración

Las principales configuraciones se encuentran en `.env`:

- `WS_PORT`: Puerto del servidor WebSocket (default: 9501)
- `HTTP_PORT`: Puerto del servidor HTTP (default: 8080)
- `MAX_PLAYERS_PER_ROOM`: Límite de jugadores por sala (default: 10)
- `JWT_SECRET`: Secreto para firmar tokens JWT

## 📄 Licencia

[Agregar licencia]

## 👥 Contribuidores

[Agregar contribuidores]

