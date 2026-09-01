<?php

// src/Middlewares/RateLimiterMiddleware.php

namespace App\Middlewares;

/**
 * Middleware de Rate Limiter
 * Limita o número de requisições por IP e por rota
 */
class RateLimiterMiddleware
{
    private array $config;
    private array $storage = [];
    private string $storageDriver;
    
    // Tipos de limite
    public const LIMIT_GLOBAL = 'global';
    public const LIMIT_PER_ROUTE = 'per_route';
    public const LIMIT_PER_USER = 'per_user';
    public const LIMIT_PER_IP = 'per_ip';
    
    public function __construct()
    {
        $this->loadConfig();
        $this->initializeStorage();
    }
    
    /**
     * Carrega configurações
     */
    private function loadConfig(): void
    {
        $this->config = [
            'enabled' => filter_var($_ENV['RATE_LIMIT_ENABLED'] ?? 'true', FILTER_VALIDATE_BOOLEAN),
            'max_requests' => (int) ($_ENV['RATE_LIMIT_REQUESTS'] ?? 60),
            'window_seconds' => (int) ($_ENV['RATE_LIMIT_WINDOW'] ?? 60),
            'storage_driver' => $_ENV['RATE_LIMIT_STORAGE'] ?? 'memory',
            'per_route_limits' => $this->getRouteSpecificLimits()
        ];
    }
    
    /**
     * Obtém limites específicos por rota
     */
    private function getRouteSpecificLimits(): array
    {
        return [
            '/api/auth/login' => ['max' => 10, 'window' => 300], // 10 tentativas em 5 min
            '/api/auth/register' => ['max' => 5, 'window' => 3600], // 5 registros por hora
            '/api/auth/password/reset' => ['max' => 3, 'window' => 3600], // 3 solicitações por hora
            '/api/rides' => ['max' => 20, 'window' => 60], // 20 corridas por minuto
            '/api/rides/estimate' => ['max' => 30, 'window' => 60], // 30 estimativas por minuto
        ];
    }
    
    /**
     * Inicializa o storage
     */
    private function initializeStorage(): void
    {
        $this->storageDriver = $this->config['storage_driver'];
        
        if ($this->storageDriver === 'memory') {
            $this->storage = [];
        }
        // Em produção, usar Redis, Memcached, etc.
    }
    
    /**
     * Processa a requisição
     */
    public function handle(): void
    {
        if (!$this->config['enabled']) {
            return;
        }
        
        $key = $this->getRateLimitKey();
        $limit = $this->getLimitForRoute();
        
        // Buscar contagem atual
        $count = $this->getRequestCount($key);
        
        // Verificar se excedeu o limite
        if ($count >= $limit['max']) {
            $this->sendRateLimitError($limit['max']);
            return;
        }
        
        // Incrementar contagem
        $this->incrementRequestCount($key, $limit['window']);
    }
    
    /**
     * Gera a chave para rate limiting
     */
    private function getRateLimitKey(): string
    {
        $ip = $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
        $route = $_SERVER['REQUEST_URI'] ?? '/';
        $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
        
        // Identificar usuário autenticado
        $userId = $_SESSION['user']->id ?? null;
        
        if ($userId) {
            // Limite por usuário
            return "rate_limit:user:{$userId}:{$method}:{$route}";
        }
        
        // Limite por IP
        return "rate_limit:ip:{$ip}:{$method}:{$route}";
    }
    
    /**
     * Obtém o limite para a rota atual
     */
    private function getLimitForRoute(): array
    {
        $route = $_SERVER['REQUEST_URI'] ?? '/';
        $route = strtok($route, '?');
        
        // Verificar limites específicos por rota
        foreach ($this->config['per_route_limits'] as $pattern => $limit) {
            if (str_starts_with($route, $pattern)) {
                return [
                    'max' => $limit['max'],
                    'window' => $limit['window']
                ];
            }
        }
        
        // Limite padrão
        return [
            'max' => $this->config['max_requests'],
            'window' => $this->config['window_seconds']
        ];
    }
    
    /**
     * Obtém a contagem atual de requisições
     */
    private function getRequestCount(string $key): int
    {
        if ($this->storageDriver === 'memory') {
            $data = $this->storage[$key] ?? null;
            
            if (!$data) {
                return 0;
            }
            
            // Verificar se expirou
            if (time() > $data['expires_at']) {
                unset($this->storage[$key]);
                return 0;
            }
            
            return $data['count'];
        }
        
        // Em produção, buscar do Redis
        // return $redis->get($key) ?? 0;
        return 0;
    }
    
    /**
     * Incrementa a contagem de requisições
     */
    private function incrementRequestCount(string $key, int $window): void
    {
        if ($this->storageDriver === 'memory') {
            $data = $this->storage[$key] ?? null;
            
            if (!$data || time() > $data['expires_at']) {
                // Nova janela
                $this->storage[$key] = [
                    'count' => 1,
                    'expires_at' => time() + $window
                ];
            } else {
                // Incrementar
                $this->storage[$key]['count']++;
            }
            
            return;
        }
        
        // Em produção, usar Redis com TTL
        // $redis->incr($key);
        // $redis->expire($key, $window);
    }
    
    /**
     * Envia erro de rate limit
     */
    private function sendRateLimitError(int $limit): void
    {
        http_response_code(429);
        header('Content-Type: application/json');
        header("Retry-After: {$this->config['window_seconds']}");
        
        echo json_encode([
            'error' => 'Muitas requisições. Tente novamente em alguns segundos.',
            'message' => 'Rate limit excedido',
            'limit' => $limit,
            'retry_after' => $this->config['window_seconds']
        ]);
        exit;
    }
    
    /**
     * Limpa todas as contagens (apenas para testes)
     */
    public function clear(): void
    {
        if ($this->storageDriver === 'memory') {
            $this->storage = [];
        }
        // Em produção, Redis flush
    }
    
    /**
     * Obtém estatísticas de rate limiting
     */
    public function getStats(): array
    {
        if ($this->storageDriver === 'memory') {
            $total = 0;
            foreach ($this->storage as $data) {
                $total += $data['count'];
            }
            
            return [
                'total_requests' => $total,
                'active_keys' => count($this->storage),
                'config' => $this->config
            ];
        }
        
        return [
            'total_requests' => 0,
            'active_keys' => 0,
            'config' => $this->config
        ];
    }
}