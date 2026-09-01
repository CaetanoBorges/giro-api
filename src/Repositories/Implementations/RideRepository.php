<?php

namespace App\Repositories\Implementations;

use App\Repositories\Interfaces\RideRepositoryInterface;
use App\Models\Ride;
use App\Models\Driver;
use App\Models\Passenger;
use PDO;

class RideRepository extends BaseRepository implements RideRepositoryInterface
{
    protected function initialize(): void
    {
        $this->table = 'rides';
        $this->modelClass = Ride::class;
        $this->fillable = [
            'id', 'passenger_id', 'driver_id', 'status', 'rota', 
            'when_type', 'scheduled_at', 'passengers', 'vehicle_type',
            'pickup', 'pickup_lng', 'pickup_lat', 'destination', 
            'destination_lng', 'destination_lat', 'estimated_price',
            'estimated_distance', 'estimated_duration', 'final_price',
            'final_distance', 'final_duration', 'stops', 'segments',
            'cancel_reason', 'cancel_reason_detail', 'cancelled_by',
            'created_at', 'updated_at', 'completed_at', 'cancelled_at'
        ];
    }
    
    protected function mapToModel(array $data): object
    {
        $ride = new Ride();
        $ride->id = $data['id'];
        $ride->createdAt = $data['created_at'];
        $ride->status = $data['status'];
        $ride->rota = (bool) $data['rota'];
        $ride->when = $data['when_type'];
        $ride->scheduledAt = $data['scheduled_at'];
        $ride->passengers = (int) $data['passengers'];
        $ride->vehicle = $data['vehicle_type'];
        $ride->estimatedPrice = $data['estimated_price'] ? 'Kz ' . number_format($data['estimated_price'], 2, ',', '.') : null;
        $ride->estimatedPriceRaw = (float) $data['estimated_price'];
        $ride->estimatedDistance = $data['estimated_distance'] ? number_format($data['estimated_distance'], 1, ',', '.') . ' km' : null;
        $ride->estimatedDistanceRaw = (float) $data['estimated_distance'];
        $ride->estimatedDuration = $data['estimated_duration'];
        $ride->stops = json_decode($data['stops'] ?? '[]', true);
        $ride->segments = json_decode($data['segments'] ?? '[]', true);
        $ride->cancelReason = $data['cancel_reason'];
        $ride->pickup = $data['pickup'];
        $ride->pickupCoord = [$data['pickup_lng'], $data['pickup_lat']];
        $ride->destination = $data['destination'];
        $ride->destinationCoord = $data['destination_lng'] && $data['destination_lat'] ? 
            [$data['destination_lng'], $data['destination_lat']] : null;
        
        // Definir whenLabel
        $ride->setWhenLabel();
        
        // Buscar dados do driver se existir
        if ($data['driver_id']) {
            $stmt = $this->db->prepare("
                SELECT u.name, u.phone, v.marca as vehicleBrand, 
                       v.cor as vehicleColor, v.matricula as plate
                FROM users u
                LEFT JOIN vehicles v ON u.id = v.user_id
                WHERE u.id = :driver_id
            ");
            $stmt->execute([':driver_id' => $data['driver_id']]);
            $driverData = $stmt->fetch(PDO::FETCH_ASSOC);
            
            if ($driverData) {
                $ride->driver = new Driver([
                    'name' => $driverData['name'],
                    'phone' => $driverData['phone'],
                    'vehicleBrand' => $driverData['vehicleBrand'],
                    'vehicleColor' => $driverData['vehicleColor'],
                    'plate' => $driverData['plate']
                ]);
            }
        }
        
        return $ride;
    }
    
    protected function mapToDatabase(object $model): array
    {
        if (!$model instanceof Ride) {
            throw new \InvalidArgumentException('Model must be instance of Ride');
        }
        
        return [
            'id' => $model->id,
            'passenger_id' => $model->passengerId ?? null,
            'driver_id' => $model->driverId ?? null,
            'status' => $model->status,
            'rota' => $model->rota ? 1 : 0,
            'when_type' => $model->when,
            'scheduled_at' => $model->scheduledAt,
            'passengers' => $model->passengers,
            'vehicle_type' => $model->vehicle,
            'pickup' => $model->pickup,
            'pickup_lng' => $model->pickupCoord[0] ?? null,
            'pickup_lat' => $model->pickupCoord[1] ?? null,
            'destination' => $model->destination,
            'destination_lng' => $model->destinationCoord[0] ?? null,
            'destination_lat' => $model->destinationCoord[1] ?? null,
            'estimated_price' => $model->estimatedPriceRaw,
            'estimated_distance' => $model->estimatedDistanceRaw,
            'estimated_duration' => $model->estimatedDuration,
            'stops' => json_encode($model->stops),
            'segments' => json_encode($model->segments),
            'cancel_reason' => $model->cancelReason,
            'updated_at' => date('Y-m-d H:i:s')
        ];
    }
    
    public function findByPassenger(string $passengerId, array $filters = []): array
    {
        $criteria = array_merge(['passenger_id' => $passengerId], $filters);
        return $this->findAll($criteria, ['created_at' => 'DESC']);
    }
    
    public function findByDriver(string $driverId, array $filters = []): array
    {
        $criteria = array_merge(['driver_id' => $driverId], $filters);
        return $this->findAll($criteria, ['created_at' => 'DESC']);
    }
    
    public function findActiveByPassenger(string $passengerId): ?Ride
    {
        $sql = "
            SELECT * FROM {$this->table} 
            WHERE passenger_id = :passenger_id 
            AND status IN ('searching', 'confirmed', 'pending', 'in_progress')
            AND deleted_at IS NULL 
            ORDER BY created_at DESC 
            LIMIT 1
        ";
        $stmt = $this->db->prepare($sql);
        $stmt->execute([':passenger_id' => $passengerId]);
        $data = $stmt->fetch(PDO::FETCH_ASSOC);
        return $data ? $this->mapToModel($data) : null;
    }
    
    public function findActiveByDriver(string $driverId): ?Ride
    {
        $sql = "
            SELECT * FROM {$this->table} 
            WHERE driver_id = :driver_id 
            AND status IN ('pending_pickup', 'in_progress', 'confirmed')
            AND deleted_at IS NULL 
            ORDER BY created_at DESC 
            LIMIT 1
        ";
        $stmt = $this->db->prepare($sql);
        $stmt->execute([':driver_id' => $driverId]);
        $data = $stmt->fetch(PDO::FETCH_ASSOC);
        return $data ? $this->mapToModel($data) : null;
    }
    
    public function findScheduledByPassenger(string $passengerId): array
    {
        $sql = "
            SELECT * FROM {$this->table} 
            WHERE passenger_id = :passenger_id 
            AND when_type = 'agendar' 
            AND status IN ('pending', 'confirmed')
            AND deleted_at IS NULL 
            ORDER BY scheduled_at ASC
        ";
        $stmt = $this->db->prepare($sql);
        $stmt->execute([':passenger_id' => $passengerId]);
        $results = $stmt->fetchAll(PDO::FETCH_ASSOC);
        return array_map([$this, 'mapToModel'], $results);
    }
    
    public function findScheduledByDriver(string $driverId): array
    {
        $sql = "
            SELECT * FROM {$this->table} 
            WHERE driver_id = :driver_id 
            AND when_type = 'agendar' 
            AND status IN ('pending', 'confirmed')
            AND deleted_at IS NULL 
            ORDER BY scheduled_at ASC
        ";
        $stmt = $this->db->prepare($sql);
        $stmt->execute([':driver_id' => $driverId]);
        $results = $stmt->fetchAll(PDO::FETCH_ASSOC);
        return array_map([$this, 'mapToModel'], $results);
    }
    
    public function findCompletedByPassenger(string $passengerId, int $limit = 50, int $offset = 0): array
    {
        $sql = "
            SELECT * FROM {$this->table} 
            WHERE passenger_id = :passenger_id 
            AND status = 'completed'
            AND deleted_at IS NULL 
            ORDER BY created_at DESC 
            LIMIT :limit OFFSET :offset
        ";
        $stmt = $this->db->prepare($sql);
        $stmt->bindValue(':passenger_id', $passengerId);
        $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
        $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
        $stmt->execute();
        $results = $stmt->fetchAll(PDO::FETCH_ASSOC);
        return array_map([$this, 'mapToModel'], $results);
    }
    
    public function findCompletedByDriver(string $driverId, int $limit = 50, int $offset = 0): array
    {
        $sql = "
            SELECT * FROM {$this->table} 
            WHERE driver_id = :driver_id 
            AND status = 'completed'
            AND deleted_at IS NULL 
            ORDER BY created_at DESC 
            LIMIT :limit OFFSET :offset
        ";
        $stmt = $this->db->prepare($sql);
        $stmt->bindValue(':driver_id', $driverId);
        $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
        $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
        $stmt->execute();
        $results = $stmt->fetchAll(PDO::FETCH_ASSOC);
        return array_map([$this, 'mapToModel'], $results);
    }
    
    public function findPendingScheduled(): array
    {
        $sql = "
            SELECT * FROM {$this->table} 
            WHERE when_type = 'agendar' 
            AND status = 'pending'
            AND scheduled_at <= DATE_ADD(NOW(), INTERVAL 30 MINUTE)
            AND deleted_at IS NULL 
            ORDER BY scheduled_at ASC
        ";
        $stmt = $this->db->prepare($sql);
        $stmt->execute();
        $results = $stmt->fetchAll(PDO::FETCH_ASSOC);
        return array_map([$this, 'mapToModel'], $results);
    }
    
    public function findSearchingRides(): array
    {
        $sql = "
            SELECT * FROM {$this->table} 
            WHERE status = 'searching'
            AND when_type = 'agora'
            AND deleted_at IS NULL 
            ORDER BY created_at ASC
        ";
        $stmt = $this->db->prepare($sql);
        $stmt->execute();
        $results = $stmt->fetchAll(PDO::FETCH_ASSOC);
        return array_map([$this, 'mapToModel'], $results);
    }
    
    public function updateStatus(string $rideId, string $status): Ride
    {
        $validStatus = ['searching', 'confirmed', 'pending', 'in_progress', 'completed', 'cancelled'];
        if (!in_array($status, $validStatus)) {
            throw new \InvalidArgumentException("Status inválido: {$status}");
        }
        
        $data = ['status' => $status];
        
        if ($status === 'completed') {
            $data['completed_at'] = date('Y-m-d H:i:s');
        } elseif ($status === 'cancelled') {
            $data['cancelled_at'] = date('Y-m-d H:i:s');
        }
        
        return $this->update($rideId, $data);
    }
    
    public function assignDriver(string $rideId, string $driverId): Ride
    {
        $ride = $this->find($rideId);
        if (!$ride) {
            throw new \Exception("Corrida não encontrada");
        }
        
        if ($ride->status !== 'searching' && $ride->status !== 'pending') {
            throw new \Exception("Corrida não está disponível para atribuição");
        }
        
        // Verificar se motorista está ativo
        $stmt = $this->db->prepare("
            SELECT u.id FROM users u
            LEFT JOIN subscriptions s ON u.id = s.user_id
            WHERE u.id = :driver_id 
            AND u.role = 'motorista'
            AND (s.id IS NULL OR s.active = 1)
        ");
        $stmt->execute([':driver_id' => $driverId]);
        if (!$stmt->fetch()) {
            throw new \Exception("Motorista não disponível");
        }
        
        return $this->update($rideId, [
            'driver_id' => $driverId,
            'status' => 'confirmed'
        ]);
    }
    
    public function cancelRide(string $rideId, string $cancelledBy, string $reason, ?string $reasonDetail = null): Ride
    {
        $ride = $this->find($rideId);
        if (!$ride) {
            throw new \Exception("Corrida não encontrada");
        }
        
        if (in_array($ride->status, ['completed', 'cancelled'])) {
            throw new \Exception("Corrida já está finalizada ou cancelada");
        }
        
        return $this->update($rideId, [
            'status' => 'cancelled',
            'cancel_reason' => $reason,
            'cancel_reason_detail' => $reasonDetail,
            'cancelled_by' => $cancelledBy,
            'cancelled_at' => date('Y-m-d H:i:s')
        ]);
    }
    
    public function completeRide(string $rideId, float $finalPrice, float $finalDistance, string $finalDuration): Ride
    {
        $ride = $this->find($rideId);
        if (!$ride) {
            throw new \Exception("Corrida não encontrada");
        }
        
        if ($ride->status !== 'in_progress') {
            throw new \Exception("Corrida não está em andamento");
        }
        
        return $this->update($rideId, [
            'status' => 'completed',
            'final_price' => $finalPrice,
            'final_distance' => $finalDistance,
            'final_duration' => $finalDuration,
            'completed_at' => date('Y-m-d H:i:s')
        ]);
    }
    
    public function getRideHistory(string $userId, string $role, array $filters = [], int $limit = 50, int $offset = 0): array
    {
        $column = $role === 'passageiro' ? 'passenger_id' : 'driver_id';
        
        $sql = "SELECT * FROM {$this->table} WHERE {$column} = :user_id";
        $params = [':user_id' => $userId];
        
        if (!empty($filters['status'])) {
            $sql .= " AND status = :status";
            $params[':status'] = $filters['status'];
        }
        
        if (!empty($filters['start_date'])) {
            $sql .= " AND created_at >= :start_date";
            $params[':start_date'] = $filters['start_date'];
        }
        
        if (!empty($filters['end_date'])) {
            $sql .= " AND created_at <= :end_date";
            $params[':end_date'] = $filters['end_date'];
        }
        
        if (!empty($filters['vehicle_type'])) {
            $sql .= " AND vehicle_type = :vehicle_type";
            $params[':vehicle_type'] = $filters['vehicle_type'];
        }
        
        $sql .= " AND deleted_at IS NULL ORDER BY created_at DESC LIMIT :limit OFFSET :offset";
        
        $stmt = $this->db->prepare($sql);
        foreach ($params as $key => $value) {
            $stmt->bindValue($key, $value);
        }
        $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
        $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
        $stmt->execute();
        
        $results = $stmt->fetchAll(PDO::FETCH_ASSOC);
        return array_map([$this, 'mapToModel'], $results);
    }
    
    public function getRideStats(string $driverId, string $period = 'week'): array
    {
        $interval = $period === 'month' ? 'INTERVAL 30 DAY' : 'INTERVAL 7 DAY';
        
        $sql = "
            SELECT 
                COUNT(CASE WHEN status = 'completed' THEN 1 END) as completed,
                COUNT(CASE WHEN status = 'cancelled' THEN 1 END) as cancelled,
                COALESCE(SUM(CASE WHEN status = 'completed' THEN final_price ELSE 0 END), 0) as earnings,
                COALESCE(AVG(CASE WHEN status = 'completed' THEN final_price END), 0) as avg_earnings,
                COALESCE(SUM(CASE WHEN status = 'completed' THEN final_distance ELSE 0 END), 0) as total_distance
            FROM {$this->table} 
            WHERE driver_id = :driver_id 
            AND created_at >= DATE_SUB(NOW(), {$interval})
            AND deleted_at IS NULL
        ";
        $stmt = $this->db->prepare($sql);
        $stmt->execute([':driver_id' => $driverId]);
        return $stmt->fetch(PDO::FETCH_ASSOC) ?: [];
    }
    
    public function findRidesByStatus(string $status, array $criteria = []): array
    {
        $criteria['status'] = $status;
        return $this->findAll($criteria);
    }
    
    public function countActiveRides(): int
    {
        $sql = "
            SELECT COUNT(*) FROM {$this->table} 
            WHERE status IN ('searching', 'confirmed', 'pending', 'in_progress')
            AND deleted_at IS NULL
        ";
        $stmt = $this->db->prepare($sql);
        $stmt->execute();
        return (int) $stmt->fetchColumn();
    }
}