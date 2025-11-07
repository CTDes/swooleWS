# Showdown Service

Microservicio Node.js para manejar encuentros y batallas Pokémon usando `@pkmn/sim` y `@pkmn/dex`.

## Descripción

Este microservicio proporciona endpoints REST para:
- Obtener datos de encuentros de Pokémon por location-area (similar a PokeAPI)
- En el futuro: simular batallas usando `@pkmn/sim`

## Estructura

```
showdown-service/
├── src/
│   ├── server.js              # Servidor Express principal
│   ├── routes/
│   │   └── encounter.js        # Rutas de encuentros
│   └── services/
│       └── EncounterService.js # Lógica de encuentros
├── config/
│   └── encounters.json        # Datos de location-areas y encuentros
├── package.json
├── Dockerfile
└── README.md
```

## Endpoints

### GET /health
Health check del servicio.

**Response:**
```json
{
  "status": "ok",
  "service": "showdown-service",
  "version": "1.0.0"
}
```

### GET /api/v2/location-area/{areaName}/
Obtiene datos de encuentros para una location-area específica.

**Parámetros:**
- `areaName` (path): Nombre de la location-area (ej: `kanto-route-1-area`)

**Response:**
```json
{
  "id": 296,
  "name": "kanto-route-1-area",
  "location": {
    "name": "kanto-route-1",
    "url": "https://pokeapi.co/api/v2/location/1/"
  },
  "pokemon_encounters": [
    {
      "pokemon": {
        "name": "pidgey",
        "url": "https://pokeapi.co/api/v2/pokemon/16/"
      },
      "version_details": [
        {
          "version": {
            "name": "firered",
            "url": "https://pokeapi.co/api/v2/version/10/"
          },
          "max_chance": 50,
          "encounter_details": [
            {
              "min_level": 2,
              "max_level": 5,
              "chance": 50,
              "method": {
                "name": "walk",
                "url": "https://pokeapi.co/api/v2/encounter-method/1/"
              }
            }
          ]
        }
      ]
    }
  ]
}
```

## Configuración

### Variables de entorno

- `PORT`: Puerto del servidor (default: 3000)
- `LOG_LEVEL`: Nivel de logging (default: 'info')

### Archivo de configuración

Los datos de encuentros se definen en `config/encounters.json`. Cada location-area contiene:
- `id`: ID numérico de la location-area
- `location`: Información de la ubicación
- `pokemon_encounters`: Array de Pokémon que pueden aparecer con sus probabilidades

## Desarrollo

### Instalar dependencias
```bash
npm install
```

### Ejecutar en desarrollo
```bash
npm run dev
```

### Ejecutar en producción
```bash
npm start
```

## Docker

El servicio se ejecuta en un contenedor Docker. Para construir la imagen:

```bash
docker build -t swoolews-showdown-service ./showdown-service
```

O usando docker-compose desde la raíz del proyecto:

```bash
docker-compose up showdown-service
```

## Integración con Swoole

El servicio PHP (Swoole) se comunica con este microservicio mediante HTTP REST. La URL del servicio se configura mediante la variable de entorno `SHOWDOWN_SERVICE_URL` (default: `http://showdown-service:3000`).

El servicio PHP cachea las respuestas en Redis para mejorar el rendimiento.

