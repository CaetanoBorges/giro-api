<?php

namespace App\Repositories\Interfaces;

use App\Models\Subscription;

interface SubscriptionRepositoryInterface extends BaseRepositoryInterface
{
    public function findByDriver(string $driverId): ?Subscription;
    public function findActiveSubscriptions(): array;
    public function findExpiredSubscriptions(): array;
    public function findExpiringSoon(int $days = 7): array;
    public function createOrUpdate(string $driverId, array $data): Subscription;
    public function activateSubscription(string $subscriptionId): Subscription;
    public function deactivateSubscription(string $subscriptionId): Subscription;
    public function renewSubscription(string $driverId, int $months = 1): Subscription;
    public function isSubscriptionActive(string $driverId): bool;
    public function getSubscriptionStats(): array;
    public function getSubscriptionHistory(string $driverId): array;
}