FROM node:18-alpine

WORKDIR /app

# Copiar package files
COPY package*.json ./

# Instalar dependencias
RUN npm ci --only=production

# Copiar código fuente
COPY src/ ./src/

# El directorio de sprites se montará como volumen
# o se copiará durante el build según la estrategia elegida
# Por ahora, creamos el directorio vacío
RUN mkdir -p /app/sprites

# Exponer puerto
EXPOSE 3001

# Health check - usar 127.0.0.1 explícitamente para evitar problemas con IPv6
# Aumentar start-period para dar tiempo al servidor de iniciar
HEALTHCHECK --interval=30s --timeout=5s --start-period=10s --retries=3 \
  CMD wget --no-verbose --tries=1 --spider http://127.0.0.1:3001/health || exit 1

# Iniciar servidor directamente con node para mejor manejo de señales
CMD ["node", "src/server.js"]

