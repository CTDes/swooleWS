# Alternativas para Obtener Sprites de Pokémon

## ⚠️ Problema Identificado

`@pkmn/img` genera URLs como `/gen5/rattata.png` que apuntan a:
- `https://play.pokemonshowdown.com/sprites/gen5/rattata.png`

**Problemas con descargar desde el CDN:**
- ❌ Puede resultar en blacklist/rate limiting
- ❌ Dependencia de servicio externo (contradice la filosofía del proyecto)
- ❌ No es sostenible a largo plazo

## 🔍 Alternativas Evaluadas

### Opción 1: Compilar el Repositorio `smogon/sprites` (Recomendado)

**Repositorio:** Ya clonado en `./sprites/`

**Ventajas:**
- ✅ Repositorio oficial y open source
- ✅ Control total sobre el proceso
- ✅ No depende de servicios externos
- ✅ Puedes actualizar cuando quieras

**Requisitos:**
- `tup` (build system)
- `ImageMagick >= 7`
- `pnpm` y `node.js >= 13`
- Opcional: `advpng`, `optipng`, `pngquant`, `cwebp`

**Proceso:**
```bash
cd sprites
pnpm install
tup  # Compila los sprites
```

**Estructura de salida:**
- Los sprites compilados se generan en `lib/root/` (según la estructura del repo)
- Necesita verificación de la estructura exacta de salida

**Estado:** ⚠️ Requiere investigación adicional sobre:
- Dónde exactamente se generan los sprites compilados
- Si la estructura de salida coincide con lo que `@pkmn/img` espera (`/gen5/rattata.png`)
- Si necesita post-procesamiento para mapear a la estructura esperada

---

### Opción 2: Repositorio PokeAPI/sprites

**Repositorio:** https://github.com/PokeAPI/sprites

**Ventajas:**
- ✅ Repositorio open source bien mantenido
- ✅ Sprites ya compilados/listos para usar
- ✅ Estructura organizada por generaciones

**Desventajas:**
- ⚠️ Estructura diferente a Pokémon Showdown
- ⚠️ Puede no coincidir exactamente con lo que `@pkmn/img` espera
- ⚠️ Necesitaría mapeo/transformación de rutas

**Estructura:**
```
sprites/
├── pokemon/
│   ├── versions/
│   │   ├── generation-i/
│   │   ├── generation-v/
│   │   └── ...
```

**Estado:** ⚠️ Requiere verificación de compatibilidad con `@pkmn/img`

---

### Opción 3: Configurar `@pkmn/img` con Dominio Propio

**Documentación:** `@pkmn/img` permite configurar `protocol` y `domain` en las opciones

**Ventajas:**
- ✅ Flexibilidad total sobre la estructura
- ✅ Puedes usar cualquier repositorio de sprites
- ✅ Solo necesitas mapear las rutas correctamente

**Ejemplo:**
```javascript
import { PokemonImage } from '@pkmn/img';

const spriteUrl = PokemonImage.url('rattata', { 
  gen: 5,
  domain: 'localhost:3001',
  protocol: 'http'
});
```

**Estado:** ✅ Esta opción es viable y permite usar cualquier fuente de sprites

---

### Opción 4: Repositorio PokéSprite

**Repositorio:** https://github.com/msikma/pokesprite

**Ventajas:**
- ✅ Base de datos completa de sprites
- ✅ Incluye sprites de caja e inventario
- ✅ Open source

**Desventajas:**
- ⚠️ Estructura diferente
- ⚠️ Enfocado en sprites de caja, no necesariamente los mismos que Pokémon Showdown

**Estado:** ⚠️ Requiere evaluación de compatibilidad

---

## 🎯 Recomendación

**Mejor opción: Compilar `smogon/sprites` + Configurar `@pkmn/img`**

1. **Compilar el repositorio fuente:**
   - Ya tienes el repo clonado
   - Es el repositorio oficial de Pokémon Showdown
   - Control total sobre el proceso

2. **Investigar la estructura de salida:**
   - Verificar dónde se generan los sprites compilados
   - Verificar si coincide con la estructura esperada por `@pkmn/img`
   - Si no coincide, crear un script de mapeo/transformación

3. **Configurar `@pkmn/img` con dominio propio:**
   - Usar las opciones `domain` y `protocol` para apuntar a nuestro servicio
   - Esto permite flexibilidad incluso si la estructura no coincide exactamente

## 📋 Próximos Pasos (SIN EJECUTAR NADA)

1. **Investigar estructura de salida del build:**
   - Revisar archivos de configuración de `tup`
   - Verificar scripts de deploy en `tools/deploy/`
   - Entender dónde se generan los sprites finales

2. **Verificar compatibilidad:**
   - Comparar estructura esperada por `@pkmn/img` vs estructura generada
   - Identificar diferencias y crear plan de mapeo si es necesario

3. **Evaluar dependencias:**
   - Verificar si podemos instalar `tup` e `ImageMagick` en el entorno
   - Considerar Docker para el proceso de build si es necesario

4. **Alternativa temporal:**
   - Si la compilación es compleja, considerar usar PokeAPI/sprites temporalmente
   - Mientras tanto, trabajar en la solución definitiva de compilación

## ❌ NO HACER

- ❌ Descargar directamente desde el CDN de Pokémon Showdown
- ❌ Usar scripts que hagan requests masivos al CDN
- ❌ Depender de servicios externos para producción

