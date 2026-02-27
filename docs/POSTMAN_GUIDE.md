# Guía de Postman para WebSocket

Esta guía te explica paso a paso cómo usar Postman para probar el servidor WebSocket con autenticación.

---

## 📋 Paso 1: Generar un Token JWT

### Opción A: Desde el contenedor Docker

```bash
# Generar token con playerId aleatorio
docker-compose exec app php scripts/generate-test-token.php

# Generar token con playerId específico
docker-compose exec app php scripts/generate-test-token.php "player123"
```

**Ejemplo de salida:**
```
Token generado para playerId: player123
Token: eyJ0eXAiOiJKV1QiLCJhbGciOiJIUzI1NiJ9.eyJwbGF5ZXJJZCI6InBsYXllcjEyMyIsIm...

{
  "type": "CONNECT",
  "payload": {
    "sessionToken": "eyJ0eXAiOiJKV1QiLCJhbGciOiJIUzI1NiJ9..."
  }
}

Token expira en: 2025-11-06 16:45:11
```

### Opción B: Desde tu máquina local (si tienes PHP instalado)

```bash
cd /Users/xals/SwooleWS
php scripts/generate-test-token.php
```

**Copia el token que aparece en la salida.**

---

## 📋 Paso 2: Abrir Postman y Crear Conexión WebSocket

1. **Abre Postman**
2. **Crea una nueva petición:**
   - Click en "New" → "WebSocket Request"
   - O usa el botón "+" y selecciona "WebSocket"
3. **Ingresa la URL:**
   ```
   ws://localhost:9501
   ```
4. **Click en "Connect"**

---

## 📋 Paso 3: Verificar Mensaje de Bienvenida

Al conectar, deberías ver inmediatamente un mensaje del servidor:

```json
{
  "type": "INFO",
  "payload": {
    "message": "Connected to server. Please send CONNECT message with token.",
    "version": "1.0.0"
  }
}
```

---

## 📋 Paso 4: Enviar Mensaje CONNECT con Token

1. **En el campo de mensaje** (donde dice "Message"), ingresa:

```json
{
  "type": "CONNECT",
  "payload": {
    "sessionToken": "PEGA_AQUI_EL_TOKEN_QUE_GENERASTE"
  }
}
```

**Ejemplo completo:**
```json
{
  "type": "CONNECT",
  "payload": {
    "sessionToken": "eyJ0eXAiOiJKV1QiLCJhbGciOiJIUzI1NiJ9.eyJwbGF5ZXJJZCI6InBsYXllcjEyMyIsImppdCI6IjY3NGY1YjEyMzQ1NiIsImlhdCI6MTY5OTEyMzQ1NiwiZXhwIjoxNjk5MjA5ODU2fQ.example_signature"
  }
}
```

2. **Click en "Send"**

---

## 📋 Paso 5: Verificar Respuesta CONNECTED

Si el token es válido, recibirás:

```json
{
  "type": "CONNECTED",
  "payload": {
    "playerId": "player123",
    "currentMap": "route1",
    "position": {
      "tileX": 5,
      "tileY": 5
    },
    "roomState": {
      "players": ["player123"]
    }
  }
}
```

✅ **¡Ya estás autenticado!** Ahora puedes enviar otros mensajes.

---

## 📋 Paso 6: Probar Otros Comandos

### PING (Heartbeat)
```json
{
  "type": "PING",
  "payload": {}
}
```

### MOVE (Movimiento)
```json
{
  "type": "MOVE",
  "payload": {
    "direction": "right",
    "tileX": 6,
    "tileY": 5
  }
}
```

### CHAT_MESSAGE
```json
{
  "type": "CHAT_MESSAGE",
  "payload": {
    "message": "¡Hola desde Postman!"
  }
}
```

---

## 💡 Tips y Trucos

### 1. Guardar Token en Variables de Postman

Para no tener que copiar/pegar el token cada vez:

1. **Crea una variable de entorno:**
   - Click en "Environments" (izquierda)
   - Click en "Create Environment"
   - Nombre: "SwooleWS Local"
   - Agrega variable: `token` (valor: tu token)
   - Click "Save"

2. **Usa la variable en el mensaje:**
```json
{
  "type": "CONNECT",
  "payload": {
    "sessionToken": "{{token}}"
  }
}
```

3. **Selecciona el entorno** antes de conectarte (dropdown arriba a la derecha)

### 2. Crear una Colección de Postman

1. **Crea una colección:**
   - Click en "Collections" → "New Collection"
   - Nombre: "SwooleWS WebSocket"

2. **Guarda tus mensajes:**
   - Después de enviar un mensaje, puedes guardarlo como ejemplo
   - Útil para tener templates de todos los comandos

### 3. Script Pre-request para Generar Token Automáticamente

Puedes crear un script en Postman que genere tokens automáticamente:

1. **En la pestaña "Pre-request Script"** de tu WebSocket request:
```javascript
// Generar playerId único
const playerId = pm.environment.get("playerId") || "test_" + Date.now();
pm.environment.set("playerId", playerId);

// Nota: Para generar el token real, necesitarías ejecutar el script PHP
// o implementar la generación de JWT en JavaScript
```

**Nota:** Para generar tokens reales en Postman, necesitarías usar una librería JS de JWT o hacer una petición HTTP previa a un endpoint que genere tokens.

---

## 🔧 Generar Token Automáticamente (Avanzado)

Si quieres automatizar la generación de tokens, puedes crear un endpoint HTTP REST temporal:

### 1. Crear endpoint temporal de testing

Crea un archivo `public/test-token.php`:

```php
<?php
require_once __DIR__ . '/../vendor/autoload.php';

use Firebase\JWT\JWT;

header('Content-Type: application/json');

$playerId = $_GET['playerId'] ?? 'test_' . uniqid();
$secret = $_ENV['JWT_SECRET'] ?? 'default-secret-change-in-production';
$expiration = (int)($_ENV['JWT_EXPIRATION'] ?? 86400);

$payload = [
    'playerId' => $playerId,
    'jti' => uniqid('', true),
    'iat' => time(),
    'exp' => time() + $expiration,
];

$token = JWT::encode($payload, $secret, 'HS256');

echo json_encode([
    'token' => $token,
    'playerId' => $playerId,
    'expiresAt' => date('Y-m-d H:i:s', time() + $expiration)
]);
```

### 2. Llamar desde Postman Pre-request Script

```javascript
// En Pre-request Script de tu WebSocket request
pm.sendRequest({
    url: 'http://localhost:8080/test-token.php?playerId=test_user',
    method: 'GET'
}, function (err, response) {
    if (!err) {
        const data = response.json();
        pm.environment.set("token", data.token);
        pm.environment.set("playerId", data.playerId);
        console.log("Token generado:", data.token);
    }
});
```

---

## ❌ Errores Comunes

### Error: "AUTHENTICATION_FAILED"
- **Causa:** Token inválido o expirado
- **Solución:** Genera un nuevo token

### Error: "INVALID_CONNECT"
- **Causa:** Falta el campo `sessionToken` o está vacío
- **Solución:** Verifica que el JSON tenga el formato correcto

### Error: "UNAUTHORIZED"
- **Causa:** Intentaste enviar un mensaje que requiere autenticación sin haber enviado CONNECT primero
- **Solución:** Envía CONNECT con token antes de otros mensajes

### No recibes respuestas
- **Causa:** No estás conectado o el WebSocket se cerró
- **Solución:** Verifica que estés conectado (deberías ver "Connected" en verde)

---

## 📝 Ejemplo Completo de Sesión

```
1. Conectar a ws://localhost:9501
   ↓
2. Recibir: {"type":"INFO","payload":{...}}
   ↓
3. Enviar: {"type":"CONNECT","payload":{"sessionToken":"..."}}
   ↓
4. Recibir: {"type":"CONNECTED","payload":{...}}
   ↓
5. Enviar: {"type":"MOVE","payload":{"direction":"right","tileX":6,"tileY":5}}
   ↓
6. Recibir: {"type":"MOVE_CONFIRMED","payload":{...}}
   ↓
7. Recibir: {"type":"PLAYER_MOVED","payload":{...}} (de otros jugadores)
```

---

## 🎯 Checklist Rápido

- [ ] Generar token con el script
- [ ] Copiar el token
- [ ] Abrir Postman → New WebSocket Request
- [ ] Conectar a `ws://localhost:9501`
- [ ] Recibir mensaje INFO
- [ ] Enviar CONNECT con token
- [ ] Recibir CONNECTED
- [ ] ¡Listo para probar otros comandos!

---

¿Necesitas ayuda con algo más específico de Postman?

