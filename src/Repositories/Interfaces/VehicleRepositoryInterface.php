<?php

namespace App\Repositories\Interfaces;

use App\Models\Vehicle;

interface VehicleRepositoryInterface extends BaseRepositoryInterface
{
    public function findByDriver(string $driverId): ?Vehicle;
    public function findByPlate(string $plate): ?Vehicle;
    public function findByCategory(string $category): array;
    public function createOrUpdate(string $driverId, array $data): Vehicle;
    public function isLockedForEdit(string $driverId): bool;
    public function getLockedFields(string $driverId): array;
    public function getVehiclesPendingApproval(): array;
    public function approveVehicleChanges(string $vehicleId): bool;
    public function rejectVehicleChanges(string $vehicleId, string $reason): bool;
    public function countVehiclesByCategory(): array;
    public function getVehicleWithDriver(string $vehicleId): ?array;
}