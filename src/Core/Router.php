<?php

// src/Core/Router.php

namespace App\Core;

/**
 * Roteador da aplicação
 * Gerencia rotas, parâmetros e middlewares
 */
class Router
{
    private Application $app;
    private array $routes = [];
    private array $routeGroups = [];
    private array $currentGroup = [];
    private array $middlewareGroups = [];
    private array $namedRoutes = [];
    private string $currentPrefix = '';
    private array $currentMiddleware = [];
    
    public function __construct(Application $app)
    {
        $this->app = $app;
        $this->initializeMiddlewareGroups();
    }
    
    /**
     * Inicializa grupos de middlewares
     */
    private function initializeMiddlewareGroups(): void
    {
        $this->middlewareGroups = [
            'web' => [
                'cors',
                'json',
                'sanitize',
                'ip_blocker'
            ],
            'api' => [
                'cors',
                'json',
                'sanitize',
                'ip_blocker',
                'rate_limiter'
            ],
            'auth' => [
                'auth'
            ],
            'guest' => [],
            'admin' => [
                'auth',
                'role:admin'
            ],
            'driver' => [
                'auth',
                'role:motorista'
            ]
        ];
    }
    
    /**
     * Adiciona uma rota GET
     */
    public function get(string $path, $handler, array $middleware = []): void
    {
        $this->addRoute('GET', $path, $handler, $middleware);
    }
    
    /**
     * Adiciona uma rota POST
     */
    public function post(string $path, $handler, array $middleware = []): void
    {
        $this->addRoute('POST', $path, $handler, $middleware);
    }
    
    /**
     * Adiciona uma rota PUT
     */
    public function put(string $path, $handler, array $middleware = []): void
    {
        $this->addRoute('PUT', $path, $handler, $middleware);
    }
    
    /**
     * Adiciona uma rota PATCH
     */
    public function patch(string $path, $handler, array $middleware = []): void
    {
        $this->addRoute('PATCH', $path, $handler, $middleware);
    }
    
    /**
     * Adiciona uma rota DELETE
     */
    public function delete(string $path, $handler, array $middleware = []): void
    {
        $this->addRoute('DELETE', $path, $handler, $middleware);
    }
    
    /**
     * Adiciona uma rota OPTIONS
     */
    public function options(string $path, $handler, array $middleware = []): void
    {
        $this->addRoute('OPTIONS', $path, $handler, $middleware);
    }
    
    /**
     * Adiciona uma rota com múltiplos métodos
     */
    public function match(array $methods, string $path, $handler, array $middleware = []): void
    {
        foreach ($methods as $method) {
            $this->addRoute($method, $path, $handler, $middleware);
        }
    }
    
    /**
     * Adiciona uma rota para qualquer método
     */
    public function any(string $path, $handler, array $middleware = []): void
    {
        $this->match(['GET', 'POST', 'PUT', 'PATCH', 'DELETE'], $path, $handler, $middleware);
    }
    
    /**
     * Adiciona uma rota com nome
     */
    public function name(string $name): self
    {
        $lastKey = array_key_last($this->routes);
        if ($lastKey !== null) {
            $this->namedRoutes[$name] = $lastKey;
        }
        return $this;
    }
    
    /**
     * Adiciona uma rota
     */
    private function addRoute(string $method, string $path, $handler, array $middleware = []): void
    {
        // Aplicar prefixo do grupo
        $path = $this->currentPrefix . $path;
        
        // Aplicar middlewares do grupo
        $middleware = array_merge($this->currentMiddleware, $middleware);
        
        // Converter parâmetros para regex
        $pattern = $this->compileRoutePattern($path);
        
        $routeKey = $method . '|' . $pattern;
        
        $this->routes[$routeKey] = [
            'method' => $method,
            'path' => $path,
            'pattern' => $pattern,
            'handler' => $handler,
            'middleware' => $middleware,
            'parameters' => $this->extractParameters($path)
        ];
    }
    
    /**
     * Compila o padrão da rota para regex
     */
    private function compileRoutePattern(string $path): string
    {
        // Substituir parâmetros por regex
        $pattern = preg_replace('/\{([a-zA-Z0-9_]+)\}/', '(?P<$1>[^/]+)', $path);
        $pattern = preg_replace('/\{([a-zA-Z0-9_]+)\?}/', '(?P<$1>[^/]*)', $pattern);
        
        return '#^' . $pattern . '$#';
    }
    
    /**
     * Extrai parâmetros da rota
     */
    private function extractParameters(string $path): array
    {
        $parameters = [];
        
        preg_match_all('/\{([a-zA-Z0-9_]+)(\?)?\}/', $path, $matches);
        
        foreach ($matches[1] as $index => $name) {
            $parameters[] = [
                'name' => $name,
                'optional' => isset($matches[2][$index]) && $matches[2][$index] === '?'
            ];
        }
        
        return $parameters;
    }
    
    /**
     * Cria um grupo de rotas
     */
    public function group(array $attributes, callable $callback): void
    {
        $previousPrefix = $this->currentPrefix;
        $previousMiddleware = $this->currentMiddleware;
        
        // Aplicar prefixo
        if (isset($attributes['prefix'])) {
            $this->currentPrefix = $previousPrefix . $attributes['prefix'];
        }
        
        // Aplicar middlewares
        if (isset($attributes['middleware'])) {
            $middlewares = is_array($attributes['middleware']) 
                ? $attributes['middleware'] 
                : [$attributes['middleware']];
            
            foreach ($middlewares as $middleware) {
                if (isset($this->middlewareGroups[$middleware])) {
                    $this->currentMiddleware = array_merge(
                        $this->currentMiddleware,
                        $this->middlewareGroups[$middleware]
                    );
                } else {
                    $this->currentMiddleware[] = $middleware;
                }
            }
        }
        
        // Executar callback
        $callback($this);
        
        // Restaurar
        $this->currentPrefix = $previousPrefix;
        $this->currentMiddleware = $previousMiddleware;
    }
    
    /**
     * Registra um grupo de middleware
     */
    public function middlewareGroup(string $name, array $middlewares): void
    {
        $this->middlewareGroups[$name] = $middlewares;
    }
    
    /**
     * Obtém uma rota pelo nome
     */
    public function route(string $name, array $parameters = []): ?string
    {
        if (!isset($this->namedRoutes[$name])) {
            return null;
        }
        
        $routeKey = $this->namedRoutes[$name];
        $route = $this->routes[$routeKey];
        
        $path = $route['path'];
        
        foreach ($parameters as $key => $value) {
            $path = str_replace('{' . $key . '}', $value, $path);
            $path = str_replace('{' . $key . '?}', $value, $path);
        }
        
        return $path;
    }
    
    /**
     * Despacha a requisição
     */
    public function dispatch(string $method, string $uri): void
    {
        // Remover query string
        $uri = strtok($uri, '?');
        
        // Normalizar URI
        if ($uri !== '/' && substr($uri, -1) === '/') {
            $uri = rtrim($uri, '/');
        }
        
        // Buscar rota
        $route = $this->findRoute($method, $uri);
        
        if (!$route) {
            $this->sendNotFound();
            return;
        }
        
        // Extrair parâmetros
        $parameters = $this->extractRouteParameters($route, $uri);
        
        // Executar middlewares
        $this->runMiddlewares($route['middleware']);
        
        // Executar handler
        $this->executeHandler($route['handler'], $parameters);
    }
    
    /**
     * Encontra uma rota
     */
    private function findRoute(string $method, string $uri): ?array
    {
        // Buscar rota exata
        $routeKey = $method . '|' . $uri;
        if (isset($this->routes[$routeKey])) {
            return $this->routes[$routeKey];
        }
        
        // Buscar por regex
        foreach ($this->routes as $key => $route) {
            if ($route['method'] !== $method && $route['method'] !== 'ANY') {
                continue;
            }
            
            if (preg_match($route['pattern'], $uri)) {
                return $route;
            }
        }
        
        return null;
    }
    
    /**
     * Extrai parâmetros da rota
     */
    private function extractRouteParameters(array $route, string $uri): array
    {
        $parameters = [];
        
        if (preg_match($route['pattern'], $uri, $matches)) {
            foreach ($route['parameters'] as $param) {
                if (isset($matches[$param['name']])) {
                    $parameters[$param['name']] = $matches[$param['name']];
                } elseif ($param['optional']) {
                    $parameters[$param['name']] = null;
                }
            }
        }
        
        return $parameters;
    }
    
    /**
     * Executa middlewares
     */
    private function runMiddlewares(array $middlewares): void
    {
        $app = $this->app;
        
        foreach ($middlewares as $middleware) {
            // Parse middleware com parâmetros
            $parts = explode(':', $middleware);
            $class = $parts[0];
            $params = isset($parts[1]) ? explode(',', $parts[1]) : [];
            
            // Buscar classe do middleware
            $middlewareClass = $app->getMiddleware($class);
            
            if (!$middlewareClass) {
                // Tentar usar como classe completa
                if (class_exists($class)) {
                    $middlewareClass = $class;
                } else {
                    continue;
                }
            }
            
            if (class_exists($middlewareClass)) {
                $instance = new $middlewareClass();
                
                if (method_exists($instance, 'handle')) {
                    $instance->handle(...$params);
                }
            }
        }
    }
    
    /**
     * Executa o handler da rota
     */
    private function executeHandler($handler, array $parameters): void
    {
        if (is_callable($handler)) {
            // Closure
            call_user_func_array($handler, $parameters);
            return;
        }
        
        if (is_array($handler) && count($handler) === 2) {
            // Controller@method
            $controllerClass = $handler[0];
            $method = $handler[1];
            
            if (class_exists($controllerClass)) {
                $controller = new $controllerClass();
                
                if (method_exists($controller, $method)) {
                    call_user_func_array([$controller, $method], $parameters);
                    return;
                }
            }
        }
        
        $this->sendError('Handler inválido', 500);
    }
    
    /**
     * Envia resposta 404
     */
    private function sendNotFound(): void
    {
        http_response_code(404);
        header('Content-Type: application/json');
        echo json_encode([
            'error' => 'Rota não encontrada',
            'message' => 'A rota solicitada não existe'
        ]);
        exit;
    }
    
    /**
     * Envia resposta de erro
     */
    private function sendError(string $message, int $statusCode): void
    {
        http_response_code($statusCode);
        header('Content-Type: application/json');
        echo json_encode(['error' => $message]);
        exit;
    }
    
    /**
     * Obtém todas as rotas
     */
    public function getRoutes(): array
    {
        return $this->routes;
    }
    
    /**
     * Obtém rotas nomeadas
     */
    public function getNamedRoutes(): array
    {
        $routes = [];
        
        foreach ($this->namedRoutes as $name => $key) {
            if (isset($this->routes[$key])) {
                $routes[$name] = $this->routes[$key]['path'];
            }
        }
        
        return $routes;
    }
    
    /**
     * Obtém grupos de middleware
     */
    public function getMiddlewareGroups(): array
    {
        return $this->middlewareGroups;
    }
    
    /**
     * Gera documentação das rotas
     */
    public function generateDocumentation(): array
    {
        $docs = [];
        
        foreach ($this->routes as $route) {
            $docs[] = [
                'method' => $route['method'],
                'path' => $route['path'],
                'parameters' => $route['parameters'],
                'middleware' => $route['middleware']
            ];
        }
        
        return $docs;
    }
}