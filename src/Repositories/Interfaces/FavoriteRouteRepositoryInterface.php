<?php

namespace App\Repositories\Interfaces;

use App\Models\FavoriteRoute;

interface FavoriteRouteRepositoryInterface extends BaseRepositoryInterface
{
    public function findByDriver(string $driverId): array;
    public function findByRouteId(string $routeId): ?FavoriteRoute;
    public function addFavorite(string $driverId, string $routeId): FavoriteRoute;
    public function removeFavorite(string $driverId, string $routeId): bool;
    public function isFavorite(string $driverId, string $routeId): bool;
    public function getFavoriteRoutesWithDetails(string $driverId): array;
    public function countFavoritesByDriver(string $driverId): int;
    public function getMostFavoritedRoutes(int $limit = 10): array;
}