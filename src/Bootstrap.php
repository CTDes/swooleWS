<?php

namespace SwooleWS;

use SwooleWS\Managers\ConnectionManager;
use SwooleWS\Managers\RoomManager;
use SwooleWS\Managers\PlayerManager;
use SwooleWS\Managers\BattleManager;
use SwooleWS\Managers\TradeManager;
use SwooleWS\Managers\PartyManager;
use SwooleWS\Managers\RateLimiter;
use SwooleWS\Handlers\MessageHandler;
use SwooleWS\Services\AuthService;
use SwooleWS\Services\ValidationService;
use SwooleWS\Services\EncounterService;
use SwooleWS\Services\BattleService;
use SwooleWS\Services\MapService;
use SwooleWS\Services\TiledMapParser;
use SwooleWS\Services\InventoryService;
use SwooleWS\Services\ExperienceService;
use SwooleWS\Services\NotificationService;
use SwooleWS\Services\MapTransitionService;
use SwooleWS\Cache\RedisConnection;
use SwooleWS\Cache\TokenBlacklist;
use SwooleWS\Cache\RoomStateCache;
use SwooleWS\Cache\PlayerStateCache;
use SwooleWS\Cache\MapTransitionCache;
use SwooleWS\Database\Connection;
use SwooleWS\Repositories\PlayerDataRepository;
use SwooleWS\Utils\Logger;
use SwooleWS\Utils\HttpClient;

/**
 * Bootstrap para inicializar todas las dependencias
 */
class Bootstrap
{
    private ConnectionManager $connectionManager;
    private RoomManager $roomManager;
    private PlayerManager $playerManager;
    private BattleManager $battleManager;
    private TradeManager $tradeManager;
    private PartyManager $partyManager;
    private RateLimiter $rateLimiter;
    private MessageHandler $messageHandler;
    private array $services;
    
    private RedisConnection $redis;
    private Connection $db;
    private Logger $logger;

    public function initialize(): void
    {
        $this->logger = new Logger();
        $this->logger->info("Initializing Bootstrap...");
        
        // Inicializar conexiones
        $this->initializeConnections();
        
        // Inicializar Managers
        $this->initializeManagers();
        
        // Inicializar Services
        $this->services = $this->initializeServices();
        
        // Inicializar Handlers
        $this->initializeHandlers($this->services);
        
        $this->logger->info("Bootstrap initialized successfully");
    }

    private function initializeConnections(): void
    {
        // Redis
        $this->redis = new RedisConnection();
        
        // Database
        $this->db = new Connection();
    }

    private function initializeManagers(): void
    {
        $this->connectionManager = new ConnectionManager();
        $this->rateLimiter = new RateLimiter();
        
        // Inicializar servicios necesarios para managers
        $tiledMapParser = new TiledMapParser();
        $mapService = new MapService($tiledMapParser);
        
        // Inicializar repositorio de datos de jugador
        $playerDataRepository = new PlayerDataRepository($this->db);
        
        // Crear PlayerStateCache para compartir estado entre workers
        $playerStateCache = new PlayerStateCache($this->redis);
        
        // Crear RoomStateCache para compartir estado entre workers
        $roomStateCache = new RoomStateCache($this->redis);
        
        $this->playerManager = new PlayerManager($this->db, $mapService, $playerDataRepository, $playerStateCache, $roomStateCache);
        $this->roomManager = new RoomManager($this->playerManager, $roomStateCache);
        
        $this->battleManager = new BattleManager();
        $this->tradeManager = new TradeManager();
        $this->partyManager = new PartyManager();
    }

    private function initializeServices(): array
    {
        $tokenBlacklist = new TokenBlacklist($this->redis);
        
        $authService = new AuthService($this->db, $tokenBlacklist);
        $validationService = new ValidationService();
        $tiledMapParser = new TiledMapParser();
        $mapService = new MapService($tiledMapParser);
        
        // Inicializar HttpClient para el microservicio de encuentros
        $showdownServiceUrl = $_ENV['SHOWDOWN_SERVICE_URL'] ?? 'http://showdown-service:3000';
        $httpClient = new HttpClient($showdownServiceUrl, 3);
        $encounterService = new EncounterService($mapService, $httpClient, $this->redis);
        $battleService = new BattleService();
        $inventoryService = new InventoryService($this->db);
        $experienceService = new ExperienceService();
        $notificationService = new NotificationService();
        
        // Servicio de transiciones de mapas
        $transitionCache = new MapTransitionCache($this->redis);
        $transitionService = new MapTransitionService(
            $transitionCache,
            $mapService,
            $this->playerManager,
            $this->roomManager,
            $tiledMapParser
        );
        
        return [
            'auth' => $authService,
            'validation' => $validationService,
            'map' => $mapService,
            'encounter' => $encounterService,
            'battle' => $battleService,
            'inventory' => $inventoryService,
            'experience' => $experienceService,
            'notification' => $notificationService,
            'transition' => $transitionService,
        ];
    }

    private function initializeHandlers(array $services): void
    {
        $this->messageHandler = new MessageHandler(
            $this->connectionManager,
            $this->playerManager,
            $this->roomManager,
            $this->rateLimiter,
            $services
        );
    }

    // Getters
    public function getConnectionManager(): ConnectionManager
    {
        return $this->connectionManager;
    }

    public function getRoomManager(): RoomManager
    {
        return $this->roomManager;
    }

    public function getPlayerManager(): PlayerManager
    {
        return $this->playerManager;
    }

    public function getMessageHandler(): MessageHandler
    {
        return $this->messageHandler;
    }

    public function getServices(): array
    {
        return $this->services;
    }
}

