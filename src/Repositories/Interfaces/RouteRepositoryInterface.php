<?php

namespace App\Repositories\Interfaces;

use App\Models\RouteGraph;

interface RouteRepositoryInterface extends BaseRepositoryInterface
{
    public function findByProvince(string $province): array;
    public function findRoute(string $origin, string $destination): ?array;
    public function findRoutesFromOrigin(string $origin): array;
    public function findRoutesToDestination(string $destination): array;
    public function getGraphByProvince(string $province): RouteGraph;
    public function getFullGraph(): RouteGraph;
    public function calculateDistance(string $origin, string $destination): float;
    public function calculateDuration(string $origin, string $destination): int;
    public function findShortestPath(string $origin, string $destination): array;
    public function getRouteGeometry(string $routeId): ?array;
    public function getNearbyRoutes(float $lat, float $lng, float $radius = 5): array;
    public function searchRoutes(string $query): array;
    public function updateRouteGeometry(string $routeId, array $geometry): bool;
}