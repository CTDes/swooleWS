# Plan de Migración: Swoole → Node.js

## 📊 Análisis de Rendimiento Esperado

### Mejoras Esperadas

| Métrica | Swoole Actual | Node.js Optimizado | Mejora |
|---------|---------------|-------------------|--------|
| **Conexiones concurrentes** | ~10,000 | ~50,000+ | 5x |
| **Latencia (p95)** | ~20-30ms | ~5-10ms | 3x |
| **Throughput (msg/seg)** | ~50,000 | ~200,000+ | 4x |
| **Memoria por conexión** | ~8-12KB | ~2-4KB | 3x |
| **Overhead PHP→Node.js** | HTTP overhead | Directo | Eliminado |

### Por Qué Node.js Será Más Rápido

1. **uWebSockets.js**: Escrito en C++, extremadamente optimizado
2. **Sin serialización HTTP**: Llamadas directas a servicios Node.js
3. **V8 Engine**: Optimizaciones JIT avanzadas
4. **Mejor gestión de memoria**: Menos garbage collection overhead
5. **Worker Threads**: CPU-intensive tasks sin bloquear event loop

---

## 🏗️ Arquitectura Target

### Stack Tecnológico

```typescript
// Core
- Node.js 20+ (LTS)
- TypeScript 5+
- uWebSockets.js (WebSocket server)
- Express/Fastify (HTTP REST API)

// Base de Datos
- mysql2 (con connection pooling)
- ioredis (Redis client optimizado)

// WebSocket
- uWebSockets.js (ultra-fast)
- Socket.io (fallback si necesitas features adicionales)

// Utilidades
- pino (logging rápido)
- zod (validación)
- jsonwebtoken (JWT)
```

### Estructura de Proyecto

```
game-server/
├── src/
│   ├── server.ts              # Entry point (uWebSockets.js)
│   ├── http-server.ts          # Express/Fastify para REST API
│   │
│   ├── managers/              # Estado en memoria
│   │   ├── ConnectionManager.ts
│   │   ├── RoomManager.ts
│   │   ├── PlayerManager.ts
│   │   ├── BattleManager.ts
│   │   ├── TradeManager.ts
│   │   └── PartyManager.ts
│   │
│   ├── handlers/              # Handlers de mensajes
│   │   ├── MessageHandler.ts
│   │   ├── MoveHandler.ts
│   │   ├── BattleHandler.ts
│   │   └── ...
│   │
│   ├── services/              # Lógica de negocio
│   │   ├── AuthService.ts
│   │   ├── EncounterService.ts
│   │   ├── BattleService.ts
│   │   └── ...
│   │
│   ├── repositories/          # Acceso a datos
│   │   ├── PlayerRepository.ts
│   │   └── ...
│   │
│   ├── cache/                # Redis
│   │   ├── RedisConnection.ts
│   │   └── TokenBlacklist.ts
│   │
│   └── utils/
│       ├── logger.ts
│       └── ...
│
├── config/
│   ├── server.ts
│   ├── database.ts
│   └── redis.ts
│
├── package.json
├── tsconfig.json
└── Dockerfile
```

---

## 🚀 Plan de Migración (Fases)

### Fase 1: Setup y Infraestructura (Semana 1)

#### Día 1-2: Configuración Base
- [ ] Crear estructura de proyecto Node.js/TypeScript
- [ ] Configurar TypeScript, ESLint, Prettier
- [ ] Setup Docker para Node.js
- [ ] Configurar package.json con dependencias

#### Día 3-4: Conexiones Base
- [ ] Implementar conexión MySQL (mysql2)
- [ ] Implementar conexión Redis (ioredis)
- [ ] Crear Repositories base (Player, PlayerData)
- [ ] Migrar esquema de BD (si necesario)

#### Día 5: Servidor WebSocket Base
- [ ] Setup uWebSockets.js server
- [ ] Implementar handlers básicos (connect, disconnect)
- [ ] Configurar logging (pino)
- [ ] Tests básicos de conexión

### Fase 2: Autenticación y Conexión (Semana 2)

#### Día 1-2: Auth Service
- [ ] Migrar AuthService a TypeScript
- [ ] Implementar JWT con jsonwebtoken
- [ ] Implementar TokenBlacklist en Redis
- [ ] Endpoints HTTP REST (register, login, logout)

#### Día 3-4: WebSocket Connection
- [ ] Implementar ConnectionManager
- [ ] Handler de CONNECT con validación JWT
- [ ] Cargar estado del jugador al conectar
- [ ] Tests de autenticación

#### Día 5: Reconexión
- [ ] Lógica de reconexión
- [ ] Restaurar estado del jugador
- [ ] Tests de reconexión

### Fase 3: Salas y Movimiento (Semana 3)

#### Día 1-2: Room Manager
- [ ] Migrar RoomManager a TypeScript
- [ ] Integración con Redis para estado compartido
- [ ] Broadcast a salas
- [ ] Tests de salas

#### Día 3-4: Movimiento
- [ ] Migrar MoveHandler
- [ ] Validación de movimientos
- [ ] Rate limiting
- [ ] Colisiones usando mapas Tiled
- [ ] Tests de movimiento

#### Día 5: Cambio de Mapas
- [ ] Migrar MapHandler
- [ ] Parser de mapas Tiled (JSON)
- [ ] Transiciones entre mapas
- [ ] Tests de cambio de mapas

### Fase 4: Batallas (Semana 4)

#### Día 1-2: Encuentros
- [ ] Migrar EncounterService
- [ ] Integración directa con showdown-service (sin HTTP overhead)
- [ ] Cache en Redis
- [ ] Tests de encuentros

#### Día 3-4: Batallas
- [ ] Migrar BattleManager y BattleService
- [ ] Procesamiento de turnos
- [ ] Cálculo de daño
- [ ] Tests de batallas

#### Día 5: Experiencia
- [ ] Migrar ExperienceService
- [ ] Cálculo de experiencia y niveles
- [ ] Tests de experiencia

### Fase 5: Features Sociales (Semana 5)

#### Día 1-2: Chat
- [ ] Migrar ChatHandler
- [ ] Rate limiting de chat
- [ ] Tests de chat

#### Día 3-4: Trade
- [ ] Migrar TradeManager y TradeHandler
- [ ] Validación de items
- [ ] Ejecución atómica
- [ ] Tests de trade

#### Día 5: Parties
- [ ] Migrar PartyManager y PartyHandler
- [ ] Invitaciones
- [ ] Tests de parties

### Fase 6: Optimización y Testing (Semana 6)

#### Día 1-2: Optimizaciones
- [ ] Optimizar broadcast (batch updates)
- [ ] Connection pooling MySQL
- [ ] Redis connection pooling
- [ ] Memory profiling

#### Día 3-4: Performance Testing
- [ ] Load testing (Artillery, k6)
- [ ] Benchmark vs Swoole
- [ ] Optimizaciones basadas en resultados

#### Día 5: Documentación
- [ ] Documentar API
- [ ] Guía de deployment
- [ ] README actualizado

---

## 🔧 Implementación Técnica Clave

### 1. Servidor WebSocket con uWebSockets.js

```typescript
import uWS from 'uWebSockets.js';

const app = uWS.App({});

app.ws('/*', {
  compression: uWS.SHARED_COMPRESSOR,
  maxPayloadLength: 16 * 1024 * 1024,
  idleTimeout: 60,
  
  open: (ws, req) => {
    // Handle connection
    const url = Buffer.from(req.getUrl()).toString();
    // ... autenticación
  },
  
  message: (ws, message, isBinary) => {
    // Handle message
    const data = JSON.parse(Buffer.from(message).toString());
    // ... routing
  },
  
  close: (ws, code, message) => {
    // Handle disconnect
  }
});

app.listen(9501, (listenSocket) => {
  if (listenSocket) {
    console.log('WebSocket server listening on port 9501');
  }
});
```

### 2. Integración Directa con Servicios Node.js

```typescript
// Antes (PHP → HTTP → Node.js)
const encounter = await httpClient.get('/api/v2/encounter', {...});

// Después (Node.js directo)
import { generateEncounter } from '../showdown-service/src/services/encounter';
const encounter = await generateEncounter(mapId, playerLevel);
```

### 3. Worker Threads para Tareas Pesadas

```typescript
import { Worker } from 'worker_threads';

// Para auto-save (no bloquea event loop)
const saveWorker = new Worker('./workers/auto-save.js');

saveWorker.postMessage({ type: 'save_all' });
```

### 4. Connection Pooling Optimizado

```typescript
import mysql from 'mysql2/promise';

const pool = mysql.createPool({
  host: process.env.DB_HOST,
  user: process.env.DB_USER,
  password: process.env.DB_PASSWORD,
  database: process.env.DB_DATABASE,
  waitForConnections: true,
  connectionLimit: 20,
  queueLimit: 0,
  enableKeepAlive: true,
  keepAliveInitialDelay: 0
});
```

---

## 📈 Optimizaciones Específicas

### 1. Eliminar Overhead HTTP

**Antes (PHP):**
```php
$httpClient = new HttpClient($showdownServiceUrl);
$encounter = $httpClient->get('/api/v2/encounter', $params);
// Overhead: ~5-10ms por request
```

**Después (Node.js):**
```typescript
// Llamada directa o HTTP interno optimizado
const encounter = await encounterService.generate(mapId, level);
// Overhead: ~0.1-0.5ms
```

### 2. uWebSockets.js vs ws

- **ws**: ~50,000 conexiones, ~100MB RAM
- **uWebSockets.js**: ~500,000 conexiones, ~50MB RAM
- **10x mejor rendimiento**

### 3. Batch Updates

```typescript
// Agrupar múltiples updates en un solo mensaje
const batch = [];
players.forEach(player => {
  batch.push({
    id: player.id,
    position: player.position
  });
});
broadcast({ type: 'PLAYERS_UPDATE', players: batch });
```

### 4. Memory Management

```typescript
// Usar WeakMap para referencias débiles
const playerConnections = new WeakMap();

// Limpiar conexiones muertas periódicamente
setInterval(() => {
  cleanupDeadConnections();
}, 60000);
```

---

## 🧪 Testing y Benchmarks

### Load Testing

```bash
# Instalar Artillery
npm install -g artillery

# Ejecutar test
artillery run load-test.yml
```

### Comparación de Performance

```typescript
// Benchmark script
const start = performance.now();
// ... operación
const end = performance.now();
console.log(`Operation took ${end - start}ms`);
```

### Métricas a Medir

- Conexiones concurrentes máximas
- Latencia p50, p95, p99
- Throughput (mensajes/segundo)
- Uso de memoria
- CPU usage
- Tiempo de respuesta de endpoints

---

## 🚨 Consideraciones Importantes

### 1. Migración Gradual

- Mantener Swoole corriendo durante migración
- Migrar feature por feature
- Testing exhaustivo antes de cada deploy

### 2. Compatibilidad

- Mantener mismo protocolo WebSocket
- Mismas estructuras de mensajes JSON
- Misma API REST

### 3. Rollback Plan

- Tener Swoole listo para rollback
- Feature flags para activar/desactivar Node.js
- Monitoreo constante

---

## 📊 Resultados Esperados

### Performance

- **3-5x más conexiones concurrentes**
- **2-3x menor latencia**
- **4-5x mayor throughput**
- **50-70% menos uso de memoria**

### Desarrollo

- **Unificación del stack** (todo Node.js)
- **Mejor tooling** (TypeScript, debugging)
- **Más fácil de mantener**
- **Mejor integración con servicios existentes**

---

## ⏱️ Timeline

- **Total**: 6 semanas
- **Fase 1-2**: Setup y Auth (2 semanas)
- **Fase 3-4**: Core features (2 semanas)
- **Fase 5**: Features sociales (1 semana)
- **Fase 6**: Optimización y testing (1 semana)

---

## ✅ Checklist de Migración

- [ ] Setup inicial completado
- [ ] Autenticación funcionando
- [ ] WebSocket básico funcionando
- [ ] Movimiento y salas funcionando
- [ ] Batallas funcionando
- [ ] Features sociales funcionando
- [ ] Performance testing completado
- [ ] Documentación actualizada
- [ ] Deploy a producción
- [ ] Monitoreo activo

---

**Nota**: Este plan asume migración completa. Considera también migración gradual feature por feature para reducir riesgo.

