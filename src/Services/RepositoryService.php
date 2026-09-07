<?php

// src/Services/RepositoryService.php

namespace App\Services;

use App\Repositories\Interfaces\{
    UserRepositoryInterface,
    RideRepositoryInterface,
    VehicleRepositoryInterface,
    FavoriteRouteRepositoryInterface,
    RideRequestRepositoryInterface,
    ReviewRepositoryInterface,
    NotificationRepositoryInterface,
    SubscriptionRepositoryInterface,
    EarningsRepositoryInterface,
    RouteRepositoryInterface
};

/**
 * Service Container para Repositórios
 * Gerencia a injeção de dependência dos repositórios
 */
class RepositoryService
{
    private static ?RepositoryService $instance = null;
    private array $repositories = [];
    
    private function __construct() {}
    
    public static function getInstance(): RepositoryService
    {
        if (self::$instance === null) {
            self::$instance = new self();
        }
        return self::$instance;
    }
    
    /**
     * Registra um repositório no container
     */
    public function set(string $key, $repository): void
    {
        $this->repositories[$key] = $repository;
    }
    
    /**
     * Obtém um repositório do container
     */
    public function get(string $key)
    {
        if (!isset($this->repositories[$key])) {
            throw new \Exception("Repositório não encontrado: {$key}");
        }
        return $this->repositories[$key];
    }
    
    /**
     * Verifica se um repositório existe
     */
    public function has(string $key): bool
    {
        return isset($this->repositories[$key]);
    }
    
    /**
     * Métodos de acesso direto aos repositórios
     */
    public function user(): UserRepositoryInterface
    {
        return $this->get('UserRepositoryInterface');
    }
    
    public function ride(): RideRepositoryInterface
    {
        return $this->get('RideRepository');
    }
    
    public function vehicle(): VehicleRepositoryInterface
    {
        return $this->get('vehicle');
    }
    
    public function favoriteRoute(): FavoriteRouteRepositoryInterface
    {
        return $this->get('favoriteRoute');
    }
    
    public function rideRequest(): RideRequestRepositoryInterface
    {
        return $this->get('rideRequest');
    }
    
    public function review(): ReviewRepositoryInterface
    {
        return $this->get('review');
    }
    
    public function notification(): NotificationRepositoryInterface
    {
        return $this->get('notification');
    }
    
    public function subscription(): SubscriptionRepositoryInterface
    {
        return $this->get('subscription');
    }
    
    public function earnings(): EarningsRepositoryInterface
    {
        return $this->get('earnings');
    }
    
    public function route(): RouteRepositoryInterface
    {
        return $this->get('route');
    }
    
    /**
     * Lista todos os repositórios registrados
     */
    public function list(): array
    {
        return array_keys($this->repositories);
    }
}