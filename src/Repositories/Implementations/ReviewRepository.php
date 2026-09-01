<?php

namespace App\Repositories\Implementations;

use App\Repositories\Interfaces\ReviewRepositoryInterface;
use App\Models\Review;
use PDO;

class ReviewRepository extends BaseRepository implements ReviewRepositoryInterface
{
    protected function initialize(): void
    {
        $this->table = 'reviews';
        $this->modelClass = Review::class;
        $this->fillable = [
            'id', 'ride_id', 'author_id', 'author_role', 'reviewed_id',
            'rating', 'tags', 'comment', 'created_at'
        ];
    }
    
    protected function mapToModel(array $data): object
    {
        $review = new Review();
        $review->rideId = $data['ride_id'];
        $review->authorId = $data['author_id'];
        $review->authorRole = $data['author_role'];
        $review->reviewedId = $data['reviewed_id'];
        $review->rating = (int) $data['rating'];
        $review->tags = json_decode($data['tags'] ?? '[]', true);
        $review->comment = $data['comment'];
        $review->createdAt = $data['created_at'];
        return $review;
    }
    
    protected function mapToDatabase(object $model): array
    {
        if (!$model instanceof Review) {
            throw new \InvalidArgumentException('Model must be instance of Review');
        }
        
        return [
            'id' => $model->id ?? $this->generateUuid(),
            'ride_id' => $model->rideId,
            'author_id' => $model->authorId,
            'author_role' => $model->authorRole,
            'reviewed_id' => $model->reviewedId,
            'rating' => $model->rating,
            'tags' => json_encode($model->tags),
            'comment' => $model->comment,
            'created_at' => date('Y-m-d H:i:s')
        ];
    }
    
    public function findByRideId(string $rideId): ?Review
    {
        $sql = "SELECT * FROM {$this->table} WHERE ride_id = :ride_id";
        $stmt = $this->db->prepare($sql);
        $stmt->execute([':ride_id' => $rideId]);
        $data = $stmt->fetch(PDO::FETCH_ASSOC);
        return $data ? $this->mapToModel($data) : null;
    }
    
    public function findByAuthor(string $authorId): array
    {
        $criteria = ['author_id' => $authorId];
        return $this->findAll($criteria, ['created_at' => 'DESC']);
    }
    
    public function findByReviewed(string $reviewedId): array
    {
        $criteria = ['reviewed_id' => $reviewedId];
        return $this->findAll($criteria, ['created_at' => 'DESC']);
    }
    
    public function findByRideAndAuthor(string $rideId, string $authorId): ?Review
    {
        $sql = "SELECT * FROM {$this->table} WHERE ride_id = :ride_id AND author_id = :author_id";
        $stmt = $this->db->prepare($sql);
        $stmt->execute([':ride_id' => $rideId, ':author_id' => $authorId]);
        $data = $stmt->fetch(PDO::FETCH_ASSOC);
        return $data ? $this->mapToModel($data) : null;
    }
    
    public function getDriverRatings(string $driverId): array
    {
        $sql = "
            SELECT 
                rating,
                COUNT(*) as count,
                ROUND(AVG(rating), 2) as average,
                tags,
                comment,
                created_at
            FROM {$this->table} 
            WHERE reviewed_id = :driver_id AND author_role = 'passageiro'
            GROUP BY rating, tags, comment, created_at
            ORDER BY created_at DESC
        ";
        $stmt = $this->db->prepare($sql);
        $stmt->execute([':driver_id' => $driverId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }
    
    public function getPassengerRatings(string $passengerId): array
    {
        $sql = "
            SELECT 
                rating,
                COUNT(*) as count,
                ROUND(AVG(rating), 2) as average,
                tags,
                comment,
                created_at
            FROM {$this->table} 
            WHERE reviewed_id = :passenger_id AND author_role = 'motorista'
            GROUP BY rating, tags, comment, created_at
            ORDER BY created_at DESC
        ";
        $stmt = $this->db->prepare($sql);
        $stmt->execute([':passenger_id' => $passengerId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }
    
    public function getAverageRating(string $userId, string $role): float
    {
        $reviewedColumn = $role === 'motorista' ? 'driver_id' : 'passenger_id';
        $sql = "
            SELECT COALESCE(AVG(r.rating), 0) as average
            FROM {$this->table} r
            JOIN rides ride ON r.ride_id = ride.id
            WHERE ride.{$reviewedColumn} = :user_id
            AND r.author_role != :role
        ";
        $stmt = $this->db->prepare($sql);
        $stmt->execute([':user_id' => $userId, ':role' => $role]);
        return (float) $stmt->fetchColumn();
    }
    
    public function getRatingDistribution(string $userId, string $role): array
    {
        $reviewedColumn = $role === 'motorista' ? 'driver_id' : 'passenger_id';
        $sql = "
            SELECT 
                r.rating,
                COUNT(*) as count
            FROM {$this->table} r
            JOIN rides ride ON r.ride_id = ride.id
            WHERE ride.{$reviewedColumn} = :user_id
            AND r.author_role != :role
            GROUP BY r.rating
            ORDER BY r.rating DESC
        ";
        $stmt = $this->db->prepare($sql);
        $stmt->execute([':user_id' => $userId, ':role' => $role]);
        $results = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        $distribution = [];
        for ($i = 5; $i >= 1; $i--) {
            $distribution[$i] = 0;
        }
        
        foreach ($results as $row) {
            $distribution[(int) $row['rating']] = (int) $row['count'];
        }
        
        return $distribution;
    }
    
    public function getRecentReviews(string $userId, string $role, int $limit = 10): array
    {
        $reviewedColumn = $role === 'motorista' ? 'driver_id' : 'passenger_id';
        $sql = "
            SELECT r.*, u.name as author_name
            FROM {$this->table} r
            JOIN rides ride ON r.ride_id = ride.id
            JOIN users u ON r.author_id = u.id
            WHERE ride.{$reviewedColumn} = :user_id
            AND r.author_role != :role
            ORDER BY r.created_at DESC
            LIMIT :limit
        ";
        $stmt = $this->db->prepare($sql);
        $stmt->bindValue(':user_id', $userId);
        $stmt->bindValue(':role', $role);
        $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }
    
    public function hasUserReviewedRide(string $rideId, string $authorId): bool
    {
        $sql = "SELECT COUNT(*) FROM {$this->table} WHERE ride_id = :ride_id AND author_id = :author_id";
        $stmt = $this->db->prepare($sql);
        $stmt->execute([':ride_id' => $rideId, ':author_id' => $authorId]);
        return (int) $stmt->fetchColumn() > 0;
    }
    
    public function canReviewRide(string $rideId, string $userId, string $role): bool
    {
        // Verificar se a corrida existe e está concluída
        $sql = "
            SELECT id, passenger_id, driver_id, status 
            FROM rides 
            WHERE id = :ride_id AND status = 'completed'
        ";
        $stmt = $this->db->prepare($sql);
        $stmt->execute([':ride_id' => $rideId]);
        $ride = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if (!$ride) {
            return false;
        }
        
        // Verificar se o usuário participou da corrida
        $column = $role === 'passageiro' ? 'passenger_id' : 'driver_id';
        if ($ride[$column] !== $userId) {
            return false;
        }
        
        // Verificar se já avaliou
        if ($this->hasUserReviewedRide($rideId, $userId)) {
            return false;
        }
        
        return true;
    }
    
    public function getReviewStats(): array
    {
        $sql = "
            SELECT 
                COUNT(*) as total_reviews,
                ROUND(AVG(rating), 2) as average_rating,
                COUNT(DISTINCT reviewed_id) as unique_reviewed,
                COUNT(DISTINCT author_id) as unique_authors,
                MIN(created_at) as first_review,
                MAX(created_at) as last_review
            FROM {$this->table}
        ";
        $stmt = $this->db->prepare($sql);
        $stmt->execute();
        return $stmt->fetch(PDO::FETCH_ASSOC) ?: [];
    }
}