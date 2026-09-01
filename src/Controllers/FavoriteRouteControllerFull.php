<?php

namespace App\Controllers;

use App\Repositories\Interfaces\FavoriteRouteRepositoryInterface;
use App\Repositories\Interfaces\RouteRepositoryInterface;

/**
 * Controlador de Rotas Favoritas (completo)
 */
class FavoriteRouteControllerFull extends BaseController
{
    private FavoriteRouteRepositoryInterface $favoriteRouteRepository;
    private RouteRepositoryInterface $routeRepository;

    protected function initialize(): void
    {
        $this->favoriteRouteRepository = $this->container->favoriteRoute();
        $this->routeRepository = $this->container->route();
    }

    public function getFavorites(): void
    {
        $user = $this->requireRole('motorista');

        $favorites = $this->favoriteRouteRepository->getFavoriteRoutesWithDetails($user->id);

        $formatted = array_map(function ($fav) {
            return [
                'id' => $fav['route_id'],
                'origem' => $fav['origem'],
                'destino' => $fav['destino'],
                'segments' => json_decode($fav['segments'] ?? '{}', true),
                'geometry' => json_decode($fav['geometry'] ?? '{}', true),
                'style' => json_decode($fav['style'] ?? '{}', true),
                'distance' => $fav['distance_km'],
                'duration' => $fav['duration_minutes'],
                'addedAt' => $fav['added_at']
            ];
        }, $favorites);

        $this->successResponse(['favorites' => $formatted]);
    }

    public function addFavorite(array $data): void
    {
        $user = $this->requireRole('motorista');

        $rules = [
            'id' => 'required|max:100'
        ];

        $errors = $this->validate($data, $rules);
        if (!empty($errors)) {
            $this->errorResponse('ID da rota é obrigatório', 400);
        }

        $route = $this->routeRepository->find($data['id']);
        if (!$route) {
            $this->errorResponse('Rota não encontrada', 404);
        }

        try {
            $favorite = $this->favoriteRouteRepository->addFavorite($user->id, $data['id']);

            $this->successResponse([
                'favorite' => [
                    'id' => $favorite->id,
                    'origem' => $favorite->origem,
                    'destino' => $favorite->destino,
                    'segments' => $favorite->segments,
                    'addedAt' => $favorite->addedAt
                ]
            ], 201);
        } catch (\Exception $e) {
            if (strpos($e->getMessage(), 'já adicionada') !== false) {
                $this->errorResponse($e->getMessage(), 409);
            }
            throw $e;
        }
    }

    public function removeFavorite(string $id): void
    {
        $user = $this->requireRole('motorista');

        $removed = $this->favoriteRouteRepository->removeFavorite($user->id, $id);

        if (!$removed) {
            $this->errorResponse('Rota favorita não encontrada', 404);
        }

        http_response_code(204);
        exit;
    }

    public function getFavoriteStats(): void
    {
        $user = $this->requireRole('motorista');

        $count = $this->favoriteRouteRepository->countFavoritesByDriver($user->id);
        $mostFavorited = $this->favoriteRouteRepository->getMostFavoritedRoutes(5);

        $this->successResponse([
            'totalFavorites' => $count,
            'mostFavoritedRoutes' => $mostFavorited
        ]);
    }
}
