<?php

namespace App\Repositories\Interfaces;

use App\Models\Ride;

interface RideRepositoryInterface extends BaseRepositoryInterface
{
    public function findByPassenger(string $passengerId, array $filters = []): array;
    public function findByDriver(string $driverId, array $filters = []): array;
    public function findActiveByPassenger(string $passengerId): ?Ride;
    public function findActiveByDriver(string $driverId): ?Ride;
    public function findScheduledByPassenger(string $passengerId): array;
    public function findScheduledByDriver(string $driverId): array;
    public function findCompletedByPassenger(string $passengerId, int $limit = 50, int $offset = 0): array;
    public function findCompletedByDriver(string $driverId, int $limit = 50, int $offset = 0): array;
    public function findPendingScheduled(): array;
    public function findSearchingRides(): array;
    public function updateStatus(string $rideId, string $status): Ride;
    public function assignDriver(string $rideId, string $driverId): Ride;
    public function cancelRide(string $rideId, string $cancelledBy, string $reason, ?string $reasonDetail = null): Ride;
    public function completeRide(string $rideId, float $finalPrice, float $finalDistance, string $finalDuration): Ride;
    public function getRideHistory(string $userId, string $role, array $filters = [], int $limit = 50, int $offset = 0): array;
    public function getRideStats(string $driverId, string $period = 'week'): array;
    public function findRidesByStatus(string $status, array $criteria = []): array;
    public function countActiveRides(): int;
}