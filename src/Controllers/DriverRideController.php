<?php

namespace App\Controllers;

use App\Repositories\Interfaces\RideRepositoryInterface;
use App\Repositories\Interfaces\UserRepositoryInterface;
use App\Repositories\Interfaces\RideRequestRepositoryInterface;
use App\Repositories\Interfaces\NotificationRepositoryInterface;
use App\Repositories\Interfaces\VehicleRepositoryInterface;
use App\Repositories\Interfaces\EarningsRepositoryInterface;
use App\Repositories\Interfaces\RouteRepositoryInterface;

/**
 * Controlador de Corridas - Motorista
 */
class DriverRideController extends BaseController
{
    private RideRepositoryInterface $rideRepository;
    private UserRepositoryInterface $userRepository;
    private RideRequestRepositoryInterface $rideRequestRepository;
    private NotificationRepositoryInterface $notificationRepository;
    private VehicleRepositoryInterface $vehicleRepository;
    private EarningsRepositoryInterface $earningsRepository;
    private RouteRepositoryInterface $routeRepository;

    protected function initialize(): void
    {
        $this->rideRepository = $this->container->ride();
        $this->userRepository = $this->container->user();
        $this->rideRequestRepository = $this->container->rideRequest();
        $this->notificationRepository = $this->container->notification();
        $this->vehicleRepository = $this->container->vehicle();
        $this->earningsRepository = $this->container->earnings();
        $this->routeRepository = $this->container->route();
    }

    public function getNextRequest(): void
    {
        $user = $this->requireRole('motorista');

        $activeRide = $this->rideRepository->findActiveByDriver($user->id);
        if ($activeRide) {
            $this->errorResponse('Você já tem uma corrida ativa', 409);
        }

        $request = $this->rideRequestRepository->getNextRequestForDriver($user->id);

        if ($request) {
            $response = $this->formatRequestResponse($request);
            $this->successResponse(['request' => $response]);
        } else {
            $this->successResponse(['request' => null]);
        }
    }

    public function acceptRequest(string $id): void
    {
        $user = $this->requireRole('motorista');

        $activeRide = $this->rideRepository->findActiveByDriver($user->id);
        if ($activeRide) {
            $this->errorResponse('Você já tem uma corrida ativa', 409);
        }

        $request = $this->rideRequestRepository->find($id);

        if (!$request) {
            $this->errorResponse('Pedido não encontrado', 404);
        }

        if ($request->status !== 'pending') {
            $this->errorResponse('Pedido já foi respondido', 409);
        }

        if ($request->isExpired()) {
            $this->errorResponse('Pedido expirado', 409);
        }

        $acceptedRequest = $this->rideRequestRepository->acceptRequest($id, $user->id);
        $ride = $this->rideRepository->find($acceptedRequest->rideId);
        $vehicle = $this->vehicleRepository->findByDriver($user->id);

        $response = $this->formatDriverRideResponse($ride, $vehicle);

        $this->successResponse(['ride' => $response], 201);
    }

    public function rejectRequest(string $id): void
    {
        $user = $this->requireRole('motorista');

        $request = $this->rideRequestRepository->find($id);

        if (!$request) {
            $this->errorResponse('Pedido não encontrado', 404);
        }

        if ($request->status !== 'pending') {
            $this->errorResponse('Pedido já foi respondido', 409);
        }

        $this->rideRequestRepository->rejectRequest($id, $user->id);

        http_response_code(204);
        exit;
    }

    public function getActiveRide(): void
    {
        $user = $this->requireRole('motorista');

        $ride = $this->rideRepository->findActiveByDriver($user->id);

        if ($ride) {
            $vehicle = $this->vehicleRepository->findByDriver($user->id);
            $response = $this->formatDriverRideResponse($ride, $vehicle);
            $this->successResponse(['ride' => $response]);
        } else {
            $this->successResponse(['ride' => null]);
        }
    }

    public function updateRideStatus(array $data): void
    {
        $user = $this->requireRole('motorista');

        $rules = [
            'status' => 'required|in:in_progress,completed'
        ];

        $errors = $this->validate($data, $rules);
        if (!empty($errors)) {
            $this->errorResponse('Status inválido', 400);
        }

        $ride = $this->rideRepository->findActiveByDriver($user->id);

        if (!$ride) {
            $this->errorResponse('Nenhuma corrida ativa encontrada', 404);
        }

        $validTransitions = [
            'pending_pickup' => ['in_progress', 'cancelled'],
            'in_progress' => ['completed', 'cancelled']
        ];

        if (!in_array($data['status'], $validTransitions[$ride->status] ?? [])) {
            $this->errorResponse('Transição de status inválida', 400);
        }

        $updatedRide = $this->rideRepository->updateStatus($ride->id, $data['status']);

        if ($data['status'] === 'completed') {
            $this->registerRideCompletion($updatedRide);
        }

        $vehicle = $this->vehicleRepository->findByDriver($user->id);
        $response = $this->formatDriverRideResponse($updatedRide, $vehicle);

        $this->successResponse(['ride' => $response]);
    }

    public function cancelActiveRide(array $data): void
    {
        $user = $this->requireRole('motorista');

        $rules = [
            'cancelReason' => 'required|max:255'
        ];

        $errors = $this->validate($data, $rules);
        if (!empty($errors)) {
            $this->errorResponse('Precisa dizer o motivo', 409);
        }

        $ride = $this->rideRepository->findActiveByDriver($user->id);

        if (!$ride) {
            $this->errorResponse('Nenhuma corrida ativa encontrada', 404);
        }

        $validReasons = [
            'Passageiro não apareceu',
            'Passageiro pediu para cancelar',
            'Problema com o veículo',
            'Emergência pessoal',
            'Endereço inacessível',
            'Outro motivo'
        ];

        $reason = $data['cancelReason'];
        if (!in_array($reason, $validReasons)) {
            $this->errorResponse('Motivo de cancelamento inválido', 400);
        }

        $cancelledRide = $this->rideRepository->cancelRide(
            $ride->id,
            'motorista',
            $reason,
            $data['cancelReasonDetail'] ?? null
        );

        if ($ride->passengerId) {
            $this->notificationRepository->createForUser(
                $ride->passengerId,
                'ride_cancelled',
                'Corrida cancelada',
                "O motorista cancelou a corrida. Motivo: {$reason}"
            );
        }

        $vehicle = $this->vehicleRepository->findByDriver($user->id);
        $response = $this->formatDriverRideResponse($cancelledRide, $vehicle);

        $this->successResponse(['ride' => $response]);
    }

    public function getScheduledRides(): void
    {
        $user = $this->requireRole('motorista');

        $rides = $this->rideRepository->findScheduledByDriver($user->id);

        $formatted = array_map(function ($ride) {
            $vehicle = $this->vehicleRepository->findByDriver($ride->driverId);
            return $this->formatDriverRideResponse($ride, $vehicle);
        }, $rides);

        $this->successResponse(['rides' => $formatted]);
    }

    public function getRidesToSchedule(): void
    {
        $user = $this->requireRole('motorista');

        $favoriteRoutes = $this->container->favoriteRoute()->findByDriver($user->id);
        $favoriteRouteIds = array_map(function ($route) {
            return $route->routeId;
        }, $favoriteRoutes);

        $rides = $this->rideRepository->findPendingScheduled();
        $filtered = array_filter($rides, function ($ride) use ($favoriteRouteIds) {
            return in_array($ride->id, $favoriteRouteIds);
        });

        $formatted = array_map(function ($ride) {
            return $this->formatRideToSchedule($ride);
        }, $filtered);

        $this->successResponse(['rides' => $formatted]);
    }

    public function getRideHistoryDetail(string $id): void
    {
        $user = $this->requireRole('motorista');

        $ride = $this->rideRepository->find($id);

        if (!$ride) {
            $this->errorResponse('Corrida não encontrada', 404);
        }

        if ($ride->driver_id !== $user->id) {
            $this->errorResponse('Acesso negado', 403);
        }

        $vehicle = $this->vehicleRepository->findByDriver($user->id);
        $response = $this->formatDriverRideResponse($ride, $vehicle);

        $this->successResponse(['ride' => $response]);
    }

    private function formatRequestResponse(object $request): array
    {
        return [
            'id' => $request->id,
            'rota' => $request->rota,
            'passenger' => [
                'name' => $request->passenger->name,
                'initials' => $request->passenger->getInitials(),
                'rating' => $request->passenger->rating,
                'phone' => $request->passenger->phone,
                'img' => $request->passenger->img
            ],
            'pickup' => $request->pickup,
            'pickupCoord' => $request->pickupCoord,
            'destination' => $request->destination,
            'destinationCoord' => $request->destinationCoord,
            'distance' => $request->distance,
            'duration' => $request->duration,
            'price' => $request->price,
            'priceRaw' => $request->priceRaw,
            'distPickup' => $request->distPickup,
            'expiresAt' => $request->expiresAt
        ];
    }

    private function formatDriverRideResponse(object $ride, ?object $vehicle): array
    {
        $response = [
            'id' => $ride->id,
            'createdAt' => $ride->createdAt,
            'status' => $ride->status,
            'rota' => $ride->rota,
            'passenger' => $ride->passenger ? [
                'name' => $ride->passenger->name,
                'initials' => $ride->passenger->getInitials(),
                'rating' => $ride->passenger->rating,
                'phone' => $ride->passenger->phone,
                'img' => $ride->passenger->img
            ] : null,
            'pickup' => $ride->pickup,
            'pickupCoord' => $ride->pickupCoord,
            'destination' => $ride->destination,
            'destinationCoord' => $ride->destinationCoord,
            'routeSummary' => $ride->routeSummary ?? $ride->pickup . ' → ' . $ride->destination,
            'estimatedDistance' => $ride->estimatedDistance ?? 'Calcula durante a corrida',
            'estimatedDistanceRaw' => $ride->estimatedDistanceRaw ?? 0,
            'price' => $ride->price ?? 'Calcula durante a corrida',
            'priceRaw' => $ride->priceRaw ?? 0,
            'distPickup' => $ride->distPickup ?? null,
            'duration' => $ride->duration ?? null,
            'cancelReason' => $ride->cancelReason,
            'vehicle' => $vehicle ? [
                'brand' => $vehicle->marca,
                'model' => $vehicle->modelo,
                'color' => $vehicle->cor,
                'plate' => $vehicle->matricula,
                'category' => $vehicle->categoria
            ] : null
        ];

        return $response;
    }

    private function formatRideToSchedule(object $ride): array
    {
        return [
            'id' => $ride->id,
            'scheduledAt' => $ride->scheduledAt,
            'pickup' => $ride->pickup,
            'destination' => $ride->destination,
            'passengers' => $ride->passengers,
            'estimatedPrice' => $ride->estimatedPrice,
            'estimatedDistance' => $ride->estimatedDistance,
            'estimatedDuration' => $ride->estimatedDuration
        ];
    }

    private function registerRideCompletion(object $ride): void
    {
        $this->earningsRepository->create([
            'driver_id' => $ride->driver_id,
            'ride_id' => $ride->id,
            'amount' => $ride->final_price ?? $ride->estimatedPriceRaw ?? 0,
            'distance_km' => $ride->final_distance ?? $ride->estimatedDistanceRaw ?? 0,
            'duration_minutes' => $this->parseDuration($ride->final_duration ?? $ride->estimatedDuration ?? '00:00:00')
        ]);

        $this->notificationRepository->createForUser(
            $ride->passenger_id,
            'payment',
            'Corrida concluída',
            'Sua corrida foi concluída com sucesso!'
        );

        $this->notificationRepository->createForUser(
            $ride->driver_id,
            'payment',
            'Corrida concluída',
            'Você recebeu ' . ($ride->final_price ?? $ride->estimatedPriceRaw ?? 0) . ' Kz pela corrida'
        );
    }

    private function parseDuration(string $duration): int
    {
        if (strpos($duration, ':') !== false) {
            $parts = explode(':', $duration);
            return ($parts[0] ?? 0) * 60 + ($parts[1] ?? 0);
        }

        if (preg_match('/(\d+)\s*min/', $duration, $matches)) {
            return (int) $matches[1];
        }

        return 0;
    }
}
