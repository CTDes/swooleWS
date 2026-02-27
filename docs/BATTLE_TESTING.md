# Testing de Batallas - Comando de Prueba

## 🧪 Opción 1: Script PHP CLI (Recomendado)

### Uso desde Terminal

```bash
# Desde el contenedor Docker
docker-compose exec app php scripts/test-battle-end.php <battleId> <winner> [experienceGained] [playerId]

# Desde tu máquina local (si tienes PHP instalado)
php scripts/test-battle-end.php <battleId> <winner> [experienceGained] [playerId]
```

### Ejemplos

**Victoria del jugador:**
```bash
docker-compose exec app php scripts/test-battle-end.php battle_67890abcdef12345 player 50
```

**Derrota:**
```bash
docker-compose exec app php scripts/test-battle-end.php battle_67890abcdef12345 enemy
```

**Huida:**
```bash
docker-compose exec app php scripts/test-battle-end.php battle_67890abcdef12345 fled
```

**Con targetPlayerId (RECOMENDADO - para que llegue al cliente Phaser):**
```bash
docker-compose exec app php scripts/test-battle-end.php battle_67890abcdef12345 player 50 player123
```

### Parámetros

- `battleId`: ID de la batalla (del `ENCOUNTER_TRIGGERED`)
- `winner`: `player` | `enemy` | `fled`
- `experienceGained`: (opcional) Experiencia ganada, solo si `winner=player` (default: 50)
- `targetPlayerId`: (opcional pero RECOMENDADO) ID del jugador que recibirá `BATTLE_ENDED`. **Debe ser el mismo `playerId` del jugador conectado en Phaser.**

### ⚠️ Importante

- **Siempre especifica `targetPlayerId`** para que el mensaje llegue al cliente Phaser correcto
- El `targetPlayerId` debe ser el mismo que el `playerId` del jugador conectado en Phaser
- Si no especificas `targetPlayerId`, el mensaje se enviará al script (no al cliente Phaser)

---

## 🧪 Opción 2: Comando WebSocket `BATTLE_TEST_END`

Para probar el flujo completo de batalla en Phaser sin implementar toda la lógica, puedes usar el comando `BATTLE_TEST_END`.

### Uso

**Enviar desde el cliente (Phaser):**

```json
{
  "type": "BATTLE_TEST_END",
  "payload": {
    "battleId": "battle_12345",  // Opcional: ID de la batalla (si no se envía, se genera uno)
    "winner": "player",           // "player" | "enemy" | "fled"
    "experienceGained": 50        // Opcional: Experiencia ganada (solo si winner="player")
  }
}
```

### Ejemplos

#### 1. Simular Victoria del Jugador
```json
{
  "type": "BATTLE_TEST_END",
  "payload": {
    "winner": "player",
    "experienceGained": 50
  }
}
```

**Respuesta del servidor:**
```json
{
  "type": "BATTLE_ENDED",
  "payload": {
    "battleId": "battle_...",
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

#### 2. Simular Derrota del Jugador
```json
{
  "type": "BATTLE_TEST_END",
  "payload": {
    "winner": "enemy"
  }
}
```

**Respuesta del servidor:**
```json
{
  "type": "BATTLE_ENDED",
  "payload": {
    "battleId": "battle_...",
    "winner": "enemy",
    "experienceGained": 0,
    "playerStats": {
      "hp": 30,
      "maxHp": 100,
      "level": 1,
      "experience": 0
    }
  }
}
```

#### 3. Simular Huida
```json
{
  "type": "BATTLE_TEST_END",
  "payload": {
    "winner": "fled"
  }
}
```

### Flujo de Testing Completo

1. **Mover al jugador** hasta que ocurra un encuentro (recibirás `ENCOUNTER_TRIGGERED`)
2. **Guardar el `battleId`** del encuentro
3. **Enviar `BATTLE_TEST_END`** con el `battleId` y el resultado deseado
4. **Verificar** que recibes `BATTLE_ENDED` y que Phaser maneja correctamente:
   - Cierre de la escena de batalla
   - Actualización de stats del jugador
   - Reactivación del movimiento

### Código de Ejemplo (Phaser)

```javascript
// Cuando recibes ENCOUNTER_TRIGGERED
function handleEncounterTriggered(payload) {
  currentBattleId = payload.battleId;
  // ... transición a batalla
}

// Función de testing para simular final de batalla
function testBattleEnd(winner = 'player', experienceGained = 50) {
  websocket.send(JSON.stringify({
    type: 'BATTLE_TEST_END',
    payload: {
      battleId: currentBattleId,
      winner: winner,
      experienceGained: experienceGained
    }
  }));
}

// Llamar desde la consola del navegador o desde un botón de testing:
// testBattleEnd('player', 50);  // Victoria
// testBattleEnd('enemy');       // Derrota
// testBattleEnd('fled');         // Huida
```

### ⚠️ Importante

- Este comando es **SOLO para testing/desarrollo**
- **NO debe usarse en producción**
- Los stats se calculan automáticamente:
  - Si gana: pierde 10% de HP máximo, gana experiencia
  - Si pierde: HP se reduce a 30% del máximo
  - Si huye: no cambia stats

### Logs

Verás en los logs del servidor:
```
[BATTLE_TEST] Simulando final de batalla: playerId=..., battleId=..., winner=player
```

