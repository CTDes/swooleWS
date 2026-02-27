# Arquitectura e Implementación: Backend Multijugador Swoole

## 📋 Índice
1. [Decisiones de Arquitectura](#decisiones-de-arquitectura)
2. [Estructura de Directorios](#estructura-de-directorios)
3. [Componentes y Responsabilidades](#componentes-y-responsabilidades)
4. [Flujos de Datos](#flujos-de-datos)
5. [Configuración de Docker](#configuración-de-docker)
6. [Base de Datos](#base-de-datos)
7. [Patrones de Diseño](#patrones-de-diseño)
8. [Plan de Implementación por Capas](#plan-de-implementación-por-capas)

---

## 1. Decisiones de Arquitectura

### 1.1 Stack Tecnológico Decidido

#### Backend Core
- **PHP**: 8.2+
- **Swoole**: 5.0+ (con coroutines)
- **Composer**: Gestión de dependencias
- **PHPUnit**: Testing (9.0+)

#### Base de Datos
- **MySQL/MariaDB**: 8.0+ (persistencia principal)
- **PDO**: Para acceso a base de datos (sin ORM pesado para mejor performance con Swoole)
- **Repository Pattern**: Abstracción de acceso a datos

#### Cache y Sesiones
- **Redis**: 7.0+ (REQUERIDO para autenticación)
- **Uso Principal**: Lista negra de tokens JWT (invalidación de tokens)
- **Uso Secundario**: Cache de sesiones, cache de estado de salas, cache de mapas parseados
- **Nota**: Redis es requerido para el sistema de autenticación híbrido (JWT + lista negra)

#### Autenticación
- **JWT**: Tokens JWT con expiración (24h)
- **Lista Negra en Redis**: Tokens invalidados se almacenan en Redis para invalidación inmediata
- **Sistema Híbrido**: JWT para portabilidad + Redis para invalidación eficiente
- **Librería**: `firebase/php-jwt` o similar
- **Flujo**: Al validar token, verificar JWT + verificar si está en lista negra de Redis

#### Logging
- **Monolog**: Sistema de logging estructurado
- **Niveles**: DEBUG, INFO, WARNING, ERROR, CRITICAL

### 1.2 Arquitectura de Servidor

#### Configuración Swoole
- **Workers**: 4-8 workers (configurable)
- **Task Workers**: 2-4 (para tareas asíncronas como persistencia)
- **Max Connections**: 10,000 (configurable)
- **Heartbeat**: 60 segundos timeout

#### Separación de Responsabilidades
- **WebSocket Server**: Manejo de conexiones
- **Managers**: Gestión de estado en memoria
- **Services**: Lógica de negocio
- **Repositories**: Acceso a datos
- **Handlers**: Procesamiento de mensajes WebSocket
- **Controllers**: Endpoints HTTP REST

---

## 2. Estructura de Directorios

```
SwooleWS/
├── .docker/
│   ├── php/
│   │   ├── Dockerfile
│   │   └── php.ini
│   └── nginx/
│       └── nginx.conf
├── config/
│   ├── app.php                 # Configuración general de la aplicación
│   ├── database.php            # Configuración de base de datos
│   ├── redis.php               # Configuración de Redis (REQUERIDO)
│   ├── server.php              # Configuración de Swoole
│   ├── maps.php                # Configuración de mapas y sus propiedades
│   └── enemies.php             # Configuración de especies de enemigos
├── maps/                       # Mapas exportados de Tiled (JSON)
│   ├── route1.json
│   ├── route2.json
│   └── pallet_town.json
├── src/
│   ├── Server.php              # Servidor Swoole principal (entry point)
│   ├── Bootstrap.php           # Inicialización de servicios y dependencias
│   │
│   ├── Managers/               # Gestión de estado en memoria
│   │   ├── ConnectionManager.php      # Gestión de conexiones WebSocket
│   │   ├── RoomManager.php           # Gestión de salas/mapas
│   │   ├── PlayerManager.php          # Gestión de estado de jugadores
│   │   ├── BattleManager.php          # Gestión de batallas activas
│   │   ├── TradeManager.php           # Gestión de intercambios
│   │   ├── PartyManager.php           # Gestión de grupos/parties
│   │   └── RateLimiter.php            # Rate limiting por conexión
│   │
│   ├── Handlers/               # Handlers de mensajes WebSocket
│   │   ├── MessageHandler.php         # Router principal de mensajes
│   │   ├── ConnectHandler.php         # Manejo de conexión inicial
│   │   ├── MoveHandler.php             # Manejo de movimientos
│   │   ├── MapHandler.php              # Manejo de cambio de mapas
│   │   ├── BattleHandler.php          # Manejo de acciones de batalla
│   │   ├── ChatHandler.php             # Manejo de mensajes de chat
│   │   ├── TradeHandler.php            # Manejo de intercambios
│   │   ├── PartyHandler.php            # Manejo de grupos
│   │   └── PingHandler.php             # Manejo de heartbeat
│   │
│   ├── Services/               # Lógica de negocio
│   │   ├── AuthService.php            # Autenticación y autorización
│   │   ├── ValidationService.php      # Validación de datos
│   │   ├── EncounterService.php       # Generación de encuentros
│   │   ├── BattleService.php          # Lógica de batallas
│   │   ├── MapService.php             # Lógica de mapas
│   │   ├── TiledMapParser.php          # Parser de mapas Tiled (JSON)
│   │   ├── InventoryService.php       # Gestión de inventario
│   │   ├── ExperienceService.php      # Cálculo de experiencia y niveles
│   │   └── NotificationService.php    # Notificaciones a jugadores
│   │
│   ├── Repositories/           # Acceso a datos (Repository Pattern)
│   │   ├── PlayerRepository.php       # Operaciones con jugadores
│   │   ├── PlayerDataRepository.php  # Datos de juego del jugador
│   │   ├── InventoryRepository.php    # Inventario
│   │   ├── SessionRepository.php      # Sesiones
│   │   ├── BattleHistoryRepository.php # Historial de batallas (opcional)
│   │   └── MapRepository.php          # Configuración de mapas
│   │
│   ├── Models/                 # Modelos de datos
│   │   ├── Player.php                 # Modelo de jugador
│   │   ├── PlayerData.php             # Datos de juego
│   │   ├── Room.php                   # Modelo de sala
│   │   ├── Battle.php                 # Modelo de batalla
│   │   ├── Trade.php                  # Modelo de intercambio
│   │   ├── Party.php                  # Modelo de grupo
│   │   ├── Enemy.php                  # Modelo de enemigo
│   │   └── Item.php                   # Modelo de item
│   │
│   ├── Controllers/            # Controladores HTTP REST
│   │   ├── AuthController.php         # Login, registro
│   │   └── PlayerController.php       # Perfil de jugador
│   │
│   ├── Middleware/             # Middleware HTTP
│   │   ├── AuthMiddleware.php         # Autenticación HTTP
│   │   └── CorsMiddleware.php         # CORS
│   │
│   ├── Exceptions/             # Excepciones personalizadas
│   │   ├── GameException.php          # Excepción base del juego
│   │   ├── ValidationException.php   # Errores de validación
│   │   ├── AuthenticationException.php # Errores de autenticación
│   │   └── BattleException.php        # Errores de batalla
│   │
│   ├── Utils/                  # Utilidades
│   │   ├── Logger.php                 # Wrapper de logging
│   │   ├── TokenGenerator.php         # Generación de tokens
│   │   ├── UUIDGenerator.php          # Generación de UUIDs
│   │   ├── DistanceCalculator.php     # Cálculo de distancias
│   │   └── MessageFormatter.php      # Formateo de mensajes WebSocket
│   │
│   ├── Cache/                  # Gestión de cache (Redis)
│   │   ├── RedisConnection.php        # Conexión a Redis
│   │   ├── TokenBlacklist.php          # Lista negra de tokens JWT
│   │   └── CacheAdapter.php           # Adapter para cache (abstracción)
│   │
│   └── Database/               # Configuración de BD
│       ├── Connection.php             # Conexión PDO
│       ├── Migrations/                # Migraciones de BD
│       │   ├── 001_create_players_table.php
│       │   ├── 002_create_player_data_table.php
│       │   ├── 003_create_inventory_table.php
│       │   ├── 004_create_sessions_table.php
│       │   ├── 005_create_items_table.php
│       │   ├── 006_create_enemy_species_table.php
│       │   └── 007_create_battle_history_table.php
│       └── Seeders/                   # Seeders de datos
│           ├── ItemsSeeder.php
│           └── EnemySpeciesSeeder.php
│
├── public/
│   ├── index.php               # Entry point HTTP (REST API)
│   └── api/
│       ├── auth.php            # Endpoints de autenticación
│       └── player.php          # Endpoints de jugador
│
├── tests/
│   ├── Unit/                   # Tests unitarios
│   │   ├── Managers/
│   │   ├── Services/
│   │   ├── Handlers/
│   │   └── Repositories/
│   ├── Integration/            # Tests de integración
│   │   ├── WebSocket/
│   │   └── HTTP/
│   └── bootstrap.php           # Bootstrap de tests
│
├── docker-compose.yml          # Configuración Docker
├── Dockerfile                  # Dockerfile principal
├── .env.example                # Ejemplo de variables de entorno
├── composer.json               # Dependencias PHP
├── composer.lock
├── phpunit.xml                 # Configuración PHPUnit
└── README.md                   # Documentación del proyecto
```

---

## 3. Componentes y Responsabilidades

### 3.1 Server.php (Servidor Principal)

**Responsabilidades:**
- Inicializar servidor Swoole WebSocket
- Configurar event handlers (open, message, close)
- Inicializar Managers y Services
- Gestionar ciclo de vida del servidor

**Dependencias:**
- ConnectionManager
- RoomManager
- PlayerManager
- MessageHandler
- Bootstrap (para inicialización)

**Métodos principales:**
```php
- __construct($host, $port)
- setupHandlers()
- onOpen($server, $request)
- onMessage($server, $frame)
- onClose($server, $fd)
- start()
- stop()
```

### 3.2 Managers (Gestión de Estado en Memoria)

#### ConnectionManager
**Responsabilidades:**
- Registrar conexiones (fd → playerId)
- Gestionar reconexiones
- Detectar timeouts
- Limpiar conexiones muertas

**Estado en memoria:**
```php
[
    'fd' => [
        'playerId' => 'uuid',
        'connectedAt' => timestamp,
        'lastPing' => timestamp,
        'isAuthenticated' => bool
    ]
]
```

#### RoomManager
**Responsabilidades:**
- Crear/eliminar salas dinámicamente
- Asignar jugadores a salas
- Mantener estado de salas (jugadores, enemigos compartidos)
- Broadcast a salas
- Gestionar límite de jugadores por sala

**Estado en memoria:**
```php
[
    'roomId' => [
        'mapId' => 'string',
        'players' => ['playerId' => PlayerState],
        'sharedEnemies' => ['enemyId' => EnemyState], // Solo para enemigos compartidos
        'config' => [
            'maxPlayers' => int,
            'enemyType' => 'private' | 'shared',
            'encounterRate' => float
        ],
        'createdAt' => timestamp,
        'lastActivity' => timestamp
    ]
]
```

#### PlayerManager
**Responsabilidades:**
- Mantener estado de jugadores conectados
- Sincronizar posición, dirección, stats
- Gestionar cambios de mapa
- Persistir datos periódicamente
- Cargar estado desde BD

**Estado en memoria:**
```php
[
    'playerId' => [
        'connectionId' => int (fd),
        'username' => 'string',
        'roomId' => 'string',
        'position' => ['tileX' => int, 'tileY' => int],
        'facing' => 'up' | 'down' | 'left' | 'right',
        'stats' => [
            'hp' => int,
            'maxHp' => int,
            'level' => int,
            'experience' => int
        ],
        'isInBattle' => bool,
        'battleId' => 'uuid' | null,
        'isInTrade' => bool,
        'tradeId' => 'uuid' | null,
        'partyId' => 'uuid' | null,
        'lastActivity' => timestamp,
        'lastSavedAt' => timestamp
    ]
]
```

#### BattleManager
**Responsabilidades:**
- Crear instancias de batalla
- Procesar turnos de batalla
- Calcular daño y efectos
- Gestionar finalización de batallas
- Validar acciones de batalla

**Estado en memoria:**
```php
[
    'battleId' => [
        'playerId' => 'uuid',
        'enemy' => EnemyState,
        'turn' => int,
        'playerHp' => int,
        'enemyHp' => int,
        'isFinished' => bool,
        'winner' => 'player' | 'enemy' | null,
        'createdAt' => timestamp,
        'lastActionAt' => timestamp
    ]
]
```

#### TradeManager
**Responsabilidades:**
- Crear solicitudes de intercambio
- Gestionar estado de intercambios
- Validar items ofrecidos
- Ejecutar intercambios atómicos

**Estado en memoria:**
```php
[
    'tradeId' => [
        'player1Id' => 'uuid',
        'player2Id' => 'uuid',
        'player1Items' => [['itemId' => 'uuid', 'quantity' => int]],
        'player2Items' => [['itemId' => 'uuid', 'quantity' => int]],
        'player1Confirmed' => bool,
        'player2Confirmed' => bool,
        'status' => 'pending' | 'active' | 'completed' | 'cancelled',
        'createdAt' => timestamp
    ]
]
```

#### PartyManager
**Responsabilidades:**
- Crear grupos
- Gestionar miembros
- Gestionar invitaciones
- Validar límites de grupo

**Estado en memoria:**
```php
[
    'partyId' => [
        'leaderId' => 'uuid',
        'members' => ['playerId' => PlayerState],
        'invitations' => ['playerId' => 'invitedBy'],
        'maxMembers' => int,
        'createdAt' => timestamp
    ]
]
```

#### RateLimiter
**Responsabilidades:**
- Limitar frecuencia de mensajes por conexión
- Tracking de movimientos por segundo
- Tracking de mensajes de chat por minuto
- Bloquear conexiones que excedan límites

**Estado en memoria:**
```php
[
    'fd' => [
        'moves' => [
            'count' => int,
            'windowStart' => timestamp
        ],
        'chat' => [
            'count' => int,
            'windowStart' => timestamp
        ],
        'lastReset' => timestamp
    ]
]
```

### 3.3 Handlers (Procesamiento de Mensajes)

#### MessageHandler (Router Principal)
**Responsabilidades:**
- Validar formato de mensajes JSON
- Enrutar a handlers específicos
- Gestionar errores de formato
- Rate limiting previo

**Mensajes que maneja:**
- `CONNECT` → ConnectHandler
- `MOVE` → MoveHandler
- `CHANGE_MAP` → MapHandler
- `BATTLE_ACTION` → BattleHandler
- `CHAT_MESSAGE` → ChatHandler
- `TRADE_*` → TradeHandler
- `PARTY_*` → PartyHandler
- `PING` → PingHandler

#### MoveHandler
**Responsabilidades:**
- Validar movimiento (colisiones, distancia)
- Actualizar posición en PlayerManager
- Verificar probabilidad de encuentro
- Broadcast a otros jugadores en sala
- Enviar corrección si movimiento inválido

**Flujo:**
1. Validar formato de mensaje
2. Rate limiting (máx 10/segundo)
3. Validar posición destino (colisiones, distancia)
4. Actualizar posición en PlayerManager
5. Verificar encuentro (EncounterService)
6. Broadcast PLAYER_MOVED a sala
7. Si posición inválida → enviar POSITION_CORRECTED

#### MapHandler
**Responsabilidades:**
- Validar cambio de mapa
- Verificar acceso al mapa
- Migrar jugador entre salas
- Cargar estado de nueva sala
- Notificar a jugadores en ambas salas

#### BattleHandler
**Responsabilidades:**
- Validar acciones de batalla
- Procesar turnos
- Calcular daño
- Gestionar finalización
- Actualizar stats del jugador

**Nota:** El servidor NO acepta `BATTLE_START` del cliente. Los encuentros se generan automáticamente.

#### ChatHandler
**Responsabilidades:**
- Validar mensajes de chat
- Rate limiting (10/minuto)
- Filtrar contenido (opcional)
- Broadcast a sala

#### TradeHandler
**Responsabilidades:**
- Gestionar solicitudes de intercambio
- Validar proximidad
- Validar items
- Ejecutar intercambios
- Notificar a ambos jugadores

#### PartyHandler
**Responsabilidades:**
- Crear grupos
- Gestionar invitaciones
- Añadir/remover miembros
- Validar límites

### 3.4 Services (Lógica de Negocio)

#### AuthService
**Responsabilidades:**
- Validar credenciales
- Generar JWT tokens
- Validar tokens (JWT + lista negra en Redis)
- Invalidar tokens (agregar a lista negra en Redis)
- Gestionar sesiones

**Métodos:**
```php
- login(string $username, string $password): array
- register(string $username, string $password, string $email): array
- validateToken(string $token): ?string (retorna playerId)
  // Verifica: JWT válido + no está en lista negra de Redis
- generateToken(string $playerId): string
- invalidateToken(string $token): void
  // Agrega token a lista negra en Redis con expiración igual a la del token
- logout(string $token): void
```

**Flujo de Validación:**
1. Verificar firma y expiración del JWT
2. Verificar si el token está en lista negra de Redis
3. Si ambos pasan, retornar playerId; si no, retornar null

#### ValidationService
**Responsabilidades:**
- Validar datos de entrada
- Sanitizar strings
- Validar rangos
- Validar formatos

**Métodos:**
```php
- validateMove(array $data): bool
- validatePosition(int $tileX, int $tileY, string $mapId): bool
- validateBattleAction(array $data, string $playerId): bool
- validateTradeRequest(array $data, string $playerId): bool
- sanitizeString(string $input): string
```

#### EncounterService
**Responsabilidades:**
- Detectar encuentros basados en posición
- Generar enemigos dinámicamente
- Calcular probabilidades de encuentro
- Determinar especie, nivel y stats del enemigo

**Métodos:**
```php
- checkEncounter(string $playerId, string $mapId, int $tileX, int $tileY): ?Enemy
- generateEnemy(string $mapId, int $playerLevel): Enemy
- calculateEncounterProbability(string $mapId, int $tileX, int $tileY): float
- determineEnemySpecies(string $mapId, int $playerLevel): string
```

**Lógica de Encuentros:**
- Cada movimiento tiene probabilidad de encuentro (configurable por mapa)
- Si hay encuentro, se genera enemigo basado en:
  - Nivel del jugador
  - Mapa actual
  - Probabilidades de especie por mapa
  - Stats calculados según nivel

#### BattleService
**Responsabilidades:**
- Calcular daño
- Procesar turnos
- Aplicar efectos
- Determinar ganador
- Calcular experiencia ganada

**Métodos:**
```php
- processTurn(string $battleId, string $action): array
- calculateDamage(int $attack, int $defense, int $level): int
- calculateExperience(Enemy $enemy, int $playerLevel): int
- checkBattleEnd(string $battleId): ?string (retorna 'player' | 'enemy' | null)
```

#### MapService
**Responsabilidades:**
- Validar existencia de mapas
- Validar acceso a mapas
- Cargar y parsear mapas desde archivos Tiled (JSON)
- Obtener configuración de mapas
- Calcular spawn points
- Validar colisiones usando datos del mapa Tiled

**Métodos:**
```php
- mapExists(string $mapId): bool
- canAccessMap(string $playerId, string $mapId): bool
- loadMap(string $mapId): array (carga y parsea JSON de Tiled)
- getMapConfig(string $mapId): array
- getSpawnPoint(string $mapId): array
- isWalkable(string $mapId, int $tileX, int $tileY): bool
- getMapProperties(string $mapId): array
```

**Estructura de Mapa Tiled:**
- Los mapas se exportan desde Tiled en formato JSON
- Se almacenan en `maps/{mapId}.json`
- El parser extrae: layers, tilesets, propiedades, objetos, etc.
- Se usa para validar colisiones y configurar propiedades del mapa

**Formato Esperado de Tiled JSON:**
```json
{
  "compressionlevel": -1,
  "height": 20,
  "width": 20,
  "infinite": false,
  "layers": [
    {
      "data": [...],  // Array de tiles
      "height": 20,
      "id": 1,
      "name": "Collision",  // Layer especial para colisiones
      "opacity": 1,
      "type": "tilelayer",
      "visible": true,
      "width": 20,
      "x": 0,
      "y": 0,
      "properties": [
        {
          "name": "collision",
          "type": "bool",
          "value": true
        }
      ]
    },
    {
      "data": [...],
      "height": 20,
      "id": 2,
      "name": "Ground",
      "type": "tilelayer",
      ...
    }
  ],
  "properties": [
    {
      "name": "encounter_rate",
      "type": "float",
      "value": 0.1
    },
    {
      "name": "spawn_x",
      "type": "int",
      "value": 5
    },
    {
      "name": "spawn_y",
      "type": "int",
      "value": 5
    }
  ],
  "tilesets": [...],
  "tilewidth": 32,
  "tileheight": 32
}
```

**Convenciones Esperadas:**
- Layer con nombre "Collision" o propiedad `collision: true` → tiles que bloquean movimiento
- Propiedades del mapa:
  - `encounter_rate`: Probabilidad de encuentro (0.0 a 1.0)
  - `spawn_x`, `spawn_y`: Punto de spawn por defecto
  - `enemy_type`: "private" o "shared" (tipo de enemigos del mapa)
- Object layers para puntos de transición entre mapas

#### TiledMapParser
**Responsabilidades:**
- Parsear archivos JSON de Tiled
- Extraer información de layers y tiles
- Identificar tiles de colisión
- Extraer propiedades personalizadas del mapa
- Cachear mapas parseados en memoria

**Métodos:**
```php
- parse(string $mapId): array
- getCollisionLayer(string $mapId): array
- getObjectLayer(string $mapId, string $layerName): array
- getMapProperties(string $mapId): array
- isTileWalkable(string $mapId, int $tileX, int $tileY): bool
```

#### InventoryService
**Responsabilidades:**
- Gestionar inventario
- Validar items
- Agregar/remover items
- Validar límites

**Métodos:**
```php
- addItem(string $playerId, string $itemId, int $quantity): bool
- removeItem(string $playerId, string $itemId, int $quantity): bool
- hasItem(string $playerId, string $itemId, int $quantity): bool
- getInventory(string $playerId): array
```

#### ExperienceService
**Responsabilidades:**
- Calcular experiencia ganada
- Verificar subida de nivel
- Calcular stats derivados
- Actualizar nivel

**Métodos:**
```php
- calculateExperienceGain(Enemy $enemy, int $playerLevel): int
- checkLevelUp(int $currentExp, int $gainedExp, int $currentLevel): ?int
- calculateStats(int $level): array ['hp', 'attack', 'defense', 'speed']
- applyLevelUp(string $playerId, int $newLevel): void
```

#### NotificationService
**Responsabilidades:**
- Enviar mensajes a jugadores
- Broadcast a salas
- Formatear mensajes
- Manejar errores de envío

**Métodos:**
```php
- sendToPlayer(int $fd, array $message): bool
- broadcastToRoom(string $roomId, array $message, ?int $excludeFd = null): void
- sendError(int $fd, string $code, string $message): void
```

### 3.5 Repositories (Acceso a Datos)

Todos los Repositories implementan el patrón Repository para abstraer el acceso a datos.

#### PlayerRepository
**Métodos:**
```php
- findById(string $playerId): ?Player
- findByUsername(string $username): ?Player
- create(array $data): string (retorna playerId)
- update(string $playerId, array $data): bool
```

#### PlayerDataRepository
**Métodos:**
```php
- findByPlayerId(string $playerId): ?PlayerData
- updatePosition(string $playerId, string $mapId, int $tileX, int $tileY): bool
- updateStats(string $playerId, array $stats): bool
- save(string $playerId, PlayerData $data): bool
```

#### InventoryRepository
**Métodos:**
```php
- getByPlayerId(string $playerId): array
- addItem(string $playerId, string $itemId, int $quantity): bool
- removeItem(string $playerId, string $itemId, int $quantity): bool
- hasItem(string $playerId, string $itemId, int $quantity): bool
```

#### SessionRepository
**Métodos:**
```php
- create(string $playerId, string $token, int $expiresAt): bool
- findByToken(string $token): ?array
- invalidate(string $token): bool
- invalidateByPlayerId(string $playerId): bool
```

### 3.8 Cache (Redis)

#### TokenBlacklist
**Responsabilidades:**
- Gestionar lista negra de tokens JWT en Redis
- Agregar tokens invalidados
- Verificar si un token está en lista negra
- Auto-expiración según expiración del token

**Métodos:**
```php
- add(string $token, int $expiresAt): bool
  // Agrega token a Redis con expiración
- isBlacklisted(string $token): bool
  // Verifica si token está en lista negra
- remove(string $token): bool
- clearExpired(): void
```

**Estructura en Redis:**
```
Key: "token:blacklist:{jti}" o "token:blacklist:{hash}"
Value: "1"
TTL: expiración del token (para auto-limpieza)
```

**Nota**: `jti` (JWT ID) es un claim opcional del JWT que identifica el token de forma única.

### 3.6 Models (Modelos de Datos)

Los Models son clases simples que representan entidades de datos.

**Ejemplo Player:**
```php
class Player {
    private string $id;
    private string $username;
    private string $email;
    private DateTime $createdAt;
    // Getters y setters
}
```

**Ejemplo PlayerData:**
```php
class PlayerData {
    private string $playerId;
    private string $currentMap;
    private int $tileX;
    private int $tileY;
    private int $hp;
    private int $maxHp;
    private int $level;
    private int $experience;
    private string $facing;
    // Getters y setters
}
```

### 3.7 Controllers (HTTP REST)

#### AuthController
**Endpoints:**
- `POST /api/auth/register` - Registro
- `POST /api/auth/login` - Login
- `POST /api/auth/logout` - Logout (opcional)

#### PlayerController
**Endpoints:**
- `GET /api/player/profile` - Perfil del jugador
- `GET /api/player/inventory` - Inventario (opcional)

---

## 4. Flujos de Datos

### 4.1 Flujo de Conexión

```
1. Cliente → WebSocket: CONNECT { sessionToken, playerId }
2. Server → onOpen()
3. Server → AuthService.validateToken()
   - Verifica firma y expiración del JWT
   - Verifica TokenBlacklist.isBlacklisted() en Redis
   - Si ambos pasan, retorna playerId
4. Si válido:
   - ConnectionManager.register()
   - PlayerManager.loadPlayer() (desde BD)
   - RoomManager.joinRoom()
   - Server → Cliente: CONNECTED { playerId, currentMap, position, roomState }
   - RoomManager → Broadcast: PLAYER_JOINED
5. Si inválido:
   - Server → Cliente: ERROR { code: UNAUTHORIZED }
   - Server.close()
```

### 4.2 Flujo de Movimiento

```
1. Cliente → WebSocket: MOVE { direction, tileX, tileY }
2. MessageHandler → MoveHandler
3. RateLimiter.check() (máx 10/seg)
4. ValidationService.validateMove()
5. MapService.isWalkable() (valida colisiones usando datos de Tiled)
6. ValidationService.validatePosition() (distancia, límites del mapa)
7. PlayerManager.updatePosition()
8. EncounterService.checkEncounter()
   - Si hay encuentro:
     - EncounterService.generateEnemy()
     - BattleManager.createBattle()
     - Server → Cliente: ENCOUNTER_TRIGGERED
9. RoomManager.broadcastToRoom(): PLAYER_MOVED
10. Si posición inválida:
   - Server → Cliente: POSITION_CORRECTED
```

### 4.3 Flujo de Encuentro y Batalla

```
1. Durante movimiento (paso 7 del flujo anterior)
2. EncounterService.checkEncounter() detecta encuentro
3. EncounterService.generateEnemy():
   - Determina especie (basado en mapa y nivel)
   - Calcula nivel del enemigo
   - Calcula stats del enemigo
4. BattleManager.createBattle()
5. PlayerManager.setInBattle()
6. Server → Cliente: ENCOUNTER_TRIGGERED { battleId, enemy, player }
7. Cliente muestra batalla
8. Cliente → WebSocket: BATTLE_ACTION { action }
9. BattleHandler → BattleService.processTurn()
10. BattleService calcula daño y procesa turno
11. Server → Cliente: BATTLE_UPDATE { turn, damage, playerHp, enemyHp }
12. Si batalla termina:
    - BattleService.checkBattleEnd()
    - ExperienceService.calculateExperienceGain()
    - ExperienceService.checkLevelUp()
    - PlayerManager.updateStats()
    - PlayerDataRepository.save()
    - Server → Cliente: BATTLE_ENDED { winner, experienceGained, playerStats }
    - BattleManager.removeBattle()
    - PlayerManager.setInBattle(false)
```

### 4.4 Flujo de Cambio de Mapa

```
1. Cliente → WebSocket: CHANGE_MAP { mapId }
2. MessageHandler → MapHandler
3. MapService.mapExists() (verifica si existe archivo JSON del mapa)
4. TiledMapParser.parse() (carga y parsea mapa si no está en cache)
5. MapService.canAccessMap()
6. MapService.getSpawnPoint() (obtiene punto de spawn del mapa)
7. RoomManager.leaveRoom() (sala actual)
8. RoomManager.broadcastToRoom(): PLAYER_LEFT (sala anterior)
9. RoomManager.joinRoom() (nueva sala)
10. RoomManager.broadcastToRoom(): PLAYER_JOINED (nueva sala)
11. PlayerManager.updateMap()
12. PlayerDataRepository.updatePosition()
13. Server → Cliente: MAP_CHANGED { mapId, spawnPoint, roomState }
```

### 4.5 Flujo de Intercambio (Trade)

```
1. Cliente A → WebSocket: TRADE_REQUEST { targetPlayerId }
2. TradeHandler valida:
   - Ambos jugadores en misma sala
   - Distancia <= 2 tiles
   - Jugadores disponibles
3. TradeManager.createTrade()
4. Server → Cliente B: TRADE_REQUESTED { tradeId, fromPlayerId }
5. Cliente B → WebSocket: TRADE_RESPONSE { tradeId, accepted: true }
6. TradeManager.activateTrade()
7. Ambos clientes → TRADE_ADD_ITEM
8. TradeHandler valida items
9. Ambos clientes → TRADE_CONFIRM
10. TradeManager.validateTrade()
11. InventoryService ejecuta intercambio (atómico)
12. Server → Ambos clientes: TRADE_COMPLETED
13. TradeManager.removeTrade()
```

### 4.6 Flujo de Persistencia Automática

```
1. Timer cada 30 segundos (Swoole Timer)
2. Para cada jugador conectado:
   - PlayerManager.getPlayerState()
   - PlayerDataRepository.save()
3. Al cambiar de mapa:
   - PlayerDataRepository.updatePosition()
4. Al finalizar batalla:
   - PlayerDataRepository.updateStats()
5. Al desconectar:
   - PlayerDataRepository.save()
```

---

## 5. Configuración de Docker

### 5.1 Estructura Docker

```
SwooleWS/
├── docker-compose.yml
├── Dockerfile
├── .docker/
│   ├── php/
│   │   ├── Dockerfile
│   │   └── php.ini
│   └── nginx/
│       └── nginx.conf
└── .env
```

### 5.2 docker-compose.yml

```yaml
version: '3.8'

services:
  # Servidor PHP con Swoole
  app:
    build:
      context: .
      dockerfile: .docker/php/Dockerfile
    container_name: swoolews_app
    volumes:
      - ./:/var/www/html
      - ./docker/php/php.ini:/usr/local/etc/php/php.ini
    environment:
      - APP_ENV=${APP_ENV:-development}
      - DB_HOST=mysql
      - DB_PORT=3306
      - DB_DATABASE=${DB_DATABASE:-swoolews}
      - DB_USERNAME=${DB_USERNAME:-swoolews}
      - DB_PASSWORD=${DB_PASSWORD:-swoolews}
      - REDIS_HOST=redis
      - REDIS_PORT=6379
      - JWT_SECRET=${JWT_SECRET}
    ports:
      - "9501:9501"  # WebSocket
      - "8080:8080"  # HTTP REST
    depends_on:
      - mysql
      - redis
    networks:
      - swoolews_network
    restart: unless-stopped

  # Base de datos MySQL
  mysql:
    image: mysql:8.0
    container_name: swoolews_mysql
    environment:
      - MYSQL_ROOT_PASSWORD=${MYSQL_ROOT_PASSWORD:-root}
      - MYSQL_DATABASE=${DB_DATABASE:-swoolews}
      - MYSQL_USER=${DB_USERNAME:-swoolews}
      - MYSQL_PASSWORD=${DB_PASSWORD:-swoolews}
    volumes:
      - mysql_data:/var/lib/mysql
      - ./database/migrations:/docker-entrypoint-initdb.d
    ports:
      - "3306:3306"
    networks:
      - swoolews_network
    restart: unless-stopped
    healthcheck:
      test: ["CMD", "mysqladmin", "ping", "-h", "localhost"]
      interval: 10s
      timeout: 5s
      retries: 5

  # Redis (REQUERIDO para lista negra de tokens JWT)
  redis:
    image: redis:7-alpine
    container_name: swoolews_redis
    ports:
      - "6379:6379"
    volumes:
      - redis_data:/data
    networks:
      - swoolews_network
    restart: unless-stopped
    command: redis-server --appendonly yes
    healthcheck:
      test: ["CMD", "redis-cli", "ping"]
      interval: 10s
      timeout: 5s
      retries: 5

  # Nginx (opcional, para desarrollo/producción)
  nginx:
    image: nginx:alpine
    container_name: swoolews_nginx
    volumes:
      - ./public:/var/www/html/public
      - ./.docker/nginx/nginx.conf:/etc/nginx/nginx.conf
    ports:
      - "80:80"
      - "443:443"
    depends_on:
      - app
    networks:
      - swoolews_network
    restart: unless-stopped

volumes:
  mysql_data:
  redis_data:

networks:
  swoolews_network:
    driver: bridge
```

### 5.3 Dockerfile PHP

```dockerfile
FROM php:8.2-fpm

# Instalar dependencias del sistema
RUN apt-get update && apt-get install -y \
    git \
    curl \
    libpng-dev \
    libonig-dev \
    libxml2-dev \
    zip \
    unzip \
    && docker-php-ext-install pdo_mysql mbstring exif pcntl \
    && docker-php-ext-configure gd --with-freetype --with-jpeg \
    && docker-php-ext-install gd

# Instalar Swoole
RUN pecl install swoole \
    && docker-php-ext-enable swoole

# Instalar Redis extension (opcional)
RUN pecl install redis \
    && docker-php-ext-enable redis

# Instalar Composer
COPY --from=composer:latest /usr/bin/composer /usr/bin/composer

# Configurar directorio de trabajo
WORKDIR /var/www/html

# Copiar archivos
COPY . .

# Instalar dependencias
RUN composer install --no-dev --optimize-autoloader

# Permisos
RUN chown -R www-data:www-data /var/www/html \
    && chmod -R 755 /var/www/html

EXPOSE 9501 8080

CMD ["php", "src/Server.php"]
```

### 5.4 Variables de Entorno (.env.example)

```env
# Application
APP_ENV=development
APP_DEBUG=true

# Database
DB_HOST=mysql
DB_PORT=3306
DB_DATABASE=swoolews
DB_USERNAME=swoolews
DB_PASSWORD=swoolews

# Redis (REQUERIDO para autenticación)
REDIS_HOST=redis
REDIS_PORT=6379
REDIS_ENABLED=true
REDIS_PASSWORD=
REDIS_DATABASE=0

# JWT
JWT_SECRET=your-secret-key-change-in-production
JWT_EXPIRATION=86400

# Server
WS_HOST=0.0.0.0
WS_PORT=9501
HTTP_PORT=8080

# Swoole
SWOOLE_WORKER_NUM=4
SWOOLE_TASK_WORKER_NUM=2
SWOOLE_MAX_CONNECTION=10000

# Game Configuration
MAX_PLAYERS_PER_ROOM=10
MOVE_RATE_LIMIT=10
CHAT_RATE_LIMIT=10
AUTO_SAVE_INTERVAL=30
```

---

## 6. Base de Datos

### 6.1 Esquema Completo

#### Tabla: `players`
```sql
CREATE TABLE players (
    id VARCHAR(36) PRIMARY KEY,
    username VARCHAR(50) UNIQUE NOT NULL,
    password_hash VARCHAR(255) NOT NULL,
    email VARCHAR(255) UNIQUE,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_username (username),
    INDEX idx_email (email)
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
    FOREIGN KEY (player_id) REFERENCES players(id) ON DELETE CASCADE,
    INDEX idx_map (current_map)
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
    INDEX idx_player (player_id),
    INDEX idx_item (item_id),
    UNIQUE KEY unique_player_item (player_id, item_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
```

#### Tabla: `items` (Maestra de Items)
```sql
CREATE TABLE items (
    id VARCHAR(50) PRIMARY KEY,
    name VARCHAR(100) NOT NULL,
    description TEXT,
    type ENUM('consumable', 'equipment', 'key', 'other') NOT NULL,
    effect_data JSON,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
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
    INDEX idx_player (player_id),
    INDEX idx_expires (expires_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
```

#### Tabla: `enemy_species` (Maestra de Especies)
```sql
CREATE TABLE enemy_species (
    id VARCHAR(50) PRIMARY KEY,
    name VARCHAR(100) NOT NULL,
    base_hp INT NOT NULL,
    base_attack INT NOT NULL,
    base_defense INT NOT NULL,
    base_speed INT NOT NULL,
    hp_per_level INT NOT NULL DEFAULT 5,
    attack_per_level INT NOT NULL DEFAULT 2,
    defense_per_level INT NOT NULL DEFAULT 1,
    speed_per_level INT NOT NULL DEFAULT 1,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
```

#### Tabla: `map_enemy_spawns` (Probabilidades de Enemigos por Mapa)
```sql
CREATE TABLE map_enemy_spawns (
    id INT AUTO_INCREMENT PRIMARY KEY,
    map_id VARCHAR(50) NOT NULL,
    enemy_species_id VARCHAR(50) NOT NULL,
    min_level INT NOT NULL,
    max_level INT NOT NULL,
    spawn_rate DECIMAL(5,4) NOT NULL, -- 0.0000 a 1.0000
    min_player_level INT DEFAULT 1,
    max_player_level INT DEFAULT 100,
    FOREIGN KEY (enemy_species_id) REFERENCES enemy_species(id),
    INDEX idx_map (map_id),
    INDEX idx_enemy (enemy_species_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
```

#### Tabla: `battle_history` (Opcional, para estadísticas)
```sql
CREATE TABLE battle_history (
    id VARCHAR(36) PRIMARY KEY,
    player_id VARCHAR(36) NOT NULL,
    enemy_species_id VARCHAR(50) NOT NULL,
    enemy_level INT NOT NULL,
    winner ENUM('player', 'enemy') NOT NULL,
    experience_gained INT NOT NULL,
    duration_seconds INT,
    turns INT,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (player_id) REFERENCES players(id) ON DELETE CASCADE,
    INDEX idx_player (player_id),
    INDEX idx_created (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
```

### 6.2 Migraciones

Las migraciones se ejecutarán al iniciar el contenedor MySQL (via docker-entrypoint-initdb.d).

---

## 7. Patrones de Diseño

### 7.1 Patrones Utilizados

#### Repository Pattern
- Abstracción de acceso a datos
- Facilita testing (mock repositories)
- Facilita cambio de BD en el futuro

#### Service Layer Pattern
- Lógica de negocio separada de acceso a datos
- Reutilizable entre diferentes contextos

#### Manager Pattern
- Gestión de estado en memoria
- Singleton o dependency injection

#### Handler Pattern
- Procesamiento de mensajes WebSocket
- Separación de responsabilidades por tipo de mensaje

#### Factory Pattern
- Generación de enemigos
- Generación de tokens

#### Strategy Pattern
- Diferentes estrategias de rate limiting
- Diferentes estrategias de generación de enemigos

### 7.2 Inyección de Dependencias

Se utilizará inyección de dependencias manual (sin framework pesado) para mantener el rendimiento.

**Ejemplo:**
```php
class MoveHandler {
    private PlayerManager $playerManager;
    private RoomManager $roomManager;
    private ValidationService $validationService;
    private EncounterService $encounterService;
    private RateLimiter $rateLimiter;
    
    public function __construct(
        PlayerManager $playerManager,
        RoomManager $roomManager,
        ValidationService $validationService,
        EncounterService $encounterService,
        RateLimiter $rateLimiter
    ) {
        $this->playerManager = $playerManager;
        // ...
    }
}
```

---

## 8. Plan de Implementación por Capas

### Fase 1: Infraestructura Base (Semana 1)

#### Día 1-2: Configuración Docker y Entorno
- [ ] Crear docker-compose.yml
- [ ] Crear Dockerfile PHP con Swoole
- [ ] Configurar variables de entorno
- [ ] Configurar estructura de directorios
- [ ] Configurar composer.json

#### Día 3-4: Base de Datos
- [ ] Crear esquema de base de datos
- [ ] Crear migraciones
- [ ] Crear seeders (items, especies de enemigos)
- [ ] Implementar Connection.php (PDO)
- [ ] Configurar repositorios base

#### Día 5: Servidor Base
- [ ] Implementar Server.php básico
- [ ] Implementar Bootstrap.php
- [ ] Configurar event handlers básicos
- [ ] Implementar Logger

### Fase 2: Autenticación y Conexión (Semana 2)

#### Día 1-2: Autenticación HTTP
- [ ] Implementar RedisConnection
- [ ] Implementar TokenBlacklist
- [ ] Implementar AuthService (con lista negra en Redis)
- [ ] Implementar AuthController
- [ ] Implementar endpoints HTTP (register, login, logout)
- [ ] Implementar JWT tokens con jti (JWT ID)
- [ ] Tests de autenticación y lista negra

#### Día 3-4: Conexión WebSocket
- [ ] Implementar ConnectionManager
- [ ] Implementar ConnectHandler
- [ ] Implementar validación de tokens en WebSocket
- [ ] Implementar PlayerRepository
- [ ] Cargar estado del jugador al conectar
- [ ] Tests de conexión

#### Día 5: Reconexión
- [ ] Implementar lógica de reconexión
- [ ] Restaurar estado del jugador
- [ ] Tests de reconexión

### Fase 3: Sistema de Salas y Movimiento (Semana 3)

#### Día 1-2: Sistema de Salas
- [ ] Implementar RoomManager
- [ ] Implementar creación/eliminación de salas
- [ ] Implementar unión/salida de salas
- [ ] Implementar broadcast a salas
- [ ] Tests de salas

#### Día 3-4: Movimiento
- [ ] Implementar MoveHandler
- [ ] Implementar ValidationService (movimientos)
- [ ] Implementar PlayerManager
- [ ] Implementar RateLimiter
- [ ] Implementar validación de colisiones
- [ ] Implementar corrección de posición
- [ ] Tests de movimiento

#### Día 5: Cambio de Mapas
- [ ] Implementar TiledMapParser
- [ ] Crear estructura de carpetas para mapas JSON
- [ ] Implementar MapHandler
- [ ] Implementar MapService (con integración de TiledMapParser)
- [ ] Implementar validación de colisiones usando datos de Tiled
- [ ] Implementar migración entre salas
- [ ] Tests de cambio de mapas y parsing de Tiled

### Fase 4: Sistema de Batallas (Semana 4)

#### Día 1-2: Generación de Encuentros
- [ ] Implementar EncounterService
- [ ] Implementar lógica de probabilidades
- [ ] Implementar generación de enemigos
- [ ] Configurar mapas con probabilidades
- [ ] Tests de encuentros

#### Día 3-4: Lógica de Batallas
- [ ] Implementar BattleManager
- [ ] Implementar BattleService
- [ ] Implementar BattleHandler
- [ ] Implementar cálculo de daño
- [ ] Implementar procesamiento de turnos
- [ ] Tests de batallas

#### Día 5: Experiencia y Niveles
- [ ] Implementar ExperienceService
- [ ] Implementar cálculo de experiencia
- [ ] Implementar subida de nivel
- [ ] Implementar actualización de stats
- [ ] Tests de experiencia

### Fase 5: Features Sociales (Semana 5)

#### Día 1-2: Chat
- [ ] Implementar ChatHandler
- [ ] Implementar rate limiting de chat
- [ ] Implementar filtrado de contenido (opcional)
- [ ] Tests de chat

#### Día 3-4: Intercambio (Trade)
- [ ] Implementar TradeManager
- [ ] Implementar TradeHandler
- [ ] Implementar validación de items
- [ ] Implementar ejecución atómica
- [ ] Tests de trade

#### Día 5: Grupos (Parties)
- [ ] Implementar PartyManager
- [ ] Implementar PartyHandler
- [ ] Implementar invitaciones
- [ ] Tests de grupos

### Fase 6: Persistencia y Optimización (Semana 6)

#### Día 1-2: Persistencia Automática
- [ ] Implementar timer de guardado automático
- [ ] Implementar guardado en eventos críticos
- [ ] Optimizar queries de guardado
- [ ] Tests de persistencia

#### Día 3-4: Redis (REQUERIDO)
- [ ] Implementar RedisConnection (ya debería estar en Fase 2)
- [ ] Implementar TokenBlacklist (ya debería estar en Fase 2)
- [ ] Implementar cache de salas (opcional para optimización)
- [ ] Implementar cache de mapas parseados de Tiled
- [ ] Tests de Redis y lista negra

#### Día 5: Optimizaciones
- [ ] Optimizar broadcast (batch updates)
- [ ] Optimizar validaciones
- [ ] Profiling y optimización de queries
- [ ] Tests de performance

### Fase 7: Testing y Documentación (Semana 7)

#### Día 1-3: Tests
- [ ] Tests unitarios de todos los servicios
- [ ] Tests de integración WebSocket
- [ ] Tests de integración HTTP
- [ ] Tests de carga básicos

#### Día 4-5: Documentación
- [ ] Documentación de API
- [ ] Documentación de instalación
- [ ] Documentación de deployment
- [ ] README completo

---

## 9. Consideraciones Adicionales

### 9.1 Logging

- Logs estructurados con Monolog
- Niveles: DEBUG, INFO, WARNING, ERROR, CRITICAL
- Logs de seguridad (intentos de acciones inválidas)
- Rotación de logs

### 9.2 Monitoreo

- Métricas básicas:
  - Conexiones activas
  - Mensajes por segundo
  - Latencia (ping/pong)
  - Errores por tipo
  - Uso de memoria/CPU

### 9.3 Seguridad

- Validación estricta de todos los inputs
- Rate limiting agresivo
- Logging de actividades sospechosas
- HTTPS/WSS en producción
- Sanitización de strings

### 9.4 Escalabilidad

- Diseño preparado para multi-worker
- Preparado para escalado horizontal con Redis Pub/Sub
- Separación de concerns permite escalar servicios independientemente

---

## 10. Próximos Pasos

1. **Revisar este documento** y confirmar decisiones de arquitectura
2. **Crear estructura de directorios** base
3. **Configurar Docker** y entorno de desarrollo
4. **Implementar Fase 1** (Infraestructura Base)
5. **Seguir plan de implementación** por fases

---

**Versión**: 1.0  
**Fecha**: 2024  
**Estado**: Documento de Arquitectura Completo  
**Próxima Revisión**: Después de implementación de Fase 1

