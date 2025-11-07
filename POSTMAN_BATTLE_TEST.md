# Postman - Testing de Batallas

## 🔌 Configuración en Postman

1. **Crear nueva WebSocket Request**
2. **URL:** `ws://localhost:9501`
3. **Conectar** al servidor
4. **Autenticarse** primero con `CONNECT` (necesitas un token válido)

## 📨 Mensajes para Postman

### 1. Conectar (si no estás autenticado)

```json
{
  "type": "CONNECT",
  "payload": {
    "sessionToken": "TU_TOKEN_AQUI"
  }
}
```

### 2. Simular Final de Batalla - Victoria

```json
{
  "type": "BATTLE_TEST_END",
  "payload": {
    "battleId": "battle_test_123",
    "winner": "player",
    "experienceGained": 50
  }
}
```

### 3. Simular Final de Batalla - Derrota

```json
{
  "type": "BATTLE_TEST_END",
  "payload": {
    "battleId": "battle_test_123",
    "winner": "enemy"
  }
}
```

### 4. Simular Final de Batalla - Huida

```json
{
  "type": "BATTLE_TEST_END",
  "payload": {
    "battleId": "battle_test_123",
    "winner": "fled"
  }
}
```

## 🔄 Flujo Completo de Testing

1. **Conectar:** `CONNECT` con token
2. **Esperar:** `CONNECTED` del servidor
3. **Mover:** `MOVE` hasta que ocurra `ENCOUNTER_TRIGGERED`
4. **Copiar:** `battleId` del `ENCOUNTER_TRIGGERED`
5. **Probar:** Enviar `BATTLE_TEST_END` con el `battleId`
6. **Verificar:** Recibir `BATTLE_ENDED`

## 📋 Ejemplo Completo

### Paso 1: Conectar
```json
{
  "type": "CONNECT",
  "payload": {
    "sessionToken": "eyJ0eXAiOiJKV1QiLCJhbGciOiJIUzI1NiJ9..."
  }
}
```

### Paso 2: Mover (hasta que ocurra encuentro)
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

### Paso 3: Cuando recibas ENCOUNTER_TRIGGERED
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

### Paso 4: Simular final de batalla (usar el battleId del paso 3)
```json
{
  "type": "BATTLE_TEST_END",
  "payload": {
    "battleId": "battle_67890abcdef12345",
    "winner": "player",
    "experienceGained": 50
  }
}
```

### Paso 5: Respuesta esperada
```json
{
  "type": "BATTLE_ENDED",
  "payload": {
    "battleId": "battle_67890abcdef12345",
    "winner": "player",
    "experienceGained": 50,
    "playerStats": {
      "hp": 90,
      "maxHp": 100,
      "level": 1,
      "experience": 50
    }
  }
}
```

## 🧪 Alternativa: Usar wscat (Terminal)

Si prefieres usar terminal en lugar de Postman:

```bash
# Instalar wscat (si no lo tienes)
npm install -g wscat

# Conectar
wscat -c ws://localhost:9501

# Enviar mensajes (uno por línea)
{"type":"CONNECT","payload":{"sessionToken":"TU_TOKEN"}}
{"type":"BATTLE_TEST_END","payload":{"battleId":"battle_test","winner":"player","experienceGained":50}}
```

## 📝 Notas

- El `battleId` es opcional - si no lo envías, se genera uno automáticamente
- `experienceGained` solo se usa si `winner="player"`
- Los stats se calculan automáticamente según el resultado

