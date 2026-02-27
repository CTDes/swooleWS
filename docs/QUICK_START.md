# Inicio Rápido - SwooleWS

Guía rápida para poner en marcha el proyecto.

## 🚀 Pasos Rápidos

### 1. Configurar Variables de Entorno

```bash
cp .env.example .env
```

Edita `.env` y asegúrate de configurar al menos:
- `JWT_SECRET`: Una clave secreta segura (mínimo 32 caracteres)

### 2. Levantar Servicios Docker

```bash
docker-compose up -d
```

Esto levantará:
- MySQL (puerto 3306)
- Redis (puerto 6379)
- Servidor PHP con Swoole (puertos 9501 WebSocket, 8080 HTTP)

### 3. Instalar Dependencias PHP

```bash
docker-compose exec app composer install
```

### 4. Verificar que el Servidor Está Corriendo

```bash
docker-compose logs app
```

Deberías ver: `Server started on 0.0.0.0:9501`

### 5. Probar el Servidor

#### Opción A: Postman (WebSocket)

1. Abre Postman
2. Crea una nueva WebSocket Request
3. URL: `ws://localhost:9501`
4. Click en "Connect"
5. Envía un mensaje:
```json
{
  "type": "PING",
  "payload": {}
}
```

Deberías recibir un `PONG`.

#### Opción B: wscat (CLI)

```bash
# Instalar wscat (requiere Node.js)
npm install -g wscat

# Conectar
wscat -c ws://localhost:9501

# Enviar PING
{"type":"PING","payload":{}}
```

#### Opción C: Script Node.js

```bash
# Instalar dependencias
npm install

# Ejecutar script de prueba
node tests/scripts/test-websocket.js
```

## 📝 Notas Importantes

### El servidor acepta conexiones sin autenticación inicial

Por ahora, el servidor acepta conexiones WebSocket sin validar tokens en `onOpen()`. Para conectarte, envía un mensaje `CONNECT`:

```json
{
  "type": "CONNECT",
  "payload": {
    "sessionToken": "test-token",
    "playerId": "test-player-id"
  }
}
```

### Estado Actual del Proyecto

- ✅ Estructura base creada
- ✅ Servidor WebSocket básico funcionando
- ✅ Sistema de mensajes implementado
- ✅ Rate limiting implementado
- ⏳ Autenticación JWT (pendiente de implementación completa)
- ⏳ Persistencia en BD (pendiente de migraciones)
- ⏳ Sistema de batallas (pendiente)
- ⏳ Sistema de mapas (pendiente de mapas reales)

## 🐛 Troubleshooting

### Error: "Connection refused"

Verifica que el contenedor está corriendo:
```bash
docker-compose ps
```

### Error: "Redis connection failed"

Verifica que Redis está corriendo:
```bash
docker-compose logs redis
```

### Error: "Database connection failed"

Verifica que MySQL está corriendo:
```bash
docker-compose logs mysql
```

### Ver logs del servidor

```bash
docker-compose logs -f app
```

## 📚 Próximos Pasos

1. **Implementar autenticación completa** (login/register)
2. **Crear migraciones de base de datos**
3. **Implementar sistema de mapas** (cargar mapas Tiled)
4. **Implementar sistema de batallas**
5. **Implementar persistencia de datos**

Ver [ARCHITECTURE_AND_IMPLEMENTATION.md](./ARCHITECTURE_AND_IMPLEMENTATION.md) para el plan completo de implementación.

## 🔗 Recursos

- [TESTING.md](./TESTING.md) - Guía completa de testing
- [ARCHITECTURE_AND_IMPLEMENTATION.md](./ARCHITECTURE_AND_IMPLEMENTATION.md) - Arquitectura del proyecto
- [MULTIPLAYER_BACKEND_SPEC.md](./MULTIPLAYER_BACKEND_SPEC.md) - Especificación técnica

