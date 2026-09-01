<?php

namespace App\Repositories\Implementations;

use App\Repositories\Interfaces\SubscriptionRepositoryInterface;
use App\Models\Subscription;
use PDO;

class SubscriptionRepository extends BaseRepository implements SubscriptionRepositoryInterface
{
    protected function initialize(): void
    {
        $this->table = 'subscriptions';
        $this->modelClass = Subscription::class;
        $this->fillable = [
            'id', 'user_id', 'active', 'start_date', 'end_date', 'plan', 'created_at', 'updated_at'
        ];
    }
    
    protected function mapToModel(array $data): object
    {
        $subscription = new Subscription();
        $subscription->id = $data['id'];
        $subscription->active = (bool) $data['active'];
        $subscription->start = $data['start_date'];
        $subscription->end = $data['end_date'];
        $subscription->plan = $data['plan'];
        return $subscription;
    }
    
    protected function mapToDatabase(object $model): array
    {
        if (!$model instanceof Subscription) {
            throw new \InvalidArgumentException('Model must be instance of Subscription');
        }
        
        return [
            'id' => $model->id ?? $this->generateUuid(),
            'user_id' => $model->userId,
            'active' => $model->active ? 1 : 0,
            'start_date' => $model->start,
            'end_date' => $model->end,
            'plan' => $model->plan,
            'updated_at' => date('Y-m-d H:i:s')
        ];
    }
    
    public function findByDriver(string $driverId): ?Subscription
    {
        $sql = "SELECT * FROM {$this->table} WHERE user_id = :user_id";
        $stmt = $this->db->prepare($sql);
        $stmt->execute([':user_id' => $driverId]);
        $data = $stmt->fetch(PDO::FETCH_ASSOC);
        return $data ? $this->mapToModel($data) : null;
    }
    
    public function findActiveSubscriptions(): array
    {
        $sql = "
            SELECT * FROM {$this->table} 
            WHERE active = 1 AND end_date > NOW()
            ORDER BY end_date ASC
        ";
        $stmt = $this->db->prepare($sql);
        $stmt->execute();
        $results = $stmt->fetchAll(PDO::FETCH_ASSOC);
        return array_map([$this, 'mapToModel'], $results);
    }
    
    public function findExpiredSubscriptions(): array
    {
        $sql = "
            SELECT * FROM {$this->table} 
            WHERE active = 1 AND end_date <= NOW()
        ";
        $stmt = $this->db->prepare($sql);
        $stmt->execute();
        $results = $stmt->fetchAll(PDO::FETCH_ASSOC);
        return array_map([$this, 'mapToModel'], $results);
    }
    
    public function findExpiringSoon(int $days = 7): array
    {
        $sql = "
            SELECT * FROM {$this->table} 
            WHERE active = 1 
            AND end_date BETWEEN NOW() AND DATE_ADD(NOW(), INTERVAL :days DAY)
            ORDER BY end_date ASC
        ";
        $stmt = $this->db->prepare($sql);
        $stmt->bindValue(':days', $days, PDO::PARAM_INT);
        $stmt->execute();
        $results = $stmt->fetchAll(PDO::FETCH_ASSOC);
        return array_map([$this, 'mapToModel'], $results);
    }
    
    public function createOrUpdate(string $driverId, array $data): Subscription
    {
        $existing = $this->findByDriver($driverId);
        
        if ($existing) {
            return $this->update($existing->id, $data);
        }
        
        $data['user_id'] = $driverId;
        return $this->create($data);
    }
    
    public function activateSubscription(string $subscriptionId): Subscription
    {
        $subscription = $this->find($subscriptionId);
        if (!$subscription) {
            throw new \Exception("Subscrição não encontrada");
        }
        
        // Se não tiver data de início, define como agora
        if (!$subscription->start) {
            $subscription->start = date('Y-m-d H:i:s');
        }
        
        // Se não tiver data de fim, define para 1 mês
        if (!$subscription->end) {
            $subscription->end = date('Y-m-d H:i:s', strtotime('+1 month'));
        }
        
        return $this->update($subscriptionId, [
            'active' => true,
            'start_date' => $subscription->start,
            'end_date' => $subscription->end
        ]);
    }
    
    public function deactivateSubscription(string $subscriptionId): Subscription
    {
        return $this->update($subscriptionId, ['active' => false]);
    }
    
    public function renewSubscription(string $driverId, int $months = 1): Subscription
    {
        $subscription = $this->findByDriver($driverId);
        
        if (!$subscription) {
            $subscription = $this->create([
                'user_id' => $driverId,
                'plan' => 'basic'
            ]);
        }
        
        $newEndDate = $subscription->end && strtotime($subscription->end) > time() ?
            date('Y-m-d H:i:s', strtotime($subscription->end . " +{$months} months")) :
            date('Y-m-d H:i:s', strtotime("+{$months} months"));
        
        return $this->update($subscription->id, [
            'active' => true,
            'start_date' => $subscription->start ?? date('Y-m-d H:i:s'),
            'end_date' => $newEndDate
        ]);
    }
    
    public function isSubscriptionActive(string $driverId): bool
    {
        $subscription = $this->findByDriver($driverId);
        if (!$subscription) {
            return false;
        }
        return $subscription->isActive();
    }
    
    public function getSubscriptionStats(): array
    {
        $sql = "
            SELECT 
                COUNT(*) as total,
                SUM(CASE WHEN active = 1 AND end_date > NOW() THEN 1 ELSE 0 END) as active,
                SUM(CASE WHEN active = 1 AND end_date <= NOW() THEN 1 ELSE 0 END) as expired,
                SUM(CASE WHEN active = 0 THEN 1 ELSE 0 END) as inactive,
                plan,
                COUNT(*) as count_by_plan
            FROM {$this->table}
            GROUP BY plan WITH ROLLUP
        ";
        $stmt = $this->db->prepare($sql);
        $stmt->execute();
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }
    
    public function getSubscriptionHistory(string $driverId): array
    {
        // Apenas retorna a subscrição atual, histórico seria em outra tabela
        $subscription = $this->findByDriver($driverId);
        return $subscription ? [$subscription] : [];
    }
}