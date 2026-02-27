# Ejemplos de cURL para API de Mapas

Esta guía contiene comandos curl listos para usar en Postman o terminal para probar los endpoints de mapas.

## 📋 Paso 1: Obtener Token JWT

### Opción A: Login (si ya tienes usuario)

```bash
curl -X POST http://localhost:8080/api/auth/login \
  -H "Content-Type: application/json" \
  -d '{
    "username": "testplayer",
    "password": "password123"
  }'
```

**Respuesta esperada:**
```json
{
  "success": true,
  "message": "Login successful",
  "data": {
    "playerId": "uuid-del-jugador",
    "username": "testplayer",
    "token": "eyJ0eXAiOiJKV1QiLCJhbGciOiJIUzI1NiJ9...",
    "expiresIn": 86400
  }
}
```

**Guarda el token de la respuesta:**
```bash
# Ejemplo (ajusta el token real):
export TOKEN="eyJ0eXAiOiJKV1QiLCJhbGciOiJIUzI1NiJ9.eyJwbGF5ZXJJZCI6InRlc3RwbGF5ZXIiLCJqdGkiOiI2NzRmNWIxMjM0NTYiLCJpYXQiOjE2OTkxMjM0NTYsImV4cCI6MTY5OTIwOTg1Nn0.example_signature"
```

### Opción B: Registro + Login

```bash
# 1. Registrar nuevo usuario
curl -X POST http://localhost:8080/api/auth/register \
  -H "Content-Type: application/json" \
  -d '{
    "username": "testplayer",
    "password": "password123",
    "email": "test@example.com"
  }'

# 2. Luego hacer login (usa el mismo comando de Opción A)
```

### Opción C: Generar token de prueba (sin BD)

```bash
# Desde la raíz del proyecto
php scripts/generate-test-token.php

# O con playerId específico
php scripts/generate-test-token.php "test_player_123"
```

**Copia el token que aparece en la salida y úsalo en los siguientes comandos.**

---

## 📋 Paso 2: Probar Endpoints de Mapas

### GET /api/maps/list

Lista todos los mapas disponibles con sus versiones.

```bash
curl -X GET http://localhost:8080/api/maps/list \
  -H "Authorization: Bearer $TOKEN" \
  -H "Content-Type: application/json"
```

**Con token hardcodeado:**
```bash
curl -X GET http://localhost:8080/api/maps/list \
  -H "Authorization: Bearer eyJ0eXAiOiJKV1QiLCJhbGciOiJIUzI1NiJ9.PEGA_TU_TOKEN_AQUI" \
  -H "Content-Type: application/json"
```

**Respuesta esperada:**
```json
{
  "maps": [
    {
      "name": "route1_csv",
      "version": "1.10",
      "filename": "route1_csv.json"
    },
    {
      "name": "pallet_town_csv",
      "version": "1.10",
      "filename": "pallet_town_csv.json"
    }
  ]
}
```

---

### GET /api/maps/{mapName}

Descarga el JSON completo de un mapa específico.

#### Opción 1: Con nombre completo (incluye sufijo _csv)

```bash
curl -X GET "http://localhost:8080/api/maps/route1_csv" \
  -H "Authorization: Bearer $TOKEN" \
  -H "Content-Type: application/json"
```

#### Opción 2: Sin sufijo (se normaliza automáticamente)

```bash
curl -X GET "http://localhost:8080/api/maps/route1" \
  -H "Authorization: Bearer $TOKEN" \
  -H "Content-Type: application/json"
```

#### Opción 3: Con extensión .json (también funciona)

```bash
curl -X GET "http://localhost:8080/api/maps/route1.json" \
  -H "Authorization: Bearer $TOKEN" \
  -H "Content-Type: application/json"
```

**Todos los comandos anteriores deberían devolver el mismo resultado** (el JSON completo del mapa `route1_csv.json`).

**Respuesta esperada:**
```json
{
  "compressionlevel": -1,
  "height": 40,
  "infinite": false,
  "layers": [...],
  "nextlayerid": 8,
  "nextobjectid": 1,
  "orientation": "orthogonal",
  "properties": [...],
  "renderorder": "right-down",
  "tiledversion": "1.11.2",
  "tileheight": 16,
  "tilesets": [...],
  "tilewidth": 16,
  "type": "map",
  "version": "1.10",
  "width": 48
}
```

---

### GET /api/maps/pallet_town

Descargar otro mapa (pallet_town):

```bash
curl -X GET "http://localhost:8080/api/maps/pallet_town" \
  -H "Authorization: Bearer $TOKEN" \
  -H "Content-Type: application/json"
```

O con nombre completo:

```bash
curl -X GET "http://localhost:8080/api/maps/pallet_town_csv" \
  -H "Authorization: Bearer $TOKEN" \
  -H "Content-Type: application/json"
```

---

## 🔍 Ejemplos de Errores

### Error 401: Token inválido o faltante

```bash
# Sin token
curl -X GET http://localhost:8080/api/maps/list

# Respuesta:
# {
#   "error": "Unauthorized",
#   "message": "Invalid or missing authentication token"
# }
```

### Error 404: Mapa no encontrado

```bash
curl -X GET "http://localhost:8080/api/maps/mapa_inexistente" \
  -H "Authorization: Bearer $TOKEN"

# Respuesta:
# {
#   "error": "Map not found",
#   "message": "Map 'mapa_inexistente' does not exist"
# }
```

---

## 📝 Ejemplo Completo en un Script

Puedes crear un script `test-maps-api.sh`:

```bash
#!/bin/bash

# URL base
BASE_URL="http://localhost:8080"

# 1. Login (ajusta credenciales)
echo "=== Login ==="
LOGIN_RESPONSE=$(curl -s -X POST "$BASE_URL/api/auth/login" \
  -H "Content-Type: application/json" \
  -d '{
    "username": "testplayer",
    "password": "password123"
  }')

echo "$LOGIN_RESPONSE" | jq '.'

# Extraer token (requiere jq)
TOKEN=$(echo "$LOGIN_RESPONSE" | jq -r '.data.token // empty')

if [ -z "$TOKEN" ]; then
  echo "❌ Error: No se pudo obtener token"
  exit 1
fi

echo ""
echo "✅ Token obtenido: ${TOKEN:0:50}..."
echo ""

# 2. Listar mapas
echo "=== Listar Mapas ==="
curl -s -X GET "$BASE_URL/api/maps/list" \
  -H "Authorization: Bearer $TOKEN" \
  -H "Content-Type: application/json" | jq '.'

echo ""

# 3. Descargar mapa específico
echo "=== Descargar Mapa route1 ==="
curl -s -X GET "$BASE_URL/api/maps/route1" \
  -H "Authorization: Bearer $TOKEN" \
  -H "Content-Type: application/json" | jq '.version, .width, .height'

echo ""
echo "✅ Pruebas completadas"
```

---

## 📦 Probar Assets Estáticos (Tilesets)

### GET /assets/tiles/{filename}

Descargar archivos PNG o TSX de tilesets.

**Ejemplo: Descargar imagen PNG**
```bash
curl --location 'http://localhost:8080/assets/tiles/Path0.png' \
--header 'Authorization: Bearer YOUR_TOKEN' \
--output Path0.png
```

**Ejemplo: Descargar archivo TSX**
```bash
curl --location 'http://localhost:8080/assets/tiles/Path0.tsx' \
--header 'Authorization: Bearer YOUR_TOKEN'
```

**Con token en variable:**
```bash
TOKEN="tu-token-jwt-aqui"

# Descargar PNG
curl --location "http://localhost:8080/assets/tiles/Path0.png" \
--header "Authorization: Bearer $TOKEN" \
--output Path0.png

# Descargar TSX
curl --location "http://localhost:8080/assets/tiles/Path0.tsx" \
--header "Authorization: Bearer $TOKEN"

# Listar otros assets disponibles
curl --location "http://localhost:8080/assets/tiles/Buildings1.png" \
--header "Authorization: Bearer $TOKEN" \
--output Buildings1.png
```

**Verificar que el contenido es correcto:**
```bash
# Para PNG, verificar que es una imagen válida
file Path0.png
# Debería mostrar: Path0.png: PNG image data, ...

# Para TSX, ver el contenido XML
curl --location "http://localhost:8080/assets/tiles/Path0.tsx" \
--header "Authorization: Bearer $TOKEN" | head -20
```

**Respuesta esperada para PNG:**
- Status: 200 OK
- Content-Type: image/png
- Body: Contenido binario de la imagen

**Respuesta esperada para TSX:**
- Status: 200 OK
- Content-Type: text/xml
- Body: XML con rutas normalizadas a `/assets/tiles/...`

**Error 401 (sin token):**
```bash
curl --location 'http://localhost:8080/assets/tiles/Path0.png'
# Respuesta: {"error":"Unauthorized","message":"Invalid or missing authentication token"}
```

**Error 404 (archivo no existe):**
```bash
curl --location 'http://localhost:8080/assets/tiles/archivo_inexistente.png' \
--header 'Authorization: Bearer YOUR_TOKEN'
# Respuesta: {"error":"Asset not found","message":"Asset 'archivo_inexistente.png' does not exist"}
```

---

## 🧪 Para Postman

### Configurar Variables de Entorno

1. En Postman, crea un nuevo Environment
2. Agrega variables:
   - `base_url`: `http://localhost:8080`
   - `token`: (se actualiza automáticamente después del login)

### Request 1: Login

- **Method:** POST
- **URL:** `{{base_url}}/api/auth/login`
- **Body (raw JSON):**
```json
{
  "username": "testplayer",
  "password": "password123"
}
```

- **Tests tab (para guardar token automáticamente):**
```javascript
if (pm.response.code === 200) {
    const response = pm.response.json();
    if (response.data && response.data.token) {
        pm.environment.set("token", response.data.token);
        pm.environment.set("playerId", response.data.playerId);
        console.log("Token guardado:", response.data.token);
    }
}
```

### Request 2: Listar Mapas

- **Method:** GET
- **URL:** `{{base_url}}/api/maps/list`
- **Headers:**
  - `Authorization`: `Bearer {{token}}`
  - `Content-Type`: `application/json`

### Request 3: Descargar Mapa

- **Method:** GET
- **URL:** `{{base_url}}/api/maps/route1`
- **Headers:**
  - `Authorization`: `Bearer {{token}}`
  - `Content-Type`: `application/json`

---

## 🔧 Notas

- **Puerto por defecto:** 8080 (HTTP) y 9501 (WebSocket)
- **Normalización:** El servidor acepta nombres con o sin sufijo `_csv`
  - `route1` → busca `route1_csv.json`
  - `route1_csv` → busca `route1_csv.json`
  - `route1.json` → busca `route1_csv.json`
- **Versión:** La versión se obtiene del campo `version` en el JSON del mapa Tiled
- **Autenticación:** Todos los endpoints requieren `Authorization: Bearer {token}`

---

## ✅ Checklist de Pruebas

- [ ] Login exitoso y obtener token
- [ ] GET /api/maps/list devuelve lista de mapas
- [ ] GET /api/maps/route1 descarga el mapa (nombre sin sufijo)
- [ ] GET /api/maps/route1_csv descarga el mapa (nombre con sufijo)
- [ ] GET /api/maps/pallet_town descarga otro mapa
- [ ] Error 401 sin token
- [ ] Error 404 con mapa inexistente
- [ ] Validar que la versión en `/list` coincide con `/mapName`

