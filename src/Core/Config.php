<?php

// src/Core/Config.php

namespace App\Core;

/**
 * Gerenciador de Configurações
 * Carrega e gerencia configurações de arquivos e ambiente
 */
class Config
{
    private static ?Config $instance = null;
    private array $config = [];
    private array $loaded = [];
    private string $configPath;
    
    /**
     * Construtor privado (Singleton)
     */
    private function __construct()
    {
        $this->configPath = dirname(__DIR__, 2) . '/config/';
        $this->loadDefaultConfig();
    }
    
    /**
     * Obtém a instância (Singleton)
     */
    public static function getInstance(): Config
    {
        if (self::$instance === null) {
            self::$instance = new self();
        }
        return self::$instance;
    }
    
    /**
     * Carrega configurações padrão
     */
    private function loadDefaultConfig(): void
    {
        $this->config = [
            'app' => [
                'name' => 'GIRO Ride API',
                'env' => 'development',
                'debug' => true,
                'url' => 'http://localhost:8000',
                'timezone' => 'Africa/Luanda',
                'locale' => 'pt_AO',
                'log_path' => 'storage/logs/app.log',
                'log_level' => 'debug'
            ],
            'database' => [
                'driver' => 'mysql',
                'host' => '127.0.0.1',
                'port' => '3306',
                'database' => 'giro_ride',
                'username' => 'root',
                'password' => '',
                'charset' => 'utf8mb4',
                'collation' => 'utf8mb4_unicode_ci',
                'timezone' => '+01:00'
            ],
            'jwt' => [
                'secret' => 'default_secret_key_change_this',
                'algorithm' => 'HS256',
                'ttl' => 604800, // 7 dias
                'refresh_ttl' => 2592000 // 30 dias
            ],
            'cors' => [
                'allowed_origins' => ['*'],
                'allowed_methods' => ['GET', 'POST', 'PUT', 'PATCH', 'DELETE', 'OPTIONS'],
                'allowed_headers' => ['Content-Type', 'Authorization', 'X-Requested-With', 'X-CSRF-Token'],
                'allow_credentials' => true,
                'max_age' => 86400
            ],
            'rate_limit' => [
                'enabled' => true,
                'max_requests' => 60,
                'window_seconds' => 60,
                'storage' => 'memory'
            ],
            'pricing' => [
                'carro' => [
                    'base' => 1000.00,
                    'per_km' => 300.00,
                    'extra_passenger' => 200.00
                ],
                'moto' => [
                    'base' => 500.00,
                    'per_km' => 200.00
                ]
            ],
            'ride' => [
                'request_timeout' => 60,
                'max_search_radius' => 10,
                'max_passengers' => 4,
                'vehicle_edit_lock_hours' => 48
            ],
            'mail' => [
                'driver' => 'smtp',
                'host' => 'smtp.gmail.com',
                'port' => 587,
                'username' => '',
                'password' => '',
                'encryption' => 'tls',
                'from_address' => 'noreply@giro-ride.com',
                'from_name' => 'GIRO Ride'
            ],
            'services' => [
                'google_maps' => [
                    'api_key' => '',
                    'distance_matrix_url' => 'https://maps.googleapis.com/maps/api/distancematrix/json',
                    'geocode_url' => 'https://maps.googleapis.com/maps/api/geocode/json',
                    'places_url' => 'https://maps.googleapis.com/maps/api/place'
                ],
                'firebase' => [
                    'server_key' => '',
                    'api_url' => 'https://fcm.googleapis.com/fcm/send'
                ],
                'twilio' => [
                    'account_sid' => '',
                    'auth_token' => '',
                    'phone_number' => ''
                ]
            ],
            'session' => [
                'driver' => 'file',
                'lifetime' => 120,
                'path' => '/',
                'domain' => null,
                'secure' => false,
                'http_only' => true,
                'same_site' => 'lax'
            ],
            'cache' => [
                'driver' => 'file',
                'prefix' => 'giro_ride',
                'path' => 'storage/cache',
                'ttl' => 3600
            ]
        ];
    }
    
    /**
     * Carrega configurações do .env
     */
    public function load(): void
    {
        // Carregar variáveis de ambiente
        if (isset($_ENV['APP_ENV'])) {
            $this->config['app']['env'] = $_ENV['APP_ENV'];
            $this->config['app']['debug'] = filter_var($_ENV['APP_DEBUG'] ?? false, FILTER_VALIDATE_BOOLEAN);
        }
        
        if (isset($_ENV['APP_NAME'])) {
            $this->config['app']['name'] = $_ENV['APP_NAME'];
        }
        
        if (isset($_ENV['APP_URL'])) {
            $this->config['app']['url'] = $_ENV['APP_URL'];
        }
        
        if (isset($_ENV['APP_TIMEZONE'])) {
            $this->config['app']['timezone'] = $_ENV['APP_TIMEZONE'];
        }
        
        // Database
        if (isset($_ENV['DB_HOST'])) {
            $this->config['database']['host'] = $_ENV['DB_HOST'];
            $this->config['database']['port'] = $_ENV['DB_PORT'] ?? '3306';
            $this->config['database']['database'] = $_ENV['DB_NAME'] ?? 'giro_ride';
            $this->config['database']['username'] = $_ENV['DB_USER'] ?? 'root';
            $this->config['database']['password'] = $_ENV['DB_PASSWORD'] ?? '';
            $this->config['database']['charset'] = $_ENV['DB_CHARSET'] ?? 'utf8mb4';
        }
        
        // JWT
        if (isset($_ENV['JWT_SECRET'])) {
            $this->config['jwt']['secret'] = $_ENV['JWT_SECRET'];
            $this->config['jwt']['algorithm'] = $_ENV['JWT_ALGORITHM'] ?? 'HS256';
            $this->config['jwt']['ttl'] = (int) ($_ENV['JWT_TTL'] ?? 604800);
            $this->config['jwt']['refresh_ttl'] = (int) ($_ENV['JWT_REFRESH_TTL'] ?? 2592000);
        }
        
        // CORS
        if (isset($_ENV['CORS_ALLOWED_ORIGINS'])) {
            $this->config['cors']['allowed_origins'] = explode(',', $_ENV['CORS_ALLOWED_ORIGINS']);
        }
        if (isset($_ENV['CORS_ALLOWED_METHODS'])) {
            $this->config['cors']['allowed_methods'] = explode(',', $_ENV['CORS_ALLOWED_METHODS']);
        }
        if (isset($_ENV['CORS_ALLOWED_HEADERS'])) {
            $this->config['cors']['allowed_headers'] = explode(',', $_ENV['CORS_ALLOWED_HEADERS']);
        }
        
        // Rate Limit
        if (isset($_ENV['RATE_LIMIT_ENABLED'])) {
            $this->config['rate_limit']['enabled'] = filter_var($_ENV['RATE_LIMIT_ENABLED'], FILTER_VALIDATE_BOOLEAN);
        }
        if (isset($_ENV['RATE_LIMIT_REQUESTS'])) {
            $this->config['rate_limit']['max_requests'] = (int) $_ENV['RATE_LIMIT_REQUESTS'];
        }
        if (isset($_ENV['RATE_LIMIT_WINDOW'])) {
            $this->config['rate_limit']['window_seconds'] = (int) $_ENV['RATE_LIMIT_WINDOW'];
        }
        
        // Pricing
        if (isset($_ENV['PRICING_CARRO_BASE'])) {
            $this->config['pricing']['carro']['base'] = (float) $_ENV['PRICING_CARRO_BASE'];
        }
        if (isset($_ENV['PRICING_CARRO_PER_KM'])) {
            $this->config['pricing']['carro']['per_km'] = (float) $_ENV['PRICING_CARRO_PER_KM'];
        }
        if (isset($_ENV['PRICING_CARRO_EXTRA_PASSENGER'])) {
            $this->config['pricing']['carro']['extra_passenger'] = (float) $_ENV['PRICING_CARRO_EXTRA_PASSENGER'];
        }
        if (isset($_ENV['PRICING_MOTO_BASE'])) {
            $this->config['pricing']['moto']['base'] = (float) $_ENV['PRICING_MOTO_BASE'];
        }
        if (isset($_ENV['PRICING_MOTO_PER_KM'])) {
            $this->config['pricing']['moto']['per_km'] = (float) $_ENV['PRICING_MOTO_PER_KM'];
        }
        
        // Mail
        if (isset($_ENV['MAIL_HOST'])) {
            $this->config['mail']['host'] = $_ENV['MAIL_HOST'];
            $this->config['mail']['port'] = (int) ($_ENV['MAIL_PORT'] ?? 587);
            $this->config['mail']['username'] = $_ENV['MAIL_USERNAME'] ?? '';
            $this->config['mail']['password'] = $_ENV['MAIL_PASSWORD'] ?? '';
            $this->config['mail']['encryption'] = $_ENV['MAIL_ENCRYPTION'] ?? 'tls';
            $this->config['mail']['from_address'] = $_ENV['MAIL_FROM_ADDRESS'] ?? 'noreply@giro-ride.com';
            $this->config['mail']['from_name'] = $_ENV['MAIL_FROM_NAME'] ?? 'GIRO Ride';
        }
        
        // Carregar arquivos de configuração
        $this->loadConfigFiles();
    }
    
    /**
     * Carrega arquivos de configuração
     */
    private function loadConfigFiles(): void
    {
        if (!is_dir($this->configPath)) {
            return;
        }
        
        $files = glob($this->configPath . '*.php');
        
        foreach ($files as $file) {
            $name = basename($file, '.php');
            $config = require $file;
            
            if (is_array($config)) {
                $this->config[$name] = array_merge(
                    $this->config[$name] ?? [],
                    $config
                );
                $this->loaded[] = $name;
            }
        }
    }
    
    /**
     * Obtém uma configuração
     */
    public function get(string $key, $default = null)
    {
        $parts = explode('.', $key);
        $config = $this->config;
        
        foreach ($parts as $part) {
            if (!isset($config[$part])) {
                return $default;
            }
            $config = $config[$part];
        }
        
        return $config;
    }
    
    /**
     * Define uma configuração
     */
    public function set(string $key, $value): void
    {
        $parts = explode('.', $key);
        $config = &$this->config;
        
        foreach ($parts as $part) {
            if (!isset($config[$part]) || !is_array($config[$part])) {
                $config[$part] = [];
            }
            $config = &$config[$part];
        }
        
        $config = $value;
    }
    
    /**
     * Verifica se uma configuração existe
     */
    public function has(string $key): bool
    {
        $parts = explode('.', $key);
        $config = $this->config;
        
        foreach ($parts as $part) {
            if (!isset($config[$part])) {
                return false;
            }
            $config = $config[$part];
        }
        
        return true;
    }
    
    /**
     * Obtém todas as configurações
     */
    public function all(): array
    {
        return $this->config;
    }
    
    /**
     * Obtém configurações de um namespace
     */
    public function getNamespace(string $namespace): array
    {
        return $this->config[$namespace] ?? [];
    }
    
    /**
     * Merge de configurações
     */
    public function merge(string $namespace, array $config): void
    {
        if (isset($this->config[$namespace])) {
            $this->config[$namespace] = array_merge_recursive($this->config[$namespace], $config);
        } else {
            $this->config[$namespace] = $config;
        }
    }
    
    /**
     * Obtém o caminho dos arquivos de configuração
     */
    public function getConfigPath(): string
    {
        return $this->configPath;
    }
    
    /**
     * Define o caminho dos arquivos de configuração
     */
    public function setConfigPath(string $path): void
    {
        $this->configPath = rtrim($path, '/') . '/';
    }
    
    /**
     * Obtém os arquivos carregados
     */
    public function getLoadedFiles(): array
    {
        return $this->loaded;
    }
}