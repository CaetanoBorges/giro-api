<?php

// src/Middlewares/AuthMiddleware.php

namespace App\Middlewares;

use App\Services\AuthService;
use App\Services\RepositoryService;

/**
 * Middleware de Autenticação
 * Valida o token JWT e autentica o usuário
 */
class AuthMiddleware
{
    private AuthService $authService;
    private RepositoryService $container;
    private array $excludedPaths = [];
    
    public function __construct()
    {
        $this->container = RepositoryService::getInstance();
        $this->authService = new AuthService(
            $this->container->user(),
            $this->container->notification(),
            new \App\Services\NotificationService(
                $this->container->notification(),
                $this->container->user()
            )
        );
        
        $this->loadExcludedPaths();
    }
    
    /**
     * Carrega paths que não exigem autenticação
     */
    private function loadExcludedPaths(): void
    {
        $this->excludedPaths = [
            '/api/auth/login',
            '/api/auth/register',
            '/api/auth/refresh',
            '/api/auth/password/reset',
            '/api/auth/password/reset/confirm',
            '/api/auth/verify/email',
            '/api/auth/verify/phone',
            '/api/health',
            '/api/docs',
            '/api/routes/graph' // Público para leitura
        ];
    }
    
    /**
     * Processa a requisição
     */
    public function handle(?string $requiredRole = null): bool
    {
        $uri = $_SERVER['REQUEST_URI'] ?? '';
        $uri = strtok($uri, '?');
        
        // Verificar se é uma rota excluída
        if ($this->isExcludedPath($uri)) {
            return true;
        }
        
        // Obter token do header
        $token = $this->getTokenFromRequest();
        
        if (!$token) {
            $this->sendError('Token não fornecido', 401);
            return false;
        }
        
        // Validar token
        $result = $this->authService->validateToken($token);
        
        if (!$result) {
            $this->sendError('Token inválido ou expirado', 401);
            return false;
        }
        
        // Verificar role se necessário
        if ($requiredRole && $result->user->role !== $requiredRole) {
            $this->sendError('Sem permissão para esta ação', 403);
            return false;
        }
        
        // Armazenar usuário e token para uso posterior
        $_SESSION['user'] = $result->user;
        $_SESSION['token'] = $token;
        $_SESSION['token_payload'] = $result->payload;
        
        return true;
    }
    
    /**
     * Extrai token da requisição
     */
    private function getTokenFromRequest(): ?string
    {
        $headers = getallheaders();
        
        // Verificar header Authorization
        $authHeader = $headers['Authorization'] ?? '';
        if (str_starts_with($authHeader, 'Bearer ')) {
            return substr($authHeader, 7);
        }
        
        // Verificar cookie
        $token = $_COOKIE['auth_token'] ?? null;
        if ($token) {
            return $token;
        }
        
        // Verificar query parameter (apenas para testes)
        $token = $_GET['token'] ?? null;
        if ($token) {
            return $token;
        }
        
        return null;
    }
    
    /**
     * Verifica se o path é excluído
     */
    private function isExcludedPath(string $uri): bool
    {
        foreach ($this->excludedPaths as $path) {
            if ($uri === $path || str_starts_with($uri, $path)) {
                return true;
            }
        }
        return false;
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
     * Obtém o usuário autenticado
     */
    public function getUser(): ?object
    {
        return $_SESSION['user'] ?? null;
    }
    
    /**
     * Obtém o token atual
     */
    public function getToken(): ?string
    {
        return $_SESSION['token'] ?? null;
    }
    
    /**
     * Obtém o payload do token
     */
    public function getTokenPayload(): ?object
    {
        return $_SESSION['token_payload'] ?? null;
    }
    
    /**
     * Adiciona um path à lista de exclusão
     */
    public function addExcludedPath(string $path): void
    {
        $this->excludedPaths[] = $path;
    }
    
    /**
     * Verifica se o usuário está autenticado
     */
    public function isAuthenticated(): bool
    {
        return isset($_SESSION['user']);
    }
    
    /**
     * Verifica se o usuário tem uma role específica
     */
    public function hasRole(string $role): bool
    {
        $user = $this->getUser();
        return $user && $user->role === $role;
    }
}