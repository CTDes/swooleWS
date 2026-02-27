# Resumen: Problema con Sprites de Pokémon

## Problema

Necesitamos servir sprites de Pokémon para el juego usando `@pkmn/img`, que genera URLs como `/gen5/rattata.png` apuntando a `https://play.pokemonshowdown.com/sprites/gen5/rattata.png`. Inicialmente intentamos descargar directamente desde el CDN de Pokémon Showdown, pero esto es problemático porque: (1) puede resultar en blacklist/rate limiting, (2) crea dependencia de un servicio externo (contradice la filosofía del proyecto de ser independiente), y (3) no es sostenible a largo plazo.

## Solución Propuesta y Qué Investigar

Ya tenemos clonado el repositorio oficial `smogon/sprites` (el repo fuente de Pokémon Showdown), que requiere compilación con `tup` e `ImageMagick`. Necesitamos investigar: (1) dónde exactamente se generan los sprites compilados después del build (probablemente en `lib/root/`), (2) si la estructura de salida coincide con lo que `@pkmn/img` espera (`/gen5/rattata.png`), y (3) si necesitamos crear un script de mapeo/transformación para adaptar la estructura. También debemos evaluar si podemos instalar las dependencias de build (`tup`, `ImageMagick >= 7`, `pnpm`) en nuestro entorno, o si necesitamos un contenedor Docker para el proceso de compilación. La alternativa sería usar otro repositorio open source como PokeAPI/sprites, pero tendríamos que verificar compatibilidad y posiblemente crear un mapeo de rutas.

