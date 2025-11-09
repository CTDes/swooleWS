# Sprites Service

Microservicio Node.js para servir sprites de Pokémon desde el repositorio oficial de Smogon/Pokémon Showdown.

## Responsabilidades

Este microservicio **solo sirve archivos estáticos** (PNG/GIF). No incluye:
- ❌ Lógica de negocio
- ❌ Procesamiento de imágenes
- ❌ Base de datos
- ❌ Autenticación

## Configuración

### Variables de Entorno

- `PORT`: Puerto del servidor (default: 3001)
- `SPRITES_DIR`: Ruta al directorio de sprites (default: `./sprites`)
- `LOG_LEVEL`: Nivel de logging (default: `info`)

### Setup del Repositorio de Sprites

**IMPORTANTE:** `@pkmn/img` genera URLs que apuntan a los sprites compilados del CDN de Pokémon Showdown (`https://play.pokemonshowdown.com/sprites/`), NO al repositorio fuente de Smogon.

El repositorio `smogon/sprites` es el repo fuente que requiere compilación (tup, ImageMagick, etc.). Para usar `@pkmn/img`, necesitas los sprites compilados.

**Opción 1: Descargar sprites compilados (Recomendado)**

```bash
cd sprites-service
./download-sprites.sh
```

Este script descarga los sprites compilados desde el CDN de Pokémon Showdown a la estructura que `@pkmn/img` espera:
- `/sprites/gen1/` - Sprites de Pokémon Gen 1
- `/sprites/gen2/` - Sprites de Pokémon Gen 2
- `/sprites/gen5/rattata.png` - Ejemplo de sprite
- etc.

**Opción 2: Compilar el repositorio fuente (Avanzado)**

Si prefieres compilar desde el repo fuente:
```bash
cd sprites-service
git clone https://github.com/smogon/sprites.git sprites-source
cd sprites-source
# Seguir instrucciones del README para compilar con tup
```

## Uso

### Desarrollo Local

```bash
npm install
npm run dev
```

### Producción

```bash
npm start
```

### Docker

```bash
docker build -t sprites-service .
docker run -p 3001:3001 -v /path/to/sprites:/app/sprites sprites-service
```

## Endpoints

### GET /health
Health check del servicio.

### GET /sprites/*
Sirve archivos estáticos desde el directorio de sprites.

Ejemplo:
- `GET /sprites/data/pokemon/gen8/pikachu.png`
- `GET /sprites/data/trainers/red.png`

### GET /api/check/:path
Verifica si un sprite existe.

Ejemplo:
- `GET /api/check/data/pokemon/gen8/pikachu.png`

## Integración con Phaser

El cliente Phaser puede usar `@pkmn/img` para generar URLs y cargarlas desde este servicio:

```javascript
import { PokemonImage } from '@pkmn/img';

const spriteUrl = PokemonImage.url('pikachu', { gen: 8 });
// Genera: /sprites/data/pokemon/gen8/pikachu.png
```

## Notas

- Los archivos se sirven con caché de 1 año (los sprites no cambian frecuentemente)
- El servicio valida paths para prevenir path traversal attacks
- CORS está habilitado para permitir requests desde el cliente Phaser

