<?php

namespace App\Models;
use DateTime;
use JsonSerializable;

/**
 * RouteGraph - Grafo de rotas
 */
class RouteGraph extends BaseModel
{
    protected array $fillable = [
        'graph'
    ];

    public array $graph = [];

    public function __construct(array $data = [])
    {
        $this->graph = $data['graph'] ?? [];
    }

    public function addRoute(string $origin, array $route): void
    {
        if (!isset($this->graph[$origin])) {
            $this->graph[$origin] = [];
        }
        $this->graph[$origin][] = $route;
    }

    public function getRoutesFrom(string $origin): array
    {
        return $this->graph[$origin] ?? [];
    }

    public function hasRoute(string $origin, string $destination): bool
    {
        $routes = $this->getRoutesFrom($origin);
        foreach ($routes as $route) {
            if (($route['properties']['destino'] ?? '') === $destination) {
                return true;
            }
        }
        return false;
    }
}
