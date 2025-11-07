<?php

namespace SwooleWS\Services;

use SwooleWS\Utils\HttpClient;
use SwooleWS\Cache\RedisConnection;

/**
 * Servicio de encuentros
 * Integra con el microservicio Node.js para obtener datos de encuentros
 */
class EncounterService
{
    private MapService $mapService;
    private HttpClient $httpClient;
    private RedisConnection $redis;
    private array $mapMappings;
    private string $showdownServiceUrl;

    public function __construct(MapService $mapService, ?HttpClient $httpClient = null, ?RedisConnection $redis = null)
    {
        $this->mapService = $mapService;
        $this->showdownServiceUrl = $_ENV['SHOWDOWN_SERVICE_URL'] ?? 'http://showdown-service:3000';
        
        // Inicializar HttpClient si no se proporciona
        $this->httpClient = $httpClient ?? new HttpClient($this->showdownServiceUrl, 3);
        
        // Inicializar Redis si no se proporciona
        $this->redis = $redis ?? new RedisConnection();
        
        // Cargar mappings de mapas
        $this->mapMappings = require __DIR__ . '/../../config/map-encounters.php';
    }

    /**
     * Verificar si hay un encuentro en la posición actual
     * @param string $playerId
     * @param string $mapId
     * @param int $tileX
     * @param int $tileY
     * @return array|null - Datos del encuentro o null si no hay
     */
    public function checkEncounter(string $playerId, string $mapId, int $tileX, int $tileY): ?array
    {
        // 1. Verificar si el mapa tiene zona de encuentro (cache Redis)
        $locationArea = $this->getLocationAreaForMap($mapId);
        if (!$locationArea) {
            error_log("[ENCOUNTER] Tile NO candidata: map={$mapId}, position=({$tileX},{$tileY}) - Mapa no tiene location-area configurada");
            return null; // Este mapa no tiene zona de encuentro
        }

        error_log("[ENCOUNTER] Tile CANDIDATA: map={$mapId}, position=({$tileX},{$tileY}), locationArea={$locationArea}");

        // 2. Obtener datos de encuentros del microservicio (con cache Redis)
        $encounterData = $this->getEncounterData($locationArea);
        if (!$encounterData) {
            error_log("[ENCOUNTER] Error obteniendo datos: map={$mapId}, locationArea={$locationArea}");
            return null; // No se pudo obtener datos
        }

        // 3. Calcular probabilidad de encuentro (usar max_chance de la versión firered)
        $maxChance = $this->getMaxChance($encounterData);
        if ($maxChance <= 0) {
            error_log("[ENCOUNTER] Sin probabilidad: map={$mapId}, locationArea={$locationArea}, maxChance=0");
            return null;
        }

        $probability = $maxChance / 100.0; // Convertir porcentaje a decimal
        error_log("[ENCOUNTER] Probabilidad calculada: map={$mapId}, maxChance={$maxChance}%, probability={$probability}");

        // 4. Calcular si hay encuentro (random basado en probabilidad)
        $randomRoll = mt_rand(1, 10000);
        $threshold = (int)($probability * 10000);
        $hasEncounter = $randomRoll <= $threshold;
        
        error_log("[ENCOUNTER] Random check: map={$mapId}, roll={$randomRoll}, threshold={$threshold}, hasEncounter=" . ($hasEncounter ? 'YES' : 'NO'));
        
        if (!$hasEncounter) {
            return null; // No hay encuentro
        }

        // 5. Seleccionar Pokémon de la tabla de encuentros
        $selectedPokemon = $this->selectPokemonFromTable($encounterData);
        if (!$selectedPokemon) {
            error_log("[ENCOUNTER] Error seleccionando Pokémon: map={$mapId}, locationArea={$locationArea}");
            return null;
        }

        // 6. Generar nivel del Pokémon (usar min_level y max_level)
        $level = $this->generatePokemonLevel($selectedPokemon);

        error_log("[ENCOUNTER] ✓ ENCUENTRO GENERADO: map={$mapId}, position=({$tileX},{$tileY}), pokemon={$selectedPokemon['name']}, level={$level}");

        return [
            'pokemon' => $selectedPokemon['name'],
            'level' => $level,
            'locationArea' => $locationArea,
        ];
    }

    /**
     * Obtener location-area para un mapa desde el mapping
     * @param string $mapId
     * @return string|null
     */
    private function getLocationAreaForMap(string $mapId): ?string
    {
        return $this->mapMappings[$mapId] ?? null;
    }

    /**
     * Obtener datos de encuentros del microservicio (con cache Redis)
     * @param string $locationArea
     * @return array|null
     */
    private function getEncounterData(string $locationArea): ?array
    {
        $cacheKey = "encounter_zones:{$locationArea}";
        $redis = $this->redis->getRedis();
        
        // Intentar obtener del cache
        $cached = $redis->get($cacheKey);
        if ($cached !== false) {
            $data = json_decode($cached, true);
            if ($data !== null) {
                return $data;
            }
        }

        // Si no está en cache, llamar al microservicio
        $encounterData = $this->httpClient->get("/api/v2/location-area/{$locationArea}/");
        
        if ($encounterData === null) {
            return null;
        }

        // Guardar en cache (sin TTL, se regenera manualmente)
        $redis->set($cacheKey, json_encode($encounterData));
        
        return $encounterData;
    }

    /**
     * Obtener max_chance de la versión firered
     * @param array $encounterData
     * @return int
     */
    private function getMaxChance(array $encounterData): int
    {
        if (!isset($encounterData['pokemon_encounters']) || !is_array($encounterData['pokemon_encounters'])) {
            return 0;
        }

        // Buscar la versión firered y obtener max_chance
        foreach ($encounterData['pokemon_encounters'] as $encounter) {
            if (!isset($encounter['version_details']) || !is_array($encounter['version_details'])) {
                continue;
            }

            foreach ($encounter['version_details'] as $versionDetail) {
                if (isset($versionDetail['version']['name']) && $versionDetail['version']['name'] === 'firered') {
                    return (int)($versionDetail['max_chance'] ?? 0);
                }
            }
        }

        return 0;
    }

    /**
     * Seleccionar un Pokémon de la tabla de encuentros basado en probabilidades
     * @param array $encounterData
     * @return array|null
     */
    private function selectPokemonFromTable(array $encounterData): ?array
    {
        if (!isset($encounterData['pokemon_encounters']) || !is_array($encounterData['pokemon_encounters'])) {
            return null;
        }

        // Construir tabla de probabilidades acumuladas
        $table = [];
        $totalChance = 0;

        foreach ($encounterData['pokemon_encounters'] as $encounter) {
            // Buscar chance de la versión firered
            $chance = 0;
            if (isset($encounter['version_details']) && is_array($encounter['version_details'])) {
                foreach ($encounter['version_details'] as $versionDetail) {
                    if (isset($versionDetail['version']['name']) && $versionDetail['version']['name'] === 'firered') {
                        if (isset($versionDetail['encounter_details'][0]['chance'])) {
                            $chance = (int)$versionDetail['encounter_details'][0]['chance'];
                        }
                        break;
                    }
                }
            }

            if ($chance > 0) {
                $totalChance += $chance;
                $table[] = [
                    'name' => $encounter['pokemon']['name'],
                    'chance' => $chance,
                    'min_level' => $this->getMinLevel($encounter),
                    'max_level' => $this->getMaxLevel($encounter),
                ];
            }
        }

        if (empty($table) || $totalChance === 0) {
            return null;
        }

        // Seleccionar aleatoriamente basado en probabilidades
        $random = mt_rand(1, $totalChance);
        $accumulated = 0;

        foreach ($table as $entry) {
            $accumulated += $entry['chance'];
            if ($random <= $accumulated) {
                return $entry;
            }
        }

        // Fallback: devolver el primero
        return $table[0] ?? null;
    }

    /**
     * Obtener min_level de un encuentro (versión firered)
     * @param array $encounter
     * @return int
     */
    private function getMinLevel(array $encounter): int
    {
        if (isset($encounter['version_details']) && is_array($encounter['version_details'])) {
            foreach ($encounter['version_details'] as $versionDetail) {
                if (isset($versionDetail['version']['name']) && $versionDetail['version']['name'] === 'firered') {
                    if (isset($versionDetail['encounter_details'][0]['min_level'])) {
                        return (int)$versionDetail['encounter_details'][0]['min_level'];
                    }
                }
            }
        }
        return 1;
    }

    /**
     * Obtener max_level de un encuentro (versión firered)
     * @param array $encounter
     * @return int
     */
    private function getMaxLevel(array $encounter): int
    {
        if (isset($encounter['version_details']) && is_array($encounter['version_details'])) {
            foreach ($encounter['version_details'] as $versionDetail) {
                if (isset($versionDetail['version']['name']) && $versionDetail['version']['name'] === 'firered') {
                    if (isset($versionDetail['encounter_details'][0]['max_level'])) {
                        return (int)$versionDetail['encounter_details'][0]['max_level'];
                    }
                }
            }
        }
        return 100;
    }

    /**
     * Generar nivel aleatorio del Pokémon entre min_level y max_level
     * @param array $pokemonData
     * @return int
     */
    private function generatePokemonLevel(array $pokemonData): int
    {
        $minLevel = $pokemonData['min_level'] ?? 1;
        $maxLevel = $pokemonData['max_level'] ?? 100;
        
        return mt_rand($minLevel, $maxLevel);
    }
}

