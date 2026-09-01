<?php

namespace App\Repositories\Implementations;

use App\Repositories\Interfaces\VehicleRepositoryInterface;
use App\Models\Vehicle;
use PDO;

class VehicleRepository extends BaseRepository implements VehicleRepositoryInterface
{
    protected function initialize(): void
    {
        $this->table = 'vehicles';
        $this->modelClass = Vehicle::class;
        $this->fillable = [
            'id', 'user_id', 'marca', 'modelo', 'ano', 'matricula',
            'cor', 'categoria', 'lugares', 'seguro', 'licenca',
            'first_save_at', 'updated_at', 'created_at'
        ];
    }
    
    protected function mapToModel(array $data): object
    {
        $vehicle = new Vehicle();
        $vehicle->marca = $data['marca'];
        $vehicle->modelo = $data['modelo'];
        $vehicle->ano = $data['ano'];
        $vehicle->matricula = $data['matricula'];
        $vehicle->cor = $data['cor'];
        $vehicle->categoria = $data['categoria'];
        $vehicle->lugares = $data['lugares'];
        $vehicle->seguro = $data['seguro'];
        $vehicle->licenca = $data['licenca'];
        $vehicle->updatedAt = $data['updated_at'];
        
        // Verificar bloqueio
        if ($data['first_save_at']) {
            $vehicle->checkLockStatus(new \DateTime($data['first_save_at']));
        }
        
        return $vehicle;
    }
    
    protected function mapToDatabase(object $model): array
    {
        if (!$model instanceof Vehicle) {
            throw new \InvalidArgumentException('Model must be instance of Vehicle');
        }
        
        return [
            'id' => $model->id ?? $this->generateUuid(),
            'user_id' => $model->userId,
            'marca' => $model->marca,
            'modelo' => $model->modelo,
            'ano' => $model->ano,
            'matricula' => $model->matricula,
            'cor' => $model->cor,
            'categoria' => $model->categoria,
            'lugares' => $model->lugares,
            'seguro' => $model->seguro,
            'licenca' => $model->licenca,
            'first_save_at' => $model->firstSaveAt ?? null,
            'updated_at' => date('Y-m-d H:i:s')
        ];
    }
    
    public function findByDriver(string $driverId): ?Vehicle
    {
        $sql = "SELECT * FROM {$this->table} WHERE user_id = :user_id";
        $stmt = $this->db->prepare($sql);
        $stmt->execute([':user_id' => $driverId]);
        $data = $stmt->fetch(PDO::FETCH_ASSOC);
        return $data ? $this->mapToModel($data) : null;
    }
    
    public function findByPlate(string $plate): ?Vehicle
    {
        $sql = "SELECT * FROM {$this->table} WHERE matricula = :matricula";
        $stmt = $this->db->prepare($sql);
        $stmt->execute([':matricula' => $plate]);
        $data = $stmt->fetch(PDO::FETCH_ASSOC);
        return $data ? $this->mapToModel($data) : null;
    }
    
    public function findByCategory(string $category): array
    {
        $criteria = ['categoria' => $category];
        return $this->findAll($criteria);
    }
    
    public function createOrUpdate(string $driverId, array $data): Vehicle
    {
        $existing = $this->findByDriver($driverId);
        
        if ($existing) {
            // Verificar se está bloqueado para edição
            if ($this->isLockedForEdit($driverId)) {
                $lockedFields = $this->getLockedFields($driverId);
                foreach ($lockedFields as $field) {
                    if (isset($data[$field]) && $data[$field] !== $existing->$field) {
                        throw new \Exception("A nossa equipa vai verificar a alteração");
                    }
                }
            }
            
            return $this->update($existing->id, $data);
        }
        
        // Criar novo veículo
        $data['user_id'] = $driverId;
        $data['first_save_at'] = date('Y-m-d H:i:s');
        return $this->create($data);
    }
    
    public function isLockedForEdit(string $driverId): bool
    {
        $vehicle = $this->findByDriver($driverId);
        if (!$vehicle || !$vehicle->firstSaveAt) {
            return false;
        }
        
        $firstSave = new \DateTime($vehicle->firstSaveAt);
        $now = new \DateTime();
        $diff = $now->getTimestamp() - $firstSave->getTimestamp();
        
        return $diff >= 48 * 3600; // 48 horas
    }
    
    public function getLockedFields(string $driverId): array
    {
        $vehicle = $this->findByDriver($driverId);
        if (!$vehicle) {
            return [];
        }
        
        if (!$this->isLockedForEdit($driverId)) {
            return [];
        }
        
        // Campos bloqueados após 48h
        return ['marca', 'modelo', 'ano', 'matricula', 'categoria'];
    }
    
    public function getVehiclesPendingApproval(): array
    {
        // Veículos com alterações pendentes (implementação futura)
        $sql = "SELECT * FROM {$this->table} WHERE status = 'pending_approval'";
        $stmt = $this->db->prepare($sql);
        $stmt->execute();
        $results = $stmt->fetchAll(PDO::FETCH_ASSOC);
        return array_map([$this, 'mapToModel'], $results);
    }
    
    public function approveVehicleChanges(string $vehicleId): bool
    {
        $sql = "UPDATE {$this->table} SET status = 'approved' WHERE id = :id";
        $stmt = $this->db->prepare($sql);
        return $stmt->execute([':id' => $vehicleId]);
    }
    
    public function rejectVehicleChanges(string $vehicleId, string $reason): bool
    {
        $sql = "UPDATE {$this->table} SET status = 'rejected', rejection_reason = :reason WHERE id = :id";
        $stmt = $this->db->prepare($sql);
        return $stmt->execute([':id' => $vehicleId, ':reason' => $reason]);
    }
    
    public function countVehiclesByCategory(): array
    {
        $sql = "SELECT categoria, COUNT(*) as total FROM {$this->table} GROUP BY categoria";
        $stmt = $this->db->prepare($sql);
        $stmt->execute();
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }
    
    public function getVehicleWithDriver(string $vehicleId): ?array
    {
        $sql = "
            SELECT v.*, u.name as driver_name, u.phone as driver_phone, u.email as driver_email
            FROM {$this->table} v
            JOIN users u ON v.user_id = u.id
            WHERE v.id = :id
        ";
        $stmt = $this->db->prepare($sql);
        $stmt->execute([':id' => $vehicleId]);
        return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    }
}