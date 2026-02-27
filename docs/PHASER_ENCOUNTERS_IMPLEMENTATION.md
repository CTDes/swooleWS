# Implementación de Encuentros Pokémon - Guía para Phaser

## 📋 Resumen

Se ha implementado el sistema de encuentros Pokémon en el backend. Cuando un jugador se mueve por zonas con encuentros, el servidor puede detectar y generar encuentros aleatorios con Pokémon salvajes.

## 🎯 Flujo de Movimiento Actualizado

El flujo de movimiento ahora incluye la verificación de encuentros **después** de validar transiciones de mapa:

```
1. Cliente envía MOVE → Servidor valida movimiento
2. Servidor verifica si hay transición de mapa
   ├─ Si HAY transición → Ejecuta transición (NO hay encuentro)
   └─ Si NO hay transición → Continúa al paso 3
3. Servidor verifica si el mapa tiene zona de encuentro
   ├─ Si NO tiene zona → Movimiento normal (MOVE_CONFIRMED)
   └─ Si tiene zona → Calcula probabilidad de encuentro
4. Si hay encuentro → Genera Pokémon y envía ENCOUNTER_TRIGGERED
5. Si NO hay encuentro → Movimiento normal (MOVE_CONFIRMED)
```

## 📨 Nuevo Evento WebSocket: `ENCOUNTER_TRIGGERED`

Cuando el servidor detecta un encuentro, envía este evento al cliente:

### Estructura del Mensaje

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

### Campos del Payload

- **`battleId`** (string): ID único de la batalla/encuentro. Úsalo para identificar esta batalla específica.
- **`pokemon`** (string): Nombre del Pokémon encontrado (en minúsculas, formato de @pkmn/dex).
  - Ejemplos: `"pidgey"`, `"rattata"`, `"pikachu"`
- **`level`** (number): Nivel del Pokémon salvaje (generado aleatoriamente entre min_level y max_level de la zona).
- **`locationArea`** (string): Nombre de la location-area donde ocurrió el encuentro (útil para debugging).

### ⚠️ Importante

- **NO se envía `MOVE_CONFIRMED`** cuando hay un encuentro. El evento `ENCOUNTER_TRIGGERED` reemplaza la confirmación de movimiento.
- El jugador **NO se mueve** cuando hay encuentro. El servidor no actualiza la posición del jugador.
- El encuentro ocurre **antes** de que el movimiento se complete visualmente.

## 🎮 Qué Debes Implementar en Phaser

### 1. Manejar el Evento `ENCOUNTER_TRIGGERED`

Cuando recibas este evento:

1. **Detener el movimiento del jugador** (si está en animación)
2. **Mostrar la escena de batalla** o **transición a la batalla**
3. **Pasar los datos del encuentro** a tu sistema de batalla:
   - `pokemon`: Para cargar sprite/datos del Pokémon
   - `level`: Para calcular stats del Pokémon
   - `battleId`: Para identificar la batalla en futuras acciones

### 2. Ejemplo de Código (Pseudocódigo)

```javascript
// En tu handler de mensajes WebSocket
websocket.on('message', (message) => {
  const data = JSON.parse(message.data);
  
  switch(data.type) {
    case 'ENCOUNTER_TRIGGERED':
      handleEncounter(data.payload);
      break;
    case 'MOVE_CONFIRMED':
      // Solo se envía si NO hay encuentro
      handleMoveConfirmed(data.payload);
      break;
    // ... otros casos
  }
});

function handleEncounter(payload) {
  // 1. Detener movimiento del jugador
  player.stopMovement();
  
  // 2. Guardar datos del encuentro
  currentBattle = {
    battleId: payload.battleId,
    enemyPokemon: payload.pokemon,
    enemyLevel: payload.level
  };
  
  // 3. Transición a escena de batalla
  scene.transition('BattleScene', {
    battleId: payload.battleId,
    enemyPokemon: payload.pokemon,
    enemyLevel: payload.level
  });
}
```

### 3. Integración con Sistema de Movimiento

Asegúrate de que:

- Cuando envías `MOVE`, no asumas que siempre recibirás `MOVE_CONFIRMED`
- Si recibes `ENCOUNTER_TRIGGERED`, **no** actualices la posición del jugador
- El jugador debe permanecer en su posición anterior hasta que la batalla termine

### 4. Manejo de Estados

Sugerencia de estados para el jugador:

```javascript
const PlayerState = {
  IDLE: 'idle',
  MOVING: 'moving',
  IN_BATTLE: 'in_battle',  // Nuevo estado
  TRANSITIONING: 'transitioning'
};
```

Cuando recibas `ENCOUNTER_TRIGGERED`:
- Cambia el estado a `IN_BATTLE`
- Bloquea nuevos movimientos hasta que la batalla termine

## 🔧 Configuración de Mapas

Los mapas que tienen zonas de encuentro están configurados en el backend en `config/map-encounters.php`. 

**No necesitas hacer nada especial en Phaser** - el servidor se encarga de todo. Solo necesitas manejar el evento cuando llegue.

## 📊 Probabilidades de Encuentro

- Las probabilidades se calculan automáticamente por el servidor
- Cada zona tiene su propia probabilidad (definida en `max_chance`)
- El servidor usa la versión **FireRed** de los datos de encuentros
- Los niveles de los Pokémon se generan aleatoriamente dentro del rango de la zona

## 🧪 Testing

Para probar encuentros:

1. **Mapea un mapa a una zona de encuentro** en `config/map-encounters.php`:
   ```php
   '3.0' => 'kanto-route-1-area',
   ```

2. **Mueve al jugador** por ese mapa

3. **Espera el evento** `ENCOUNTER_TRIGGERED` (puede tardar varios movimientos dependiendo de la probabilidad)

4. **Verifica los datos** del encuentro en el payload

## 🐛 Debugging

Si no recibes encuentros:

- Verifica que el mapa esté mapeado en `config/map-encounters.php`
- Verifica que la zona tenga datos en `showdown-service/config/encounters.json`
- Revisa los logs del servidor para ver si hay errores
- Las probabilidades pueden ser bajas - prueba moviéndote muchas veces

## 🏁 Finalización de Batalla

### Evento: `BATTLE_ENDED`

Cuando una batalla termina (ya sea por victoria, derrota, o huida), el servidor envía el evento `BATTLE_ENDED`:

```json
{
  "type": "BATTLE_ENDED",
  "payload": {
    "battleId": "battle_67890abcdef12345",
    "winner": "player",  // "player" | "enemy" | "fled"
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

### Campos del Payload

- **`battleId`** (string): ID de la batalla que terminó (debe coincidir con el `battleId` del `ENCOUNTER_TRIGGERED`)
- **`winner`** (string): Quién ganó la batalla
  - `"player"`: El jugador ganó
  - `"enemy"`: El enemigo ganó (jugador perdió)
  - `"fled"`: El jugador huyó
- **`experienceGained`** (number): Experiencia ganada (solo si el jugador ganó)
- **`playerStats`** (object): Stats actualizados del jugador después de la batalla
  - `hp`: HP actual
  - `maxHp`: HP máximo
  - `level`: Nivel actual
  - `experience`: Experiencia total acumulada

### Qué Hacer Cuando Recibes `BATTLE_ENDED`

1. **Cerrar la escena de batalla** (`BattleScene`)
2. **Actualizar stats del jugador** con los valores de `playerStats`
3. **Mostrar resultado** (victoria/derrota/huida)
4. **Si ganó**: Mostrar experiencia ganada
5. **Reactivar movimiento del jugador** (unfreeze world, permitir input)
6. **NO notificar al servidor** - el servidor ya sabe que la batalla terminó

### Ejemplo de Implementación

```javascript
function handleBattleEnded(payload) {
  // 1. Cerrar escena de batalla
  scene.transition('WorldScene');
  
  // 2. Actualizar stats del jugador
  player.hp = payload.playerStats.hp;
  player.maxHp = payload.playerStats.maxHp;
  player.level = payload.playerStats.level;
  player.experience = payload.playerStats.experience;
  
  // 3. Mostrar resultado
  if (payload.winner === 'player') {
    showVictoryMessage(`Ganaste! +${payload.experienceGained} EXP`);
  } else if (payload.winner === 'enemy') {
    showDefeatMessage('Has perdido la batalla');
  } else if (payload.winner === 'fled') {
    showMessage('Has huido de la batalla');
  }
  
  // 4. Reactivar movimiento
  world.unfreeze();
  world.encounterActive = false;
  
  // 5. El jugador puede moverse de nuevo
  enablePlayerInput();
}
```

### ⚠️ Importante

- **NO necesitas notificar al servidor** cuando sales de la batalla. El servidor ya sabe que la batalla terminó porque él mismo la procesó.
- El servidor **siempre** envía `BATTLE_ENDED` cuando una batalla termina, independientemente de cómo termine.
- El jugador **NO puede moverse** hasta que recibas `BATTLE_ENDED` y reactives el input.
- Si el jugador cierra la conexión durante una batalla, el servidor la terminará automáticamente.

## 📝 Próximos Pasos (Futuro)

Una vez implementes el manejo de `ENCOUNTER_TRIGGERED` y `BATTLE_ENDED`, el siguiente paso será:

1. **Acciones de Batalla**: El cliente enviará acciones como `BATTLE_ACTION` con movimientos
2. **Actualizaciones de Batalla**: El servidor enviará `BATTLE_UPDATE` con el estado de cada turno

## ❓ Preguntas Frecuentes

**P: ¿Puedo seguir moviéndome durante un encuentro?**  
R: No. El servidor no procesará movimientos mientras hay un encuentro activo. Debes manejar esto en el cliente bloqueando el input.

**P: ¿Qué pasa si el jugador cierra la conexión durante un encuentro?**  
R: El encuentro se pierde. El servidor no persiste encuentros no iniciados.

**P: ¿Puedo cancelar un encuentro?**  
R: No en esta fase. Una vez que recibes `ENCOUNTER_TRIGGERED`, debes iniciar la batalla.

**P: ¿Los encuentros ocurren en todas las tiles?**  
R: Sí, si el mapa tiene zona de encuentro configurada, cualquier movimiento puede generar un encuentro (basado en probabilidad).

**P: ¿El servidor enviará algún evento cuando la batalla termine?**  
R: Sí, el servidor envía `BATTLE_ENDED` cuando la batalla termina (victoria, derrota o huida). No necesitas notificar al servidor cuando sales de la batalla.

**P: ¿Debo notificar al servidor cuando el jugador sale de la batalla?**  
R: No. El servidor ya sabe que la batalla terminó porque él mismo la procesó. Solo necesitas manejar el evento `BATTLE_ENDED` que el servidor te envía.

## 📞 Contacto

Si tienes dudas sobre la implementación o encuentras problemas, contacta al equipo de backend.

---

**Última actualización**: Fase 1 - Sistema de Encuentros (Batallas pendientes)

