# Comandos WebSocket - Guía de Testing

Este documento describe todos los comandos WebSocket que puedes probar en el servidor.

## 🔌 Conexión

### Conectar al servidor
```bash
ws://localhost:9501
```

Al conectar, recibirás un mensaje de bienvenida:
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

## 📨 Mensajes del Cliente al Servidor

### 1. PING (Heartbeat)
**No requiere autenticación**

```json
{
  "type": "PING",
  "payload": {}
}
```

**Respuesta:**
```json
{
  "type": "PONG",
  "payload": {
    "timestamp": 1699123456
  }
}
```

---

### 2. CONNECT (Autenticación)
**No requiere autenticación previa**

```json
{
  "type": "CONNECT",
  "payload": {
    "sessionToken": "eyJ0eXAiOiJKV1QiLCJhbGciOiJIUzI1NiJ9..."
  }
}
```

**Respuesta exitosa:**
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
      "players": ["player123", "player456"]
    }
  }
}
```

**Respuestas de error:**
```json
{
  "type": "ERROR",
  "payload": {
    "code": "INVALID_CONNECT",
    "message": "sessionToken is required"
  }
}
```

```json
{
  "type": "ERROR",
  "payload": {
    "code": "AUTHENTICATION_FAILED",
    "message": "Invalid or expired token"
  }
}
```

---

### 3. MOVE (Movimiento)
**Requiere autenticación**

```json
{
  "type": "MOVE",
  "payload": {
    "direction": "up",
    "tileX": 5,
    "tileY": 4
  }
}
```

**Campos:**
- `direction`: `"up"`, `"down"`, `"left"`, `"right"` (opcional)
- `tileX`: Coordenada X del tile destino (requerido)
- `tileY`: Coordenada Y del tile destino (requerido)

**Respuesta exitosa:**
```json
{
  "type": "MOVE_CONFIRMED",
  "payload": {
    "position": {
      "tileX": 5,
      "tileY": 4
    },
    "facing": "up"
  }
}
```

**Respuestas de error:**
```json
{
  "type": "ERROR",
  "payload": {
    "code": "RATE_LIMIT_EXCEEDED",
    "message": "Too many move requests"
  }
}
```

```json
{
  "type": "ERROR",
  "payload": {
    "code": "INVALID_MOVEMENT",
    "message": "Cannot move to that position (collision or invalid distance)"
  }
}
```

---

### 4. CHAT_MESSAGE (Mensaje de Chat)
**Requiere autenticación**

```json
{
  "type": "CHAT_MESSAGE",
  "payload": {
    "message": "¡Hola a todos!"
  }
}
```

**Respuesta:**
No hay respuesta directa, pero el mensaje se broadcast a todos los jugadores en la misma sala.

**Respuestas de error:**
```json
{
  "type": "ERROR",
  "payload": {
    "code": "RATE_LIMIT_EXCEEDED",
    "message": "Too many chat messages"
  }
}
```

---

### 5. CHANGE_MAP (Cambio de Mapa)
**Requiere autenticación** - ⚠️ **No implementado aún**

```json
{
  "type": "CHANGE_MAP",
  "payload": {
    "mapId": "route2"
  }
}
```

**Respuesta:**
```json
{
  "type": "ERROR",
  "payload": {
    "code": "NOT_IMPLEMENTED",
    "message": "Change map not implemented yet"
  }
}
```

---

### 6. BATTLE_ACTION (Acción de Batalla)
**Requiere autenticación** - ⚠️ **No implementado aún**

```json
{
  "type": "BATTLE_ACTION",
  "payload": {
    "action": "attack",
    "targetId": "enemy123"
  }
}
```

**Respuesta:**
```json
{
  "type": "ERROR",
  "payload": {
    "code": "NOT_IMPLEMENTED",
    "message": "Battle actions not implemented yet"
  }
}
```

---

## 📬 Mensajes del Servidor al Cliente

### PLAYER_JOINED
Se envía a todos los jugadores en la sala cuando un nuevo jugador se conecta.

```json
{
  "type": "PLAYER_JOINED",
  "payload": {
    "playerId": "player789",
    "username": "Player_789",
    "position": {
      "tileX": 10,
      "tileY": 15
    }
  }
}
```

---

### PLAYER_MOVED
Se envía a todos los jugadores en la sala cuando un jugador se mueve.

```json
{
  "type": "PLAYER_MOVED",
  "payload": {
    "playerId": "player123",
    "position": {
      "tileX": 6,
      "tileY": 5
    },
    "facing": "right"
  }
}
```

---

### PLAYER_LEFT
Se envía a todos los jugadores en la sala cuando un jugador se desconecta.

```json
{
  "type": "PLAYER_LEFT",
  "payload": {
    "playerId": "player456"
  }
}
```

---

### CHAT_MESSAGE_RECEIVED
Se envía a todos los jugadores en la sala cuando alguien envía un mensaje de chat.

```json
{
  "type": "CHAT_MESSAGE_RECEIVED",
  "payload": {
    "playerId": "player123",
    "username": "Player_123",
    "message": "¡Hola a todos!",
    "timestamp": 1699123456
  }
}
```

---

## 🔧 Testing con Postman

### 1. Conectar
1. Abre Postman
2. Crea una nueva WebSocket request
3. URL: `ws://localhost:9501`
4. Click en "Connect"

### 2. Enviar PING
```json
{
  "type": "PING",
  "payload": {}
}
```

### 3. Obtener Token (para testing)
Para obtener un token válido, necesitas usar el `AuthService`. Por ahora, puedes generar un token temporalmente o usar un token de prueba.

**Nota:** Para producción, necesitarás un endpoint HTTP REST para login/registro que genere tokens.

### 4. Conectar con Token
```json
{
  "type": "CONNECT",
  "payload": {
    "sessionToken": "TU_TOKEN_AQUI"
  }
}
```

### 5. Mover Jugador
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

### 6. Enviar Mensaje de Chat
```json
{
  "type": "CHAT_MESSAGE",
  "payload": {
    "message": "¡Hola desde Postman!"
  }
}
```

---

## ⚠️ Rate Limiting

- **Movimientos**: Máximo 10 por segundo
- **Chat**: Máximo 10 mensajes por minuto

Si excedes el límite, recibirás:
```json
{
  "type": "ERROR",
  "payload": {
    "code": "RATE_LIMIT_EXCEEDED",
    "message": "Too many move requests"
  }
}
```

---

## 🗺️ Validación de Movimiento

El servidor valida:
1. **Distancia**: Máximo 1 tile en cualquier dirección (Manhattan distance)
2. **Colisiones**: El tile destino debe ser walkable según el mapa Tiled
3. **Mapa**: El jugador debe estar en un mapa válido

Si el movimiento es inválido, recibirás:
```json
{
  "type": "ERROR",
  "payload": {
    "code": "INVALID_MOVEMENT",
    "message": "Cannot move to that position (collision or invalid distance)"
  }
}
```

---

## 📝 Notas

- Todos los mensajes deben ser JSON válidos
- El campo `type` es requerido en todos los mensajes
- El campo `payload` es opcional pero recomendado (usar `{}` si está vacío)
- Los mensajes que requieren autenticación fallarán si no has enviado `CONNECT` primero
- El servidor responde con mensajes `ERROR` cuando algo falla

