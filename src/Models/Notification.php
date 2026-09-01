<?php

namespace App\Models;
use DateTime;
use JsonSerializable;


/**
 * Notification - Notificação
 */
class Notification extends BaseModel
{
    protected array $fillable = [
        'id',
        'userId',
        'type',
        'title',
        'message',
        'read',
        'createdAt'
    ];

    public ?string $id;
    public ?string $userId;
    public ?string $type;
    public ?string $title;
    public ?string $message;
    public bool $read = false;
    public ?string $createdAt;

    private array $validTypes = [
        'ride_confirmed', 'ride_cancelled', 'payment', 'urgente', 'hotroute'
    ];

    public function __construct(array $data = [])
    {
        $this->id = $data['id'] ?? $this->generateUuid();
        $this->userId = $data['userId'] ?? null;
        $this->type = $data['type'] ?? null;
        $this->title = $data['title'] ?? null;
        $this->message = $data['message'] ?? null;
        $this->read = $data['read'] ?? false;
        $this->createdAt = $data['createdAt'] ?? date('Y-m-d\TH:i:s.000\Z');
    }

    private function generateUuid(): string
    {
        return sprintf('%04x%04x-%04x-%04x-%04x-%04x%04x%04x',
            mt_rand(0, 0xffff), mt_rand(0, 0xffff),
            mt_rand(0, 0xffff),
            mt_rand(0, 0x0fff) | 0x4000,
            mt_rand(0, 0x3fff) | 0x8000,
            mt_rand(0, 0xffff), mt_rand(0, 0xffff), mt_rand(0, 0xffff)
        );
    }

    public function validate(): array
    {
        $errors = [];
        if (empty($this->userId)) {
            $errors['userId'] = 'UserId é obrigatório';
        }
        if (empty($this->type) || !in_array($this->type, $this->validTypes)) {
            $errors['type'] = 'Tipo de notificação inválido';
        }
        if (empty($this->title)) {
            $errors['title'] = 'Título é obrigatório';
        }
        if (empty($this->message)) {
            $errors['message'] = 'Mensagem é obrigatória';
        }
        return $errors;
    }

    public function markAsRead(): void
    {
        $this->read = true;
    }
}
