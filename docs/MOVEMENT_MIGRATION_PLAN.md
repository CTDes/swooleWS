# Plan de Migración: Sistema de Movimiento (Nivel 3 → Nivel 2)

## 📋 Resumen Ejecutivo

**Objetivo**: Migrar el sistema de movimiento de **Nivel 3 (Hardcore - Servidor Autoritativo)** a **Nivel 2 (Híbrido - Cliente Autoritativo con Validación Periódica)** para mejorar la escalabilidad sin comprometer la seguridad crítica.

**Beneficio Esperado**: 
- **5x más capacidad** con la misma infraestructura
- **Latencia percibida cero** para el jugador
- **Mantiene seguridad** en áreas críticas (economía, batallas, PvP)

**Impacto**: Solo afecta el movimiento en overworld. Batallas, economía y zonas críticas mantienen Nivel 3.

---

## 🔍 Análisis del Estado Actual

### Sistema Actual (Nivel 3)

**Flujo Actual:**
```
1. Cliente presiona tecla → Envía MOVE {direction, tileX, tileY}
2. Servidor recibe MOVE
3. Servidor valida:
   - Rate limiting (10 movimientos/seg)
   - Distancia (máx 1 tile)
   - Colisiones (isWalkable)
   - Transiciones de mapa
   - Encuentros
4. Servidor actualiza posición en Redis
5. Servidor hace broadcast PLAYER_MOVED
6. Servidor envía MOVE_CONFIRMED
7. Cliente actualiza posición visual
```

**Problemas:**
- ❌ Cada movimiento requiere validación completa en servidor
- ❌ Latencia de red perceptible (round-trip por movimiento)
- ❌ No escala más allá de 5,000-8,000 jugadores concurrentes
- ❌ CPU del servidor limitado por validaciones constantes

**Archivos Involucrados:**
- `src/Handlers/MessageHandler.php` - `handleMove()`
- `src/Services/MapService.php` - `validateMovement()`
- `src/Managers/PlayerManager.php` - `updatePosition()`
- `src/Managers/RateLimiter.php` - `checkMove()`
- `src/Cache/PlayerStateCache.php` - `updatePosition()`

---

## 🎯 Sistema Target (Nivel 2 Híbrido)

### Flujo Target

**Cliente (Movimiento Local):**
```
1. Usuario presiona tecla
2. Cliente valida colisión localmente (usando datos de mapa)
3. Cliente mueve sprite inmediatamente (client-side prediction)
4. Cliente almacena posición local
5. Cliente envía POSITION_UPDATE cada 1-2 segundos (batch)
```

**Servidor (Validación Periódica):**
```
1. Servidor recibe POSITION_UPDATE cada 2-3 segundos
2. Servidor valida coherencia:
   - Distancia desde última posición válida
   - Velocidad máxima permitida
   - Colisiones críticas
   - Transiciones de mapa
3. Si válido → Actualiza posición en Redis
4. Si inválido → Envía POSITION_CORRECTED + rollback
5. Servidor hace broadcast periódico de posiciones
```

**Eventos Críticos (Siguen siendo Nivel 3):**
- Transiciones de mapa → Validación inmediata
- Encuentros → Validación inmediata
- Entrada a zonas críticas → Cambio a Nivel 3

---

## 📐 Arquitectura Propuesta

### Componentes Nuevos

#### 1. **MovementSnapshotService** (Nuevo)
```php
// src/Services/MovementSnapshotService.php
- validateSnapshot(playerId, position, timestamp)
- detectAnomalies(playerId, currentPos, previousPos, timeDelta)
- calculateMaxAllowedDistance(timeDelta)
- rollbackPosition(playerId, lastValidPosition)
```

**Responsabilidades:**
- Validar snapshots de posición cada 2-3 segundos
- Detectar anomalías (teleports, speed hacks)
- Calcular velocidad máxima permitida
- Ejecutar rollback si detecta problemas

#### 2. **MovementValidator** (Nuevo)
```php
// src/Services/MovementValidator.php
- validateCoherence(playerId, fromPos, toPos, timeDelta)
- checkSpeedLimit(fromPos, toPos, timeDelta)
- checkCollisions(mapId, position)
- checkCriticalEvents(mapId, position)
```

**Responsabilidades:**
- Validar coherencia de movimiento
- Verificar límites de velocidad
- Validar colisiones críticas
- Detectar eventos importantes (transiciones, encuentros)

#### 3. **ClientPositionTracker** (Nuevo)
```php
// src/Cache/ClientPositionTracker.php
- saveClientPosition(playerId, position, timestamp)
- getLastValidPosition(playerId)
- getPositionHistory(playerId, window)
- clearHistory(playerId)
```

**Responsabilidades:**
- Trackear posiciones reportadas por cliente
- Mantener historial para detección de anomalías
- Almacenar última posición válida (para rollback)

#### 4. **Modificaciones a MessageHandler**
```php
// Nuevo handler: handlePositionUpdate()
// Modificar: handleMove() → Deprecar gradualmente
```

---

## 🗺️ Plan de Implementación (Fases)

### **FASE 1: Preparación e Infraestructura** (Semana 1)

#### 1.1 Crear Servicios Base
- [ ] Crear `MovementSnapshotService`
- [ ] Crear `MovementValidator`
- [ ] Crear `ClientPositionTracker` (Redis-based)
- [ ] Crear tests unitarios básicos

#### 1.2 Configuración
- [ ] Agregar configuración en `config/server.php`:
  ```php
  'movement' => [
      'snapshot_interval' => 3, // segundos
      'max_speed' => 2.0, // tiles/segundo
      'anomaly_threshold' => 3, // strikes antes de kick
      'rollback_enabled' => true,
  ]
  ```

#### 1.3 Cache de Colisiones
- [ ] Implementar cache de colisiones en memoria
- [ ] Pre-cargar datos de mapas en Redis al iniciar
- [ ] Optimizar `MapService::isWalkable()` para usar cache

**Entregables:**
- Servicios base creados y testeados
- Configuración lista
- Cache de colisiones funcionando

---

### **FASE 2: Sistema de Snapshots** (Semana 2)

#### 2.1 Implementar Snapshot Handler
- [ ] Crear `handlePositionUpdate()` en `MessageHandler`
- [ ] Implementar validación de snapshots
- [ ] Implementar detección de anomalías
- [ ] Implementar sistema de rollback

#### 2.2 Timer de Validación Periódica
- [ ] Agregar timer en `Server::onWorkerStart()`
- [ ] Ejecutar validación cada 3 segundos para todos los jugadores activos
- [ ] Batch processing para eficiencia

#### 2.3 Sistema de Anomalías
- [ ] Detectar teleports (distancia > velocidad máxima)
- [ ] Detectar speed hacks (velocidad > límite)
- [ ] Sistema de strikes (3 strikes = warning, 5 = kick temporal)
- [ ] Logging de anomalías para análisis

**Entregables:**
- Handler de snapshots funcionando
- Timer de validación activo
- Sistema de detección de anomalías operativo

---

### **FASE 3: Cliente - Client-Side Movement** (Semana 3)

#### 3.1 Modificar Cliente (Phaser)
- [ ] Implementar movimiento local sin esperar servidor
- [ ] Implementar validación de colisiones en cliente
- [ ] Implementar client-side prediction
- [ ] Enviar `POSITION_UPDATE` cada 2-3 segundos (no cada movimiento)

#### 3.2 Manejo de Rollback
- [ ] Implementar sistema de rollback en cliente
- [ ] Interpolación suave cuando servidor corrige posición
- [ ] Manejo de `POSITION_CORRECTED` del servidor

#### 3.3 Optimizaciones Cliente
- [ ] Cache de datos de colisiones del mapa
- [ ] Batch de posiciones antes de enviar
- [ ] Throttling inteligente de updates

**Nota**: Esta fase requiere coordinación con el equipo de frontend/cliente.

**Entregables:**
- Cliente maneja movimiento localmente
- Sistema de rollback funcionando
- Updates periódicos al servidor

---

### **FASE 4: Transiciones y Eventos Críticos** (Semana 4)

#### 4.1 Mantener Validación Inmediata para Eventos Críticos
- [ ] Transiciones de mapa → Validación inmediata (Nivel 3)
- [ ] Encuentros → Validación inmediata (Nivel 3)
- [ ] Entrada a zonas críticas → Cambio a Nivel 3

#### 4.2 Sistema de Zonas
- [ ] Crear sistema de flags de zona (normal/crítica)
- [ ] Detectar entrada/salida de zonas críticas
- [ ] Cambiar modo de validación según zona

#### 4.3 Broadcast Optimizado
- [ ] Broadcast periódico de posiciones (no cada movimiento)
- [ ] Delta updates (solo cambios)
- [ ] Interpolación en cliente para movimiento suave

**Entregables:**
- Eventos críticos mantienen Nivel 3
- Sistema de zonas funcionando
- Broadcast optimizado

---

### **FASE 5: Testing y Optimización** (Semana 5)

#### 5.1 Testing
- [ ] Tests de carga (1000+ jugadores concurrentes)
- [ ] Tests de detección de anomalías
- [ ] Tests de rollback
- [ ] Tests de transiciones
- [ ] Tests de zonas críticas

#### 5.2 Optimización
- [ ] Profiling de validaciones
- [ ] Optimizar queries a Redis
- [ ] Optimizar batch processing
- [ ] Ajustar intervalos según métricas

#### 5.3 Monitoreo
- [ ] Métricas de anomalías detectadas
- [ ] Métricas de rollbacks ejecutados
- [ ] Métricas de latencia percibida
- [ ] Métricas de capacidad (jugadores/servidor)

**Entregables:**
- Tests completos pasando
- Optimizaciones aplicadas
- Dashboard de métricas funcionando

---

### **FASE 6: Migración Gradual y Rollback Plan** (Semana 6)

#### 6.1 Feature Flag
- [ ] Implementar feature flag para activar/desactivar Nivel 2
- [ ] Permitir rollback rápido si hay problemas
- [ ] A/B testing opcional

#### 6.2 Migración Gradual
- [ ] Activar en servidor de staging
- [ ] Activar en servidor de producción con % de jugadores
- [ ] Monitorear métricas críticas
- [ ] Escalar gradualmente a 100%

#### 6.3 Deprecación de MOVE
- [ ] Mantener `handleMove()` por compatibilidad (deprecated)
- [ ] Logging de uso de MOVE antiguo
- [ ] Migrar clientes gradualmente
- [ ] Remover `handleMove()` después de migración completa

**Entregables:**
- Feature flag funcionando
- Migración exitosa
- Sistema antiguo deprecado

---

## 📊 Nuevos Mensajes del Protocolo

### Cliente → Servidor

#### POSITION_UPDATE (Nuevo)
```json
{
  "type": "POSITION_UPDATE",
  "payload": {
    "position": {
      "tileX": 10,
      "tileY": 15
    },
    "facing": "right",
    "timestamp": 1699123456,
    "sequence": 42
  }
}
```

**Frecuencia**: Cada 2-3 segundos (no cada movimiento)

**Validación Cliente:**
- Cliente valida colisiones localmente
- Cliente solo envía si posición cambió
- Cliente incluye timestamp y sequence number

### Servidor → Cliente

#### POSITION_CORRECTED (Nuevo)
```json
{
  "type": "POSITION_CORRECTED",
  "payload": {
    "position": {
      "tileX": 9,
      "tileY": 15
    },
    "reason": "speed_anomaly" | "collision" | "teleport_detected",
    "strikes": 2
  }
}
```

**Cuándo enviar:**
- Servidor detecta anomalía
- Servidor ejecuta rollback
- Servidor corrige posición del jugador

#### POSITION_VALIDATED (Nuevo)
```json
{
  "type": "POSITION_VALIDATED",
  "payload": {
    "position": {
      "tileX": 10,
      "tileY": 15
    },
    "timestamp": 1699123456
  }
}
```

**Cuándo enviar:**
- Opcional: Confirmar que snapshot fue válido
- Puede omitirse para reducir tráfico

#### PLAYER_POSITIONS_BATCH (Nuevo)
```json
{
  "type": "PLAYER_POSITIONS_BATCH",
  "payload": {
    "players": [
      {
        "playerId": "player-123",
        "position": {"tileX": 10, "tileY": 15},
        "facing": "right"
      },
      // ... más jugadores
    ],
    "timestamp": 1699123456
  }
}
```

**Frecuencia**: Cada 1-2 segundos (broadcast periódico)

**Optimización**: Solo incluir jugadores que cambiaron de posición

---

## 🔒 Seguridad y Validaciones

### Validaciones que se Mantienen (Nivel 3)

1. **Transiciones de Mapa**
   - Validación inmediata
   - Verificación de triggers
   - Verificación de dirección

2. **Encuentros**
   - Validación inmediata al detectar trigger
   - Generación server-side
   - Imposible forzar encuentros

3. **Zonas Críticas**
   - Gyms → Nivel 3
   - PvP Areas → Nivel 3
   - Victory Road → Nivel 3
   - Trading Zones → Nivel 3

4. **Economía**
   - 100% servidor (no cambia)
   - Trades → Nivel 3
   - Market → Nivel 3

### Validaciones Nuevas (Nivel 2)

1. **Snapshots Periódicos**
   - Validación cada 2-3 segundos
   - Verificación de coherencia
   - Detección de anomalías

2. **Límites de Velocidad**
   - Máximo 2 tiles/segundo
   - Detección de speed hacks
   - Rollback automático

3. **Detección de Teleports**
   - Distancia > velocidad máxima × tiempo
   - Rollback + warning
   - 3 strikes = kick temporal

4. **Sistema de Strikes**
   - 1 strike = warning (log)
   - 3 strikes = warning al jugador
   - 5 strikes = kick temporal (30 segundos)
   - 10 strikes = ban temporal (1 hora)

---

## 📈 Métricas y Monitoreo

### Métricas Clave a Implementar

#### Performance
- `movement.snapshots.processed` - Snapshots procesados/segundo
- `movement.validation.time` - Tiempo promedio de validación
- `movement.anomalies.detected` - Anomalías detectadas/segundo
- `movement.rollbacks.executed` - Rollbacks ejecutados/segundo

#### Seguridad
- `movement.anomalies.by_type` - Tipo de anomalías (speed, teleport, collision)
- `movement.strikes.total` - Total de strikes acumulados
- `movement.kicks.temporary` - Kicks temporales ejecutados
- `movement.bans.temporary` - Bans temporales ejecutados

#### Capacidad
- `players.concurrent` - Jugadores concurrentes
- `players.per_server` - Jugadores por servidor
- `movement.updates.per_second` - Updates de posición/segundo
- `server.cpu.usage` - Uso de CPU del servidor

### Dashboard Sugerido

```
┌─────────────────────────────────────┐
│ Movement System Metrics             │
├─────────────────────────────────────┤
│ Snapshots/sec: 1,234               │
│ Anomalies/sec: 12                  │
│ Rollbacks/sec: 3                   │
│ Avg Validation Time: 2.3ms          │
│                                     │
│ Anomalies by Type:                  │
│ - Speed: 45%                       │
│ - Teleport: 30%                    │
│ - Collision: 25%                   │
│                                     │
│ Active Players: 3,456              │
│ Players/Server: 864                 │
└─────────────────────────────────────┘
```

---

## ⚠️ Riesgos y Mitigaciones

### Riesgo 1: Speed Hacks Sutiles
**Riesgo**: Jugadores pueden moverse 1.5x más rápido sin ser detectados

**Mitigación**:
- Validación de velocidad más estricta
- Historial de posiciones para detectar patrones
- Machine learning para detectar anomalías sutiles (futuro)

### Riesgo 2: Noclip Temporal
**Riesgo**: Jugadores pueden pasar por paredes entre snapshots

**Mitigación**:
- Validación de colisiones en snapshot
- Rollback si detecta posición inválida
- Sistema de strikes para disuadir

### Riesgo 3: Desincronización Cliente-Servidor
**Riesgo**: Cliente y servidor pueden desincronizarse

**Mitigación**:
- Rollback suave en cliente
- Interpolación de posición
- Sincronización periódica forzada

### Riesgo 4: Aumento de Tráfico de Red
**Riesgo**: Broadcasts periódicos pueden aumentar tráfico

**Mitigación**:
- Delta updates (solo cambios)
- Compresión de mensajes
- Throttling inteligente

---

## 🧪 Plan de Testing

### Tests Unitarios

1. **MovementSnapshotService**
   - `testValidateSnapshot_ValidPosition()`
   - `testValidateSnapshot_InvalidSpeed()`
   - `testValidateSnapshot_TeleportDetected()`
   - `testRollbackPosition()`

2. **MovementValidator**
   - `testValidateCoherence_Valid()`
   - `testValidateCoherence_InvalidSpeed()`
   - `testCheckSpeedLimit()`
   - `testCheckCollisions()`

3. **ClientPositionTracker**
   - `testSaveClientPosition()`
   - `testGetLastValidPosition()`
   - `testGetPositionHistory()`

### Tests de Integración

1. **Flujo Completo de Movimiento**
   - Cliente mueve → Servidor valida → Broadcast
   - Cliente mueve rápido → Servidor detecta → Rollback

2. **Sistema de Anomalías**
   - Speed hack → Detección → Strike → Kick
   - Teleport → Detección → Rollback

3. **Transiciones**
   - Movimiento normal → Trigger → Transición inmediata

### Tests de Carga

1. **1000 Jugadores Concurrentes**
   - Validar que snapshots se procesan correctamente
   - Validar que no hay degradación de performance

2. **5000 Jugadores Concurrentes**
   - Validar escalabilidad
   - Validar que CPU no se satura

3. **10000 Jugadores Concurrentes**
   - Validar límites del sistema
   - Identificar bottlenecks

---

## 📝 Checklist de Implementación

### Pre-requisitos
- [ ] Documento de arquitectura revisado y aprobado
- [ ] Equipo de frontend/cliente notificado
- [ ] Servidor de staging configurado
- [ ] Sistema de monitoreo listo

### Fase 1: Preparación
- [ ] `MovementSnapshotService` creado
- [ ] `MovementValidator` creado
- [ ] `ClientPositionTracker` creado
- [ ] Configuración agregada
- [ ] Cache de colisiones implementado
- [ ] Tests unitarios pasando

### Fase 2: Snapshots
- [ ] `handlePositionUpdate()` implementado
- [ ] Timer de validación funcionando
- [ ] Sistema de anomalías operativo
- [ ] Tests de integración pasando

### Fase 3: Cliente
- [ ] Movimiento local implementado
- [ ] Client-side prediction funcionando
- [ ] Sistema de rollback en cliente
- [ ] Updates periódicos al servidor
- [ ] Tests end-to-end pasando

### Fase 4: Eventos Críticos
- [ ] Transiciones mantienen Nivel 3
- [ ] Encuentros mantienen Nivel 3
- [ ] Sistema de zonas funcionando
- [ ] Broadcast optimizado

### Fase 5: Testing
- [ ] Tests de carga completados
- [ ] Optimizaciones aplicadas
- [ ] Dashboard de métricas funcionando

### Fase 6: Migración
- [ ] Feature flag implementado
- [ ] Migración en staging exitosa
- [ ] Migración en producción (gradual)
- [ ] Sistema antiguo deprecado

---

## 🔄 Plan de Rollback

### Si hay Problemas Críticos

1. **Rollback Inmediato**
   - Activar feature flag para desactivar Nivel 2
   - Sistema vuelve a Nivel 3 automáticamente
   - Tiempo estimado: < 1 minuto

2. **Análisis Post-Mortem**
   - Revisar logs de anomalías
   - Identificar causa raíz
   - Ajustar validaciones si es necesario

3. **Reintento Gradual**
   - Corregir problemas identificados
   - Re-activar con % menor de jugadores
   - Escalar gradualmente

---

## 📚 Referencias

- [MMO_ARCHITECTURE_GUIDE.md](./MMO_ARCHITECTURE_GUIDE.md) - Documento base de arquitectura
- [ARCHITECTURE_AND_IMPLEMENTATION.md](./ARCHITECTURE_AND_IMPLEMENTATION.md) - Arquitectura actual
- [PHASER_CLIENT_SPEC.md](./PHASER_CLIENT_SPEC.md) - Especificación del cliente

---

## ❓ Preguntas para Aclarar

Antes de comenzar la implementación, necesito aclarar:

1. **Intervalo de Snapshots**: ¿2 o 3 segundos? (Recomendado: 3 segundos para balance)

2. **Velocidad Máxima**: ¿Cuál es la velocidad máxima permitida? (Recomendado: 2 tiles/segundo)

3. **Sistema de Strikes**: ¿Cuántos strikes antes de kick/ban? (Propuesto: 3 warning, 5 kick, 10 ban)

4. **Cliente**: ¿Tienes acceso al código del cliente Phaser para coordinación?

5. **Zonas Críticas**: ¿Qué zonas específicas deben mantener Nivel 3? (Gyms, PvP, Trading, etc.)

6. **Feature Flag**: ¿Tienes sistema de feature flags o prefieres configuración simple?

7. **Monitoreo**: ¿Qué sistema de monitoreo usas? (Para integrar métricas)

8. **Testing**: ¿Tienes ambiente de staging para testing antes de producción?

---

**Documento creado**: Enero 2025  
**Versión**: 1.0  
**Estado**: Pendiente de Aprobación

