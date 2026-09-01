<?php

namespace App\Controllers;

use App\Repositories\Interfaces\NotificationRepositoryInterface;

/**
 * Controlador de Notificações
 */
class NotificationController extends BaseController
{
    private NotificationRepositoryInterface $notificationRepository;

    protected function initialize(): void
    {
        $this->notificationRepository = $this->container->notification();
    }

    public function getNotifications(array $params): void
    {
        $user = $this->requireAuth();

        $onlyUnread = isset($params['unread']) && $params['unread'] === 'true';
        $limit = (int) ($params['limit'] ?? 50);
        $offset = (int) ($params['offset'] ?? 0);

        $notifications = $this->notificationRepository->findByUser($user->id, $onlyUnread);
        $total = $this->notificationRepository->count(['user_id' => $user->id]);
        $unread = $this->notificationRepository->countUnread($user->id);

        $paginated = array_slice($notifications, $offset, $limit);

        $this->successResponse([
            'notifications' => $paginated,
            'total' => $total,
            'unread' => $unread,
            'limit' => $limit,
            'offset' => $offset
        ]);
    }

    public function markAsRead(string $id): void
    {
        $user = $this->requireAuth();

        $notification = $this->notificationRepository->find($id);

        if (!$notification) {
            $this->errorResponse('Notificação não encontrada', 404);
        }

        if ($notification->userId !== $user->id) {
            $this->errorResponse('Acesso negado', 403);
        }

        $this->notificationRepository->markAsRead($id);

        $this->successResponse(['message' => 'Notificação marcada como lida']);
    }

    public function markAllAsRead(): void
    {
        $user = $this->requireAuth();

        $this->notificationRepository->markAllAsRead($user->id);

        $this->successResponse(['message' => 'Todas as notificações marcadas como lidas']);
    }

    public function deleteReadNotifications(): void
    {
        $user = $this->requireAuth();

        $this->notificationRepository->deleteReadByUser($user->id);

        http_response_code(204);
        exit;
    }

    public function getUnreadCount(): void
    {
        $user = $this->requireAuth();

        $count = $this->notificationRepository->countUnread($user->id);

        $this->successResponse(['count' => $count]);
    }
}
