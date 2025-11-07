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

## 📝 Próximos Pasos (Futuro)

Una vez implementes el manejo de `ENCOUNTER_TRIGGERED`, el siguiente paso será:

1. **Sistema de Batallas**: El servidor enviará más eventos relacionados con batallas
2. **Acciones de Batalla**: El cliente enviará acciones como `BATTLE_ACTION` con movimientos
3. **Resultados de Batalla**: El servidor enviará resultados, experiencia ganada, etc.

## ❓ Preguntas Frecuentes

**P: ¿Puedo seguir moviéndome durante un encuentro?**  
R: No. El servidor no procesará movimientos mientras hay un encuentro activo. Debes manejar esto en el cliente bloqueando el input.

**P: ¿Qué pasa si el jugador cierra la conexión durante un encuentro?**  
R: El encuentro se pierde. El servidor no persiste encuentros no iniciados.

**P: ¿Puedo cancelar un encuentro?**  
R: No en esta fase. Una vez que recibes `ENCOUNTER_TRIGGERED`, debes iniciar la batalla.

**P: ¿Los encuentros ocurren en todas las tiles?**  
R: Sí, si el mapa tiene zona de encuentro configurada, cualquier movimiento puede generar un encuentro (basado en probabilidad).

## 📞 Contacto

Si tienes dudas sobre la implementación o encuentras problemas, contacta al equipo de backend.

---

**Última actualización**: Fase 1 - Sistema de Encuentros (Batallas pendientes)

