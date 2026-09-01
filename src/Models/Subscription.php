<?php

namespace App\Models;
use DateTime;
use JsonSerializable;


/**
 * Subscription - Subscrição do motorista
 */
class Subscription extends BaseModel
{
    protected array $fillable = [
        'id',
        'active',
        'start',
        'end',
        'plan'
    ];

    public ?string $id;
    public bool $active = false;
    public ?string $start;
    public ?string $end;
    public ?string $plan;

    private array $validPlans = ['basic', 'premium', 'enterprise'];

    public function __construct(array $data = [])
    {
        $this->id = $data['id'] ?? null;
        $this->active = $data['active'] ?? false;
        $this->start = $data['start'] ?? null;
        $this->end = $data['end'] ?? null;
        $this->plan = $data['plan'] ?? null;
    }

    public function validate(): array
    {
        $errors = [];
        if ($this->plan && !in_array($this->plan, $this->validPlans)) {
            $errors['plan'] = 'Plano inválido';
        }
        return $errors;
    }

    public function isActive(): bool
    {
        if (!$this->active) return false;
        if (!$this->end) return true;
        $end = new DateTime($this->end);
        $now = new DateTime();
        return $now <= $end;
    }

    public function getDaysRemaining(): int
    {
        if (!$this->end) return -1;
        $end = new DateTime($this->end);
        $now = new DateTime();
        $diff = $end->getTimestamp() - $now->getTimestamp();
        return max(0, floor($diff / 86400));
    }
}
