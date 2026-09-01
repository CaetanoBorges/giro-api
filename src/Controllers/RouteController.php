<?php

namespace App\Controllers;

use App\Repositories\Interfaces\RouteRepositoryInterface;

/**
 * Controlador de Grafo de Rotas / Estimativa
 */
class RouteController extends BaseController
{
    private RouteRepositoryInterface $routeRepository;

    protected function initialize(): void
    {
        $this->routeRepository = $this->container->route();
    }

    public function getGraph(array $params): void
    {
        $this->requireAuth();

        $provincia = $params['provincia'] ?? null;

        if (!$provincia) {
            $this->errorResponse('Parâmetro provincia é obrigatório', 400);
        }

        $graph = $this->routeRepository->getGraphByProvince($provincia);

        $this->successResponse(['graph' => $graph->graph]);
    }

    public function searchRoutes(array $params): void
    {
        $this->requireAuth();

        $query = $params['q'] ?? '';

        if (empty($query)) {
            $this->errorResponse('Termo de busca é obrigatório', 400);
        }

        $routes = $this->routeRepository->searchRoutes($query);

        $this->successResponse(['routes' => $routes]);
    }

    public function getNearbyRoutes(array $params): void
    {
        $this->requireAuth();

        $rules = [
            'lat' => 'required|numeric',
            'lng' => 'required|numeric',
            'radius' => 'numeric|min:1|max:20'
        ];

        $errors = $this->validate($params, $rules);
        if (!empty($errors)) {
            $this->errorResponse('Coordenadas são obrigatórias', 400);
        }

        $lat = (float) $params['lat'];
        $lng = (float) $params['lng'];
        $radius = (float) ($params['radius'] ?? 5);

        $routes = $this->routeRepository->getNearbyRoutes($lat, $lng, $radius);

        $this->successResponse(['routes' => $routes]);
    }
}
