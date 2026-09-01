<?php

// public/index.php

use App\Core\Application;
use App\Core\Router;
use App\Middlewares\CorsMiddleware;
use App\Middlewares\JsonMiddleware;
use App\Middlewares\RateLimiterMiddleware;
use App\Repositories\Implementations\{
    UserRepository,
    RideRepository,
    VehicleRepository,
    FavoriteRouteRepository,
    RideRequestRepository,
    ReviewRepository,
    NotificationRepository,
    SubscriptionRepository,
    EarningsRepository,
    RouteRepository
};
use App\Services\RepositoryService;

// Carregar autoload e configurações
require_once __DIR__ . '/../vendor/autoload.php';

// Carregar variáveis de ambiente
$dotenv = Dotenv\Dotenv::createImmutable(__DIR__ . '/../');
$dotenv->load();

// Configurar error reporting
error_reporting(E_ALL);
ini_set('display_errors', $_ENV['APP_DEBUG'] ?? '1');
ini_set('log_errors', '1');
ini_set('error_log', __DIR__ . '/../storage/logs/error.log');

// Configurar timezone
date_default_timezone_set($_ENV['APP_TIMEZONE'] ?? 'Africa/Luanda');

// Configurar CORS
header('Access-Control-Allow-Origin: ' . ($_ENV['CORS_ALLOWED_ORIGINS'] ?? '*'));
header('Access-Control-Allow-Methods: ' . ($_ENV['CORS_ALLOWED_METHODS'] ?? 'GET,POST,PUT,PATCH,DELETE,OPTIONS'));
header('Access-Control-Allow-Headers: ' . ($_ENV['CORS_ALLOWED_HEADERS'] ?? 'Content-Type,Authorization,X-Requested-With'));
header('Access-Control-Allow-Credentials: ' . ($_ENV['CORS_ALLOW_CREDENTIALS'] ?? 'true'));

// Responder requisições OPTIONS (preflight)
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit;
}

try {
    // Conexão com banco de dados
    $dsn = sprintf(
        "%s:host=%s;port=%s;dbname=%s;charset=%s",
        $_ENV['DB_DRIVER'] ?? 'mysql',
        $_ENV['DB_HOST'] ?? '127.0.0.1',
        $_ENV['DB_PORT'] ?? '3306',
        $_ENV['DB_NAME'] ?? 'giro_ride',
        $_ENV['DB_CHARSET'] ?? 'utf8mb4'
    );
    
    $pdo = new PDO($dsn, $_ENV['DB_USER'] ?? 'root', $_ENV['DB_PASSWORD'] ?? '');
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
    $pdo->setAttribute(PDO::ATTR_EMULATE_PREPARES, false);
    
    // Registrar repositórios no container
    $container = RepositoryService::getInstance();
    
    $container->set('user', new UserRepository($pdo));
    $container->set('ride', new RideRepository($pdo));
    $container->set('vehicle', new VehicleRepository($pdo));
    $container->set('favoriteRoute', new FavoriteRouteRepository($pdo));
    $container->set('rideRequest', new RideRequestRepository($pdo));
    $container->set('review', new ReviewRepository($pdo));
    $container->set('notification', new NotificationRepository($pdo));
    $container->set('subscription', new SubscriptionRepository($pdo));
    $container->set('earnings', new EarningsRepository($pdo));
    $container->set('route', new RouteRepository($pdo));
    
    // Inicializar roteador
    $router = new Router();
    $routes = require __DIR__ . '/../src/Routes/api.php';
    $routes($router);
    
    // Processar requisição
    $router->dispatch($_SERVER['REQUEST_METHOD'], $_SERVER['REQUEST_URI']);
    
} catch (PDOException $e) {
    http_response_code(500);
    echo json_encode([
        'error' => 'Database connection failed: ' . $e->getMessage()
    ]);
} catch (Exception $e) {
    $statusCode = $e->getCode() ?: 500;
    http_response_code($statusCode);
    echo json_encode([
        'error' => $_ENV['APP_DEBUG'] ? $e->getMessage() : 'Internal Server Error'
    ]);
}