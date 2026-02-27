# Especificación del Cliente Phaser

Este documento describe todo lo que el equipo de Phaser necesita implementar para conectarse y comunicarse con el servidor WebSocket.

---

## 📋 Índice

1. [Conexión WebSocket](#conexión-websocket)
2. [Autenticación](#autenticación)
3. [Mensajes del Cliente](#mensajes-del-cliente)
4. [Mensajes del Servidor](#mensajes-del-servidor)
5. [Manejo de Errores](#manejo-de-errores)
6. [Flujos de Juego](#flujos-de-juego)
7. [Ejemplo de Implementación](#ejemplo-de-implementación)

---

## 🔌 Conexión WebSocket

### URL del Servidor
```
ws://localhost:9501  (desarrollo)
wss://servidor.com:9501  (producción)
```

### Establecer Conexión

```javascript
const socket = new WebSocket('ws://localhost:9501');

socket.onopen = () => {
  console.log('Conectado al servidor');
  // Recibirás un mensaje INFO automáticamente
};

socket.onmessage = (event) => {
  const message = JSON.parse(event.data);
  handleServerMessage(message);
};

socket.onerror = (error) => {
  console.error('Error de WebSocket:', error);
};

socket.onclose = () => {
  console.log('Desconectado del servidor');
  // Implementar lógica de reconexión
};
```

### Mensaje de Bienvenida
Al conectar, recibirás inmediatamente:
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

## 🔐 Autenticación

### 1. Obtener Token JWT

**⚠️ IMPORTANTE:** El token JWT debe obtenerse mediante un endpoint HTTP REST (no WebSocket).

**Endpoint:** `POST /api/auth/login`
```json
{
  "username": "usuario",
  "password": "contraseña"
}
```

**Respuesta:**
```json
{
  "success": true,
  "token": "eyJ0eXAiOiJKV1QiLCJhbGciOiJIUzI1NiJ9...",
  "playerId": "player123",
  "expiresIn": 86400
}
```

### 2. Conectar con Token

Una vez obtenido el token, enviarlo al servidor WebSocket:

```javascript
function connectWithToken(token) {
  sendMessage({
    type: 'CONNECT',
    payload: {
      sessionToken: token
    }
  });
}
```

**Mensaje:**
```json
{
  "type": "CONNECT",
  "payload": {
    "sessionToken": "eyJ0eXAiOiJKV1QiLCJhbGciOiJIUzI1NiJ9..."
  }
}
```

**Respuesta Exitosa:**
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
    },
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

**Acciones al recibir CONNECTED:**
1. Guardar `playerId` y `currentMap`
2. Posicionar al jugador en `position.tileX` y `position.tileY`
3. Mostrar otros jugadores de `roomState.players`
4. **Precargar recursos de sprites** desde `resources.common`, `resources.spritesheets`, y `resources.starter_pokemon`
5. Guardar `resources.service.base_url` y `resources.service.sprites_prefix` para construir URLs de sprites dinámicos con `@pkmn/img`

---

## 📤 Mensajes del Cliente

### Función Helper para Enviar Mensajes

```javascript
function sendMessage(message) {
  if (socket.readyState === WebSocket.OPEN) {
    socket.send(JSON.stringify(message));
  } else {
    console.error('WebSocket no está conectado');
  }
}
```

---

### 1. PING (Heartbeat)

**Cuándo enviar:** Cada 30 segundos (mantener conexión viva)

```javascript
setInterval(() => {
  sendMessage({
    type: 'PING',
    payload: {}
  });
}, 30000);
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

### 2. MOVE (Movimiento)

**Cuándo enviar:** Cuando el jugador presiona una tecla de movimiento

```javascript
function movePlayer(direction, newTileX, newTileY) {
  sendMessage({
    type: 'MOVE',
    payload: {
      direction: direction,  // "up", "down", "left", "right"
      tileX: newTileX,
      tileY: newTileY
    }
  });
}
```

**Ejemplo:**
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

**Respuestas:**

✅ **MOVE_CONFIRMED:**
```json
{
  "type": "MOVE_CONFIRMED",
  "payload": {
    "position": {
      "tileX": 6,
      "tileY": 5
    },
    "facing": "right"
  }
}
```

❌ **ERROR (RATE_LIMIT_EXCEEDED):**
```json
{
  "type": "ERROR",
  "payload": {
    "code": "RATE_LIMIT_EXCEEDED",
    "message": "Too many move requests"
  }
}
```

❌ **ERROR (INVALID_MOVEMENT):**
```json
{
  "type": "ERROR",
  "payload": {
    "code": "INVALID_MOVEMENT",
    "message": "Cannot move to that position (collision or invalid distance)"
  }
}
```

**Comportamiento esperado:**
- Si recibes `MOVE_CONFIRMED`, actualizar la posición del jugador
- Si recibes `ENCOUNTER_TRIGGERED`, detener movimiento y transición a batalla (NO actualizar posición)
- Si recibes `INVALID_MOVEMENT`, revertir el movimiento (no mover al jugador)
- Si recibes `RATE_LIMIT_EXCEEDED`, mostrar mensaje al usuario

---

### 3. CHAT_MESSAGE

**Cuándo enviar:** Cuando el jugador envía un mensaje de chat

```javascript
function sendChatMessage(message) {
  sendMessage({
    type: 'CHAT_MESSAGE',
    payload: {
      message: message
    }
  });
}
```

**Ejemplo:**
```json
{
  "type": "CHAT_MESSAGE",
  "payload": {
    "message": "¡Hola a todos!"
  }
}
```

**Nota:** No hay respuesta directa, pero recibirás `CHAT_MESSAGE_RECEIVED` (ver sección de mensajes del servidor).

---

## 📥 Mensajes del Servidor

### Función Helper para Manejar Mensajes

```javascript
function handleServerMessage(message) {
  switch (message.type) {
    case 'INFO':
      handleInfo(message.payload);
      break;
    case 'CONNECTED':
      handleConnected(message.payload);
      break;
    case 'MOVE_CONFIRMED':
      handleMoveConfirmed(message.payload);
      break;
    case 'ENCOUNTER_TRIGGERED':
      handleEncounterTriggered(message.payload);
      break;
    case 'BATTLE_ENDED':
      handleBattleEnded(message.payload);
      break;
    case 'PLAYER_JOINED':
      handlePlayerJoined(message.payload);
      break;
    case 'PLAYER_MOVED':
      handlePlayerMoved(message.payload);
      break;
    case 'PLAYER_LEFT':
      handlePlayerLeft(message.payload);
      break;
    case 'CHAT_MESSAGE_RECEIVED':
      handleChatMessageReceived(message.payload);
      break;
    case 'ERROR':
      handleError(message.payload);
      break;
    case 'PONG':
      // Heartbeat confirmado
      break;
    default:
      console.warn('Mensaje desconocido:', message);
  }
}
```

---

### 1. INFO

**Cuándo recibir:** Al conectar al servidor

```json
{
  "type": "INFO",
  "payload": {
    "message": "Connected to server. Please send CONNECT message with token.",
    "version": "1.0.0"
  }
}
```

**Acción:** Mostrar mensaje de bienvenida o iniciar autenticación.

---

### 2. CONNECTED

**Cuándo recibir:** Después de enviar `CONNECT` con token válido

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

**Acciones:**
1. Guardar `playerId` en estado global
2. Cargar mapa `currentMap`
3. Posicionar jugador en `position.tileX`, `position.tileY`
4. Cargar otros jugadores de `roomState.players`

---

### 3. MOVE_CONFIRMED

**Cuándo recibir:** Después de enviar `MOVE` exitosamente

```json
{
  "type": "MOVE_CONFIRMED",
  "payload": {
    "position": {
      "tileX": 6,
      "tileY": 5
    },
    "facing": "right"
  }
}
```

**Acción:** Confirmar posición del jugador (ya debería estar actualizada visualmente).

**⚠️ IMPORTANTE:** Este mensaje **NO se envía** si hay un encuentro Pokémon. En su lugar, recibirás `ENCOUNTER_TRIGGERED`.

---

### 4. ENCOUNTER_TRIGGERED

**Cuándo recibir:** Cuando el jugador se mueve y se detecta un encuentro con un Pokémon salvaje

```json
{
  "type": "ENCOUNTER_TRIGGERED",
  "payload": {
    "battleId": "battle_67890abcdef12345",
    "pokemon": "pidgey",
    "level": 4,
    "locationArea": "kanto-route-1-area"
  }
}
```

**Campos:**
- `battleId` (string): ID único de la batalla/encuentro
- `pokemon` (string): Nombre del Pokémon encontrado (minúsculas, formato @pkmn/dex)
- `level` (number): Nivel del Pokémon salvaje
- `locationArea` (string): Zona donde ocurrió el encuentro (para debugging)

**Acciones:**
1. **Detener el movimiento del jugador** (si está en animación)
2. **NO actualizar la posición del jugador** - permanece en la posición anterior
3. **Transición a escena de batalla** o mostrar UI de batalla
4. **Pasar los datos del encuentro** a tu sistema de batalla:
   - Usar `pokemon` para cargar sprite/datos del Pokémon
   - Usar `level` para calcular stats
   - Guardar `battleId` para futuras acciones de batalla

**⚠️ IMPORTANTE:**
- Este evento **reemplaza** `MOVE_CONFIRMED` - no recibirás ambos
- El jugador **NO se mueve** cuando hay encuentro
- Debes **bloquear nuevos movimientos** hasta que la batalla termine

**Ver documentación completa:** `PHASER_ENCOUNTERS_IMPLEMENTATION.md`

---

### 5. BATTLE_ENDED

**Cuándo recibir:** Cuando una batalla termina (victoria, derrota o huida)

```json
{
  "type": "BATTLE_ENDED",
  "payload": {
    "battleId": "battle_67890abcdef12345",
    "winner": "player",
    "experienceGained": 50,
    "playerStats": {
      "hp": 85,
      "maxHp": 100,
      "level": 1,
      "experience": 50
    }
  }
}
```

**Campos:**
- `battleId` (string): ID de la batalla que terminó
- `winner` (string): `"player"` | `"enemy"` | `"fled"`
- `experienceGained` (number): Experiencia ganada (solo si ganó)
- `playerStats` (object): Stats actualizados del jugador

**Acciones:**
1. **Cerrar escena de batalla** y volver al mundo
2. **Actualizar stats del jugador** con `playerStats`
3. **Mostrar resultado** (victoria/derrota/huida)
4. **Reactivar movimiento** (`world.unfreeze()`, `world.encounterActive = false`)
5. **NO notificar al servidor** - el servidor ya sabe que terminó

**⚠️ IMPORTANTE:**
- El servidor **siempre** envía este evento cuando una batalla termina
- **NO necesitas notificar al servidor** cuando sales de la batalla
- El jugador **NO puede moverse** hasta recibir este evento

**Ver documentación completa:** `PHASER_ENCOUNTERS_IMPLEMENTATION.md`

---

### 6. PLAYER_JOINED

**Cuándo recibir:** Cuando otro jugador se conecta a la misma sala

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

**Acciones:**
1. Crear sprite del jugador en `position`
2. Mostrar nombre `username` encima del jugador
3. Agregar a lista de jugadores en la sala

---

### 6. PLAYER_MOVED

**Cuándo recibir:** Cuando otro jugador se mueve

```json
{
  "type": "PLAYER_MOVED",
  "payload": {
    "playerId": "player456",
    "position": {
      "tileX": 7,
      "tileY": 5
    },
    "facing": "right"
  }
}
```

**Acciones:**
1. Mover sprite del jugador `playerId` a nueva posición
2. Actualizar dirección/facing del sprite
3. Opcional: Animación de movimiento

---

### 7. PLAYER_LEFT

**Cuándo recibir:** Cuando otro jugador se desconecta

```json
{
  "type": "PLAYER_LEFT",
  "payload": {
    "playerId": "player456"
  }
}
```

**Acciones:**
1. Eliminar sprite del jugador `playerId`
2. Remover de lista de jugadores en la sala

---

### 8. CHAT_MESSAGE_RECEIVED

**Cuándo recibir:** Cuando alguien envía un mensaje de chat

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

**Acciones:**
1. Mostrar mensaje en chat UI
2. Opcional: Mostrar nombre del jugador y timestamp
3. Opcional: Resaltar si es tu propio mensaje

---

### 9. ERROR

**Cuándo recibir:** Cuando algo falla

```json
{
  "type": "ERROR",
  "payload": {
    "code": "ERROR_CODE",
    "message": "Mensaje de error descriptivo"
  }
}
```

**Códigos de error comunes:**
- `UNAUTHORIZED`: No estás autenticado
- `INVALID_MESSAGE`: Formato de mensaje inválido
- `RATE_LIMIT_EXCEEDED`: Demasiadas peticiones
- `INVALID_MOVEMENT`: Movimiento inválido
- `AUTHENTICATION_FAILED`: Token inválido o expirado
- `NOT_IMPLEMENTED`: Funcionalidad no implementada aún

**Acciones:**
1. Mostrar mensaje de error al usuario
2. Tomar acción según código (ej: revertir movimiento si es `INVALID_MOVEMENT`)

---

## ⚠️ Manejo de Errores

### Errores de Conexión

```javascript
socket.onerror = (error) => {
  console.error('Error de WebSocket:', error);
  // Mostrar mensaje al usuario
  // Intentar reconexión
};

socket.onclose = (event) => {
  console.log('Conexión cerrada:', event.code, event.reason);
  
  // Reconexión automática
  if (!event.wasClean) {
    setTimeout(() => {
      connectToServer();
    }, 3000);
  }
};
```

### Errores de Autenticación

Si recibes `AUTHENTICATION_FAILED`:
1. Limpiar token guardado
2. Redirigir a pantalla de login
3. Obtener nuevo token

---

## 🎮 Flujos de Juego

### 1. Flujo de Conexión

```
1. Conectar WebSocket
   ↓
2. Recibir INFO
   ↓
3. Obtener token JWT (HTTP REST)
   ↓
4. Enviar CONNECT con token
   ↓
5. Recibir CONNECTED
   ↓
6. Cargar mapa y posición
   ↓
7. Iniciar juego
```

### 2. Flujo de Movimiento

```
1. Usuario presiona tecla
   ↓
2. Calcular nueva posición (tileX, tileY)
   ↓
3. Enviar MOVE
   ↓
4. Mover sprite visualmente (optimista)
   ↓
5a. Si recibe MOVE_CONFIRMED → Confirmar posición
5b. Si recibe ENCOUNTER_TRIGGERED → Detener movimiento y transición a batalla
5c. Si recibe INVALID_MOVEMENT → Revertir sprite
```

### 3. Flujo de Chat

```
1. Usuario escribe mensaje
   ↓
2. Enviar CHAT_MESSAGE
   ↓
3. Recibir CHAT_MESSAGE_RECEIVED (propio y de otros)
   ↓
4. Mostrar en chat UI
```

---

## 💻 Ejemplo de Implementación Completa

```javascript
class GameClient {
  constructor() {
    this.socket = null;
    this.playerId = null;
    this.currentMap = null;
    this.players = new Map(); // playerId => PlayerObject
    this.authenticated = false;
  }

  connect(serverUrl) {
    this.socket = new WebSocket(serverUrl);
    
    this.socket.onopen = () => {
      console.log('Conectado al servidor');
      this.startHeartbeat();
    };
    
    this.socket.onmessage = (event) => {
      const message = JSON.parse(event.data);
      this.handleMessage(message);
    };
    
    this.socket.onerror = (error) => {
      console.error('Error:', error);
    };
    
    this.socket.onclose = () => {
      console.log('Desconectado');
      this.stopHeartbeat();
      // Reconexión...
    };
  }

  async authenticate(token) {
    this.send({
      type: 'CONNECT',
      payload: { sessionToken: token }
    });
  }

  move(direction, tileX, tileY) {
    this.send({
      type: 'MOVE',
      payload: {
        direction: direction,
        tileX: tileX,
        tileY: tileY
      }
    });
  }

  sendChat(message) {
    this.send({
      type: 'CHAT_MESSAGE',
      payload: { message: message }
    });
  }

  send(message) {
    if (this.socket && this.socket.readyState === WebSocket.OPEN) {
      this.socket.send(JSON.stringify(message));
    }
  }

  handleMessage(message) {
    switch (message.type) {
      case 'INFO':
        console.log('Info:', message.payload.message);
        break;
        
      case 'CONNECTED':
        this.onConnected(message.payload);
        break;
        
      case 'MOVE_CONFIRMED':
        // Confirmar posición
        break;
        
      case 'ENCOUNTER_TRIGGERED':
        // Detener movimiento y transición a batalla
        this.onEncounterTriggered(message.payload);
        break;
        
      case 'BATTLE_ENDED':
        // Cerrar batalla y reactivar movimiento
        this.onBattleEnded(message.payload);
        break;
        
      case 'PLAYER_JOINED':
        this.onPlayerJoined(message.payload);
        break;
        
      case 'PLAYER_MOVED':
        this.onPlayerMoved(message.payload);
        break;
        
      case 'PLAYER_LEFT':
        this.onPlayerLeft(message.payload);
        break;
        
      case 'CHAT_MESSAGE_RECEIVED':
        this.onChatMessage(message.payload);
        break;
        
      case 'ERROR':
        this.onError(message.payload);
        break;
        
      case 'PONG':
        // Heartbeat OK
        break;
    }
  }

  onConnected(payload) {
    this.playerId = payload.playerId;
    this.currentMap = payload.currentMap;
    this.authenticated = true;
    
    // Cargar mapa
    this.loadMap(payload.currentMap);
    
    // Posicionar jugador
    this.positionPlayer(payload.position);
    
    // Cargar otros jugadores
    payload.roomState.players.forEach(playerId => {
      if (playerId !== this.playerId) {
        // Cargar datos del jugador
      }
    });
  }

  onPlayerJoined(payload) {
    // Crear sprite del jugador
    const player = this.createPlayerSprite(payload);
    this.players.set(payload.playerId, player);
  }

  onPlayerMoved(payload) {
    const player = this.players.get(payload.playerId);
    if (player) {
      player.moveTo(payload.position, payload.facing);
    }
  }

  onPlayerLeft(payload) {
    const player = this.players.get(payload.playerId);
    if (player) {
      player.destroy();
      this.players.delete(payload.playerId);
    }
  }

  onError(payload) {
    console.error('Error:', payload.code, payload.message);
    
    switch (payload.code) {
      case 'INVALID_MOVEMENT':
        // Revertir movimiento
        break;
      case 'AUTHENTICATION_FAILED':
        // Redirigir a login
        break;
    }
  }

  startHeartbeat() {
    this.heartbeatInterval = setInterval(() => {
      this.send({ type: 'PING', payload: {} });
    }, 30000);
  }

  stopHeartbeat() {
    if (this.heartbeatInterval) {
      clearInterval(this.heartbeatInterval);
    }
  }
}

// Uso
const client = new GameClient();
client.connect('ws://localhost:9501');

// Después de obtener token
const token = await getTokenFromLogin();
client.authenticate(token);
```

---

## 📝 Notas Importantes

1. **Siempre validar el estado del WebSocket** antes de enviar mensajes
2. **Implementar reconexión automática** si la conexión se pierde
3. **Manejar errores gracefully** - mostrar mensajes al usuario
4. **Heartbeat es crítico** - mantener conexión viva
5. **Movimiento optimista** - mover visualmente primero, confirmar después
6. **Rate limiting** - no enviar más de 10 movimientos por segundo
7. **Validar tokens** - refrescar si expiran

---

## 🚀 Próximas Funcionalidades

Estas funcionalidades están planificadas pero aún no implementadas:
- `CHANGE_MAP` - Cambio de mapa
- `BATTLE_ACTION` - Acciones de batalla
- Sistema de encuentros
- Sistema de intercambio (trade)
- Sistema de grupos (party)

Se actualizará este documento cuando estén disponibles.

