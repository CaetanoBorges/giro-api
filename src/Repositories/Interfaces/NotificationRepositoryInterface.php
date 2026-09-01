<?php

namespace App\Repositories\Interfaces;

use App\Models\Notification;

interface NotificationRepositoryInterface extends BaseRepositoryInterface
{
    public function findByUser(string $userId, bool $onlyUnread = false): array;
    public function findUnreadByUser(string $userId): array;
    public function markAsRead(string $notificationId): bool;
    public function markAllAsRead(string $userId): bool;
    public function createForUser(string $userId, string $type, string $title, string $message, array $metadata = null): Notification;
    public function createForMultipleUsers(array $userIds, string $type, string $title, string $message, array $metadata = null): array;
    public function deleteReadByUser(string $userId): bool;
    public function countUnread(string $userId): int;
    public function getNotificationsByType(string $userId, string $type): array;
    public function getRecentNotifications(string $userId, int $limit = 20): array;
}