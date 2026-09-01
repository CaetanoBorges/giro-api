<?php

// src/Middlewares/RoleMiddleware.php

namespace App\Middlewares;

/**
 * Middleware de Verificação de Papel (Role)
 * Verifica se o usuário autenticado tem a role necessária
 */
class RoleMiddleware
{
    private array $roleHierarchy = [];
    private array $permissions = [];
    
    // Roles disponíveis
    public const ROLE_PASSAGEIRO = 'passageiro';
    public const ROLE_MOTORISTA = 'motorista';
    public const ROLE_ADMIN = 'admin';
    public const ROLE_SUPPORT = 'support';
    public const ROLE_SUPER_ADMIN = 'super_admin';
    
    public function __construct()
    {
        $this->loadRoleHierarchy();
        $this->loadPermissions();
    }
    
    /**
     * Carrega hierarquia de roles
     */
    private function loadRoleHierarchy(): void
    {
        $this->roleHierarchy = [
            self::ROLE_PASSAGEIRO => [self::ROLE_PASSAGEIRO],
            self::ROLE_MOTORISTA => [self::ROLE_MOTORISTA, self::ROLE_PASSAGEIRO],
            self::ROLE_SUPPORT => [self::ROLE_SUPPORT, self::ROLE_MOTORISTA, self::ROLE_PASSAGEIRO],
            self::ROLE_ADMIN => [self::ROLE_ADMIN, self::ROLE_SUPPORT, self::ROLE_MOTORISTA, self::ROLE_PASSAGEIRO],
            self::ROLE_SUPER_ADMIN => [self::ROLE_SUPER_ADMIN, self::ROLE_ADMIN, self::ROLE_SUPPORT, self::ROLE_MOTORISTA, self::ROLE_PASSAGEIRO]
        ];
    }
    
    /**
     * Carrega permissões por role
     */
    private function loadPermissions(): void
    {
        $this->permissions = [
            self::ROLE_PASSAGEIRO => [
                'rides.create',
                'rides.view',
                'rides.cancel',
                'rides.history',
                'rides.estimate',
                'profile.view',
                'profile.update',
                'notifications.view'
            ],
            self::ROLE_MOTORISTA => [
                'rides.create',
                'rides.view',
                'rides.cancel',
                'rides.history',
                'rides.estimate',
                'rides.accept',
                'rides.reject',
                'rides.update_status',
                'vehicle.manage',
                'favorites.manage',
                'earnings.view',
                'subscription.view',
                'profile.view',
                'profile.update',
                'notifications.view'
            ],
            self::ROLE_ADMIN => [
                'users.view',
                'users.create',
                'users.update',
                'users.delete',
                'rides.view_all',
                'rides.cancel_all',
                'drivers.manage',
                'vehicles.manage',
                'subscriptions.manage',
                'pricing.manage',
                'reports.view',
                'settings.manage',
                'all_passenger_permissions',
                'all_driver_permissions'
            ],
            self::ROLE_SUPER_ADMIN => [
                'all_permissions',
                'system.manage',
                'audit.view',
                'backup.manage',
                'security.manage'
            ]
        ];
    }
    
    /**
     * Verifica se o usuário tem a role necessária
     */
    public function handle(string $requiredRole): bool
    {
        // Verificar autenticação
        if (!isset($_SESSION['user'])) {
            $this->sendError('Usuário não autenticado', 401);
            return false;
        }
        
        $user = $_SESSION['user'];
        $userRole = $user->role;
        
        // Verificar se a role existe na hierarquia
        if (!isset($this->roleHierarchy[$requiredRole])) {
            $this->sendError('Role inválida', 400);
            return false;
        }
        
        // Verificar se o usuário tem a role (ou uma role superior)
        $hasRole = in_array($userRole, $this->roleHierarchy[$requiredRole]);
        
        if (!$hasRole) {
            $this->sendError('Sem permissão para esta ação', 403);
            return false;
        }
        
        return true;
    }
    
    /**
     * Verifica se o usuário tem uma permissão específica
     */
    public function hasPermission(string $permission): bool
    {
        if (!isset($_SESSION['user'])) {
            return false;
        }
        
        $user = $_SESSION['user'];
        $userRole = $user->role;
        
        // Super admin tem todas as permissões
        if ($userRole === self::ROLE_SUPER_ADMIN) {
            return true;
        }
        
        // Verificar permissões da role
        $userPermissions = $this->permissions[$userRole] ?? [];
        
        // Verificar permissões herdadas
        foreach ($this->roleHierarchy as $role => $hierarchy) {
            if (in_array($userRole, $hierarchy) && $role !== $userRole) {
                $userPermissions = array_merge(
                    $userPermissions,
                    $this->permissions[$role] ?? []
                );
            }
        }
        
        // Verificar permissões específicas
        if (in_array('all_permissions', $userPermissions)) {
            return true;
        }
        
        return in_array($permission, $userPermissions);
    }
    
    /**
     * Verifica múltiplas permissões (AND)
     */
    public function hasAllPermissions(array $permissions): bool
    {
        foreach ($permissions as $permission) {
            if (!$this->hasPermission($permission)) {
                return false;
            }
        }
        return true;
    }
    
    /**
     * Verifica múltiplas permissões (OR)
     */
    public function hasAnyPermission(array $permissions): bool
    {
        foreach ($permissions as $permission) {
            if ($this->hasPermission($permission)) {
                return true;
            }
        }
        return false;
    }
    
    /**
     * Obtém todas as permissões de uma role
     */
    public function getPermissionsForRole(string $role): array
    {
        return $this->permissions[$role] ?? [];
    }
    
    /**
     * Adiciona uma permissão para uma role
     */
    public function addPermission(string $role, string $permission): void
    {
        if (!isset($this->permissions[$role])) {
            $this->permissions[$role] = [];
        }
        
        if (!in_array($permission, $this->permissions[$role])) {
            $this->permissions[$role][] = $permission;
        }
    }
    
    /**
     * Remove uma permissão de uma role
     */
    public function removePermission(string $role, string $permission): void
    {
        if (isset($this->permissions[$role])) {
            $this->permissions[$role] = array_diff(
                $this->permissions[$role],
                [$permission]
            );
        }
    }
    
    /**
     * Verifica se o usuário é administrador
     */
    public function isAdmin(): bool
    {
        return $this->handle(self::ROLE_ADMIN);
    }
    
    /**
     * Verifica se o usuário é motorista
     */
    public function isMotorista(): bool
    {
        return $this->handle(self::ROLE_MOTORISTA);
    }
    
    /**
     * Verifica se o usuário é passageiro
     */
    public function isPassageiro(): bool
    {
        return $this->handle(self::ROLE_PASSAGEIRO);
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
     * Obtém informações sobre roles e permissões
     */
    public function getRoleInfo(): array
    {
        return [
            'roles' => array_keys($this->roleHierarchy),
            'hierarchy' => $this->roleHierarchy,
            'permissions' => $this->permissions,
            'current_user' => $_SESSION['user']->role ?? null,
            'current_permissions' => isset($_SESSION['user']) ? 
                $this->getPermissionsForRole($_SESSION['user']->role) : []
        ];
    }
}
