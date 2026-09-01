<?php

// src/Services/SearchService.php

namespace App\Services;

use App\Repositories\Interfaces\RideRepositoryInterface;
use App\Repositories\Interfaces\UserRepositoryInterface;
use App\Repositories\Interfaces\RideRequestRepositoryInterface;
use App\Repositories\Interfaces\VehicleRepositoryInterface;
use App\Repositories\Interfaces\SubscriptionRepositoryInterface;

/**
 * Serviço de Busca
 * Encontra motoristas disponíveis para corridas usando geohashing
 */
class SearchService
{
    private RideRepositoryInterface $rideRepository;
    private UserRepositoryInterface $userRepository;
    private RideRequestRepositoryInterface $rideRequestRepository;
    private VehicleRepositoryInterface $vehicleRepository;
    private SubscriptionRepositoryInterface $subscriptionRepository;
    private GeohashingService $geohashingService;
    private NotificationService $notificationService;
    
    private array $config;
    
    public function __construct(
        RideRepositoryInterface $rideRepository,
        UserRepositoryInterface $userRepository,
        RideRequestRepositoryInterface $rideRequestRepository,
        VehicleRepositoryInterface $vehicleRepository,
        SubscriptionRepositoryInterface $subscriptionRepository,
        GeohashingService $geohashingService,
        NotificationService $notificationService
    ) {
        $this->rideRepository = $rideRepository;
        $this->userRepository = $userRepository;
        $this->rideRequestRepository = $rideRequestRepository;
        $this->vehicleRepository = $vehicleRepository;
        $this->subscriptionRepository = $subscriptionRepository;
        $this->geohashingService = $geohashingService;
        $this->notificationService = $notificationService;
        $this->config = $this->loadConfig();
    }
    
    /**
     * Carrega configurações
     */
    private function loadConfig(): array
    {
        return [
            'max_radius_km' => (float) ($_ENV['RIDE_SEARCH_MAX_RADIUS'] ?? 10),
            'request_timeout' => (int) ($_ENV['RIDE_REQUEST_TIMEOUT'] ?? 60),
            'search_interval' => 5, // segundos entre buscas
            'max_attempts' => 3 // tentativas antes de expirar
        ];
    }
    
    /**
     * Encontra motoristas disponíveis para uma corrida
     */
    public function findAvailableDrivers(array $rideData): array
    {
        $pickupLat = $rideData['pickup_lat'];
        $pickupLng = $rideData['pickup_lng'];
        $vehicleType = $rideData['vehicle_type'];
        $radius = $rideData['search_radius'] ?? $this->config['max_radius_km'];
        
        // Buscar geohash da localização
        $geohash = $this->geohashingService->getSearchHash($pickupLat, $pickupLng, $radius);
        $neighborHashes = $this->geohashingService->getNeighborHashes($geohash);
        
        $allHashes = array_merge([$geohash], $neighborHashes);
        
        // Buscar motoristas disponíveis
        $drivers = $this->getAvailableDrivers($allHashes, $vehicleType, $pickupLat, $pickupLng, $radius);
        
        // Ordenar por distância e classificação
        usort($drivers, function($a, $b) {
            // Primeiro por distância
            if ($a['distance'] != $b['distance']) {
                return $a['distance'] <=> $b['distance'];
            }
            // Depois por classificação (melhor primeiro)
            return ($b['rating'] ?? 0) <=> ($a['rating'] ?? 0);
        });
        
        // Aplicar limite
        $limit = $rideData['driver_limit'] ?? 20;
        $drivers = array_slice($drivers, 0, $limit);
        
        return $drivers;
    }
    
    /**
     * Obtém motoristas disponíveis com geohashing
     */
    private function getAvailableDrivers(
        array $geohashes,
        string $vehicleType,
        float $pickupLat,
        float $pickupLng,
        float $radius
    ): array {
        // Em produção, query SQL com geohash index
        // SELECT * FROM drivers WHERE geohash IN ($hashes) AND ...
        
        $availableDrivers = [];
        
        // Buscar motoristas com subscrição ativa
        $drivers = $this->userRepository->getDriversWithActiveSubscription();
        
        foreach ($drivers as $driver) {
            // Verificar se motorista tem veículo compatível
            $vehicle = $this->vehicleRepository->findByDriver($driver->id);
            if (!$vehicle || strtolower($vehicle->categoria) !== $vehicleType) {
                continue;
            }
            
            // Verificar se motorista está disponível (não tem corrida ativa)
            $activeRide = $this->rideRepository->findActiveByDriver($driver->id);
            if ($activeRide) {
                continue;
            }
            
            // Buscar localização do motorista (em produção, do banco)
            $driverLocation = $this->getDriverLocation($driver->id);
            if (!$driverLocation) {
                continue;
            }
            
            // Calcular distância até o passageiro
            $distance = $this->geohashingService->calculateDistance(
                $pickupLat,
                $pickupLng,
                $driverLocation['lat'],
                $driverLocation['lng']
            );
            
            // Verificar se está dentro do raio
            if ($distance > $radius) {
                continue;
            }
            
            // Verificar se o geohash está na lista
            $driverGeohash = $this->geohashingService->encode(
                $driverLocation['lat'],
                $driverLocation['lng'],
                7
            );
            
            if (!in_array($driverGeohash, $geohashes)) {
                continue;
            }
            
            $availableDrivers[] = [
                'driver_id' => $driver->id,
                'name' => $driver->name,
                'phone' => $driver->phone,
                'rating' => $this->getDriverRating($driver->id),
                'vehicle' => $vehicle,
                'location' => $driverLocation,
                'distance' => $distance,
                'eta_minutes' => ceil($distance * 2), // Estimativa de tempo
                'geohash' => $driverGeohash
            ];
        }
        
        return $availableDrivers;
    }
    
    /**
     * Envia pedidos para motoristas próximos
     */
    public function broadcastRideRequest(array $rideData, array $availableDrivers): array
    {
        $results = [];
        $rideId = $rideData['id'];
        
        // Criar pedidos para cada motorista
        foreach ($availableDrivers as $driver) {
            // Criar request no banco
            $request = $this->rideRequestRepository->create([
                'ride_id' => $rideId,
                'driver_id' => $driver['driver_id'],
                'passenger_name' => $rideData['passenger_name'] ?? 'Passageiro',
                'passenger_phone' => $rideData['passenger_phone'] ?? '',
                'passenger_rating' => $rideData['passenger_rating'] ?? null,
                'dist_pickup' => $driver['distance'],
                'expires_at' => date('Y-m-d H:i:s', strtotime("+{$this->config['request_timeout']} seconds"))
            ]);
            
            // Enviar notificação push para o motorista
            $notificationResult = $this->notificationService->notifyNewRideRequest(
                $driver['driver_id'],
                array_merge($rideData, [
                    'id' => $rideId,
                    'request_id' => $request->id,
                    'dist_pickup' => $driver['distance'],
                    'eta' => $driver['eta_minutes']
                ])
            );
            
            $results[] = [
                'driver_id' => $driver['driver_id'],
                'request_id' => $request->id,
                'distance' => $driver['distance'],
                'notification_sent' => $notificationResult['push']['success'] ?? false
            ];
        }
        
        return $results;
    }
    
    /**
     * Processa a resposta de um motorista a um pedido
     */
    public function processDriverResponse(string $requestId, string $driverId, string $action): array
    {
        $request = $this->rideRequestRepository->find($requestId);
        if (!$request) {
            throw new \Exception("Pedido não encontrado: {$requestId}");
        }
        
        if ($request->status !== 'pending') {
            throw new \Exception("Pedido já foi respondido");
        }
        
        if ($request->isExpired()) {
            throw new \Exception("Pedido expirado");
        }
        
        if ($request->driver_id !== $driverId) {
            throw new \Exception("Motorista não autorizado para este pedido");
        }
        
        if ($action === 'accept') {
            // Motorista aceitou
            $accepted = $this->rideRequestRepository->acceptRequest($requestId, $driverId);
            
            // Atribuir motorista à corrida
            $this->rideRepository->assignDriver($request->ride_id, $driverId);
            
            // Cancelar outros pedidos para esta corrida
            $this->cancelOtherRequests($request->ride_id, $driverId);
            
            // Notificar passageiro
            $ride = $this->rideRepository->find($request->ride_id);
            if ($ride) {
                $driverData = $this->userRepository->find($driverId);
                $this->notificationService->notifyDriverConfirmed(
                    $ride->passenger_id,
                    [
                        'id' => $driverId,
                        'name' => $driverData->name,
                        'vehicle' => $this->getDriverVehicle($driverId)
                    ]
                );
            }
            
            return [
                'success' => true,
                'action' => 'accepted',
                'ride_id' => $request->ride_id,
                'message' => 'Corrida aceita com sucesso'
            ];
        } else {
            // Motorista rejeitou
            $this->rideRequestRepository->rejectRequest($requestId, $driverId);
            
            return [
                'success' => true,
                'action' => 'rejected',
                'message' => 'Pedido rejeitado'
            ];
        }
    }
    
    /**
     * Cancela pedidos para outros motoristas
     */
    private function cancelOtherRequests(string $rideId, string $acceptedDriverId): void
    {
        $requests = $this->rideRequestRepository->findByRideId($rideId);
        
        foreach ($requests as $request) {
            if ($request->driver_id !== $acceptedDriverId && $request->status === 'pending') {
                $this->rideRequestRepository->rejectRequest($request->id, $request->driver_id);
            }
        }
    }
    
    /**
     * Busca localização atual do motorista
     */
    private function getDriverLocation(string $driverId): ?array
    {
        // Em produção, buscar do Redis ou banco de dados
        // Simulação
        return [
            'lat' => -8.8381 + (rand(-100, 100) / 10000),
            'lng' => 13.2341 + (rand(-100, 100) / 10000),
            'updated_at' => date('Y-m-d H:i:s')
        ];
    }
    
    /**
     * Busca avaliação média do motorista
     */
    private function getDriverRating(string $driverId): float
    {
        // Em produção, buscar do banco
        return 4.5 + (rand(0, 10) / 10);
    }
    
    /**
     * Busca veículo do motorista
     */
    private function getDriverVehicle(string $driverId): ?array
    {
        $vehicle = $this->vehicleRepository->findByDriver($driverId);
        if (!$vehicle) {
            return null;
        }
        
        return [
            'marca' => $vehicle->marca,
            'modelo' => $vehicle->modelo,
            'cor' => $vehicle->cor,
            'matricula' => $vehicle->matricula,
            'categoria' => $vehicle->categoria
        ];
    }
    
    /**
     * Encontra motoristas para corridas agendadas
     */
    public function findDriversForScheduledRide(array $rideData): array
    {
        // Similar a findAvailableDrivers, mas com mais tempo
        $rideData['search_radius'] = $rideData['search_radius'] ?? 15; // Raio maior para agendamentos
        $rideData['driver_limit'] = 50;
        
        return $this->findAvailableDrivers($rideData);
    }
    
    /**
     * Verifica se a demanda está alta em uma região
     */
    public function checkDemandLevel(float $lat, float $lng, float $radius = 5): float
    {
        // Em produção, calcular baseado em:
        // - Número de pedidos ativos na região
        // - Número de motoristas disponíveis
        // - Histórico de demanda
        
        $activeRides = $this->rideRepository->countActiveRides();
        $availableDrivers = count($this->getAvailableDrivers(
            [$this->geohashingService->encode($lat, $lng, 7)],
            'carro',
            $lat,
            $lng,
            $radius
        ));
        
        if ($availableDrivers === 0) {
            return 1.0; // Demanda máxima
        }
        
        $ratio = $activeRides / $availableDrivers;
        
        // Normalizar entre 0 e 1
        return min($ratio / 5, 1.0);
    }
    
    /**
     * Sugere motoristas para uma rota específica
     */
    public function suggestDriversForRoute(string $origin, string $destination): array
    {
        // Buscar rota
        $routeRepo = \App\Services\RepositoryService::getInstance()->route();
        $route = $routeRepo->findRoute($origin, $destination);
        
        if (!$route) {
            return [];
        }
        
        // Buscar motoristas que fazem esta rota frequentemente
        // Baseado em histórico de corridas
        return [];
    }
    
    /**
     * Encontra a melhor rota entre dois pontos
     */
    public function findBestRoute(float $lat1, float $lng1, float $lat2, float $lng2): array
    {
        // Em produção, usar Google Maps API
        return [
            'distance' => $this->geohashingService->calculateDistance($lat1, $lng1, $lat2, $lng2),
            'duration' => 0,
            'polyline' => []
        ];
    }
}