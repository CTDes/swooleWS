# Configuración del Servicio de Sprites

Este documento explica cómo configurar y usar el microservicio de sprites de Pokémon.

## 📋 Resumen

El microservicio `sprites-service` sirve archivos estáticos de sprites de Pokémon desde el repositorio oficial de Smogon/Pokémon Showdown. Es un servicio simple que solo sirve archivos PNG/GIF sin lógica de negocio adicional.

## 🚀 Setup Inicial

### 1. Clonar el Repositorio de Sprites

El servicio necesita tener acceso al repositorio de sprites de Smogon. Para configurarlo:

```bash
cd sprites-service
git clone https://github.com/smogon/sprites.git sprites
```

**Nota:** El repositorio es grande (varios GB). Asegúrate de tener suficiente espacio en disco.

### 2. Estructura del Repositorio

Después de ejecutar `download-sprites.sh`, la estructura será:

```
sprites-service/sprites/
├── gen1/          # Sprites de Pokémon Gen 1 (158 sprites)
├── gen2/          # Sprites de Pokémon Gen 2 (278 sprites)
├── gen3/          # Sprites de Pokémon Gen 3 (423 sprites)
├── gen4/          # Sprites de Pokémon Gen 4 (683 sprites)
├── gen5/          # Sprites de Pokémon Gen 5 (1642 sprites)
│   ├── rattata.png
│   ├── pikachu.png
│   └── ...
├── gen6/          # Sprites de Pokémon Gen 6
├── gen7/          # Sprites de Pokémon Gen 7
├── gen8/          # Sprites de Pokémon Gen 8
└── gen9/          # Sprites de Pokémon Gen 9
```

Esta estructura coincide con lo que `@pkmn/img` espera.

### 3. Iniciar el Servicio

#### Desarrollo Local

```bash
cd sprites-service
npm install
npm run dev
```

El servicio estará disponible en `http://localhost:3001`

#### Docker

```bash
docker-compose up sprites-service
```

O iniciar todos los servicios:

```bash
docker-compose up
```

## 🔧 Configuración

### Variables de Entorno

Puedes configurar el servicio mediante variables de entorno:

- `PORT`: Puerto del servidor (default: `3001`)
- `SPRITES_DIR`: Ruta al directorio de sprites (default: `./sprites`)
- `LOG_LEVEL`: Nivel de logging (default: `info`)

### Configuración de Recursos en PHP

Los recursos genéricos que se precargan al conectar se configuran en `config/pokemon-sprites.php`:

```php
return [
    'common' => [
        'urls' => [
            '/sprites/data/trainers/player.png',
            // ... más sprites comunes
        ],
    ],
    'spritesheets' => [
        'urls' => [
            '/sprites/data/characters/player-walk.png',
            // ... más spritesheets
        ],
    ],
    'starter_pokemon' => [
        'urls' => [
            '/sprites/data/pokemon/gen8/bulbasaur.png',
            '/sprites/data/pokemon/gen8/charmander.png',
            '/sprites/data/pokemon/gen8/squirtle.png',
        ],
    ],
    'service' => [
        'base_url' => $_ENV['SPRITES_SERVICE_URL'] ?? 'http://localhost:3001',
        'sprites_prefix' => '/sprites',
    ],
];
```

## 📡 Endpoints

### GET /health

Health check del servicio.

**Respuesta:**
```json
{
  "status": "ok",
  "service": "sprites-service",
  "version": "1.0.0",
  "spritesDir": "/app/sprites"
}
```

### GET /sprites/*

Sirve archivos estáticos desde el directorio de sprites.

**Ejemplos:**
- `GET /sprites/data/pokemon/gen8/pikachu.png`
- `GET /sprites/data/pokemon/gen9/pikachu.png`
- `GET /sprites/data/trainers/red.png`

**Headers:**
- `Content-Type`: `image/png`, `image/gif`, etc.
- `Cache-Control`: `public, max-age=31536000` (1 año)

### GET /api/check/:path

Verifica si un sprite existe.

**Ejemplo:**
```
GET /api/check/data/pokemon/gen8/pikachu.png
```

**Respuesta (existe):**
```json
{
  "exists": true,
  "path": "data/pokemon/gen8/pikachu.png",
  "url": "/sprites/data/pokemon/gen8/pikachu.png"
}
```

**Respuesta (no existe):**
```json
{
  "exists": false,
  "path": "data/pokemon/gen8/invalid.png"
}
```

## 🎮 Integración con Phaser

### Uso de @pkmn/img

El cliente Phaser puede usar `@pkmn/img` para generar URLs de sprites:

```javascript
import { PokemonImage } from '@pkmn/img';

// Generar URL para un sprite de Pokémon
const spriteUrl = PokemonImage.url('pikachu', { gen: 8 });
// Resultado: /sprites/data/pokemon/gen8/pikachu.png

// Cargar en Phaser
this.load.image('pikachu', `http://localhost:3001${spriteUrl}`);
```

### Recursos Precargados

Cuando el jugador se conecta, el servidor envía un mensaje `CONNECTED` con una lista de recursos:

```json
{
  "type": "CONNECTED",
  "payload": {
    "playerId": "player123",
    "currentMap": "3.1",
    "position": { "tileX": 6, "tileY": 8 },
    "roomState": { ... },
    "resources": {
      "common": [
        "http://localhost:3001/sprites/data/trainers/player.png"
      ],
      "spritesheets": [
        "http://localhost:3001/sprites/data/characters/player-walk.png"
      ],
      "starter_pokemon": [
        "http://localhost:3001/sprites/data/pokemon/gen8/bulbasaur.png"
      ],
      "service": {
        "base_url": "http://localhost:3001",
        "sprites_prefix": "/sprites"
      }
    }
  }
}
```

El cliente Phaser debe precargar estos recursos al recibir `CONNECTED`:

```javascript
onConnected(payload) {
  // Precargar recursos comunes
  payload.resources.common.forEach(url => {
    const key = url.split('/').pop().replace('.png', '');
    this.load.image(key, url);
  });
  
  // Precargar spritesheets
  payload.resources.spritesheets.forEach(url => {
    const key = url.split('/').pop().replace('.png', '');
    this.load.spritesheet(key, url, { frameWidth: 32, frameHeight: 32 });
  });
  
  // Iniciar carga
  this.load.start();
}
```

## 🔄 Sincronización del Repositorio

Para mantener los sprites actualizados, puedes crear un script de sincronización:

```bash
#!/bin/bash
cd sprites-service/sprites
git pull origin master
```

O configurar un cron job para actualizar automáticamente:

```bash
# Actualizar cada día a las 3 AM
0 3 * * * cd /path/to/sprites-service/sprites && git pull origin master
```

## 🐳 Docker Compose

El servicio está configurado en `docker-compose.yml`:

```yaml
sprites-service:
  build:
    context: ./sprites-service
    dockerfile: Dockerfile
  container_name: swoolews_sprites
  environment:
    - PORT=3001
    - LOG_LEVEL=info
    - SPRITES_DIR=/app/sprites
  volumes:
    - ./sprites-service/sprites:/app/sprites
  ports:
    - "3001:3001"
  networks:
    - swoolews_network
  restart: unless-stopped
```

**Nota:** El volumen monta el directorio `sprites` local, así que asegúrate de clonar el repo antes de iniciar Docker.

## 📝 Notas Importantes

1. **Tamaño del Repositorio**: El repo de sprites es grande. Asegúrate de tener suficiente espacio en disco.

2. **Caché**: Los sprites se sirven con caché de 1 año. Si actualizas sprites, los clientes pueden necesitar limpiar su caché.

3. **Path Traversal**: El servicio valida paths para prevenir ataques de path traversal.

4. **CORS**: CORS está habilitado para permitir requests desde el cliente Phaser.

5. **Sin Autenticación**: El servicio no requiere autenticación ya que solo sirve archivos estáticos públicos.

## 🐛 Troubleshooting

### El servicio no encuentra los sprites

Verifica que el directorio `sprites-service/sprites` existe y contiene el repositorio clonado:

```bash
ls -la sprites-service/sprites/data/pokemon/
```

### Los sprites no se cargan en Phaser

1. Verifica que el servicio está corriendo: `curl http://localhost:3001/health`
2. Verifica que la URL del sprite es correcta: `curl http://localhost:3001/sprites/data/pokemon/gen8/pikachu.png`
3. Revisa la consola del navegador para errores CORS o 404

### Docker no monta el volumen correctamente

Asegúrate de que el directorio `sprites-service/sprites` existe antes de iniciar Docker:

```bash
mkdir -p sprites-service/sprites
cd sprites-service
git clone https://github.com/smogon/sprites.git sprites
```

