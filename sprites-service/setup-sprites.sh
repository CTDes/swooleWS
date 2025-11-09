#!/bin/bash

# Script para configurar el repositorio de sprites de Smogon
# Uso: ./setup-sprites.sh

set -e

echo "🎮 Configurando repositorio de sprites de Smogon..."

# Verificar si git está instalado
if ! command -v git &> /dev/null; then
    echo "❌ Error: git no está instalado. Por favor instálalo primero."
    exit 1
fi

# Directorio de sprites
SPRITES_DIR="$(dirname "$0")/sprites"

# Verificar si el directorio ya existe
if [ -d "$SPRITES_DIR" ]; then
    echo "⚠️  El directorio de sprites ya existe: $SPRITES_DIR"
    read -p "¿Quieres actualizarlo? (s/n): " -n 1 -r
    echo
    if [[ $REPLY =~ ^[Ss]$ ]]; then
        echo "📥 Actualizando repositorio de sprites..."
        cd "$SPRITES_DIR"
        git pull origin master
        echo "✅ Repositorio actualizado"
    else
        echo "ℹ️  Saltando actualización"
    fi
else
    echo "📥 Clonando repositorio de sprites de Smogon..."
    echo "⚠️  NOTA: El repositorio es grande (varios GB). Esto puede tardar varios minutos."
    
    git clone https://github.com/smogon/sprites.git "$SPRITES_DIR"
    
    if [ $? -eq 0 ]; then
        echo "✅ Repositorio clonado exitosamente"
        echo "📊 Tamaño del directorio:"
        du -sh "$SPRITES_DIR"
    else
        echo "❌ Error al clonar el repositorio"
        exit 1
    fi
fi

echo ""
echo "✅ Setup completado!"
echo ""
echo "📝 Próximos pasos:"
echo "   1. Configura los recursos en config/pokemon-sprites.php"
echo "   2. Inicia el servicio: npm run dev (o docker-compose up sprites-service)"
echo "   3. Verifica que funciona: curl http://localhost:3001/health"
echo ""

