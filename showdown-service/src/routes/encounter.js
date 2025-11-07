const express = require('express');
const router = express.Router();
const EncounterService = require('../services/EncounterService');

const encounterService = new EncounterService();

/**
 * GET /api/v2/location-area/{areaName}/
 * Devuelve información de encuentros para una location-area
 * Similar a la API de PokeAPI
 */
router.get('/location-area/:areaName', async (req, res) => {
  try {
    const { areaName } = req.params;
    
    if (!areaName) {
      return res.status(400).json({
        error: 'Bad Request',
        message: 'areaName parameter is required'
      });
    }

    const encounterData = await encounterService.getLocationAreaEncounters(areaName);
    
    if (!encounterData) {
      return res.status(404).json({
        error: 'Not Found',
        message: `Location area '${areaName}' not found`
      });
    }

    res.json(encounterData);
  } catch (error) {
    console.error('Error in location-area endpoint:', error);
    res.status(500).json({
      error: 'Internal Server Error',
      message: error.message || 'Failed to fetch location area data'
    });
  }
});

module.exports = router;

