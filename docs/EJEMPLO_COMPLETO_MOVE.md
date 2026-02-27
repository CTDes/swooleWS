# Ejemplo Completo: Flujo MOVE desde Cero

Guía paso a paso completa para probar el movimiento.

---

## 📋 Flujo Completo

### 1️⃣ Generar Token

```bash
docker-compose exec app php scripts/generate-test-token.php test_player
```

**Copia el token que aparece** (la línea que empieza con `eyJ...`)

---

### 2️⃣ Conectar WebSocket en Postman

1. Nueva WebSocket Request
2. URL: `ws://localhost:9501`
3. Click "Connect"

**Recibirás:**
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

### 3️⃣ Enviar CONNECT (OBLIGATORIO) ⚠️

**Este paso es OBLIGATORIO antes de poder enviar MOVE.**

```json
{
  "type": "CONNECT",
  "payload": {
    "sessionToken": "PEGA_AQUI_EL_TOKEN_QUE_COPIASTE"
  }
}
```

**Ejemplo con token real:**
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

✅ **Solo después de recibir CONNECTED puedes enviar MOVE**

---

### 4️⃣ Enviar MOVE

**Ahora SÍ puedes enviar movimientos:**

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

---

## ⚠️ Qué pasa si intentas MOVE sin CONNECT?

Si envías MOVE sin haber enviado CONNECT primero:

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

**Recibirás:**
```json
{
  "type": "ERROR",
  "payload": {
    "code": "UNAUTHORIZED",
    "message": "You must connect first"
  }
}
```

---

## 📝 Resumen del Flujo

```
1. Generar token → docker-compose exec app php scripts/generate-test-token.php test_player
2. Conectar WebSocket → ws://localhost:9501
3. Recibir INFO
4. Enviar CONNECT con sessionToken ← OBLIGATORIO
5. Recibir CONNECTED
6. Ahora SÍ puedes enviar MOVE
```

---

## 🎯 Ejemplo Completo para Copiar/Pegar

### Paso 1: CONNECT (primer mensaje después de conectar)
```json
{
  "type": "CONNECT",
  "payload": {
    "sessionToken": "TU_TOKEN_AQUI"
  }
}
```

### Paso 2: MOVE (después de recibir CONNECTED)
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

---

## ✅ Checklist

Antes de enviar MOVE, verifica:
- [ ] ✅ Generaste el token
- [ ] ✅ Conectaste al WebSocket
- [ ] ✅ Recibiste el mensaje INFO
- [ ] ✅ **Enviaste CONNECT con sessionToken**
- [ ] ✅ **Recibiste CONNECTED**
- [ ] ✅ Ahora puedes enviar MOVE

