# Guía de Integración: Sistema de Transición de Mapas

## 📋 Resumen

El servidor ahora implementa un sistema automático de transición de mapas mediante **triggers en tiles**. Cuando un jugador intenta moverse a una tile que tiene un trigger de transición, el servidor automáticamente cambia el mapa del jugador sin necesidad de intervención del cliente.

## 🔄 Flujo de Transición

### 1. Movimiento Normal (sin trigger)

```
Cliente → MOVE { direction, tileX, tileY }
Servidor → Valida movimiento
Servidor → MOVE_CONFIRMED { position, facing }
Servidor → PLAYER_MOVED (broadcast a otros jugadores)
```

### 2. Movimiento con Trigger (transición de mapa)

```
Cliente → MOVE { direction, tileX, tileY }
Servidor → Valida movimiento
Servidor → Detecta trigger en (tileX, tileY)
Servidor → NO envía MOVE_CONFIRMED
Servidor → Ejecuta transición:
  - Remueve jugador de sala actual
  - Envía PLAYER_LEFT a otros en sala anterior
  - Actualiza estado del jugador
  - Une jugador a nueva sala
  - Envía MAP_CHANGED al jugador
  - Envía PLAYER_JOINED a otros en sala nueva
```

## 📨 Eventos WebSocket

### MAP_CHANGED (Servidor → Cliente)

Enviado al jugador cuando cambia de mapa mediante un trigger.

```json
{
  "type": "MAP_CHANGED",
  "payload": {
    "mapId": "3.0",
    "spawnPoint": {
      "tileX": 25,
      "tileY": 40
    },
    "roomState": {
      "players": [
        {
          "playerId": "other-player-uuid",
          "username": "Player2",
          "position": { "tileX": 10, "tileY": 5 },
          "facing": "down"
        }
      ]
    }
  }
}
```

**Acción del Cliente:**
1. Cambiar el mapa visualmente al `mapId` especificado
2. Mover el jugador a `spawnPoint.tileX, spawnPoint.tileY`
3. Actualizar la lista de jugadores con `roomState.players`
4. Renderizar otros jugadores en el nuevo mapa

### PLAYER_LEFT (Servidor → Clientes en sala anterior)

Enviado a otros jugadores cuando un jugador sale de la sala (cambia de mapa).

```json
{
  "type": "PLAYER_LEFT",
  "payload": {
    "playerId": "player-uuid"
  }
}
```

**Acción del Cliente:**
- Remover el sprite del jugador con `playerId` del mapa actual

### PLAYER_JOINED (Servidor → Clientes en sala nueva)

Enviado a otros jugadores cuando un jugador entra a la sala (cambia de mapa).

```json
{
  "type": "PLAYER_JOINED",
  "payload": {
    "playerId": "player-uuid",
    "username": "PlayerName",
    "position": { "tileX": 25, "tileY": 40 },
    "facing": "down"
  }
}
```

**Acción del Cliente:**
- Agregar el sprite del jugador con `playerId` en la posición especificada

## ⚠️ Cambios Importantes

### CHANGE_MAP Deshabilitado

El mensaje `CHANGE_MAP` del cliente ahora está **deshabilitado**. Si el cliente intenta enviarlo, recibirá:

```json
{
  "type": "ERROR",
  "payload": {
    "code": "CHANGE_MAP_DISABLED",
    "message": "Map changes are only allowed through transition triggers. Move to a transition tile to change maps."
  }
}
```

**Acción del Cliente:**
- Eliminar cualquier código que envíe `CHANGE_MAP`
- Los cambios de mapa solo ocurren automáticamente cuando el jugador se mueve a una tile con trigger

### MOVE_CONFIRMED No se Envía en Transiciones

Cuando ocurre una transición de mapa:
- **NO** se envía `MOVE_CONFIRMED`
- Se envía `MAP_CHANGED` en su lugar

**Acción del Cliente:**
- No esperar `MOVE_CONFIRMED` después de un `MOVE` si se recibe `MAP_CHANGED`
- `MAP_CHANGED` incluye la nueva posición en `spawnPoint`

## 🎮 Implementación en Phaser

### Manejo de MAP_CHANGED

```javascript
socket.on('MAP_CHANGED', (data) => {
  const { mapId, spawnPoint, roomState } = data.payload;
  
  // 1. Cambiar mapa
  currentMapId = mapId;
  loadMap(mapId); // Tu función para cargar el mapa
  
  // 2. Mover jugador a spawn point
  playerSprite.setPosition(
    spawnPoint.tileX * tileWidth,
    spawnPoint.tileY * tileHeight
  );
  
  // 3. Limpiar jugadores anteriores
  otherPlayers.clear();
  
  // 4. Agregar jugadores del nuevo mapa
  roomState.players.forEach(playerData => {
    if (playerData.playerId !== myPlayerId) {
      addOtherPlayer(playerData);
    }
  });
});
```

### Manejo de PLAYER_LEFT

```javascript
socket.on('PLAYER_LEFT', (data) => {
  const { playerId } = data.payload;
  removeOtherPlayer(playerId);
});
```

### Manejo de PLAYER_JOINED

```javascript
socket.on('PLAYER_JOINED', (data) => {
  const { playerId, username, position, facing } = data.payload;
  addOtherPlayer({
    playerId,
    username,
    position,
    facing
  });
});
```

### Flujo de Movimiento Actualizado

```javascript
function handleMove(direction, targetTileX, targetTileY) {
  // Enviar MOVE al servidor
  socket.send(JSON.stringify({
    type: 'MOVE',
    payload: {
      direction: direction,
      tileX: targetTileX,
      tileY: targetTileY
    }
  }));
  
  // NO mover el sprite inmediatamente
  // Esperar confirmación del servidor
}

socket.on('MOVE_CONFIRMED', (data) => {
  // Movimiento normal confirmado
  const { position, facing } = data.payload;
  playerSprite.setPosition(
    position.tileX * tileWidth,
    position.tileY * tileHeight
  );
  playerSprite.setFacing(facing);
});

socket.on('MAP_CHANGED', (data) => {
  // Transición de mapa ocurrió
  // El manejo ya está descrito arriba
  // NO esperar MOVE_CONFIRMED después de esto
});
```

## 🧪 Testing

### Casos de Prueba

1. **Movimiento Normal**
   - Mover a una tile sin trigger
   - Verificar que se recibe `MOVE_CONFIRMED`
   - Verificar que se recibe `PLAYER_MOVED` (broadcast)

2. **Transición de Mapa**
   - Mover a una tile con trigger
   - Verificar que **NO** se recibe `MOVE_CONFIRMED`
   - Verificar que se recibe `MAP_CHANGED`
   - Verificar que se recibe `PLAYER_LEFT` (si hay otros jugadores)
   - Verificar que se recibe `PLAYER_JOINED` (si hay otros jugadores en nuevo mapa)

3. **Múltiples Jugadores**
   - Jugador A cambia de mapa
   - Jugador B (en mapa anterior) debe recibir `PLAYER_LEFT`
   - Jugador C (en mapa nuevo) debe recibir `PLAYER_JOINED`

## 📝 Notas Adicionales

### Spawn Points

- El servidor determina automáticamente el spawn point usando el `destinationTileID` del trigger
- Si no se encuentra el spawn point específico, se usa el spawn point por defecto del mapa
- El spawn point siempre es una tile caminable (validado por el script de generación)

### Sincronización

- El servidor maneja toda la sincronización entre jugadores
- El cliente solo necesita reaccionar a los eventos recibidos
- No es necesario hacer polling o verificación manual de cambios de mapa

### Mapa por Defecto

- Si un jugador tiene un mapa guardado que ya no existe, el servidor automáticamente lo resetea al mapa por defecto (`3.1` con spawn `[6, 8]`)
- Esto puede ocurrir si se eliminan o renombran mapas

## 🔧 Configuración del Servidor

El servidor usa la siguiente configuración por defecto (en `config/maps.php`):

```php
'default_map' => '3.1',
'default_spawn' => [
    'x' => 6,
    'y' => 8,
],
```

Si necesitas cambiar estos valores, modifica el archivo de configuración y reinicia el servidor.

## ❓ Preguntas Frecuentes

**P: ¿Cómo sé qué tiles tienen triggers?**
R: Los triggers están definidos en Tiled en la layer "Transitions". El servidor los detecta automáticamente. No necesitas hacer nada especial en el cliente.

**P: ¿Qué pasa si el jugador intenta moverse a un trigger pero el movimiento es inválido?**
R: El servidor valida el movimiento primero. Si es inválido (colisión, distancia, etc.), se envía un error y no se activa el trigger.

**P: ¿Puedo desactivar temporalmente las transiciones?**
R: No desde el cliente. Las transiciones son automáticas cuando el jugador se mueve a una tile con trigger.

**P: ¿Qué pasa si el mapa destino no existe?**
R: El servidor envía un error `MAP_NOT_FOUND` y el jugador permanece en su mapa actual.

---

**Versión:** 1.0  
**Fecha:** 2024  
**Última actualización:** Implementación inicial del sistema de transiciones por triggers

