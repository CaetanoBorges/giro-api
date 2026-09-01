<?php

namespace App\Repositories\Interfaces;

use App\Models\EarningsSummary;

interface EarningsRepositoryInterface extends BaseRepositoryInterface
{
    public function findByDriver(string $driverId, string $period = null): array;
    public function findByRideId(string $rideId): ?array;
    public function getWeeklySummary(string $driverId): array;
    public function getMonthlySummary(string $driverId): array;
    public function getSubscriptionPeriodSummary(string $driverId): array;
    public function getCompletionRate(string $driverId): float;
    public function getRecentEarnings(string $driverId, int $limit = 5): array;
    public function getEarningsByPeriod(string $driverId, string $period): array;
    public function getTotalEarnings(string $driverId): float;
    public function getEarningsStats(): array;
    public function getTopEarningDrivers(int $limit = 10): array;
}