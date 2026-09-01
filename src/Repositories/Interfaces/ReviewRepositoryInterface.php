<?php

namespace App\Repositories\Interfaces;

use App\Models\Review;

interface ReviewRepositoryInterface extends BaseRepositoryInterface
{
    public function findByRideId(string $rideId): ?Review;
    public function findByAuthor(string $authorId): array;
    public function findByReviewed(string $reviewedId): array;
    public function findByRideAndAuthor(string $rideId, string $authorId): ?Review;
    public function getDriverRatings(string $driverId): array;
    public function getPassengerRatings(string $passengerId): array;
    public function getAverageRating(string $userId, string $role): float;
    public function getRatingDistribution(string $userId, string $role): array;
    public function getRecentReviews(string $userId, string $role, int $limit = 10): array;
    public function hasUserReviewedRide(string $rideId, string $authorId): bool;
    public function canReviewRide(string $rideId, string $userId, string $role): bool;
    public function getReviewStats(): array;
}