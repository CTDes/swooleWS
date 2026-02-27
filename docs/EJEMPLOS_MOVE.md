# Ejemplos de Mensajes MOVE

Guía completa para probar el sistema de movimiento con colisiones.

---

## 🔧 Paso 1: Generar Token

```bash
docker-compose exec app php scripts/generate-test-token.php test_player
```

**Salida esperada:**
```
Token generado para playerId: test_player
Token: eyJ0eXAiOiJKV1QiLCJhbGciOiJIUzI1NiJ9...
```

---

## 🔌 Paso 2: Conectar al WebSocket

En Postman:
1. Nueva WebSocket Request
2. URL: `ws://localhost:9501`
3. Click "Connect"

Recibirás:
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

## 🔐 Paso 3: Autenticarse (CONNECT) - ⚠️ OBLIGATORIO ANTES DE MOVE

**IMPORTANTE:** Debes enviar CONNECT con el token antes de poder enviar cualquier mensaje MOVE.

```json
{
  "type": "CONNECT",
  "payload": {
    "sessionToken": "eyJ0eXAiOiJKV1QiLCJhbGciOiJIUzI1NiJ9.eyJwbGF5ZXJJZCI6InRlc3RfcGxheWVyIiwianRpIjoiNjkwYjcyMzBhM2ZmNDQuNjY1Mjg4NDUiLCJpYXQiOjE3NjIzNTc4MDgsImV4cCI6MTc2MjQ0NDIwOH0.Dyns1Yznu8lwiHwhn_Ix1B8rXbVWBbDrkVvrLMt_gq0"
  }
}
```

**Respuesta esperada:**
```json
{
  "type": "CONNECTED",
  "payload": {
    "playerId": "test_player",
    "currentMap": "route1_csv",
    "position": {
      "tileX": 5,
      "tileY": 5
    },
    "roomState": {
      "players": ["test_player"]
    }
  }
}
```

---

---

## ⚠️ IMPORTANTE: Orden de Mensajes

**NO puedes enviar MOVE sin antes haber enviado CONNECT con token.**

El orden correcto es:
1. ✅ Conectar WebSocket
2. ✅ Recibir INFO
3. ✅ **Enviar CONNECT con sessionToken** ← OBLIGATORIO
4. ✅ Recibir CONNECTED
5. ✅ **Ahora SÍ puedes enviar MOVE**

---

## 🎮 Paso 4: Ejemplos de MOVE

**Nota:** Solo funcionará si ya enviaste CONNECT y recibiste CONNECTED.

### ✅ Ejemplo 1: Movimiento válido (hacia la derecha)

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

**Respuesta esperada:**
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

También recibirás (si hay otros jugadores):
```json
{
  "type": "PLAYER_MOVED",
  "payload": {
    "playerId": "test_player",
    "position": {
      "tileX": 6,
      "tileY": 5
    },
    "facing": "right"
  }
}
```

---

### ✅ Ejemplo 2: Movimiento hacia arriba

```json
{
  "type": "MOVE",
  "payload": {
    "direction": "up",
    "tileX": 6,
    "tileY": 4
  }
}
```

---

### ✅ Ejemplo 3: Movimiento hacia abajo

```json
{
  "type": "MOVE",
  "payload": {
    "direction": "down",
    "tileX": 6,
    "tileY": 6
  }
}
```

---

### ✅ Ejemplo 4: Movimiento hacia la izquierda

```json
{
  "type": "MOVE",
  "payload": {
    "direction": "left",
    "tileX": 5,
    "tileY": 6
  }
}
```

---

### ❌ Ejemplo 5: Movimiento inválido (colisión)

Si intentas moverte a una posición con colisión:

```json
{
  "type": "MOVE",
  "payload": {
    "direction": "up",
    "tileX": 5,
    "tileY": 0
  }
}
```

**Respuesta esperada:**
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

### ❌ Ejemplo 6: Movimiento inválido (distancia > 1)

```json
{
  "type": "MOVE",
  "payload": {
    "direction": "right",
    "tileX": 10,
    "tileY": 5
  }
}
```

**Respuesta esperada:**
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

### ❌ Ejemplo 7: Movimiento fuera de límites

```json
{
  "type": "MOVE",
  "payload": {
    "direction": "right",
    "tileX": 100,
    "tileY": 5
  }
}
```

**Respuesta esperada:**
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

### ❌ Ejemplo 8: Rate limit excedido

Si envías más de 10 movimientos en 1 segundo:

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

**Respuesta esperada:**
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

## 📍 Posiciones de referencia

Basado en el mapa `route1_csv` (48x40 tiles):

### Posición inicial (spawn)
- `tileX: 5, tileY: 5`

### Posiciones walkable típicas (ejemplos)
- `tileX: 6, tileY: 5` (derecha desde spawn)
- `tileX: 5, tileY: 6` (abajo desde spawn)
- `tileX: 4, tileY: 5` (izquierda desde spawn)
- `tileX: 5, tileY: 4` (arriba desde spawn)

### Posiciones con colisión (ejemplos)
- Bordes del mapa (fuera de límites)
- Tiles con valores != 0 en las capas "Collisions"

---

## 🧪 Secuencia completa de testing

### Secuencia 1: Movimientos básicos

```json
// 1. Conectar
CONNECT con token

// 2. Moverse a la derecha
{
  "type": "MOVE",
  "payload": {
    "direction": "right",
    "tileX": 6,
    "tileY": 5
  }
}

// 3. Moverse hacia abajo
{
  "type": "MOVE",
  "payload": {
    "direction": "down",
    "tileX": 6,
    "tileY": 6
  }
}

// 4. Moverse hacia la izquierda
{
  "type": "MOVE",
  "payload": {
    "direction": "left",
    "tileX": 5,
    "tileY": 6
  }
}

// 5. Moverse hacia arriba (volver al inicio)
{
  "type": "MOVE",
  "payload": {
    "direction": "up",
    "tileX": 5,
    "tileY": 5
  }
}
```

---

### Secuencia 2: Probar colisiones

```json
// 1. Intentar moverse a una posición con colisión
{
  "type": "MOVE",
  "payload": {
    "direction": "up",
    "tileX": 5,
    "tileY": 0
  }
}
// Esperar ERROR: INVALID_MOVEMENT

// 2. Intentar distancia inválida
{
  "type": "MOVE",
  "payload": {
    "direction": "right",
    "tileX": 20,
    "tileY": 5
  }
}
// Esperar ERROR: INVALID_MOVEMENT
```

---

## 📝 Notas importantes

1. **Dirección opcional**: El campo `direction` es opcional, pero recomendado
2. **Coordenadas requeridas**: `tileX` y `tileY` son obligatorias
3. **Distancia máxima**: Solo puedes moverte 1 tile en cualquier dirección
4. **Validación**: El servidor valida distancia, límites y colisiones
5. **Rate limit**: Máximo 10 movimientos por segundo

---

## 🔍 Debugging

Si un movimiento falla, verifica:
1. ✅ ¿Estás autenticado? (CONNECT enviado)
2. ✅ ¿Las coordenadas están dentro de los límites del mapa?
3. ✅ ¿La distancia es exactamente 1 tile?
4. ✅ ¿El tile destino tiene colisión en alguna capa "Collisions"?
5. ✅ ¿No has excedido el rate limit?

---

## 🎯 Ejemplo completo para copiar/pegar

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

