<?php

namespace App\Controllers;

use App\Repositories\Interfaces\FavoriteRouteRepositoryInterface;
use App\Repositories\Interfaces\RouteRepositoryInterface;

/**
 * Controlador de Rotas Favoritas
 */
class FavoriteRouteController extends BaseController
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

        $favorites = $this->favoriteRouteRepository->findByDriver($user->id);

        $this->successResponse(['favorites' => $favorites]);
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

        try {
            $favorite = $this->favoriteRouteRepository->addFavorite($user->id, $data['id']);
            $this->successResponse(['favorite' => $favorite], 201);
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

        $this->favoriteRouteRepository->removeFavorite($user->id, $id);

        http_response_code(204);
        exit;
    }
}
