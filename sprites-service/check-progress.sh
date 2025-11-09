#!/bin/bash

# Script para verificar el progreso de la descarga de sprites

cd "$(dirname "$0")"

echo "📊 Progreso de Descarga de Sprites"
echo "━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━"
echo ""

# Verificar si el proceso está activo
if ps aux | grep -E "[w]get.*pokemonshowdown" > /dev/null; then
    PID=$(ps aux | grep -E "[w]get.*pokemonshowdown" | awk '{print $2}' | head -1)
    echo "✅ Descarga en progreso (PID: $PID)"
else
    echo "⚠️  No hay descarga activa"
fi

echo ""

# Estadísticas generales
if [ -d "sprites" ]; then
    TOTAL=$(find sprites -type f 2>/dev/null | wc -l | tr -d ' ')
    IMAGES=$(find sprites -name "*.png" -o -name "*.gif" 2>/dev/null | wc -l | tr -d ' ')
    SIZE=$(du -sh sprites 2>/dev/null | cut -f1)
    
    echo "📦 Estadísticas:"
    echo "   Total archivos: $TOTAL"
    echo "   Imágenes (PNG/GIF): $IMAGES"
    echo "   Tamaño total: $SIZE"
    echo ""
fi

# Progreso por generación
echo "🎮 Progreso por generación:"
for gen in gen1 gen2 gen3 gen4 gen5 gen6 gen7 gen8 gen9; do
    if [ -d "sprites/$gen" ]; then
        COUNT=$(find "sprites/$gen" -name "*.png" 2>/dev/null | wc -l | tr -d ' ')
        if [ "$COUNT" -gt 0 ]; then
            echo "   ✓ $gen: $COUNT sprites"
        fi
    fi
done

# Otras carpetas importantes
echo ""
echo "📁 Otras carpetas:"
for dir in trainers dex home ani afd categories types itemicons misc; do
    if [ -d "sprites/$dir" ]; then
        COUNT=$(find "sprites/$dir" -type f 2>/dev/null | wc -l | tr -d ' ')
        if [ "$COUNT" -gt 0 ]; then
            echo "   ✓ $dir: $COUNT archivos"
        fi
    fi
done

echo ""
echo "━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━"

# Mostrar últimas líneas del log si existe
if [ -f "download-sprites.log" ]; then
    echo ""
    echo "📝 Últimas líneas del log:"
    tail -5 download-sprites.log | sed 's/^/   /'
    echo ""
    echo "💡 Para ver el log en tiempo real: tail -f download-sprites.log"
fi

