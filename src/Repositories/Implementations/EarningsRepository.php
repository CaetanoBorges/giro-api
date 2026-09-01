<?php

namespace App\Repositories\Implementations;

use App\Repositories\Interfaces\EarningsRepositoryInterface;
use PDO;

class EarningsRepository extends BaseRepository implements EarningsRepositoryInterface
{
    protected function initialize(): void
    {
        $this->table = 'earnings';
        $this->modelClass = \stdClass::class;
        $this->fillable = [
            'id', 'driver_id', 'ride_id', 'amount', 'distance_km',
            'duration_minutes', 'week_start', 'month_start', 'created_at'
        ];
    }
    
    protected function mapToModel(array $data): object
    {
        return (object) $data;
    }
    
    protected function mapToDatabase(object $model): array
    {
        return (array) $model;
    }
    
    public function findByDriver(string $driverId, string $period = null): array
    {
        $sql = "SELECT * FROM {$this->table} WHERE driver_id = :driver_id";
        $params = [':driver_id' => $driverId];
        
        if ($period === 'week') {
            $sql .= " AND week_start = :period_start";
            $params[':period_start'] = date('Y-m-d', strtotime('monday this week'));
        } elseif ($period === 'month') {
            $sql .= " AND month_start = :period_start";
            $params[':period_start'] = date('Y-m-01');
        }
        
        $sql .= " ORDER BY created_at DESC";
        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }
    
    public function findByRideId(string $rideId): ?array
    {
        $sql = "SELECT * FROM {$this->table} WHERE ride_id = :ride_id";
        $stmt = $this->db->prepare($sql);
        $stmt->execute([':ride_id' => $rideId]);
        return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    }
    
    public function getWeeklySummary(string $driverId): array
    {
        $sql = "
            SELECT 
                COALESCE(SUM(amount), 0) as total,
                COUNT(*) as rides_count,
                COALESCE(AVG(amount), 0) as average,
                COALESCE(SUM(distance_km), 0) as total_distance,
                COALESCE(SUM(duration_minutes), 0) as total_duration,
                week_start as period_start
            FROM {$this->table} 
            WHERE driver_id = :driver_id 
            AND week_start = :week_start
        ";
        $stmt = $this->db->prepare($sql);
        $stmt->execute([
            ':driver_id' => $driverId,
            ':week_start' => date('Y-m-d', strtotime('monday this week'))
        ]);
        $result = $stmt->fetch(PDO::FETCH_ASSOC);
        return $result ?: [
            'total' => 0,
            'rides_count' => 0,
            'average' => 0,
            'total_distance' => 0,
            'total_duration' => 0,
            'period_start' => date('Y-m-d', strtotime('monday this week'))
        ];
    }
    
    public function getMonthlySummary(string $driverId): array
    {
        $sql = "
            SELECT 
                COALESCE(SUM(amount), 0) as total,
                COUNT(*) as rides_count,
                COALESCE(AVG(amount), 0) as average,
                COALESCE(SUM(distance_km), 0) as total_distance,
                COALESCE(SUM(duration_minutes), 0) as total_duration,
                month_start as period_start
            FROM {$this->table} 
            WHERE driver_id = :driver_id 
            AND month_start = :month_start
        ";
        $stmt = $this->db->prepare($sql);
        $stmt->execute([
            ':driver_id' => $driverId,
            ':month_start' => date('Y-m-01')
        ]);
        $result = $stmt->fetch(PDO::FETCH_ASSOC);
        return $result ?: [
            'total' => 0,
            'rides_count' => 0,
            'average' => 0,
            'total_distance' => 0,
            'total_duration' => 0,
            'period_start' => date('Y-m-01')
        ];
    }
    
    public function getSubscriptionPeriodSummary(string $driverId): array
    {
        $sql = "
            SELECT 
                COALESCE(SUM(e.amount), 0) as total,
                COUNT(e.id) as rides_count,
                COALESCE(AVG(e.amount), 0) as average
            FROM earnings e
            JOIN subscriptions s ON e.driver_id = s.user_id
            WHERE e.driver_id = :driver_id 
            AND e.created_at BETWEEN s.start_date AND COALESCE(s.end_date, NOW())
            AND s.active = 1
        ";
        $stmt = $this->db->prepare($sql);
        $stmt->execute([':driver_id' => $driverId]);
        $result = $stmt->fetch(PDO::FETCH_ASSOC);
        return $result ?: ['total' => 0, 'rides_count' => 0, 'average' => 0];
    }
    
    public function getCompletionRate(string $driverId): float
    {
        $sql = "
            SELECT 
                COUNT(CASE WHEN r.status = 'completed' THEN 1 END) as completed,
                COUNT(CASE WHEN r.status = 'cancelled' AND r.cancelled_by = 'motorista' THEN 1 END) as cancelled
            FROM rides r
            WHERE r.driver_id = :driver_id
            AND r.status IN ('completed', 'cancelled')
        ";
        $stmt = $this->db->prepare($sql);
        $stmt->execute([':driver_id' => $driverId]);
        $result = $stmt->fetch(PDO::FETCH_ASSOC);
        
        $total = ($result['completed'] ?? 0) + ($result['cancelled'] ?? 0);
        if ($total === 0) {
            return 0;
        }
        
        return round(($result['completed'] / $total) * 100, 2);
    }
    
    public function getRecentEarnings(string $driverId, int $limit = 5): array
    {
        $sql = "
            SELECT e.*, r.pickup, r.destination, r.created_at as ride_date
            FROM {$this->table} e
            JOIN rides r ON e.ride_id = r.id
            WHERE e.driver_id = :driver_id
            ORDER BY e.created_at DESC
            LIMIT :limit
        ";
        $stmt = $this->db->prepare($sql);
        $stmt->bindValue(':driver_id', $driverId);
        $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }
    
    public function getEarningsByPeriod(string $driverId, string $period): array
    {
        $sql = "
            SELECT 
                DATE_FORMAT(created_at, :date_format) as period,
                COALESCE(SUM(amount), 0) as total,
                COUNT(*) as rides_count
            FROM {$this->table} 
            WHERE driver_id = :driver_id 
            AND created_at >= :start_date
            GROUP BY period
            ORDER BY period ASC
        ";
        
        $dateFormat = $period === 'day' ? '%Y-%m-%d' : ($period === 'month' ? '%Y-%m' : '%Y-%m-%d');
        $startDate = $period === 'day' ? 'DATE_SUB(NOW(), INTERVAL 30 DAY)' : 
                    ($period === 'month' ? 'DATE_SUB(NOW(), INTERVAL 12 MONTH)' : 'DATE_SUB(NOW(), INTERVAL 7 DAY)');
        
        $stmt = $this->db->prepare($sql);
        $stmt->execute([
            ':driver_id' => $driverId,
            ':date_format' => $dateFormat,
            ':start_date' => $startDate
        ]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }
    
    public function getTotalEarnings(string $driverId): float
    {
        $sql = "SELECT COALESCE(SUM(amount), 0) as total FROM {$this->table} WHERE driver_id = :driver_id";
        $stmt = $this->db->prepare($sql);
        $stmt->execute([':driver_id' => $driverId]);
        return (float) $stmt->fetchColumn();
    }
    
    public function getEarningsStats(): array
    {
        $sql = "
            SELECT 
                COUNT(*) as total_earnings,
                SUM(amount) as total_amount,
                AVG(amount) as average_amount,
                MAX(amount) as max_amount,
                MIN(amount) as min_amount,
                COUNT(DISTINCT driver_id) as total_drivers
            FROM {$this->table}
        ";
        $stmt = $this->db->prepare($sql);
        $stmt->execute();
        return $stmt->fetch(PDO::FETCH_ASSOC) ?: [];
    }
    
    public function getTopEarningDrivers(int $limit = 10): array
    {
        $sql = "
            SELECT 
                u.id as driver_id,
                u.name as driver_name,
                COALESCE(SUM(e.amount), 0) as total_earnings,
                COUNT(e.id) as total_rides,
                COALESCE(AVG(e.amount), 0) as average_earnings,
                COALESCE(SUM(e.distance_km), 0) as total_distance
            FROM users u
            JOIN earnings e ON u.id = e.driver_id
            WHERE u.role = 'motorista'
            AND e.created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)
            GROUP BY u.id, u.name
            ORDER BY total_earnings DESC
            LIMIT :limit
        ";
        $stmt = $this->db->prepare($sql);
        $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }
}