# Sistema de Migraciones de Base de Datos

Este directorio contiene las migraciones SQL para crear y modificar la estructura de la base de datos.

## 📋 Formato de Migraciones

Las migraciones son archivos SQL con el siguiente formato de nombre:
```
XXX_nombre_descriptivo.sql
```

Donde:
- `XXX` es un número secuencial (001, 002, 003, ...) que determina el orden de ejecución
- El nombre debe ser descriptivo en snake_case

## 🚀 Ejecución Automática

Las migraciones se ejecutan **automáticamente** cuando MySQL se inicia por primera vez:
- Docker monta este directorio en `/docker-entrypoint-initdb.d` del contenedor MySQL
- MySQL ejecuta todos los archivos `.sql` en orden alfabético al inicializar la base de datos

**Nota importante**: Las migraciones solo se ejecutan si la base de datos está vacía (primera inicialización).

## 🔧 Ejecución Manual

Si necesitas ejecutar las migraciones manualmente (por ejemplo, después de borrar tablas):

```bash
docker-compose exec app php src/Database/Migrations/run.php
```

O si prefieres ejecutarlas directamente en MySQL:

```bash
docker-compose exec mysql mysql -u swoolews -pswoolews swoolews < src/Database/Migrations/001_create_players_table.sql
```

## 📝 Estructura de las Migraciones

### 1. `001_create_players_table.sql`
Tabla principal de usuarios/jugadores.
- **ID**: UUID v4 (VARCHAR(36))
- **Campos**: username, password_hash, email
- **Índices**: username, email

### 2. `002_create_player_data_table.sql`
Datos de juego del jugador (posición, stats, progreso).
- **FK**: player_id → players(id)
- **Campos**: current_map, tile_x, tile_y, hp, max_hp, level, experience, facing

### 3. `003_create_inventory_table.sql`
Inventario de items de los jugadores.
- **FK**: player_id → players(id)
- **Constraint único**: (player_id, item_id) - evita duplicados del mismo item
- **Campo quantity**: almacena la cantidad de cada item

### 4. `004_create_player_sessions_table.sql`
Historial de sesiones de jugadores (para auditoría).
- **FK**: player_id → players(id)
- **Campos**: token, expires_at, created_at
- **Nota**: La validación activa de tokens se hace con JWT + Redis blacklist

## 🔄 Orden de Dependencias

Las migraciones deben ejecutarse en este orden debido a las foreign keys:
1. `players` (sin dependencias)
2. `player_data` (depende de players)
3. `inventory` (depende de players)
4. `player_sessions` (depende de players)

## ⚠️ Notas Importantes

1. **UUIDs**: Los IDs se generan como UUID v4 (VARCHAR(36)). PHP debe generar los UUIDs al insertar datos usando funciones como `uuid_create()` o `uniqid()` con más entropía.

2. **Inventario**: El constraint único en `(player_id, item_id)` asegura que un jugador solo tenga una entrada por item. Si necesita más cantidad, se actualiza el campo `quantity`.

3. **Sesiones**: La tabla `player_sessions` es para historial/auditoría. La validación activa de tokens se hace con JWT + Redis blacklist.

4. **Reiniciar MySQL**: Si necesitas que las migraciones se ejecuten de nuevo desde cero, debes borrar el volumen de datos:
   ```bash
   docker-compose down -v
   docker-compose up -d mysql
   ```
   ⚠️ **CUIDADO**: Esto borrará todos los datos existentes.

## 🧪 Verificar Migraciones

Para verificar que las tablas se crearon correctamente:

```bash
# Conectar a MySQL
docker-compose exec mysql mysql -u swoolews -pswoolews swoolews

# Mostrar tablas
SHOW TABLES;

# Ver estructura de una tabla
DESCRIBE players;
```

O usar Adminer en `http://localhost:8081`.

