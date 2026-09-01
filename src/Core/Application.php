<?php

// src/Core/Application.php

namespace App\Core;

use App\Services\RepositoryService;
use App\Middlewares\CorsMiddleware;
use App\Middlewares\JsonMiddleware;
use App\Middlewares\RateLimiterMiddleware;
use App\Middlewares\AuthMiddleware;
use App\Middlewares\RoleMiddleware;
use App\Middlewares\SanitizeMiddleware;
use App\Middlewares\IpBlockerMiddleware;

/**
 * Classe principal da aplicação
 * Responsável pelo bootstrap, configuração e inicialização
 */
class Application
{
    private static ?Application $instance = null;
    private Router $router;
    private Container $container;
    private Config $config;
    private array $middlewares = [];
    private array $bootstrappers = [];
    private bool $isBootstrapped = false;
    private string $environment;
    private array $providers = [];
    
    /**
     * Construtor privado (Singleton)
     */
    private function __construct()
    {
        $this->container = Container::getInstance();
        $this->config = Config::getInstance();
        $this->router = new Router($this);
        $this->environment = $this->determineEnvironment();
        
        $this->registerDefaultProviders();
        $this->registerDefaultMiddlewares();
    }
    
    /**
     * Obtém a instância da aplicação (Singleton)
     */
    public static function getInstance(): Application
    {
        if (self::$instance === null) {
            self::$instance = new self();
        }
        return self::$instance;
    }
    
    /**
     * Determina o ambiente atual
     */
    private function determineEnvironment(): string
    {
        $env = $_ENV['APP_ENV'] ?? 'development';
        
        if (in_array($env, ['production', 'staging', 'development', 'testing'])) {
            return $env;
        }
        
        return 'development';
    }
    
    /**
     * Registra providers padrão
     */
    private function registerDefaultProviders(): void
    {
        $this->providers = [
            'repository' => RepositoryService::class,
            'auth' => \App\Services\AuthService::class,
            'pricing' => \App\Services\PricingService::class,
            'notification' => \App\Services\NotificationService::class,
            'payment' => \App\Services\PaymentService::class,
            'geohashing' => \App\Services\GeohashingService::class,
            'search' => \App\Services\SearchService::class
        ];
    }
    
    /**
     * Registra middlewares padrão
     */
    private function registerDefaultMiddlewares(): void
    {
        $this->middlewares = [
            'cors' => CorsMiddleware::class,
            'json' => JsonMiddleware::class,
            'rate_limiter' => RateLimiterMiddleware::class,
            'auth' => AuthMiddleware::class,
            'role' => RoleMiddleware::class,
            'sanitize' => SanitizeMiddleware::class,
            'ip_blocker' => IpBlockerMiddleware::class
        ];
    }
    
    /**
     * Inicializa a aplicação
     */
    public function bootstrap(): void
    {
        if ($this->isBootstrapped) {
            return;
        }
        
        // Carregar configurações
        $this->config->load();
        
        // Configurar error reporting
        $this->configureErrorReporting();
        
        // Configurar timezone
        $this->configureTimezone();
        
        // Configurar sessão
        $this->configureSession();
        
        // Registrar serviços no container
        $this->registerServices();
        
        // Executar bootstrappers
        foreach ($this->bootstrappers as $bootstrapper) {
            if (class_exists($bootstrapper)) {
                $instance = new $bootstrapper();
                if (method_exists($instance, 'bootstrap')) {
                    $instance->bootstrap($this);
                }
            }
        }
        
        $this->isBootstrapped = true;
    }
    
    /**
     * Configura error reporting
     */
    private function configureErrorReporting(): void
    {
        $debug = $this->config->get('app.debug', false);
        
        if ($debug) {
            error_reporting(E_ALL);
            ini_set('display_errors', '1');
            ini_set('display_startup_errors', '1');
        } else {
            error_reporting(0);
            ini_set('display_errors', '0');
            ini_set('display_startup_errors', '0');
        }
        
        ini_set('log_errors', '1');
        ini_set('error_log', $this->config->get('app.log_path', 'storage/logs/error.log'));
    }
    
    /**
     * Configura timezone
     */
    private function configureTimezone(): void
    {
        $timezone = $this->config->get('app.timezone', 'Africa/Luanda');
        date_default_timezone_set($timezone);
    }
    
    /**
     * Configura sessão
     */
    private function configureSession(): void
    {
        $sessionDriver = $this->config->get('session.driver', 'file');
        $sessionLifetime = $this->config->get('session.lifetime', 120);
        
        if (session_status() === PHP_SESSION_NONE) {
            ini_set('session.gc_maxlifetime', $sessionLifetime * 60);
            ini_set('session.cookie_lifetime', $sessionLifetime * 60);
            session_start();
        }
    }
    
    /**
     * Registra serviços no container
     */
    private function registerServices(): void
    {
        // Registrar serviços como singletons
        foreach ($this->providers as $key => $class) {
            if (class_exists($class)) {
                $this->container->singleton($key, function ($container) use ($class) {
                    return new $class();
                });
            }
        }
        
        // Registrar repositórios
        $this->registerRepositories();
    }
    
    /**
     * Registra repositórios
     */
    private function registerRepositories(): void
    {
        $pdo = $this->getDatabaseConnection();
        
        if ($pdo) {
            $container = RepositoryService::getInstance();
            
            // Registrar cada repositório
            $repositories = [
                'user' => \App\Repositories\Implementations\UserRepository::class,
                'ride' => \App\Repositories\Implementations\RideRepository::class,
                'vehicle' => \App\Repositories\Implementations\VehicleRepository::class,
                'favoriteRoute' => \App\Repositories\Implementations\FavoriteRouteRepository::class,
                'rideRequest' => \App\Repositories\Implementations\RideRequestRepository::class,
                'review' => \App\Repositories\Implementations\ReviewRepository::class,
                'notification' => \App\Repositories\Implementations\NotificationRepository::class,
                'subscription' => \App\Repositories\Implementations\SubscriptionRepository::class,
                'earnings' => \App\Repositories\Implementations\EarningsRepository::class,
                'route' => \App\Repositories\Implementations\RouteRepository::class
            ];
            
            foreach ($repositories as $key => $class) {
                if (class_exists($class)) {
                    $container->set($key, new $class($pdo));
                }
            }
        }
    }
    
    /**
     * Obtém conexão com o banco de dados
     */
    private function getDatabaseConnection()
    {
        try {
            $config = $this->config->get('database');
            
            $dsn = sprintf(
                "%s:host=%s;port=%s;dbname=%s;charset=%s",
                $config['driver'] ?? 'mysql',
                $config['host'] ?? '127.0.0.1',
                $config['port'] ?? '3306',
                $config['database'] ?? 'giro_ride',
                $config['charset'] ?? 'utf8mb4'
            );
            
            $pdo = new \PDO($dsn, $config['username'] ?? 'root', $config['password'] ?? '');
            $pdo->setAttribute(\PDO::ATTR_ERRMODE, \PDO::ERRMODE_EXCEPTION);
            $pdo->setAttribute(\PDO::ATTR_DEFAULT_FETCH_MODE, \PDO::FETCH_ASSOC);
            $pdo->setAttribute(\PDO::ATTR_EMULATE_PREPARES, false);
            
            return $pdo;
            
        } catch (\Exception $e) {
            // Log error
            error_log('Database connection failed: ' . $e->getMessage());
            return null;
        }
    }
    
    /**
     * Executa a aplicação
     */
    public function run(): void
    {
        // Bootstrap
        $this->bootstrap();
        
        // Processar requisição
        $this->router->dispatch(
            $_SERVER['REQUEST_METHOD'],
            $_SERVER['REQUEST_URI']
        );
    }
    
    /**
     * Obtém o roteador
     */
    public function getRouter(): Router
    {
        return $this->router;
    }
    
    /**
     * Obtém o container
     */
    public function getContainer(): Container
    {
        return $this->container;
    }
    
    /**
     * Obtém a configuração
     */
    public function getConfig(): Config
    {
        return $this->config;
    }
    
    /**
     * Obtém o ambiente
     */
    public function getEnvironment(): string
    {
        return $this->environment;
    }
    
    /**
     * Verifica se está em produção
     */
    public function isProduction(): bool
    {
        return $this->environment === 'production';
    }
    
    /**
     * Verifica se está em desenvolvimento
     */
    public function isDevelopment(): bool
    {
        return $this->environment === 'development';
    }
    
    /**
     * Verifica se está em testes
     */
    public function isTesting(): bool
    {
        return $this->environment === 'testing';
    }
    
    /**
     * Adiciona um bootstrapper
     */
    public function addBootstrapper(string $bootstrapper): void
    {
        if (!in_array($bootstrapper, $this->bootstrappers)) {
            $this->bootstrappers[] = $bootstrapper;
        }
    }
    
    /**
     * Adiciona um provider
     */
    public function addProvider(string $key, string $class): void
    {
        $this->providers[$key] = $class;
    }
    
    /**
     * Obtém um provider
     */
    public function getProvider(string $key): ?string
    {
        return $this->providers[$key] ?? null;
    }
    
    /**
     * Adiciona um middleware
     */
    public function addMiddleware(string $key, string $class): void
    {
        $this->middlewares[$key] = $class;
    }
    
    /**
     * Obtém um middleware
     */
    public function getMiddleware(string $key): ?string
    {
        return $this->middlewares[$key] ?? null;
    }
    
    /**
     * Obtém todos os middlewares
     */
    public function getMiddlewares(): array
    {
        return $this->middlewares;
    }
    
    /**
     * Encerra a aplicação
     */
    public function terminate(): void
    {
        // Fechar conexões
        // Salvar logs
        // Liberar recursos
        
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_write_close();
        }
    }
    
    /**
     * Método mágico para chamar métodos estáticos
     */
    public static function __callStatic($name, $arguments)
    {
        $instance = self::getInstance();
        return call_user_func_array([$instance, $name], $arguments);
    }
}