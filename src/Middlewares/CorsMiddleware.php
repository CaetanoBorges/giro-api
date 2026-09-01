<?php

// src/Middlewares/CorsMiddleware.php

namespace App\Middlewares;

/**
 * Middleware de CORS (Cross-Origin Resource Sharing)
 * Gerencia requisições cross-origin
 */
class CorsMiddleware
{
    private array $allowedOrigins;
    private array $allowedMethods;
    private array $allowedHeaders;
    private bool $allowCredentials;
    private int $maxAge;
    
    public function __construct()
    {
        $this->loadConfig();
    }
    
    /**
     * Carrega configurações do .env
     */
    private function loadConfig(): void
    {
        $this->allowedOrigins = $this->parseAllowedOrigins(
            $_ENV['CORS_ALLOWED_ORIGINS'] ?? '*'
        );
        $this->allowedMethods = explode(',', $_ENV['CORS_ALLOWED_METHODS'] ?? 'GET,POST,PUT,PATCH,DELETE,OPTIONS');
        $this->allowedHeaders = explode(',', $_ENV['CORS_ALLOWED_HEADERS'] ?? 'Content-Type,Authorization,X-Requested-With,X-CSRF-Token');
        $this->allowCredentials = filter_var($_ENV['CORS_ALLOW_CREDENTIALS'] ?? 'true', FILTER_VALIDATE_BOOLEAN);
        $this->maxAge = (int) ($_ENV['CORS_MAX_AGE'] ?? 86400);
    }
    
    /**
     * Processa a requisição CORS
     */
    public function handle(): void
    {
        $origin = $_SERVER['HTTP_ORIGIN'] ?? '';
        
        // Verificar se a origem é permitida
        if ($this->isOriginAllowed($origin)) {
            header("Access-Control-Allow-Origin: {$origin}");
        } else {
            header("Access-Control-Allow-Origin: *");
        }
        
        // Headers permitidos
        header("Access-Control-Allow-Methods: " . implode(', ', $this->allowedMethods));
        header("Access-Control-Allow-Headers: " . implode(', ', $this->allowedHeaders));
        header("Access-Control-Allow-Credentials: " . ($this->allowCredentials ? 'true' : 'false'));
        header("Access-Control-Max-Age: {$this->maxAge}");
        
        // Expor headers adicionais
        header("Access-Control-Expose-Headers: Content-Length, X-Total-Count, X-Pagination-Total, X-Pagination-Limit");
        
        // Vary header para caching correto
        header("Vary: Origin");
        
        // Responder requisições OPTIONS (preflight)
        if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
            http_response_code(200);
            exit;
        }
    }
    
    /**
     * Verifica se a origem é permitida
     */
    private function isOriginAllowed(string $origin): bool
    {
        // Permitir todas
        if (in_array('*', $this->allowedOrigins)) {
            return true;
        }
        
        // Verificar lista de origens permitidas
        foreach ($this->allowedOrigins as $allowed) {
            if ($this->matchOrigin($origin, $allowed)) {
                return true;
            }
        }
        
        return false;
    }
    
    /**
     * Faz match de uma origem com um padrão
     */
    private function matchOrigin(string $origin, string $pattern): bool
    {
        // Match exato
        if ($origin === $pattern) {
            return true;
        }
        
        // Match com wildcard (*)
        if (strpos($pattern, '*') !== false) {
            $pattern = str_replace('*', '.*', $pattern);
            return preg_match("/^{$pattern}$/", $origin) === 1;
        }
        
        return false;
    }
    
    /**
     * Parseia origens permitidas
     */
    private function parseAllowedOrigins(string $origins): array
    {
        if ($origins === '*') {
            return ['*'];
        }
        
        return array_map('trim', explode(',', $origins));
    }
    
    /**
     * Adiciona uma origem permitida
     */
    public function addAllowedOrigin(string $origin): void
    {
        if (!in_array($origin, $this->allowedOrigins)) {
            $this->allowedOrigins[] = $origin;
        }
    }
    
    /**
     * Adiciona um método permitido
     */
    public function addAllowedMethod(string $method): void
    {
        if (!in_array($method, $this->allowedMethods)) {
            $this->allowedMethods[] = $method;
        }
    }
    
    /**
     * Adiciona um header permitido
     */
    public function addAllowedHeader(string $header): void
    {
        if (!in_array($header, $this->allowedHeaders)) {
            $this->allowedHeaders[] = $header;
        }
    }
    
    /**
     * Obtém configurações atuais
     */
    public function getConfig(): array
    {
        return [
            'allowed_origins' => $this->allowedOrigins,
            'allowed_methods' => $this->allowedMethods,
            'allowed_headers' => $this->allowedHeaders,
            'allow_credentials' => $this->allowCredentials,
            'max_age' => $this->maxAge
        ];
    }
}