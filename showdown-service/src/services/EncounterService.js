const { Dex } = require('@pkmn/dex');
const encounterData = require('../../config/encounters.json');

/**
 * Servicio para manejar encuentros de Pokémon
 * Utiliza @pkmn/dex para datos de Pokémon y configuración local para location-areas
 */
class EncounterService {
  constructor() {
    this.dex = Dex;
    this.encounters = encounterData;
  }

  /**
   * Obtener datos de encuentros para una location-area
   * @param {string} areaName - Nombre de la location-area (ej: "kanto-route-1-area")
   * @returns {Object|null} - Datos de encuentros en formato PokeAPI o null si no existe
   */
  getLocationAreaEncounters(areaName) {
    const area = this.encounters[areaName];
    
    if (!area) {
      return null;
    }

    // Construir respuesta en formato similar a PokeAPI
    const response = {
      id: area.id || null,
      name: areaName,
      location: area.location || null,
      pokemon_encounters: []
    };

    // Procesar cada Pokémon en la tabla de encuentros
    if (area.pokemon_encounters && Array.isArray(area.pokemon_encounters)) {
      response.pokemon_encounters = area.pokemon_encounters.map(encounter => {
        // Verificar que el Pokémon existe en @pkmn/dex
        const pokemon = this.dex.species.get(encounter.pokemon);
        
        if (!pokemon) {
          console.warn(`Pokémon '${encounter.pokemon}' not found in @pkmn/dex`);
          return null;
        }

        // Construir estructura similar a PokeAPI
        const pokemonEncounter = {
          pokemon: {
            name: encounter.pokemon,
            url: `https://pokeapi.co/api/v2/pokemon/${pokemon.num}/`
          },
          version_details: []
        };

        // Procesar version_details (usamos firered por defecto)
        const versionDetails = {
          version: {
            name: 'firered',
            url: 'https://pokeapi.co/api/v2/version/10/'
          },
          max_chance: encounter.max_chance || 0,
          encounter_details: []
        };

        // Procesar encounter_details
        if (encounter.encounter_details && Array.isArray(encounter.encounter_details)) {
          versionDetails.encounter_details = encounter.encounter_details.map(detail => ({
            min_level: detail.min_level || 1,
            max_level: detail.max_level || 100,
            chance: detail.chance || 0,
            method: {
              name: detail.method || 'walk',
              url: `https://pokeapi.co/api/v2/encounter-method/${this.getEncounterMethodId(detail.method || 'walk')}/`
            }
          }));
        } else {
          // Si no hay encounter_details, crear uno por defecto
          versionDetails.encounter_details = [{
            min_level: encounter.min_level || 1,
            max_level: encounter.max_level || 100,
            chance: encounter.chance || encounter.max_chance || 0,
            method: {
              name: 'walk',
              url: 'https://pokeapi.co/api/v2/encounter-method/1/'
            }
          }];
        }

        pokemonEncounter.version_details.push(versionDetails);

        return pokemonEncounter;
      }).filter(encounter => encounter !== null); // Filtrar nulls
    }

    return response;
  }

  /**
   * Obtener ID de método de encuentro (mapeo simple)
   * @param {string} methodName - Nombre del método (walk, surf, etc.)
   * @returns {number} - ID del método
   */
  getEncounterMethodId(methodName) {
    const methodMap = {
      'walk': 1,
      'old-rod': 2,
      'good-rod': 3,
      'super-rod': 4,
      'surf': 5,
      'rock-smash': 6
    };
    return methodMap[methodName.toLowerCase()] || 1;
  }

  /**
   * Validar que un Pokémon existe en @pkmn/dex
   * @param {string} pokemonName - Nombre del Pokémon
   * @returns {boolean}
   */
  isValidPokemon(pokemonName) {
    return this.dex.species.get(pokemonName) !== null;
  }
}

module.exports = EncounterService;

