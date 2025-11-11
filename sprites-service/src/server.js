const express = require('express');
const cors = require('cors');
const path = require('path');

const app = express();
const PORT = process.env.PORT || 3001;
const LOG_LEVEL = process.env.LOG_LEVEL || 'info';
const SPRITES_DIR = process.env.SPRITES_DIR || path.join(__dirname, '../sprites');

// Middleware
app.use(cors());

// Request logging
app.use((req, res, next) => {
  if (LOG_LEVEL === 'debug' || LOG_LEVEL === 'info') {
    console.log(`[${new Date().toISOString()}] ${req.method} ${req.path}`);
  }
  next();
});

// Health check
app.get('/health', (req, res) => {
  res.json({ 
    status: 'ok', 
    service: 'sprites-service', 
    version: '1.0.0',
    spritesDir: SPRITES_DIR
  });
});

// Servir archivos estáticos desde el directorio de sprites
// @pkmn/img genera URLs como: /gen5/rattata.png
// Estas URLs apuntan a: https://play.pokemonshowdown.com/sprites/gen5/rattata.png
// Necesitamos servir desde la estructura: sprites/gen5/rattata.png
// 
// El repositorio smogon/sprites es el repo fuente que necesita compilación.
// Los sprites compilados están en el CDN de Pokémon Showdown.
// 
// Opciones:
// 1. Descargar sprites compilados del CDN a sprites-service/sprites/
// 2. Compilar el repo smogon/sprites (requiere tup, ImageMagick, etc.)
// 3. Usar un proxy al CDN (no recomendado para producción)

// Servir desde /sprites/* (sin el prefijo /sprites en el path del archivo)
// Ejemplo: GET /sprites/gen5/rattata.png -> busca en SPRITES_DIR/gen5/rattata.png
app.use('/sprites', express.static(SPRITES_DIR, {
  // Configurar headers de caché para mejorar rendimiento
  maxAge: '1y', // Cache por 1 año (los sprites no cambian frecuentemente)
  etag: true,
  lastModified: true,
  setHeaders: (res, filePath) => {
    // Headers adicionales para imágenes
    if (filePath.match(/\.(png|gif|jpg|jpeg)$/i)) {
      res.setHeader('Content-Type', getMimeType(filePath));
    }
  }
}));

// Helper para determinar MIME type
function getMimeType(filePath) {
  const ext = path.extname(filePath).toLowerCase();
  const mimeTypes = {
    '.png': 'image/png',
    '.gif': 'image/gif',
    '.jpg': 'image/jpeg',
    '.jpeg': 'image/jpeg',
    '.webp': 'image/webp'
  };
  return mimeTypes[ext] || 'application/octet-stream';
}

// Endpoint para verificar si un sprite existe
app.get('/api/check/:path(*)', (req, res) => {
  const spritePath = req.params.path;
  const fullPath = path.join(SPRITES_DIR, spritePath);
  
  // Prevenir path traversal
  if (!fullPath.startsWith(SPRITES_DIR)) {
    return res.status(400).json({
      error: 'Invalid path',
      message: 'Path traversal not allowed'
    });
  }
  
  const fs = require('fs');
  fs.access(fullPath, fs.constants.F_OK, (err) => {
    if (err) {
      return res.status(404).json({
        exists: false,
        path: spritePath
      });
    }
    
    res.json({
      exists: true,
      path: spritePath,
      url: `/sprites/${spritePath}`
    });
  });
});

// 404 handler
app.use((req, res) => {
  res.status(404).json({
    error: 'Not Found',
    message: `Route ${req.method} ${req.path} not found`
  });
});

// Error handler
app.use((err, req, res, next) => {
  console.error('Error:', err);
  res.status(500).json({
    error: 'Internal Server Error',
    message: err.message || 'An unexpected error occurred'
  });
});

// Start server
const server = app.listen(PORT, '0.0.0.0', () => {
  console.log(`Sprites service listening on port ${PORT}`);
  console.log(`Sprites directory: ${SPRITES_DIR}`);
  console.log(`Log level: ${LOG_LEVEL}`);
});

// Manejo de señales para cierre limpio
const gracefulShutdown = (signal) => {
  console.log(`Received ${signal}, shutting down gracefully...`);
  server.close(() => {
    console.log('Server closed');
    process.exit(0);
  });
  
  // Forzar cierre después de 10 segundos
  setTimeout(() => {
    console.error('Forcing shutdown after timeout');
    process.exit(1);
  }, 10000);
};

process.on('SIGTERM', () => gracefulShutdown('SIGTERM'));
process.on('SIGINT', () => gracefulShutdown('SIGINT'));

// Manejo de errores no capturados
process.on('uncaughtException', (err) => {
  console.error('Uncaught Exception:', err);
  gracefulShutdown('uncaughtException');
});

process.on('unhandledRejection', (reason, promise) => {
  console.error('Unhandled Rejection at:', promise, 'reason:', reason);
  gracefulShutdown('unhandledRejection');
});

