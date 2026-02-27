# Guía de Testing - SwooleWS

Esta guía cubre diferentes formas de probar el servidor WebSocket y la API REST.

## 📋 Índice

1. [Herramientas de Testing](#herramientas-de-testing)
2. [Testing de API REST](#testing-de-api-rest)
3. [Testing de WebSocket](#testing-de-websocket)
4. [Flujos de Prueba Completos](#flujos-de-prueba-completos)
5. [Scripts de Prueba Automatizados](#scripts-de-prueba-automatizados)

---

## 1. Herramientas de Testing

### 1.1 Para API REST (HTTP)

#### Postman
- **Descarga**: https://www.postman.com/downloads/
- **Uso**: Ideal para probar endpoints REST (registro, login, etc.)
- **Colecciones**: Ver [Postman Collection](#postman-collection)

#### cURL
- **Preinstalado**: En la mayoría de sistemas Unix/Linux
- **Uso**: Línea de comandos para requests HTTP

#### Insomnia
- **Descarga**: https://insomnia.rest/
- **Alternativa**: Similar a Postman, con mejor UI en algunos casos

### 1.2 Para WebSocket

#### Postman (v10.0+)
- **Soporte**: Postman soporta WebSocket desde la versión 10.0
- **Ventaja**: Una sola herramienta para REST y WebSocket
- **Guía**: Ver [Testing con Postman](#testing-con-postman)

#### wscat
- **Instalación**: `npm install -g wscat`
- **Uso**: CLI tool para WebSocket
- **Ventaja**: Rápido y simple para pruebas rápidas

#### Insomnia
- **Soporte**: Soporta WebSocket desde versiones recientes
- **Ventaja**: UI intuitiva

#### Browser Console
- **Uso**: JavaScript nativo del navegador
- **Ventaja**: No requiere instalación adicional

#### Scripts Personalizados
- **Node.js**: Scripts personalizados con `ws` library
- **Python**: Scripts con `websocket-client`
- **PHP**: Scripts de prueba con Swoole client

---

## 2. Testing de API REST

### 2.1 Endpoints Disponibles

#### POST `/api/auth/register`
Registrar nuevo jugador

**Request:**
```json
{
  "username": "testplayer",
  "password": "password123",
  "email": "test@example.com"
}
```

**Response:**
```json
{
  "success": true,
  "playerId": "uuid",
  "message": "Registration successful"
}
```

#### POST `/api/auth/login`
Login y obtener token

**Request:**
```json
{
  "username": "testplayer",
  "password": "password123"
}
```

**Response:**
```json
{
  "success": true,
  "playerId": "uuid",
  "sessionToken": "jwt-token",
  "expiresAt": "2024-01-01T00:00:00Z"
}
```

#### GET `/api/player/profile`
Obtener perfil del jugador

**Headers:**
```
Authorization: Bearer {sessionToken}
```

**Response:**
```json
{
  "playerId": "uuid",
  "username": "testplayer",
  "level": 1,
  "experience": 0,
  "currentMap": "route1"
}
```

### 2.2 Testing con cURL

#### Registro
```bash
curl -X POST http://localhost:8080/api/auth/register \
  -H "Content-Type: application/json" \
  -d '{
    "username": "testplayer",
    "password": "password123",
    "email": "test@example.com"
  }'
```

#### Login
```bash
curl -X POST http://localhost:8080/api/auth/login \
  -H "Content-Type: application/json" \
  -d '{
    "username": "testplayer",
    "password": "password123"
  }'
```

#### Obtener Perfil
```bash
TOKEN="tu-token-jwt-aqui"
curl -X GET http://localhost:8080/api/player/profile \
  -H "Authorization: Bearer $TOKEN"
```

### 2.3 Postman Collection

Crear una colección en Postman con:

1. **Variables de entorno:**
   - `base_url`: `http://localhost:8080`
   - `token`: (se actualiza automáticamente después del login)

2. **Requests:**
   - Register
   - Login (con script para guardar token)
   - Get Profile

3. **Script en Login (Tests tab):**
```javascript
if (pm.response.code === 200) {
    const response = pm.response.json();
    if (response.sessionToken) {
        pm.environment.set("token", response.sessionToken);
        pm.environment.set("playerId", response.playerId);
    }
}
```

---

## 3. Testing de WebSocket

### 3.1 Testing con Postman

#### Configurar WebSocket en Postman

1. **Crear nueva request**
   - Click en "New" → "WebSocket Request"

2. **URL de conexión**
   ```
   ws://localhost:9501
   ```

3. **Headers (opcional)**
   ```
   Authorization: Bearer {token}
   ```

4. **Conectar**
   - Click en "Connect"
   - Deberías ver "Connected" en el panel

#### Enviar Mensajes

**Mensaje CONNECT:**
```json
{
  "type": "CONNECT",
  "payload": {
    "sessionToken": "tu-token-jwt",
    "playerId": "tu-player-id"
  }
}
```

**Mensaje MOVE:**
```json
{
  "type": "MOVE",
  "payload": {
    "direction": "up",
    "tileX": 10,
    "tileY": 11
  }
}
```

**Mensaje PING:**
```json
{
  "type": "PING",
  "payload": {}
}
```

#### Recibir Mensajes

Los mensajes del servidor aparecerán en el panel de mensajes. Ejemplos:

**CONNECTED:**
```json
{
  "type": "CONNECTED",
  "payload": {
    "playerId": "uuid",
    "currentMap": "route1",
    "position": {
      "tileX": 10,
      "tileY": 15
    },
    "roomState": {
      "players": []
    }
  }
}
```

**PLAYER_MOVED:**
```json
{
  "type": "PLAYER_MOVED",
  "payload": {
    "playerId": "uuid",
    "position": {
      "tileX": 11,
      "tileY": 15
    },
    "facing": "right"
  }
}
```

### 3.2 Testing con wscat

#### Instalación
```bash
npm install -g wscat
```

#### Conectar
```bash
wscat -c ws://localhost:9501
```

#### Enviar Mensajes
Una vez conectado, puedes escribir mensajes JSON directamente:

```json
{"type":"CONNECT","payload":{"sessionToken":"tu-token","playerId":"tu-id"}}
```

```json
{"type":"MOVE","payload":{"direction":"up","tileX":10,"tileY":11}}
```

```json
{"type":"PING","payload":{}}
```

### 3.3 Testing con Browser Console

Abrir la consola del navegador (F12) y ejecutar:

```javascript
// Conectar
const ws = new WebSocket('ws://localhost:9501');

// Event listeners
ws.onopen = () => {
    console.log('Connected');
    
    // Enviar CONNECT
    ws.send(JSON.stringify({
        type: 'CONNECT',
        payload: {
            sessionToken: 'tu-token-jwt',
            playerId: 'tu-player-id'
        }
    }));
};

ws.onmessage = (event) => {
    const message = JSON.parse(event.data);
    console.log('Received:', message);
};

ws.onerror = (error) => {
    console.error('Error:', error);
};

ws.onclose = () => {
    console.log('Disconnected');
};

// Enviar MOVE
function move(direction, tileX, tileY) {
    ws.send(JSON.stringify({
        type: 'MOVE',
        payload: { direction, tileX, tileY }
    }));
}

// Ejemplo
move('up', 10, 11);
```

### 3.4 Script de Prueba con Node.js

Crear `tests/scripts/test-websocket.js`:

```javascript
const WebSocket = require('ws');

const ws = new WebSocket('ws://localhost:9501');

ws.on('open', () => {
    console.log('✅ Connected');
    
    // CONNECT
    ws.send(JSON.stringify({
        type: 'CONNECT',
        payload: {
            sessionToken: process.argv[2] || 'your-token',
            playerId: process.argv[3] || 'your-player-id'
        }
    }));
});

ws.on('message', (data) => {
    const message = JSON.parse(data.toString());
    console.log('📨 Received:', JSON.stringify(message, null, 2));
    
    if (message.type === 'CONNECTED') {
        // Enviar MOVE después de conectar
        setTimeout(() => {
            ws.send(JSON.stringify({
                type: 'MOVE',
                payload: {
                    direction: 'up',
                    tileX: 10,
                    tileY: 11
                }
            }));
        }, 1000);
    }
});

ws.on('error', (error) => {
    console.error('❌ Error:', error);
});

ws.on('close', () => {
    console.log('🔌 Disconnected');
});

// PING cada 30 segundos
setInterval(() => {
    if (ws.readyState === WebSocket.OPEN) {
        ws.send(JSON.stringify({
            type: 'PING',
            payload: {}
        }));
    }
}, 30000);
```

**Ejecutar:**
```bash
node tests/scripts/test-websocket.js "tu-token" "tu-player-id"
```

---

## 4. Flujos de Prueba Completos

### 4.1 Flujo Completo: Registro → Login → Conexión → Movimiento

#### 1. Registrar Usuario (cURL)
```bash
curl -X POST http://localhost:8080/api/auth/register \
  -H "Content-Type: application/json" \
  -d '{
    "username": "testplayer1",
    "password": "password123",
    "email": "test1@example.com"
  }'
```

#### 2. Login (cURL)
```bash
RESPONSE=$(curl -X POST http://localhost:8080/api/auth/login \
  -H "Content-Type: application/json" \
  -d '{
    "username": "testplayer1",
    "password": "password123"
  }')

TOKEN=$(echo $RESPONSE | jq -r '.sessionToken')
PLAYER_ID=$(echo $RESPONSE | jq -r '.playerId')

echo "Token: $TOKEN"
echo "Player ID: $PLAYER_ID"
```

#### 3. Conectar WebSocket (wscat)
```bash
wscat -c ws://localhost:9501
```

Enviar:
```json
{"type":"CONNECT","payload":{"sessionToken":"TOKEN_AQUI","playerId":"PLAYER_ID_AQUI"}}
```

#### 4. Mover (mismo wscat)
```json
{"type":"MOVE","payload":{"direction":"up","tileX":10,"tileY":11}}
```

### 4.2 Flujo: Dos Jugadores Interactuando

1. **Registrar y conectar Jugador 1**
2. **Registrar y conectar Jugador 2** (en otra terminal/Postman)
3. **Jugador 1 se mueve** → Jugador 2 debería recibir `PLAYER_MOVED`
4. **Jugador 2 se mueve** → Jugador 1 debería recibir `PLAYER_MOVED`

### 4.3 Flujo: Encuentro y Batalla

1. **Conectar jugador**
2. **Moverse hasta que ocurra encuentro** (servidor envía `ENCOUNTER_TRIGGERED`)
3. **Enviar acción de batalla:**
   ```json
   {"type":"BATTLE_ACTION","payload":{"action":"attack"}}
   ```
4. **Recibir actualizaciones de batalla** (`BATTLE_UPDATE`)
5. **Recibir finalización** (`BATTLE_ENDED`)

---

## 5. Scripts de Prueba Automatizados

### 5.1 Script PHP para Testing

Crear `tests/scripts/websocket-client.php`:

```php
<?php

use Swoole\Coroutine\Http\Client;

Co\run(function () {
    $client = new Client('localhost', 9501);
    $client->upgrade('/');
    
    // CONNECT
    $connectMessage = json_encode([
        'type' => 'CONNECT',
        'payload' => [
            'sessionToken' => $argv[1] ?? 'token',
            'playerId' => $argv[2] ?? 'player-id'
        ]
    ]);
    
    $client->push($connectMessage);
    
    // Recibir mensajes
    while (true) {
        $message = $client->recv();
        if ($message) {
            $data = json_decode($message->data, true);
            echo "Received: " . json_encode($data, JSON_PRETTY_PRINT) . "\n";
            
            if ($data['type'] === 'CONNECTED') {
                // Enviar MOVE
                $moveMessage = json_encode([
                    'type' => 'MOVE',
                    'payload' => [
                        'direction' => 'up',
                        'tileX' => 10,
                        'tileY' => 11
                    ]
                ]);
                $client->push($moveMessage);
            }
        }
    }
});
```

### 5.2 Colección Postman Completa

Crear archivo `tests/postman/SwooleWS.postman_collection.json`:

```json
{
  "info": {
    "name": "SwooleWS",
    "schema": "https://schema.getpostman.com/json/collection/v2.1.0/collection.json"
  },
  "item": [
    {
      "name": "Auth",
      "item": [
        {
          "name": "Register",
          "request": {
            "method": "POST",
            "header": [{"key": "Content-Type", "value": "application/json"}],
            "body": {
              "mode": "raw",
              "raw": "{\n  \"username\": \"testplayer\",\n  \"password\": \"password123\",\n  \"email\": \"test@example.com\"\n}"
            },
            "url": {
              "raw": "{{base_url}}/api/auth/register",
              "host": ["{{base_url}}"],
              "path": ["api", "auth", "register"]
            }
          }
        },
        {
          "name": "Login",
          "event": [
            {
              "listen": "test",
              "script": {
                "exec": [
                  "if (pm.response.code === 200) {",
                  "    const response = pm.response.json();",
                  "    if (response.sessionToken) {",
                  "        pm.environment.set('token', response.sessionToken);",
                  "        pm.environment.set('playerId', response.playerId);",
                  "    }",
                  "}"
                ]
              }
            }
          ],
          "request": {
            "method": "POST",
            "header": [{"key": "Content-Type", "value": "application/json"}],
            "body": {
              "mode": "raw",
              "raw": "{\n  \"username\": \"testplayer\",\n  \"password\": \"password123\"\n}"
            },
            "url": {
              "raw": "{{base_url}}/api/auth/login",
              "host": ["{{base_url}}"],
              "path": ["api", "auth", "login"]
            }
          }
        }
      ]
    },
    {
      "name": "WebSocket",
      "item": [
        {
          "name": "Connect",
          "request": {
            "url": "ws://localhost:9501",
            "protocolProfileBehavior": {
              "enabled": true
            }
          }
        }
      ]
    }
  ],
  "variable": [
    {
      "key": "base_url",
      "value": "http://localhost:8080"
    }
  ]
}
```

---

## 6. Checklist de Pruebas

### API REST
- [ ] Registro de usuario exitoso
- [ ] Registro con usuario duplicado (error esperado)
- [ ] Login exitoso
- [ ] Login con credenciales incorrectas (error esperado)
- [ ] Obtener perfil con token válido
- [ ] Obtener perfil sin token (error esperado)
- [ ] Obtener perfil con token inválido (error esperado)

### WebSocket
- [ ] Conexión exitosa con token válido
- [ ] Conexión rechazada con token inválido
- [ ] Envío de MOVE válido
- [ ] Envío de MOVE inválido (colisión, distancia)
- [ ] Recepción de PLAYER_MOVED cuando otro jugador se mueve
- [ ] Encuentro automático durante movimiento
- [ ] Batalla completa (ataque, actualizaciones, finalización)
- [ ] Cambio de mapa
- [ ] PING/PONG heartbeat
- [ ] Reconexión después de desconexión

### Funcionalidades
- [ ] Chat por sala
- [ ] Intercambio (trade) entre dos jugadores
- [ ] Creación y gestión de grupos (parties)
- [ ] Persistencia de datos (guardar estado)

---

## 7. Troubleshooting

### Error: Connection refused
- Verificar que el servidor está corriendo: `docker-compose ps`
- Verificar puerto: `netstat -an | grep 9501`

### Error: Invalid token
- Verificar que el token no ha expirado
- Verificar que el token está en formato correcto
- Verificar que Redis está corriendo (para lista negra)

### No se reciben mensajes
- Verificar que estás en la misma sala que otros jugadores
- Verificar logs del servidor: `docker-compose logs app`

### Encuentros no ocurren
- Verificar configuración de `encounter_rate` en el mapa
- Verificar que el jugador está en posición válida
- Verificar logs del servidor

---

## 8. Recursos Adicionales

- [Documentación Swoole WebSocket](https://www.swoole.co.uk/docs/modules/swoole-websocket-server)
- [Postman WebSocket Guide](https://learning.postman.com/docs/sending-requests/websocket/)
- [wscat GitHub](https://github.com/websockets/wscat)

---

**Última actualización**: 2024

