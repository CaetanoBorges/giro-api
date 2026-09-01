<?php

namespace App\Repositories\Implementations;

use App\Repositories\Interfaces\RideRequestRepositoryInterface;
use App\Models\RideRequest;
use App\Models\Passenger;
use PDO;

class RideRequestRepository extends BaseRepository implements RideRequestRepositoryInterface
{
    protected function initialize(): void
    {
        $this->table = 'ride_requests';
        $this->modelClass = RideRequest::class;
        $this->fillable = [
            'id', 'ride_id', 'driver_id', 'status', 'passenger_name',
            'passenger_phone', 'passenger_rating', 'passenger_img',
            'dist_pickup', 'expires_at', 'responded_at', 'created_at'
        ];
    }
    
    protected function mapToModel(array $data): object
    {
        $request = new RideRequest();
        $request->id = $data['id'];
        $request->rota = true; // Será buscado da ride
        $request->distPickup = $data['dist_pickup'] ? number_format($data['dist_pickup'], 1, ',', '.') . ' km' : null;
        $request->expiresAt = $data['expires_at'];
        
        // Passageiro
        $request->passenger = new Passenger([
            'name' => $data['passenger_name'],
            'phone' => $data['passenger_phone'],
            'rating' => (float) $data['passenger_rating'],
            'img' => $data['passenger_img']
        ]);
        
        // Buscar dados da ride
        $stmt = $this->db->prepare("
            SELECT pickup, pickup_lng, pickup_lat, destination, 
                   destination_lng, destination_lat, rota
            FROM rides WHERE id = :ride_id
        ");
        $stmt->execute([':ride_id' => $data['ride_id']]);
        $rideData = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if ($rideData) {
            $request->pickup = $rideData['pickup'];
            $request->pickupCoord = [$rideData['pickup_lng'], $rideData['pickup_lat']];
            $request->destination = $rideData['destination'];
            $request->destinationCoord = $rideData['destination_lng'] && $rideData['destination_lat'] ? 
                [$rideData['destination_lng'], $rideData['destination_lat']] : null;
            $request->rota = (bool) $rideData['rota'];
            
            // Buscar estimativas da ride
            $stmt = $this->db->prepare("
                SELECT estimated_distance, estimated_price, estimated_duration
                FROM rides WHERE id = :ride_id
            ");
            $stmt->execute([':ride_id' => $data['ride_id']]);
            $estimates = $stmt->fetch(PDO::FETCH_ASSOC);
            
            if ($estimates) {
                $request->distance = $estimates['estimated_distance'] ? 
                    number_format($estimates['estimated_distance'], 1, ',', '.') . ' km' : 
                    'Calcula durante a corrida';
                $request->price = $estimates['estimated_price'] ? 
                    'Kz ' . number_format($estimates['estimated_price'], 2, ',', '.') : 
                    'Calcula durante a corrida';
                $request->priceRaw = (float) $estimates['estimated_price'];
                $request->duration = $estimates['estimated_duration'] ?? 'Calcula durante a corrida';
            }
        }
        
        return $request;
    }
    
    protected function mapToDatabase(object $model): array
    {
        if (!$model instanceof RideRequest) {
            throw new \InvalidArgumentException('Model must be instance of RideRequest');
        }
        
        return [
            'id' => $model->id,
            'ride_id' => $model->rideId,
            'driver_id' => $model->driverId,
            'status' => $model->status ?? 'pending',
            'passenger_name' => $model->passenger->name,
            'passenger_phone' => $model->passenger->phone,
            'passenger_rating' => $model->passenger->rating,
            'passenger_img' => $model->passenger->img,
            'dist_pickup' => $model->distPickupRaw,
            'expires_at' => $model->expiresAt,
            'responded_at' => $model->respondedAt
        ];
    }
    
    public function findByRideId(string $rideId): ?RideRequest
    {
        $sql = "SELECT * FROM {$this->table} WHERE ride_id = :ride_id ORDER BY created_at DESC LIMIT 1";
        $stmt = $this->db->prepare($sql);
        $stmt->execute([':ride_id' => $rideId]);
        $data = $stmt->fetch(PDO::FETCH_ASSOC);
        return $data ? $this->mapToModel($data) : null;
    }
    
    public function findByDriverId(string $driverId, string $status = null): array
    {
        $sql = "SELECT * FROM {$this->table} WHERE driver_id = :driver_id";
        $params = [':driver_id' => $driverId];
        
        if ($status) {
            $sql .= " AND status = :status";
            $params[':status'] = $status;
        }
        
        $sql .= " ORDER BY created_at DESC";
        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        $results = $stmt->fetchAll(PDO::FETCH_ASSOC);
        return array_map([$this, 'mapToModel'], $results);
    }
    
    public function findPendingRequests(): array
    {
        $sql = "
            SELECT * FROM {$this->table} 
            WHERE status = 'pending' 
            AND expires_at > NOW()
            ORDER BY created_at ASC
        ";
        $stmt = $this->db->prepare($sql);
        $stmt->execute();
        $results = $stmt->fetchAll(PDO::FETCH_ASSOC);
        return array_map([$this, 'mapToModel'], $results);
    }
    
    public function findExpiredRequests(): array
    {
        $sql = "
            SELECT * FROM {$this->table} 
            WHERE status = 'pending' 
            AND expires_at <= NOW()
        ";
        $stmt = $this->db->prepare($sql);
        $stmt->execute();
        $results = $stmt->fetchAll(PDO::FETCH_ASSOC);
        return array_map([$this, 'mapToModel'], $results);
    }
    
    public function findAvailableForDriver(string $driverId, float $lat, float $lng, float $radius = 5): array
    {
        // Buscar veículo do motorista
        $stmt = $this->db->prepare("SELECT categoria FROM vehicles WHERE user_id = :user_id");
        $stmt->execute([':user_id' => $driverId]);
        $vehicle = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if (!$vehicle) {
            return [];
        }
        
        $vehicleType = $vehicle['categoria'] === 'Moto' ? 'moto' : 'carro';
        
        // Buscar corridas disponíveis próximas
        $sql = "
            SELECT r.*, 
                   (6371 * acos(cos(radians(:lat)) * cos(radians(r.pickup_lat)) * 
                   cos(radians(r.pickup_lng) - radians(:lng)) + 
                   sin(radians(:lat)) * sin(radians(r.pickup_lat)))) AS distance
            FROM rides r
            WHERE r.status = 'searching'
            AND r.vehicle_type = :vehicle_type
            AND r.when_type = 'agora'
            AND (6371 * acos(cos(radians(:lat)) * cos(radians(r.pickup_lat)) * 
                 cos(radians(r.pickup_lng) - radians(:lng)) + 
                 sin(radians(:lat)) * sin(radians(r.pickup_lat)))) <= :radius
            AND NOT EXISTS (
                SELECT 1 FROM ride_requests rr 
                WHERE rr.ride_id = r.id AND rr.driver_id = :driver_id
            )
            ORDER BY distance ASC
            LIMIT 10
        ";
        
        $stmt = $this->db->prepare($sql);
        $stmt->execute([
            ':lat' => $lat,
            ':lng' => $lng,
            ':radius' => $radius,
            ':vehicle_type' => $vehicleType,
            ':driver_id' => $driverId
        ]);
        
        $results = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        $available = [];
        foreach ($results as $ride) {
            // Criar request para cada ride disponível
            $request = $this->create([
                'ride_id' => $ride['id'],
                'driver_id' => $driverId,
                'passenger_name' => $this->getPassengerName($ride['passenger_id']),
                'passenger_phone' => $this->getPassengerPhone($ride['passenger_id']),
                'dist_pickup' => $ride['distance'],
                'expires_at' => date('Y-m-d H:i:s', strtotime('+60 seconds'))
            ]);
            $available[] = $this->mapToModel($request);
        }
        
        return $available;
    }
    
    public function acceptRequest(string $requestId, string $driverId): RideRequest
    {
        $request = $this->find($requestId);
        if (!$request) {
            throw new \Exception("Pedido não encontrado");
        }
        
        if ($request->status !== 'pending') {
            throw new \Exception("Pedido já foi respondido");
        }
        
        if ($request->isExpired()) {
            throw new \Exception("Pedido expirado");
        }
        
        $updated = $this->update($requestId, [
            'status' => 'accepted',
            'responded_at' => date('Y-m-d H:i:s')
        ]);
        
        // Atribuir motorista à corrida
        $rideRepo = new RideRepository($this->db);
        $rideRepo->assignDriver($request->rideId, $driverId);
        
        return $updated;
    }
    
    public function rejectRequest(string $requestId, string $driverId): RideRequest
    {
        $request = $this->find($requestId);
        if (!$request) {
            throw new \Exception("Pedido não encontrado");
        }
        
        if ($request->status !== 'pending') {
            throw new \Exception("Pedido já foi respondido");
        }
        
        return $this->update($requestId, [
            'status' => 'rejected',
            'responded_at' => date('Y-m-d H:i:s')
        ]);
    }
    
    public function expireRequest(string $requestId): RideRequest
    {
        return $this->update($requestId, ['status' => 'expired']);
    }
    
    public function getNextRequestForDriver(string $driverId): ?RideRequest
    {
        $sql = "
            SELECT * FROM {$this->table} 
            WHERE driver_id = :driver_id 
            AND status = 'pending' 
            AND expires_at > NOW()
            ORDER BY created_at ASC 
            LIMIT 1
        ";
        $stmt = $this->db->prepare($sql);
        $stmt->execute([':driver_id' => $driverId]);
        $data = $stmt->fetch(PDO::FETCH_ASSOC);
        return $data ? $this->mapToModel($data) : null;
    }
    
    public function countPendingRequests(): int
    {
        $sql = "SELECT COUNT(*) FROM {$this->table} WHERE status = 'pending' AND expires_at > NOW()";
        $stmt = $this->db->prepare($sql);
        $stmt->execute();
        return (int) $stmt->fetchColumn();
    }
    
    public function getRequestStats(string $driverId): array
    {
        $sql = "
            SELECT 
                COUNT(*) as total,
                SUM(CASE WHEN status = 'accepted' THEN 1 ELSE 0 END) as accepted,
                SUM(CASE WHEN status = 'rejected' THEN 1 ELSE 0 END) as rejected,
                SUM(CASE WHEN status = 'expired' THEN 1 ELSE 0 END) as expired,
                AVG(TIMESTAMPDIFF(SECOND, created_at, responded_at)) as avg_response_time
            FROM {$this->table} 
            WHERE driver_id = :driver_id
        ";
        $stmt = $this->db->prepare($sql);
        $stmt->execute([':driver_id' => $driverId]);
        return $stmt->fetch(PDO::FETCH_ASSOC) ?: [];
    }
    
    private function getPassengerName(string $passengerId): string
    {
        $stmt = $this->db->prepare("SELECT name FROM users WHERE id = :id");
        $stmt->execute([':id' => $passengerId]);
        return $stmt->fetchColumn() ?: 'Passageiro';
    }
    
    private function getPassengerPhone(string $passengerId): string
    {
        $stmt = $this->db->prepare("SELECT phone FROM users WHERE id = :id");
        $stmt->execute([':id' => $passengerId]);
        return $stmt->fetchColumn() ?: '';
    }
}