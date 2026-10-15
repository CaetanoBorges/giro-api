<?php

namespace App\Repositories\Interfaces;

use App\Models\Session;

interface UserRepositoryInterface extends BaseRepositoryInterface
{
    public function findByEmail(string $email): ?Session;
    public function findByPhone(string $phone): ?Session;
    public function findByDocumentId(string $scanId): ?Session;
    public function findByRole(string $role, array $criteria = []): array;
    public function getDriversWithActiveSubscription(): array;
    public function getPassengersWithRideHistory(int $limit = 10): array;
    public function updateEmail(string $userId, string $newEmail): Session;
    public function updatePhone(string $userId, string $newPhone): Session;
    public function verifyEmail(string $userId, string $codigo): bool;
    public function verifyPhone(string $userId, string $codigo): bool;
    public function sendCodeEmail(string $userId): bool;
    public function sendCodePhone(string $userId): bool;
    public function getDriverStats(string $driverId): array;
    public function getPassengerStats(string $passengerId): array;
    public function searchUsers(string $query, array $filters = []): array;
    public function createUser(array $data): ?Session;
}