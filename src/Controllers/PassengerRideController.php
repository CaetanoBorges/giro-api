<?php

namespace App\Controllers;

use App\Repositories\Interfaces\RideRepositoryInterface;
use App\Repositories\Interfaces\UserRepositoryInterface;
use App\Repositories\Interfaces\RideRequestRepositoryInterface;
use App\Repositories\Interfaces\NotificationRepositoryInterface;
use App\Repositories\Interfaces\RouteRepositoryInterface;
use App\Models\PriceCalculator;

/**
 * Controlador de Corridas - Passageiro
 */
class PassengerRideController extends BaseController
{
    private RideRepositoryInterface $rideRepository;
    private UserRepositoryInterface $userRepository;
    private RideRequestRepositoryInterface $rideRequestRepository;
    private NotificationRepositoryInterface $notificationRepository;
    private RouteRepositoryInterface $routeRepository;
    private PriceCalculator $priceCalculator;

    protected function initialize(): void
    {
        $this->rideRepository = $this->container->ride();
        $this->userRepository = $this->container->user();
        $this->rideRequestRepository = $this->container->rideRequest();
        $this->notificationRepository = $this->container->notification();
        $this->routeRepository = $this->container->route();
        $this->priceCalculator = new PriceCalculator();
    }

    public function createRide(array $data): void
    {
        $user = $this->requireRole('passageiro');

        $activeRide = $this->rideRepository->findActiveByPassenger($user->id);
        if ($activeRide) {
            $this->errorResponse('Você já tem uma corrida ativa', 409);
        }

        $rules = [
            'when' => 'required|in:agora,agendar',
            'pickup' => 'required|max:255',
            'pickupCoord' => 'required',
            'stops' => 'required',
            'passengers' => 'required|numeric|min:1|max:4',
            'vehicle' => 'required|in:carro,moto'
        ];

        $errors = $this->validate($data, $rules);
        if (!empty($errors)) {
            $this->errorResponse('Preencha todos os campos', 400);
        }

        $stops = $data['stops'];
        if (count($stops) < 2) {
            $this->errorResponse('Informe pelo menos 2 paragens', 400);
        }

        if ($data['when'] === 'agendar') {
            if (empty($data['scheduledAt'])) {
                $this->errorResponse('scheduledAt é obrigatório para corridas agendadas', 400);
            }

            $scheduled = new \DateTime($data['scheduledAt']);
            $now = new \DateTime();
            if ($scheduled <= $now) {
                $this->errorResponse('Data agendada deve ser no futuro', 400);
            }
        }

        $origin = $data['pickup'];
        $destination = end($stops);
        $route = $this->routeRepository->findRoute($origin, $destination);

        if (!$route) {
            $this->errorResponse('Rota não encontrada no grafo', 422);
        }

        $distance = $route['distance_km'] ?? 0;
        $duration = $route['duration_minutes'] ?? 0;
        $price = $this->priceCalculator->calculatePrice(
            $data['vehicle'],
            $distance,
            (int) $data['passengers']
        );

        $rideData = [
            'id' => 'CR-' . strtoupper(uniqid()),
            'passenger_id' => $user->id,
            'status' => $data['when'] === 'agendar' ? 'pending' : 'searching',
            'rota' => true,
            'when_type' => $data['when'],
            'scheduled_at' => $data['scheduledAt'] ?? null,
            'passengers' => (int) $data['passengers'],
            'vehicle_type' => $data['vehicle'],
            'pickup' => $data['pickup'],
            'pickup_lng' => $data['pickupCoord'][0] ?? 0,
            'pickup_lat' => $data['pickupCoord'][1] ?? 0,
            'destination' => $destination,
            'estimated_price' => $price,
            'estimated_distance' => $distance,
            'estimated_duration' => $this->formatDuration($duration),
            'stops' => json_encode($stops),
            'segments' => json_encode($route['geometry'] ?? [])
        ];

        if (isset($data['destinationCoord'])) {
            $rideData['destination_lng'] = $data['destinationCoord'][0] ?? 0;
            $rideData['destination_lat'] = $data['destinationCoord'][1] ?? 0;
        }

        $ride = $this->rideRepository->create($rideData);

        if ($data['when'] === 'agora') {
            $this->createRideRequests($ride);
        }

        $response = $this->formatRideResponse($ride);

        $this->successResponse(['ride' => $response], 201);
    }

    public function getActiveRide(): void
    {
        $user = $this->requireRole('passageiro');

        $ride = $this->rideRepository->findActiveByPassenger($user->id);

        if ($ride) {
            $response = $this->formatRideResponse($ride);
            $this->successResponse(['ride' => $response]);
        } else {
            $this->successResponse(['ride' => null]);
        }
    }

    public function cancelActiveRide(array $data): void
    {
        $user = $this->requireRole('passageiro');

        $ride = $this->rideRepository->findActiveByPassenger($user->id);

        if (!$ride) {
            $this->errorResponse('Nenhuma corrida ativa encontrada', 404);
        }

        if (in_array($ride->status, ['completed', 'cancelled'])) {
            $this->errorResponse('Corrida já finalizada ou cancelada', 409);
        }

        $reason = $data['cancelReason'] ?? 'Cancelado pelo passageiro';

        $cancelledRide = $this->rideRepository->cancelRide(
            $ride->id,
            'passageiro',
            $reason
        );

        if ($ride->driverId) {
            $this->notificationRepository->createForUser(
                $ride->driverId,
                'ride_cancelled',
                'Corrida cancelada',
                "O passageiro cancelou a corrida {$ride->id}. Motivo: {$reason}"
            );
        }

        $response = $this->formatRideResponse($cancelledRide);
        $this->successResponse(['ride' => $response]);
    }

    public function getScheduledRides(): void
    {
        $user = $this->requireRole('passageiro');

        $rides = $this->rideRepository->findScheduledByPassenger($user->id);

        $formatted = array_map([$this, 'formatRideResponse'], $rides);

        $this->successResponse(['rides' => $formatted]);
    }

    public function getScheduledRide(string $id): void
    {
        $user = $this->requireRole('passageiro');

        $ride = $this->rideRepository->find($id);

        if (!$ride) {
            $this->errorResponse('Corrida não encontrada', 404);
        }

        if ($ride->passenger_id !== $user->id) {
            $this->errorResponse('Acesso negado', 403);
        }

        if ($ride->when_type !== 'agendar') {
            $this->errorResponse('Esta não é uma corrida agendada', 400);
        }

        $response = $this->formatRideResponse($ride);
        $this->successResponse(['ride' => $response]);
    }

    public function cancelScheduledRide(string $id, array $data): void
    {
        $user = $this->requireRole('passageiro');

        $ride = $this->rideRepository->find($id);

        if (!$ride) {
            $this->errorResponse('Corrida não encontrada', 404);
        }

        if ($ride->passenger_id !== $user->id) {
            $this->errorResponse('Acesso negado', 403);
        }

        if ($ride->status === 'cancelled') {
            $this->errorResponse('Corrida já cancelada', 409);
        }

        if ($ride->status === 'completed') {
            $this->errorResponse('Corrida já concluída', 409);
        }

        $reason = $data['cancelReason'] ?? null;
        if (empty($reason)) {
            $this->errorResponse('Precisa dizer o motivo', 409);
        }

        $cancelledRide = $this->rideRepository->cancelRide(
            $ride->id,
            'passageiro',
            $reason
        );

        if ($ride->driverId) {
            $this->notificationRepository->createForUser(
                $ride->driverId,
                'ride_cancelled',
                'Corrida agendada cancelada',
                "O passageiro cancelou a corrida agendada {$ride->id}. Motivo: {$reason}"
            );
        }

        $response = $this->formatRideResponse($cancelledRide);
        $this->successResponse(['ride' => $response]);
    }

    public function getRideHistory(array $params): void
    {
        $user = $this->requireRole('passageiro');

        $status = $params['status'] ?? null;
        $limit = (int) ($params['limit'] ?? 50);
        $offset = (int) ($params['offset'] ?? 0);

        $filters = [];
        if ($status) {
            $filters['status'] = $status;
        }

        $rides = $this->rideRepository->getRideHistory(
            $user->id,
            'passageiro',
            $filters,
            $limit,
            $offset
        );

        $total = $this->rideRepository->count(['passenger_id' => $user->id]);

        $formatted = array_map([$this, 'formatRideResponse'], $rides);

        $this->successResponse([
            'rides' => $formatted,
            'total' => $total
        ]);
    }

    public function estimateRide(array $data): void
    {
        $user = $this->requireAuth();

        $rules = [
            'pickup' => 'required|max:255',
            'destination' => 'required|max:255',
            'vehicle' => 'required|in:carro,moto',
            'passengers' => 'required|numeric|min:1|max:4'
        ];

        $errors = $this->validate($data, $rules);
        if (!empty($errors)) {
            $this->errorResponse('Preencha todos os campos', 400);
        }

        $route = $this->routeRepository->findRoute($data['pickup'], $data['destination']);

        if (!$route) {
            $this->errorResponse('Rota não encontrada no grafo', 422);
        }

        $distance = $route['distance_km'] ?? 0;
        $duration = $route['duration_minutes'] ?? 0;
        $price = $this->priceCalculator->calculatePrice(
            $data['vehicle'],
            $distance,
            (int) $data['passengers']
        );

        $this->successResponse([
            'price' => 'Kz ' . number_format($price, 2, ',', '.'),
            'priceRaw' => $price,
            'distance' => number_format($distance, 1, ',', '.') . ' km',
            'distanceRaw' => $distance,
            'duration' => $this->formatDuration($duration),
            'vehicle' => $data['vehicle'],
            'passengers' => (int) $data['passengers']
        ]);
    }

    private function createRideRequests(object $ride): void
    {
        $drivers = $this->userRepository->getDriversWithActiveSubscription();

        foreach ($drivers as $driver) {
            $activeRide = $this->rideRepository->findActiveByDriver($driver->id);
            if ($activeRide) {
                continue;
            }

            $requestData = [
                'ride_id' => $ride->id,
                'driver_id' => $driver->id,
                'passenger_name' => $ride->passengerName ?? 'Passageiro',
                'passenger_phone' => $ride->passengerPhone ?? '',
                'dist_pickup' => 0,
                'expires_at' => date('Y-m-d H:i:s', strtotime('+60 seconds'))
            ];

            $this->rideRequestRepository->create($requestData);
        }
    }

    private function formatRideResponse(object $ride): array
    {
        $response = [
            'id' => $ride->id,
            'createdAt' => $ride->createdAt,
            'status' => $ride->status,
            'rota' => $ride->rota,
            'when' => $ride->when,
            'whenLabel' => $ride->whenLabel ?? ($ride->when === 'agora' ? 'Agora' : $ride->scheduledAt),
            'scheduledAt' => $ride->scheduledAt,
            'routeSummary' => $ride->routeSummary ?? $ride->pickup . ' → ' . $ride->destination,
            'passengers' => $ride->passengers,
            'vehicle' => $ride->vehicle,
            'vehicleLabel' => $ride->vehicleLabel ?? $this->getVehicleLabel($ride->vehicle, $ride->passengers),
            'estimatedPrice' => $ride->estimatedPrice ?? 'Calcula durante a corrida',
            'estimatedPriceRaw' => $ride->estimatedPriceRaw ?? 0,
            'estimatedDistance' => $ride->estimatedDistance ?? 'Calcula durante a corrida',
            'estimatedDistanceRaw' => $ride->estimatedDistanceRaw ?? 0,
            'estimatedDuration' => $ride->estimatedDuration ?? 'Calcula durante a corrida',
            'stops' => $ride->stops ?? [],
            'segments' => $ride->segments ?? [],
            'driver' => $ride->driver ? [
                'name' => $ride->driver->name,
                'phone' => $ride->driver->phone,
                'vehicleBrand' => $ride->driver->vehicleBrand,
                'vehicleColor' => $ride->driver->vehicleColor,
                'plate' => $ride->driver->plate,
                'initials' => $ride->driver->getInitials()
            ] : null,
            'cancelReason' => $ride->cancelReason,
            'pickup' => $ride->pickup,
            'pickupCoord' => $ride->pickupCoord,
            'destination' => $ride->destination,
            'destinationCoord' => $ride->destinationCoord
        ];

        if ($ride->when === 'agendar') {
            $response['status'] = $ride->status === 'searching' ? 'pending' : $ride->status;
        }

        return $response;
    }

    private function getVehicleLabel(string $vehicle, int $passengers): string
    {
        $labels = [
            'carro' => 'Carro',
            'moto' => 'Moto'
        ];

        return ($labels[$vehicle] ?? $vehicle) . ' · ' . $passengers . ' passageiros';
    }

    private function formatDuration(int $minutes): string
    {
        $hours = floor($minutes / 60);
        $mins = $minutes % 60;

        if ($hours > 0) {
            return sprintf('%02d:%02d:00', $hours, $mins);
        }

        return sprintf('00:%02d:00', $mins);
    }
}
