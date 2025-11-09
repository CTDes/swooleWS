#!/bin/bash

# Script para descargar sprites compilados desde el CDN de Pokémon Showdown
# Usa wget con opciones de reanudación y rate limiting
# Basado en: https://play.pokemonshowdown.com/sprites/

set -e

CDN_BASE="https://play.pokemonshowdown.com/sprites"
SPRITES_DIR="$(dirname "$0")/sprites"
LOG_FILE="$(dirname "$0")/download-sprites.log"
PID_FILE="$(dirname "$0")/download-sprites.pid"

# Configuración de rate limiting
# SIN LIMITACIONES: descarga a máxima velocidad
# (Se han eliminado todos los controles de velocidad)

# Carpetas a omitir en la descarga (separadas por comas)
# Soporta patrones con wildcards: "afd*" excluye todas las carpetas que empiecen con "afd"
# Ejemplo: EXCLUDE_DIRS="afd*,digimon*"
EXCLUDE_DIRS="afd*,digimon*"

# Colores para output
GREEN='\033[0;32m'
YELLOW='\033[1;33m'
BLUE='\033[0;34m'
NC='\033[0m' # No Color

# Función para logging
log() {
    echo "[$(date '+%Y-%m-%d %H:%M:%S')] $1" | tee -a "$LOG_FILE"
}

# Verificar si wget está instalado
if ! command -v wget &> /dev/null; then
    echo "❌ Error: wget no está instalado. Por favor instálalo primero."
    echo "   macOS: brew install wget"
    echo "   Linux: sudo apt install wget"
    exit 1
fi

# Crear directorio de sprites si no existe
mkdir -p "$SPRITES_DIR"
cd "$SPRITES_DIR"

# Verificar si ya hay una descarga en progreso
if [ -f "$PID_FILE" ]; then
    OLD_PID=$(cat "$PID_FILE")
    if ps -p "$OLD_PID" > /dev/null 2>&1; then
        echo "⚠️  Ya hay una descarga en progreso (PID: $OLD_PID)"
        echo "   Para ver el progreso: tail -f $LOG_FILE"
        exit 1
    else
        # PID file existe pero el proceso no, limpiarlo
        rm -f "$PID_FILE"
    fi
fi

# Función para mostrar estadísticas
show_stats() {
    local total=$(find . -type f 2>/dev/null | wc -l | tr -d ' ')
    local images=$(find . -name "*.png" -o -name "*.gif" 2>/dev/null | wc -l | tr -d ' ')
    local size=$(du -sh . 2>/dev/null | cut -f1)
    echo ""
    echo "${BLUE}📊 Estadísticas actuales:${NC}"
    echo "   Total archivos: $total"
    echo "   Imágenes (PNG/GIF): $images"
    echo "   Tamaño total: $size"
    echo ""
}

# Función para verificar progreso por generación
check_progress() {
    echo "${BLUE}📦 Progreso por generación:${NC}"
    for gen in gen1 gen2 gen3 gen4 gen5 gen6 gen7 gen8 gen9; do
        if [ -d "$gen" ]; then
            count=$(find "$gen" -name "*.png" 2>/dev/null | wc -l | tr -d ' ')
            if [ "$count" -gt 0 ]; then
                echo "   ${GREEN}✓${NC} $gen: $count sprites"
            fi
        fi
    done
    # Mostrar otras carpetas importantes
    for dir in trainers dex home ani afd categories types itemicons misc; do
        if [ -d "$dir" ]; then
            count=$(find "$dir" -type f 2>/dev/null | wc -l | tr -d ' ')
            if [ "$count" -gt 0 ]; then
                echo "   ${GREEN}✓${NC} $dir: $count archivos"
            fi
        fi
    done
    echo ""
}

# Mostrar estado inicial
echo "${BLUE}🎮 Descarga de Sprites de Pokémon Showdown${NC}"
echo "━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━"
echo "📁 Directorio destino: $SPRITES_DIR"
echo "🌐 URL fuente: $CDN_BASE"
echo "⚡ Velocidad: MÁXIMA (sin limitaciones)"
echo "📝 Log file: $LOG_FILE"
if [ -n "$EXCLUDE_DIRS" ]; then
    echo "🚫 Carpetas excluidas: $EXCLUDE_DIRS"
fi
echo "━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━"
echo ""

show_stats
check_progress

# Preguntar si ejecutar en background
if [ -t 0 ]; then
    read -p "¿Ejecutar en background? (s/n): " -n 1 -r
    echo
    if [[ $REPLY =~ ^[Ss]$ ]]; then
        RUN_IN_BACKGROUND=true
    else
        RUN_IN_BACKGROUND=false
    fi
else
    # Si no hay terminal (ej: cron), ejecutar en foreground
    RUN_IN_BACKGROUND=false
fi

# Función de descarga
download_sprites() {
    log "🚀 Iniciando descarga de sprites..."
    log "   Sin limitaciones de velocidad (descarga a máxima velocidad)"
    
    # Guardar PID
    echo $$ > "$PID_FILE"
    
    # Construir opciones de exclusión si hay carpetas a omitir
    WGET_OPTS=()
    if [ -n "$EXCLUDE_DIRS" ]; then
        IFS=',' read -ra DIRS <<< "$EXCLUDE_DIRS"
        for pattern in "${DIRS[@]}"; do
            pattern=$(echo "$pattern" | xargs)  # Trim whitespace
            if [ -n "$pattern" ]; then
                # Si el patrón termina con *, usar directamente, sino añadir /*
                if [[ "$pattern" == *"*" ]]; then
                    WGET_OPTS+=(--reject="$pattern")
                else
                    WGET_OPTS+=(--reject="$pattern/*")
                fi
                log "   Excluyendo patrón: $pattern"
            fi
        done
    fi
    
    # Comando wget con todas las opciones
    # Descarga TODO: carpetas, archivos PNG, GIF, JS, HTML, TXT, PHP, etc.
    # --timestamping: solo descarga si el archivo es más nuevo o no existe (reanuda automáticamente)
    # --continue: reanuda descargas interrumpidas
    # SIN limitaciones de velocidad: descarga a máxima velocidad posible
    wget \
        --mirror \
        --continue \
        --timestamping \
        --user-agent="SwooleWS-Sprites-Downloader/1.0 (Educational Project)" \
        --no-parent \
        --cut-dirs=1 \
        --directory-prefix="." \
        --no-host-directories \
        --adjust-extension \
        --progress=bar:force \
        --show-progress \
        "${WGET_OPTS[@]}" \
        "$CDN_BASE/" 2>&1 | tee -a "$LOG_FILE"
    
    local exit_code=${PIPESTATUS[0]}
    
    # Limpiar PID file
    rm -f "$PID_FILE"
    
    if [ $exit_code -eq 0 ]; then
        log "✅ Descarga completada exitosamente"
        show_stats
        check_progress
    else
        log "⚠️  Descarga completada con errores (código: $exit_code)"
        log "   Puedes ejecutar el script de nuevo para reanudar"
        show_stats
        check_progress
    fi
    
    return $exit_code
}

# Ejecutar descarga
if [ "$RUN_IN_BACKGROUND" = true ]; then
    echo "${YELLOW}🔄 Ejecutando en background...${NC}"
    echo "   Para ver progreso: tail -f $LOG_FILE"
    echo "   Para verificar PID: cat $PID_FILE"
    echo ""
    
    # Ejecutar en background y redirigir output
    nohup bash -c "$(declare -f download_sprites log show_stats check_progress); download_sprites" >> "$LOG_FILE" 2>&1 &
    
    echo $! > "$PID_FILE"
    echo "${GREEN}✓${NC} Proceso iniciado (PID: $(cat $PID_FILE))"
    echo "   Ver logs: tail -f $LOG_FILE"
else
    download_sprites
fi
