# Especificación Técnica: Backend Multijugador para Juego Phaser

## 📋 Índice
1. [Resumen Ejecutivo](#resumen-ejecutivo)
2. [Arquitectura General](#arquitectura-general)
3. [Stack Tecnológico](#stack-tecnológico)
4. [Requisitos Funcionales](#requisitos-funcionales)
5. [Protocolo de Comunicación](#protocolo-de-comunicación)
6. [Modelos de Datos](#modelos-de-datos)
7. [APIs y Endpoints](#apis-y-endpoints)
8. [Sistema de Salas](#sistema-de-salas)
9. [Sincronización de Estado](#sincronización-de-estado)
10. [Manejo de Errores y Reconexión](#manejo-de-errores-y-reconexión)
11. [Seguridad](#seguridad)
12. [Escalabilidad y Performance](#escalabilidad-y-performance)
13. [Preguntas Pendientes de Clarificación](#preguntas-pendientes-de-clarificación)

---

## 1. Resumen Ejecutivo

### Objetivo
Desarrollar un backend multijugador en tiempo real utilizando **Swoole** que permita a múltiples jugadores interactuar en un juego estilo Pokémon desarrollado en Phaser 3. El sistema debe gestionar salas por mapa, sincronización de posiciones, batallas y cambios de mapas.

### Concepto Clave: Salas por Mapa
- **Cada mapa del juego = una sala/room**
- Los jugadores solo ven y pueden interactuar con otros jugadores en su misma sala
- Al cambiar de mapa, el jugador automáticamente cambia de sala
- Cada sala mantiene su propio estado (jugadores presentes, posiciones, enemigos)

### Características Principales
- ✅ Conexión WebSocket persistente
- ✅ Sincronización de posiciones en tiempo real
- ✅ Gestión de salas dinámicas
- ✅ Sistema de batallas PvE (PvP en fase futura)
- ✅ Sistema híbrido de enemigos (privados y compartidos según contexto)
- ✅ Cambio de mapas con migración de jugadores entre salas
- ✅ Persistencia de datos del jugador
- ✅ Chat por sala
- ✅ Sistema de intercambio (trade) entre jugadores
- ✅ Sistema de grupos/parties

---

## 2. Arquitectura General

### 2.1 Diagrama de Arquitectura

```
┌─────────────┐
│   Cliente   │
│  (Phaser)   │
└──────┬──────┘
       │ WebSocket (JSON)
       │
┌──────▼─────────────────────────────────────────┐
│         Swoole WebSocket Server                │
│  ┌──────────────────────────────────────────┐ │
│  │  ConnectionManager (gestión conexiones)  │ │
│  └──────────────────────────────────────────┘ │
│  ┌──────────────────────────────────────────┐ │
│  │  RoomManager (gestión de salas/mapas)    │ │
│  └──────────────────────────────────────────┘ │
│  ┌──────────────────────────────────────────┐ │
│  │  PlayerManager (estado de jugadores)     │ │
│  └──────────────────────────────────────────┘ │
│  ┌──────────────────────────────────────────┐ │
│  │  BattleManager (gestión de batallas)     │ │
│  └──────────────────────────────────────────┘ │
│  ┌──────────────────────────────────────────┐ │
│  │  MessageHandler (router de mensajes)     │ │
│  └──────────────────────────────────────────┘ │
└──────┬─────────────────────────────────────────┘
       │
       │ MySQL/Redis
       │
┌──────▼──────┐
│  Database   │
│  (Persist.) │
└─────────────┘
```

### 2.2 Componentes Principales

#### 2.2.1 ConnectionManager
- Gestiona todas las conexiones WebSocket activas
- Mantiene un registro de conexión → playerId
- Maneja reconexiones y timeouts
- Detecta desconexiones

#### 2.2.2 RoomManager
- Gestiona las salas (una por mapa)
- Asigna jugadores a salas según el mapa actual
- Notifica a otros jugadores cuando alguien entra/sale
- Limpia salas vacías (opcional)

#### 2.2.3 PlayerManager
- Mantiene el estado de cada jugador conectado
- Sincroniza posición, dirección, stats
- Gestiona cambios de mapa
- Persiste datos en base de datos

#### 2.2.4 BattleManager
- Gestiona batallas activas
- Valida acciones de batalla
- Sincroniza estado de batalla entre jugadores (si aplica)
- Procesa turnos

#### 2.2.5 MessageHandler
- Router centralizado de mensajes
- Valida formato de mensajes
- Enruta a handlers específicos
- Gestiona errores de mensajes inválidos

---

## 3. Stack Tecnológico

### 3.1 Backend Core

#### Swoole (Requerido)
- **Versión**: 4.8+ o 5.0+
- **Motivo**: WebSocket server de alto rendimiento, coroutines, async I/O
- **Extensiones necesarias**:
  - `ext-swoole`
  - `ext-pdo` (para MySQL)
  - `ext-redis` (opcional, para cache/sesiones)
  - `ext-json`

#### PHP
- **Versión**: 8.1+ (recomendado 8.2+)
- Configuración:
  ```ini
  memory_limit = 256M
  max_execution_time = 0 (para workers de Swoole)
  ```

### 3.2 Base de Datos

#### MySQL/MariaDB
- **Versión**: 8.0+
- **Uso**: Persistencia de datos de jugadores, inventario, progreso
- **Tablas principales**:
  - `players` (datos del jugador)
  - `inventory` (items del jugador)
  - `battle_history` (historial de batallas, opcional)
  - `player_sessions` (sesiones activas)

#### Redis (Opcional pero Recomendado)
- **Versión**: 6.0+
- **Uso**:
  - Cache de estado de salas
  - Pub/Sub para comunicación entre workers (si se escala horizontalmente)
  - Rate limiting
  - Session storage

### 3.3 Infraestructura

#### Servidor
- **SO**: Linux (Ubuntu 22.04+ / Debian 11+ / CentOS 8+)
- **Proceso Manager**: Supervisor o systemd (para mantener Swoole corriendo)

#### Nginx (Opcional)
- Proxy reverso para WebSocket
- Balanceador de carga (si se escala)
- SSL/TLS termination

### 3.4 Herramientas de Desarrollo

- **Composer**: Gestión de dependencias PHP
- **PHPUnit**: Tests unitarios
- **Git**: Control de versiones

---

## 4. Requisitos Funcionales

### 4.1 Autenticación y Sesión

#### RF-001: Login/Autenticación
- **Prioridad**: ALTA
- **Descripción**: El jugador debe autenticarse antes de conectarse al juego
- **Flujo**:
  1. Cliente envía credenciales (usuario/password o token)
  2. Servidor valida y retorna `playerId` y `sessionToken`
  3. Cliente usa `sessionToken` para autenticar conexión WebSocket
- **Seguridad**: Tokens con expiración (ej: 24h)

#### RF-002: Reconexión
- **Prioridad**: ALTA
- **Descripción**: Si un jugador se desconecta, puede reconectar y recuperar su estado
- **Flujo**:
  1. Cliente envía `sessionToken` al reconectar
  2. Servidor valida token y restaura:
     - Sala actual (mapa)
     - Posición en el mapa
     - Stats básicos
  3. Notifica a otros jugadores en la sala

### 4.2 Gestión de Salas

#### RF-003: Unión a Sala
- **Prioridad**: ALTA
- **Descripción**: Al conectarse, el jugador se une a la sala del mapa inicial
- **Comportamiento**:
  - Si la sala no existe, se crea
  - Si la sala existe, se une
  - Se notifica a otros jugadores en la sala

#### RF-004: Cambio de Sala (Cambio de Mapa)
- **Prioridad**: ALTA
- **Descripción**: Cuando un jugador cambia de mapa, cambia de sala
- **Flujo**:
  1. Jugador solicita cambio de mapa
  2. Servidor valida que el mapa existe
  3. Servidor:
     - Remueve jugador de sala actual
     - Notifica a otros jugadores en sala anterior
     - Añade jugador a nueva sala
     - Notifica a otros jugadores en nueva sala
  4. Envía estado completo de la nueva sala al jugador

#### RF-005: Estado de Sala
- **Prioridad**: ALTA
- **Descripción**: Cada sala mantiene:
   - Lista de jugadores presentes (con posiciones)
   - Mapa actual
   - Timestamp de última actualización

### 4.3 Sincronización de Posiciones

#### RF-006: Movimiento del Jugador
- **Prioridad**: ALTA
- **Descripción**: Sincronizar posición de jugadores en tiempo real
- **Flujo**:
  1. Cliente envía `MOVE` cuando el jugador se mueve
  2. Servidor valida movimiento (colisiones, etc.)
  3. Si válido:
     - Actualiza posición en servidor
     - Broadcast a otros jugadores en la sala
  4. Si inválido:
     - Envía corrección de posición al cliente

#### RF-007: Sincronización de Dirección
- **Prioridad**: MEDIA
- **Descripción**: Sincronizar dirección a la que mira el jugador
- **Comportamiento**: Similar a movimiento, pero menos crítico

#### RF-008: Rate Limiting de Movimientos
- **Prioridad**: MEDIA
- **Descripción**: Limitar frecuencia de mensajes de movimiento para prevenir spam
- **Threshold**: Máximo 10 mensajes/segundo por jugador

### 4.4 Sistema de Batallas

#### RF-009: Iniciar Batalla PvE (Autoridad del Servidor)
- **Prioridad**: ALTA
- **Descripción**: El servidor inicia batallas automáticamente cuando detecta un encuentro
- **Flujo**:
  1. Servidor detecta encuentro (ver RF-013)
  2. Servidor genera enemigo (especie, nivel, stats) - **todo calculado en servidor**
  3. Servidor crea instancia de batalla
  4. Servidor congela movimiento del jugador y notifica a otros jugadores
  5. Servidor envía `ENCOUNTER_TRIGGERED` al cliente con datos del enemigo generado
  6. Cliente muestra la batalla
- **Seguridad**: El cliente NO puede enviar `BATTLE_START` - solo el servidor puede iniciar batallas

#### RF-010: Procesar Acciones de Batalla
- **Prioridad**: ALTA
- **Descripción**: Procesar acciones del jugador en batalla
- **Flujo**:
  1. Cliente envía `BATTLE_ACTION` con acción (ataque, defensa, etc.)
  2. Servidor valida acción
  3. Servidor procesa turno (jugador + enemigo)
  4. Envía resultado al cliente
  5. Si batalla termina, actualiza stats del jugador y persiste

#### RF-011: Finalizar Batalla
- **Prioridad**: ALTA
- **Descripción**: Cuando una batalla termina
- **Comportamiento**:
  - Actualizar stats del jugador (HP, experiencia, etc.)
  - Persistir en base de datos
  - Liberar estado de batalla
  - Notificar a otros jugadores que el jugador está disponible (opcional)

### 4.5 Gestión de Enemigos

#### RF-012: Sistema Híbrido de Enemigos
- **Prioridad**: ALTA
- **Descripción**: Sistema híbrido de enemigos (privados y compartidos según contexto)
- **Comportamiento**:
  - **Enemigos Privados (por defecto)**: Durante la aventura normal, cada jugador tiene su propia instancia de enemigos basada en su progreso
    - Los enemigos se generan dinámicamente al momento del encuentro
    - La especie del enemigo se decide cuando ocurre el encuentro
    - No se sincronizan entre jugadores
  - **Enemigos Compartidos (eventos/salas especiales)**: 
    - Durante eventos especiales, ciertas salas tienen enemigos compartidos
    - Los enemigos compartidos son visibles para todos los jugadores en la sala
    - Los enemigos de evento (bosses) permanecen mientras dure el evento
    - Se sincronizan entre jugadores (posición, estado)
  - **Configuración por Sala**: Cada sala/mapa tiene una configuración que indica si usa enemigos privados o compartidos

#### RF-013: Encuentros con Enemigos (Autoridad del Servidor)
- **Prioridad**: ALTA
- **Descripción**: Detección y generación de encuentros jugador-enemigo - **100% del lado del servidor**
- **Comportamiento**:
  - **El cliente NO puede iniciar batallas**: El cliente solo envía movimientos, el servidor decide si hay encuentro
  - **Enemigos Privados**: 
    - El servidor detecta automáticamente cuando un jugador está en una posición donde puede haber un encuentro
    - El servidor genera el encuentro dinámicamente basado en:
      - Posición actual del jugador
      - Progreso del jugador (nivel, experiencia)
      - Probabilidades de encuentro configuradas por mapa
    - **La especie, nivel y stats se determinan completamente en el servidor** (basado en progreso del jugador)
    - El cliente NO puede especificar qué enemigo quiere enfrentar
    - No requiere sincronización con otros jugadores
  - **Enemigos Compartidos (Eventos)**:
    - Los enemigos están pre-spawneados en la sala por el servidor
    - Todos los jugadores ven los mismos enemigos (sincronizados por el servidor)
    - El servidor valida que el jugador está en la posición correcta para iniciar batalla
    - Si un jugador derrota a un enemigo compartido, el servidor lo elimina para todos (o respawna según reglas del evento)
  - **Flujo de Encuentro**:
    1. Cliente envía `MOVE` con nueva posición
    2. Servidor valida movimiento y actualiza posición
    3. Servidor verifica si la nueva posición tiene probabilidad de encuentro
    4. Si hay encuentro, servidor genera enemigo (especie, nivel, stats) y envía `ENCOUNTER_TRIGGERED`
    5. Cliente muestra la batalla
  - **Validación crítica**: El cliente NO puede enviar `BATTLE_START` directamente - solo el servidor puede iniciar batallas

### 4.6 Sistema de Chat

#### RF-015: Chat por Sala
- **Prioridad**: MEDIA
- **Descripción**: Los jugadores pueden chatear con otros jugadores en la misma sala
- **Comportamiento**:
  - Mensajes visibles solo para jugadores en la misma sala
  - Formato: `[username]: mensaje`
  - Rate limiting: máximo 10 mensajes por minuto por jugador
  - Validación: filtrar contenido inapropiado (opcional)
- **Fase**: MVP (implementar en fase 1)

#### RF-016: Chat Privado (Futuro)
- **Prioridad**: BAJA
- **Descripción**: Mensajes directos entre jugadores
- **Fase**: Fase 2 (post-MVP)

### 4.7 Sistema de Intercambio (Trade)

#### RF-017: Intercambio entre Jugadores
- **Prioridad**: MEDIA
- **Descripción**: Los jugadores pueden intercambiar items entre sí
- **Flujo**:
  1. Jugador A solicita intercambio a Jugador B
  2. Jugador B acepta o rechaza
  3. Si acepta, ambos seleccionan items a intercambiar
  4. Ambos confirman el intercambio
  5. Servidor valida y ejecuta el intercambio
  6. Actualiza inventarios de ambos jugadores
- **Validaciones**:
  - Ambos jugadores deben estar en la misma sala
  - Ambos jugadores deben estar cerca (distancia <= 2 tiles)
  - Validar que los items existen y pertenecen a los jugadores
  - Validar límites de inventario
- **Fase**: MVP (implementar en fase 1)

### 4.8 Sistema de Grupos (Parties)

#### RF-018: Crear y Unirse a Grupos
- **Prioridad**: MEDIA
- **Descripción**: Los jugadores pueden formar grupos/parties
- **Funcionalidades**:
  - Crear grupo (líder del grupo)
  - Invitar jugadores a unirse
  - Aceptar/rechazar invitaciones
  - Abandonar grupo
  - Disolver grupo (líder)
- **Límites**:
  - Máximo 4-6 jugadores por grupo (configurable)
- **Beneficios** (futuro):
  - Ver posición de miembros del grupo en el mapa
  - Compartir experiencia en batallas
  - Chat de grupo
- **Fase**: MVP (implementar en fase 1, funcionalidades básicas)

### 4.9 Persistencia de Datos

#### RF-019: Guardar Estado del Jugador
- **Prioridad**: ALTA
- **Descripción**: Persistir datos del jugador periódicamente
- **Datos a persistir**:
  - Posición actual (mapa, tileX, tileY)
  - Stats (HP, nivel, experiencia)
  - Inventario
  - Última actualización
- **Frecuencia**: 
  - Al cambiar de mapa
  - Al finalizar batalla
  - Al completar intercambio
  - Cada 30 segundos (background)
  - Al desconectar

---

## 5. Protocolo de Comunicación

### 5.1 Formato de Mensajes

Todos los mensajes son **JSON** sobre WebSocket.

#### Estructura General
```json
{
  "type": "MESSAGE_TYPE",
  "payload": { ... },
  "timestamp": 1234567890,
  "requestId": "uuid-optional"  // Para correlacionar request/response
}
```

### 5.2 Mensajes Cliente → Servidor

#### CONNECT
```json
{
  "type": "CONNECT",
  "payload": {
    "sessionToken": "token-from-login",
    "playerId": "player-uuid"
  }
}
```

#### MOVE
```json
{
  "type": "MOVE",
  "payload": {
    "direction": "up" | "down" | "left" | "right",
    "tileX": 10,
    "tileY": 15
  }
}
```

#### CHANGE_MAP
```json
{
  "type": "CHANGE_MAP",
  "payload": {
    "mapId": "route1"
  }
}
```

**⚠️ NOTA IMPORTANTE**: El cliente NO puede enviar `BATTLE_START`. El servidor decide automáticamente cuando hay un encuentro y envía `ENCOUNTER_TRIGGERED` al cliente.

#### BATTLE_ACTION
```json
{
  "type": "BATTLE_ACTION",
  "payload": {
    "action": "attack" | "defend" | "run",
    "target": "enemy-id"  // opcional
  }
}
```

#### CHAT_MESSAGE
```json
{
  "type": "CHAT_MESSAGE",
  "payload": {
    "message": "Hello everyone!"
  }
}
```

#### TRADE_REQUEST
```json
{
  "type": "TRADE_REQUEST",
  "payload": {
    "targetPlayerId": "player-uuid"
  }
}
```

#### TRADE_RESPONSE
```json
{
  "type": "TRADE_RESPONSE",
  "payload": {
    "tradeId": "trade-uuid",
    "accepted": true | false
  }
}
```

#### TRADE_ADD_ITEM
```json
{
  "type": "TRADE_ADD_ITEM",
  "payload": {
    "tradeId": "trade-uuid",
    "itemId": "item-uuid",
    "quantity": 1
  }
}
```

#### TRADE_CONFIRM
```json
{
  "type": "TRADE_CONFIRM",
  "payload": {
    "tradeId": "trade-uuid"
  }
}
```

#### TRADE_CANCEL
```json
{
  "type": "TRADE_CANCEL",
  "payload": {
    "tradeId": "trade-uuid"
  }
}
```

#### PARTY_CREATE
```json
{
  "type": "PARTY_CREATE",
  "payload": {}
}
```

#### PARTY_INVITE
```json
{
  "type": "PARTY_INVITE",
  "payload": {
    "targetPlayerId": "player-uuid"
  }
}
```

#### PARTY_ACCEPT
```json
{
  "type": "PARTY_ACCEPT",
  "payload": {
    "partyId": "party-uuid"
  }
}
```

#### PARTY_LEAVE
```json
{
  "type": "PARTY_LEAVE",
  "payload": {
    "partyId": "party-uuid"
  }
}
```

#### PING
```json
{
  "type": "PING",
  "payload": {}
}
```

### 5.3 Mensajes Servidor → Cliente

#### CONNECTED
```json
{
  "type": "CONNECTED",
  "payload": {
    "playerId": "player-uuid",
    "currentMap": "route1",
    "position": {
      "tileX": 10,
      "tileY": 15
    },
    "roomState": {
      "players": [
        {
          "playerId": "other-player-uuid",
          "username": "Player2",
          "position": { "tileX": 12, "tileY": 16 },
          "facing": "down"
        }
      ]
    }
  }
}
```

#### PLAYER_JOINED
```json
{
  "type": "PLAYER_JOINED",
  "payload": {
    "playerId": "new-player-uuid",
    "username": "NewPlayer",
    "position": { "tileX": 8, "tileY": 10 },
    "facing": "up"
  }
}
```

#### PLAYER_LEFT
```json
{
  "type": "PLAYER_LEFT",
  "payload": {
    "playerId": "player-uuid"
  }
}
```

#### PLAYER_MOVED
```json
{
  "type": "PLAYER_MOVED",
  "payload": {
    "playerId": "player-uuid",
    "position": { "tileX": 11, "tileY": 15 },
    "facing": "right"
  }
}
```

#### POSITION_CORRECTED
```json
{
  "type": "POSITION_CORRECTED",
  "payload": {
    "position": { "tileX": 10, "tileY": 15 },
    "reason": "INVALID_MOVE" | "COLLISION" | "TELEPORT_DETECTED"
  }
}
```
**⚠️ IMPORTANTE**: Este mensaje se envía cuando el servidor detecta una posición inválida del cliente y la corrige.

#### MAP_CHANGED
```json
{
  "type": "MAP_CHANGED",
  "payload": {
    "mapId": "route1",
    "spawnPoint": { "tileX": 5, "tileY": 5 },
    "roomState": {
      "players": [ ... ]
    }
  }
}
```

#### ENCOUNTER_TRIGGERED
```json
{
  "type": "ENCOUNTER_TRIGGERED",
  "payload": {
    "battleId": "battle-uuid",
    "enemy": {
      "enemyId": "enemy-uuid",
      "species": "Pikachu",
      "name": "Wild Pikachu",
      "hp": 50,
      "maxHp": 50,
      "level": 5,
      "attack": 10,
      "defense": 5,
      "speed": 8
    },
    "player": {
      "hp": 100,
      "maxHp": 100,
      "level": 1
    }
  }
}
```
**⚠️ IMPORTANTE**: Este mensaje es enviado SOLO por el servidor cuando detecta un encuentro. El cliente nunca puede solicitar un encuentro.

#### BATTLE_STARTED
```json
{
  "type": "BATTLE_STARTED",
  "payload": {
    "battleId": "battle-uuid",
    "enemy": {
      "enemyId": "enemy-uuid",
      "name": "Wild Pokémon",
      "hp": 50,
      "maxHp": 50,
      "level": 5
    },
    "player": {
      "hp": 100,
      "maxHp": 100,
      "level": 1
    }
  }
}
```

#### BATTLE_UPDATE
```json
{
  "type": "BATTLE_UPDATE",
  "payload": {
    "battleId": "battle-uuid",
    "turn": 1,
    "action": "attack",
    "damage": 15,
    "playerHp": 85,
    "enemyHp": 35,
    "isFinished": false
  }
}
```

#### BATTLE_ENDED
```json
{
  "type": "BATTLE_ENDED",
  "payload": {
    "battleId": "battle-uuid",
    "winner": "player",
    "experienceGained": 50,
    "playerStats": {
      "hp": 85,
      "level": 1,
      "experience": 50
    }
  }
}
```

#### ERROR
```json
{
  "type": "ERROR",
  "payload": {
    "code": "INVALID_MOVE" | "BATTLE_NOT_FOUND" | "UNAUTHORIZED" | "ROOM_FULL" | ...,
    "message": "Human readable error message",
    "requestId": "uuid-if-applicable"
  }
}
```

#### CHAT_MESSAGE_RECEIVED
```json
{
  "type": "CHAT_MESSAGE_RECEIVED",
  "payload": {
    "playerId": "player-uuid",
    "username": "PlayerName",
    "message": "Hello everyone!",
    "timestamp": 1234567890
  }
}
```

#### TRADE_REQUESTED
```json
{
  "type": "TRADE_REQUESTED",
  "payload": {
    "tradeId": "trade-uuid",
    "fromPlayerId": "player-uuid",
    "fromUsername": "PlayerName"
  }
}
```

#### TRADE_UPDATED
```json
{
  "type": "TRADE_UPDATED",
  "payload": {
    "tradeId": "trade-uuid",
    "player1Items": [
      { "itemId": "item-uuid", "quantity": 1 }
    ],
    "player2Items": [
      { "itemId": "item-uuid", "quantity": 2 }
    ],
    "player1Confirmed": false,
    "player2Confirmed": false
  }
}
```

#### TRADE_COMPLETED
```json
{
  "type": "TRADE_COMPLETED",
  "payload": {
    "tradeId": "trade-uuid",
    "receivedItems": [
      { "itemId": "item-uuid", "quantity": 2 }
    ]
  }
}
```

#### TRADE_CANCELLED
```json
{
  "type": "TRADE_CANCELLED",
  "payload": {
    "tradeId": "trade-uuid",
    "reason": "Cancelled by other player"
  }
}
```

#### PARTY_INVITED
```json
{
  "type": "PARTY_INVITED",
  "payload": {
    "partyId": "party-uuid",
    "leaderId": "player-uuid",
    "leaderUsername": "PlayerName"
  }
}
```

#### PARTY_UPDATED
```json
{
  "type": "PARTY_UPDATED",
  "payload": {
    "partyId": "party-uuid",
    "leaderId": "player-uuid",
    "members": [
      {
        "playerId": "player-uuid",
        "username": "PlayerName",
        "level": 5
      }
    ]
  }
}
```

#### PARTY_MEMBER_JOINED
```json
{
  "type": "PARTY_MEMBER_JOINED",
  "payload": {
    "partyId": "party-uuid",
    "playerId": "player-uuid",
    "username": "PlayerName"
  }
}
```

#### PARTY_MEMBER_LEFT
```json
{
  "type": "PARTY_MEMBER_LEFT",
  "payload": {
    "partyId": "party-uuid",
    "playerId": "player-uuid"
  }
}
```

#### PONG
```json
{
  "type": "PONG",
  "payload": {
    "timestamp": 1234567890
  }
}
```

### 5.4 Heartbeat

- Cliente envía `PING` cada 30 segundos
- Servidor responde con `PONG`
- Si no hay respuesta en 60 segundos, servidor cierra conexión

---

## 6. Modelos de Datos

### 6.1 Base de Datos (MySQL)

#### Tabla: `players`
```sql
CREATE TABLE players (
    id VARCHAR(36) PRIMARY KEY,
    username VARCHAR(50) UNIQUE NOT NULL,
    password_hash VARCHAR(255) NOT NULL,
    email VARCHAR(255) UNIQUE,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_username (username)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
```

#### Tabla: `player_data`
```sql
CREATE TABLE player_data (
    player_id VARCHAR(36) PRIMARY KEY,
    current_map VARCHAR(50) NOT NULL,
    tile_x INT NOT NULL,
    tile_y INT NOT NULL,
    hp INT NOT NULL,
    max_hp INT NOT NULL,
    level INT NOT NULL DEFAULT 1,
    experience INT NOT NULL DEFAULT 0,
    facing ENUM('up', 'down', 'left', 'right') DEFAULT 'down',
    last_saved_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (player_id) REFERENCES players(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
```

#### Tabla: `inventory`
```sql
CREATE TABLE inventory (
    id INT AUTO_INCREMENT PRIMARY KEY,
    player_id VARCHAR(36) NOT NULL,
    item_id VARCHAR(50) NOT NULL,
    quantity INT NOT NULL DEFAULT 1,
    FOREIGN KEY (player_id) REFERENCES players(id) ON DELETE CASCADE,
    INDEX idx_player (player_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
```

#### Tabla: `player_sessions`
```sql
CREATE TABLE player_sessions (
    id VARCHAR(36) PRIMARY KEY,
    player_id VARCHAR(36) NOT NULL,
    token VARCHAR(255) UNIQUE NOT NULL,
    expires_at TIMESTAMP NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (player_id) REFERENCES players(id) ON DELETE CASCADE,
    INDEX idx_token (token),
    INDEX idx_player (player_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
```

### 6.2 Estructuras en Memoria (Swoole)

#### Player State (en memoria)
```php
[
    'playerId' => 'uuid',
    'connectionId' => 123,
    'username' => 'PlayerName',
    'roomId' => 'route1',
    'position' => ['tileX' => 10, 'tileY' => 15],
    'facing' => 'down',
    'isInBattle' => false,
    'battleId' => null,
    'lastActivity' => timestamp
]
```

#### Room State (en memoria)
```php
[
    'roomId' => 'route1',  // Mismo que mapId
    'mapId' => 'route1',
    'players' => [
        'player-uuid-1' => PlayerState,
        'player-uuid-2' => PlayerState
    ],
    'createdAt' => timestamp,
    'lastActivity' => timestamp
]
```

#### Battle State (en memoria)
```php
[
    'battleId' => 'uuid',
    'playerId' => 'uuid',
    'enemyId' => 'uuid',
    'turn' => 1,
    'playerHp' => 100,
    'enemyHp' => 50,
    'isFinished' => false,
    'winner' => null,
    'createdAt' => timestamp
]
```

---

## 7. APIs y Endpoints

### 7.1 HTTP REST API (Pre-WebSocket)

Estos endpoints se usan **antes** de establecer la conexión WebSocket.

#### POST `/api/auth/register`
- **Descripción**: Registrar nuevo jugador
- **Body**:
  ```json
  {
    "username": "player1",
    "password": "securepassword",
    "email": "player@example.com"
  }
  ```
- **Response**:
  ```json
  {
    "success": true,
    "playerId": "uuid",
    "message": "Registration successful"
  }
  ```

#### POST `/api/auth/login`
- **Descripción**: Login y obtener session token
- **Body**:
  ```json
  {
    "username": "player1",
    "password": "securepassword"
  }
  ```
- **Response**:
  ```json
  {
    "success": true,
    "playerId": "uuid",
    "sessionToken": "jwt-token",
    "expiresAt": "2024-01-01T00:00:00Z"
  }
  ```

#### GET `/api/player/profile`
- **Headers**: `Authorization: Bearer {sessionToken}`
- **Descripción**: Obtener perfil del jugador
- **Response**:
  ```json
  {
    "playerId": "uuid",
    "username": "player1",
    "level": 5,
    "experience": 250,
    "currentMap": "route1"
  }
  ```

### 7.2 WebSocket Server

El servidor WebSocket escucha en un puerto (ej: `9501`).

**URL de conexión**: `ws://server:port` o `wss://server:port` (SSL)

---

## 8. Sistema de Salas

### 8.1 Identificación de Salas

- **RoomId = MapId**: Cada mapa tiene un ID único (ej: `"route1"`, `"pallet_town"`)
- Las salas se crean dinámicamente cuando el primer jugador entra
- Las salas se mantienen en memoria (Swoole) mientras tengan jugadores

### 8.2 Flujo de Cambio de Sala

```
1. Cliente envía CHANGE_MAP { mapId: "route2" }
2. Servidor valida:
   - ¿El mapa existe?
   - ¿El jugador puede acceder? (opcional: restricciones de nivel/progreso)
3. Servidor:
   a. Remueve jugador de sala actual
   b. Envía PLAYER_LEFT a otros jugadores en sala anterior
   c. Crea/une a nueva sala (mapId = "route2")
   d. Envía PLAYER_JOINED a otros jugadores en nueva sala
   e. Envía MAP_CHANGED al jugador con estado completo de nueva sala
4. Jugador ahora está en nueva sala
```

### 8.3 Broadcast en Sala

- Cuando un jugador se mueve, se hace broadcast a **todos los demás jugadores en la misma sala**
- No se envía el mensaje al jugador que originó el movimiento (él ya conoce su posición)

### 8.4 Límites de Salas

- **Límite de jugadores por sala**:
  - **Prototipo**: 10 jugadores por sala (configurable)
  - **Producción**: Sistema escalable para soportar más jugadores (50-100+)
  - Si la sala está llena, enviar error `ROOM_FULL`
  - El sistema debe diseñarse para escalar horizontalmente si es necesario

---

## 9. Sincronización de Estado

### 9.1 Autoridad del Servidor

- **El servidor es la fuente de verdad** (authoritative server)
- El cliente puede predecir movimientos (client-side prediction), pero el servidor valida y corrige
- Si hay discrepancia, el servidor envía corrección

### 9.2 Validación de Movimientos

#### En el Servidor:
1. Verificar que la posición destino no está bloqueada (colisiones)
2. Verificar que el movimiento es válido (solo 1 tile en dirección válida)
3. Verificar rate limiting (no más de X movimientos por segundo)
4. Si válido: actualizar y broadcast
5. Si inválido: enviar corrección al cliente

### 9.3 Sincronización de Enemigos (Sistema Híbrido)

- **Enemigos Privados (por defecto)**:
  - Cada jugador tiene su propia instancia de enemigos
  - Los encuentros se generan dinámicamente cuando ocurren
  - La especie y stats se determinan en el momento del encuentro (basado en progreso del jugador)
  - **No se sincronizan** entre jugadores
  - No requieren estado compartido en el servidor

- **Enemigos Compartidos (Eventos/Salas Especiales)**:
  - Configuración por sala/mapa indica si usa enemigos compartidos
  - Los enemigos están pre-spawneados y visibles para todos en la sala
  - **Se sincronizan** entre jugadores (posición, estado, HP)
  - Si un jugador derrota a un enemigo compartido, desaparece para todos (o respawna según reglas del evento)
  - Los enemigos de evento (bosses) permanecen mientras dure el evento
  - Requieren estado compartido en el servidor (RoomManager mantiene estado de enemigos compartidos)

### 9.4 Estado de Batalla

- Las batallas PvE son **privadas** (solo el jugador las ve)
- El servidor procesa la lógica de batalla
- El cliente solo muestra la UI

---

## 10. Manejo de Errores y Reconexión

### 10.1 Errores Comunes

| Código | Descripción |
|--------|-------------|
| `INVALID_MOVE` | Movimiento inválido (colisión, fuera de rango) |
| `BATTLE_NOT_FOUND` | Batalla no existe o ya terminó |
| `UNAUTHORIZED` | Token inválido o expirado |
| `ROOM_FULL` | Sala llena |
| `MAP_NOT_FOUND` | Mapa no existe |
| `INVALID_MESSAGE` | Formato de mensaje inválido |
| `RATE_LIMIT_EXCEEDED` | Demasiados mensajes |

### 10.2 Reconexión

1. Cliente detecta desconexión (evento `close` en WebSocket)
2. Cliente intenta reconectar con `sessionToken`
3. Servidor:
   - Valida token
   - Restaura estado del jugador (mapa, posición)
   - Re-une a la sala
   - Notifica a otros jugadores
4. Cliente recibe `CONNECTED` con estado actualizado

### 10.3 Timeout y Limpieza

- Si un jugador no envía `PING` en 60 segundos, se considera desconectado
- Servidor:
  - Remueve de sala
  - Guarda estado en BD
  - Notifica a otros jugadores (`PLAYER_LEFT`)
  - Cierra conexión

---

## 11. Seguridad

### 11.1 Autenticación

- **JWT Tokens** para sesiones
- Tokens con expiración (24h)
- Validación en cada conexión WebSocket

### 11.2 Validación de Input

- Validar todos los mensajes del cliente
- Sanitizar strings (username, etc.)
- Validar rangos (posiciones válidas, stats válidos)

### 11.3 Rate Limiting

- Límite de mensajes por segundo por conexión
- Límite de intentos de login (5 por minuto)
- Límite de conexiones por IP (opcional)

### 11.4 Prevención de Cheating - Validaciones Críticas del Servidor

El servidor debe validar y decidir **TODAS** las acciones críticas del juego. El cliente solo puede enviar solicitudes, pero el servidor tiene la autoridad final.

#### 🔴 Áreas Críticas de Seguridad

##### 1. Encuentros y Generación de Enemigos
- **⚠️ CRÍTICO**: El cliente **NO puede** iniciar batallas
- El servidor detecta automáticamente encuentros cuando el jugador se mueve
- El servidor decide:
  - Si hay encuentro (probabilidad basada en posición y mapa)
  - Qué especie de enemigo aparece
  - Nivel del enemigo (basado en progreso del jugador)
  - Stats del enemigo (HP, ataque, defensa, velocidad)
- **Validación**: Rechazar cualquier mensaje `BATTLE_START` del cliente (no debe existir)

##### 2. Movimientos y Posición
- **Validación de colisiones**: Servidor verifica que la posición destino no está bloqueada
- **Validación de distancia**: Solo permitir movimientos de 1 tile en dirección válida
- **Validación de velocidad**: Rate limiting (máximo 10 movimientos/segundo)
- **Corrección de posición**: Si el cliente reporta posición inválida, servidor corrige y envía `POSITION_CORRECTED`
- **Validación de teleportación**: Detectar saltos de posición imposibles (distancia > 1 tile)

##### 3. Batallas y Daño
- **Cálculo de daño**: El servidor calcula TODO el daño, el cliente solo muestra resultados
- **Validación de acciones**: Verificar que la acción es válida para el turno actual
- **Validación de batalla activa**: Verificar que el jugador está en una batalla activa
- **Validación de turnos**: El cliente no puede saltar turnos o hacer acciones fuera de turno
- **Validación de stats**: El servidor mantiene los stats reales, el cliente solo los muestra

##### 4. Stats del Jugador (HP, Nivel, Experiencia)
- **⚠️ CRÍTICO**: El cliente **NO puede** modificar stats directamente
- El servidor calcula y actualiza:
  - HP (daño recibido, curación)
  - Experiencia ganada (basada en enemigos derrotados)
  - Nivel (basado en experiencia acumulada)
  - Stats derivados (ataque, defensa, velocidad)
- **Validación**: Rechazar cualquier mensaje que intente modificar stats directamente

##### 5. Inventario y Items
- **Validación de propiedad**: Verificar que los items pertenecen al jugador
- **Validación de existencia**: Verificar que los items existen en la BD antes de operaciones
- **Validación de cantidad**: Verificar que el jugador tiene la cantidad suficiente
- **Validación de límites**: Verificar límite de inventario antes de agregar items
- **Operaciones críticas**: 
  - Solo el servidor puede agregar/eliminar items
  - El cliente solo puede solicitar acciones (usar item, etc.)
  - El servidor valida y ejecuta

##### 6. Intercambio (Trade)
- **Validación de proximidad**: Ambos jugadores deben estar en la misma sala y a distancia <= 2 tiles
- **Validación de items**: Verificar que ambos jugadores realmente tienen los items que ofrecen
- **Validación de inventario**: Verificar espacio en inventario antes de completar trade
- **Validación de estado**: Ambos jugadores deben estar disponibles (no en batalla, etc.)
- **Atomicidad**: El trade debe ser atómico (todo o nada)

##### 7. Cambio de Mapas
- **Validación de acceso**: Verificar que el jugador puede acceder al mapa (nivel, progreso, etc.)
- **Validación de existencia**: Verificar que el mapa existe
- **Validación de posición**: El jugador solo puede cambiar de mapa desde puntos de transición válidos
- **Prevención de teleportación**: No permitir saltos directos a mapas sin pasar por transiciones

##### 8. Sistema de Grupos
- **Validación de invitaciones**: Verificar que el jugador objetivo existe y está conectado
- **Validación de límites**: Verificar límite de miembros por grupo
- **Validación de liderazgo**: Solo el líder puede disolver el grupo o expulsar miembros

##### 9. Chat y Mensajería
- **Rate limiting**: Máximo 10 mensajes por minuto por jugador
- **Validación de contenido**: Filtrar contenido inapropiado (opcional pero recomendado)
- **Validación de longitud**: Limitar longitud de mensajes (ej: 200 caracteres)
- **Validación de sala**: Verificar que el jugador está en la sala antes de enviar mensajes

##### 10. Autenticación y Sesiones
- **Validación de tokens**: Verificar que el token es válido y no ha expirado
- **Validación de propiedad**: Verificar que el token pertenece al playerId
- **Prevención de sesiones múltiples**: Opcional: permitir solo una sesión activa por jugador

#### ✅ Principios de Validación

1. **Never Trust the Client**: El servidor asume que el cliente puede estar comprometido
2. **Authoritative Server**: El servidor es la única fuente de verdad
3. **Validate Everything**: Validar todos los mensajes del cliente
4. **Log Suspicious Activity**: Registrar intentos de acciones inválidas para análisis
5. **Graceful Rejection**: Rechazar acciones inválidas sin romper la experiencia del jugador

#### 📋 Checklist de Validaciones por Mensaje

| Mensaje Cliente | Validaciones Necesarias |
|----------------|------------------------|
| `MOVE` | Colisiones, distancia, rate limiting, posición válida |
| `CHANGE_MAP` | Acceso al mapa, existencia del mapa, posición válida |
| `BATTLE_ACTION` | Batalla activa, turno válido, acción permitida |
| `TRADE_REQUEST` | Proximidad, jugadores disponibles, misma sala |
| `TRADE_ADD_ITEM` | Propiedad del item, cantidad suficiente, trade activo |
| `TRADE_CONFIRM` | Trade activo, ambos items validados, inventario disponible |
| `PARTY_INVITE` | Jugador objetivo existe, límite de grupo, mismo mapa |
| `CHAT_MESSAGE` | Rate limiting, longitud, contenido, sala válida |

#### 🚨 Acciones Automáticas del Servidor (No Requieren Cliente)

- **Detección de encuentros**: Basado en movimiento del jugador
- **Generación de enemigos**: Especie, nivel, stats calculados en servidor
- **Cálculo de daño**: Todas las fórmulas de daño en servidor
- **Actualización de stats**: Experiencia, nivel, HP actualizados por servidor
- **Persistencia**: Guardado automático cada 30 segundos

### 11.5 SSL/TLS

- Usar `wss://` en producción
- Certificados SSL válidos

---

## 12. Escalabilidad y Performance

### 12.1 Arquitectura Escalable

#### Opción A: Single Server (Inicial)
- Un servidor Swoole maneja todas las conexiones
- Límite: ~10,000 conexiones concurrentes (depende de hardware)

#### Opción B: Multi-Worker (Recomendado)
- Swoole con múltiples workers
- Cada worker maneja un subconjunto de conexiones
- Workers comparten estado vía Redis o memoria compartida

#### Opción C: Horizontal Scaling (Futuro)
- Múltiples servidores Swoole
- Redis Pub/Sub para comunicación entre servidores
- Load balancer (Nginx) distribuye conexiones

### 12.2 Optimizaciones

- **Compresión de mensajes**: Comprimir JSON grandes (opcional)
- **Batch updates**: Agrupar múltiples actualizaciones en un mensaje
- **Delta sync**: Enviar solo cambios, no estado completo
- **Spatial partitioning**: Dividir mapas grandes en zonas (futuro)

### 12.3 Monitoreo

- **Métricas a trackear**:
  - Conexiones activas
  - Mensajes por segundo
  - Latencia (ping/pong)
  - Uso de CPU/Memoria
  - Errores por tipo

---

## 13. Decisiones de Diseño Implementadas

### ✅ Respuestas a Preguntas Críticas

1. **Sistema de Enemigos**: **Híbrido**
   - Por defecto: Enemigos privados generados dinámicamente al momento del encuentro
   - Eventos/Salas especiales: Enemigos compartidos pre-spawneados
   - Los encuentros se generan dinámicamente (especie se decide en el momento)
   - Los enemigos de evento (bosses) permanecen mientras dure el evento

2. **Batallas PvP**: **Sí, en el futuro**
   - PvP será implementado en fase futura (post-MVP)
   - No bloquea la implementación del MVP

3. **Límite de jugadores por sala**: **10 para prototipo, escalable**
   - Prototipo: 10 jugadores por sala (configurable)
   - Sistema diseñado para escalar a 50-100+ jugadores por sala
   - Si la sala está llena, error `ROOM_FULL`

4. **Interacción entre jugadores**: **Sí, todas las features**
   - ✅ Chat por sala (MVP)
   - ✅ Intercambio de items (trade) (MVP)
   - ✅ Sistema de grupos/parties (MVP)

5. **Persistencia de enemigos**: **Generación dinámica**
   - Los encuentros se generan al momento del encuentro
   - Los enemigos de evento permanecen mientras dure el evento
   - No hay respawn tradicional (cada encuentro es nuevo)

### 📋 Notas de Implementación

- El sistema de enemigos híbrido requiere configuración por sala/mapa
- Chat, Trade y Grupos deben implementarse en el MVP (Fase 1)
- El sistema debe ser escalable desde el inicio para soportar más jugadores

---

## 14. Plan de Implementación Sugerido

### Fase 1: MVP (3-4 semanas)
- ✅ Autenticación (login/register)
- ✅ Conexión WebSocket básica
- ✅ Sistema de salas (una sala por mapa)
- ✅ Sincronización de posiciones
- ✅ Cambio de mapas
- ✅ Sistema de batallas PvE
- ✅ Sistema híbrido de enemigos (privados y compartidos)
- ✅ Chat por sala
- ✅ Sistema de intercambio (trade)
- ✅ Sistema de grupos/parties básico

### Fase 2: Optimizaciones (1-2 semanas)
- ✅ Rate limiting
- ✅ Reconexión robusta
- ✅ Optimización de mensajes
- ✅ Validación robusta de acciones
- ✅ Persistencia de resultados

### Fase 3: Features Adicionales (según necesidades)
- Chat privado
- Mejoras en sistema de grupos (compartir experiencia, etc.)
- PvP (batallas jugador vs jugador)
- Estadísticas globales
- Panel de administración

---

## 15. Ejemplo de Código (Pseudocódigo PHP/Swoole)

### Estructura de Directorios Sugerida

```
backend/
├── config/
│   ├── database.php
│   └── server.php
├── src/
│   ├── Server.php              # Servidor Swoole principal
│   ├── Managers/
│   │   ├── ConnectionManager.php
│   │   ├── RoomManager.php
│   │   ├── PlayerManager.php
│   │   └── BattleManager.php
│   ├── Handlers/
│   │   ├── MessageHandler.php
│   │   ├── MoveHandler.php
│   │   ├── BattleHandler.php
│   │   └── MapHandler.php
│   ├── Models/
│   │   ├── Player.php
│   │   ├── Room.php
│   │   └── Battle.php
│   └── Services/
│       ├── AuthService.php
│       ├── ValidationService.php
│       └── DatabaseService.php
├── public/
│   └── api/                    # Endpoints HTTP REST
│       ├── auth.php
│       └── player.php
└── composer.json
```

### Ejemplo: Servidor Principal

```php
<?php
// src/Server.php

use Swoole\WebSocket\Server;
use Swoole\Http\Request;

class GameServer {
    private $server;
    private $connectionManager;
    private $roomManager;
    private $playerManager;
    private $messageHandler;

    public function __construct($host = '0.0.0.0', $port = 9501) {
        $this->server = new Server($host, $port);
        $this->connectionManager = new ConnectionManager();
        $this->roomManager = new RoomManager();
        $this->playerManager = new PlayerManager();
        $this->messageHandler = new MessageHandler();
        
        $this->setupHandlers();
    }

    private function setupHandlers() {
        $this->server->on('open', [$this, 'onOpen']);
        $this->server->on('message', [$this, 'onMessage']);
        $this->server->on('close', [$this, 'onClose']);
    }

    public function onOpen(Server $server, Request $request) {
        // Validar token y obtener playerId
        $token = $request->get['token'] ?? null;
        $playerId = $this->validateToken($token);
        
        if (!$playerId) {
            $server->push($request->fd, json_encode([
                'type' => 'ERROR',
                'payload' => ['code' => 'UNAUTHORIZED']
            ]));
            $server->close($request->fd);
            return;
        }

        // Registrar conexión
        $this->connectionManager->register($request->fd, $playerId);
        
        // Cargar estado del jugador
        $playerData = $this->playerManager->loadPlayer($playerId);
        
        // Unir a sala
        $roomId = $playerData['currentMap'];
        $this->roomManager->joinRoom($roomId, $playerId, $request->fd);
        
        // Enviar estado inicial
        $roomState = $this->roomManager->getRoomState($roomId);
        $server->push($request->fd, json_encode([
            'type' => 'CONNECTED',
            'payload' => [
                'playerId' => $playerId,
                'currentMap' => $roomId,
                'position' => $playerData['position'],
                'roomState' => $roomState
            ]
        ]));
        
        // Notificar a otros jugadores
        $this->broadcastToRoom($roomId, $request->fd, [
            'type' => 'PLAYER_JOINED',
            'payload' => [
                'playerId' => $playerId,
                'username' => $playerData['username'],
                'position' => $playerData['position']
            ]
        ]);
    }

    public function onMessage(Server $server, $frame) {
        $data = json_decode($frame->data, true);
        
        if (!$data || !isset($data['type'])) {
            return;
        }

        $fd = $frame->fd;
        $playerId = $this->connectionManager->getPlayerId($fd);
        
        if (!$playerId) {
            return;
        }

        // Enrutar mensaje
        $this->messageHandler->handle($server, $fd, $playerId, $data);
    }

    public function onClose(Server $server, $fd) {
        $playerId = $this->connectionManager->getPlayerId($fd);
        
        if ($playerId) {
            $roomId = $this->playerManager->getCurrentRoom($playerId);
            
            // Remover de sala
            $this->roomManager->leaveRoom($roomId, $playerId);
            
            // Guardar estado
            $this->playerManager->savePlayer($playerId);
            
            // Notificar a otros
            $this->broadcastToRoom($roomId, $fd, [
                'type' => 'PLAYER_LEFT',
                'payload' => ['playerId' => $playerId]
            ]);
        }
        
        $this->connectionManager->unregister($fd);
    }

    public function start() {
        $this->server->start();
    }
}
```

---

## 16. Checklist de Entrega

### Documentación
- [ ] Documentación de API completa
- [ ] Guía de instalación y configuración
- [ ] Guía de deployment
- [ ] Diagramas de arquitectura

### Código
- [ ] Servidor WebSocket funcional
- [ ] Sistema de autenticación
- [ ] Gestión de salas
- [ ] Sincronización de posiciones
- [ ] Sistema de batallas
- [ ] Persistencia de datos
- [ ] Manejo de errores
- [ ] Tests unitarios básicos

### Infraestructura
- [ ] Scripts de deployment
- [ ] Configuración de supervisor/systemd
- [ ] Configuración de Nginx (si aplica)
- [ ] Scripts de base de datos (migrations)

---

## 17. Contacto y Soporte

Para preguntas sobre esta especificación, contactar con el equipo de desarrollo del cliente.

---

**Versión**: 1.2  
**Fecha**: 2024  
**Estado**: ✅ Completado - Todas las decisiones de diseño implementadas  
**Última actualización**: Refuerzo de seguridad - Autoridad del servidor en encuentros y validaciones críticas

