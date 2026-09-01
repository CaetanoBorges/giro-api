<?php

namespace App\Repositories\Implementations;

use App\Repositories\Interfaces\NotificationRepositoryInterface;
use App\Models\Notification;
use PDO;

class NotificationRepository extends BaseRepository implements NotificationRepositoryInterface
{
    protected function initialize(): void
    {
        $this->table = 'notifications';
        $this->modelClass = Notification::class;
        $this->fillable = [
            'id', 'user_id', 'type', 'title', 'message', 
            'is_read', 'read_at', 'action_url', 'metadata', 'created_at'
        ];
    }
    
    protected function mapToModel(array $data): object
    {
        $notification = new Notification();
        $notification->id = $data['id'];
        $notification->userId = $data['user_id'];
        $notification->type = $data['type'];
        $notification->title = $data['title'];
        $notification->message = $data['message'];
        $notification->read = (bool) $data['is_read'];
        $notification->createdAt = $data['created_at'];
        return $notification;
    }
    
    protected function mapToDatabase(object $model): array
    {
        if (!$model instanceof Notification) {
            throw new \InvalidArgumentException('Model must be instance of Notification');
        }
        
        return [
            'id' => $model->id ?? $this->generateUuid(),
            'user_id' => $model->userId,
            'type' => $model->type,
            'title' => $model->title,
            'message' => $model->message,
            'is_read' => $model->read ? 1 : 0,
            'read_at' => $model->read ? date('Y-m-d H:i:s') : null,
            'created_at' => $model->createdAt ?? date('Y-m-d H:i:s')
        ];
    }
    
    public function findByUser(string $userId, bool $onlyUnread = false): array
    {
        $criteria = ['user_id' => $userId];
        if ($onlyUnread) {
            $criteria['is_read'] = 0;
        }
        return $this->findAll($criteria, ['created_at' => 'DESC']);
    }
    
    public function findUnreadByUser(string $userId): array
    {
        return $this->findByUser($userId, true);
    }
    
    public function markAsRead(string $notificationId): bool
    {
        $sql = "UPDATE {$this->table} SET is_read = 1, read_at = NOW() WHERE id = :id";
        $stmt = $this->db->prepare($sql);
        return $stmt->execute([':id' => $notificationId]);
    }
    
    public function markAllAsRead(string $userId): bool
    {
        $sql = "UPDATE {$this->table} SET is_read = 1, read_at = NOW() WHERE user_id = :user_id AND is_read = 0";
        $stmt = $this->db->prepare($sql);
        return $stmt->execute([':user_id' => $userId]);
    }
    
    public function createForUser(string $userId, string $type, string $title, string $message, array $metadata = null): Notification
    {
        $data = [
            'user_id' => $userId,
            'type' => $type,
            'title' => $title,
            'message' => $message,
            'metadata' => $metadata ? json_encode($metadata) : null
        ];
        return $this->create($data);
    }
    
    public function createForMultipleUsers(array $userIds, string $type, string $title, string $message, array $metadata = null): array
    {
        $notifications = [];
        
        $this->beginTransaction();
        try {
            foreach ($userIds as $userId) {
                $notifications[] = $this->createForUser($userId, $type, $title, $message, $metadata);
            }
            $this->commitTransaction();
        } catch (\Exception $e) {
            $this->rollbackTransaction();
            throw $e;
        }
        
        return $notifications;
    }
    
    public function deleteReadByUser(string $userId): bool
    {
        $sql = "DELETE FROM {$this->table} WHERE user_id = :user_id AND is_read = 1";
        $stmt = $this->db->prepare($sql);
        return $stmt->execute([':user_id' => $userId]);
    }
    
    public function countUnread(string $userId): int
    {
        $sql = "SELECT COUNT(*) FROM {$this->table} WHERE user_id = :user_id AND is_read = 0";
        $stmt = $this->db->prepare($sql);
        $stmt->execute([':user_id' => $userId]);
        return (int) $stmt->fetchColumn();
    }
    
    public function getNotificationsByType(string $userId, string $type): array
    {
        $criteria = ['user_id' => $userId, 'type' => $type];
        return $this->findAll($criteria, ['created_at' => 'DESC']);
    }
    
    public function getRecentNotifications(string $userId, int $limit = 20): array
    {
        $sql = "
            SELECT * FROM {$this->table} 
            WHERE user_id = :user_id 
            ORDER BY created_at DESC 
            LIMIT :limit
        ";
        $stmt = $this->db->prepare($sql);
        $stmt->bindValue(':user_id', $userId);
        $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
        $stmt->execute();
        $results = $stmt->fetchAll(PDO::FETCH_ASSOC);
        return array_map([$this, 'mapToModel'], $results);
    }
}