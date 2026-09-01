<?php

namespace App\Models;
use DateTime;
use JsonSerializable;


/**
 * DriverRideHistory - Histórico do motorista
 */
class DriverRideHistory extends BaseModel
{
    protected array $fillable = [
        'id',
        'createdAt',
        'status',
        'rota',
        'passenger',
        'routeSummary',
        'estimatedDistance',
        'earnings',
        'earningsRaw',
        'duration',
        'cancelReason'
    ];

    public ?string $id;
    public ?string $createdAt;
    public string $status;
    public bool $rota = true;
    public ?Passenger $passenger;
    public ?string $routeSummary;
    public ?string $estimatedDistance;
    public ?string $earnings;
    public ?float $earningsRaw;
    public ?string $duration;
    public ?string $cancelReason;

    public function __construct(array $data = [])
    {
        $this->id = $data['id'] ?? null;
        $this->createdAt = $data['createdAt'] ?? date('Y-m-d\TH:i:s.000\Z');
        $this->status = $data['status'] ?? 'completed';
        $this->rota = $data['rota'] ?? true;
        $this->passenger = isset($data['passenger']) ? new Passenger($data['passenger']) : null;
        $this->routeSummary = $data['routeSummary'] ?? null;
        $this->estimatedDistance = $data['estimatedDistance'] ?? null;
        $this->earnings = $data['earnings'] ?? null;
        $this->earningsRaw = $data['earningsRaw'] ?? null;
        $this->duration = $data['duration'] ?? null;
        $this->cancelReason = $data['cancelReason'] ?? null;
    }

    public function isCompleted(): bool
    {
        return $this->status === 'completed';
    }

    public function getEarningsDisplay(): string
    {
        return $this->earnings ?? 'Kz 0,00';
    }
}
