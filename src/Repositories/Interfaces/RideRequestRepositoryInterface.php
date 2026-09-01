<?php

namespace App\Repositories\Interfaces;

use App\Models\RideRequest;

interface RideRequestRepositoryInterface extends BaseRepositoryInterface
{
    public function findByRideId(string $rideId): ?RideRequest;
    public function findByDriverId(string $driverId, string $status = null): array;
    public function findPendingRequests(): array;
    public function findExpiredRequests(): array;
    public function findAvailableForDriver(string $driverId, float $lat, float $lng, float $radius = 5): array;
    public function acceptRequest(string $requestId, string $driverId): RideRequest;
    public function rejectRequest(string $requestId, string $driverId): RideRequest;
    public function expireRequest(string $requestId): RideRequest;
    public function getNextRequestForDriver(string $driverId): ?RideRequest;
    public function countPendingRequests(): int;
    public function getRequestStats(string $driverId): array;
}