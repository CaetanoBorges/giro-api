<?php

namespace App\Models;
use DateTime;
use JsonSerializable;


/**
 * DriverRide - Corrida ativa do lado do motorista
 */
class DriverRide extends BaseModel
{
    protected array $fillable = [
        'id',
        'createdAt',
        'status',
        'rota',
        'passenger',
        'pickup',
        'pickupCoord',
        'destination',
        'destinationCoord',
        'routeSummary',
        'estimatedDistance',
        'estimatedDistanceRaw',
        'price',
        'priceRaw',
        'distPickup',
        'duration',
        'cancelReason'
    ];

    public ?string $id;
    public ?string $createdAt;
    public string $status = 'pending_pickup';
    public bool $rota = true;
    public ?Passenger $passenger;
    public ?string $pickup;
    public ?array $pickupCoord;
    public ?string $destination;
    public ?array $destinationCoord;
    public ?string $routeSummary;
    public ?string $estimatedDistance;
    public ?float $estimatedDistanceRaw;
    public ?string $price;
    public ?float $priceRaw;
    public ?string $distPickup;
    public ?string $duration;
    public ?string $cancelReason;

    private array $validStatus = [
        'pending_pickup', 'in_progress', 'completed', 'cancelled', 'confirmed'
    ];

    public function __construct(array $data = [])
    {
        $this->id = $data['id'] ?? null;
        $this->createdAt = $data['createdAt'] ?? date('Y-m-d\TH:i:s.000\Z');
        $this->status = $data['status'] ?? 'pending_pickup';
        $this->rota = $data['rota'] ?? true;
        $this->passenger = isset($data['passenger']) ? new Passenger($data['passenger']) : null;
        $this->pickup = $data['pickup'] ?? null;
        $this->pickupCoord = $data['pickupCoord'] ?? null;
        $this->destination = $data['destination'] ?? null;
        $this->destinationCoord = $data['destinationCoord'] ?? null;
        $this->routeSummary = $data['routeSummary'] ?? null;
        $this->estimatedDistance = $data['estimatedDistance'] ?? null;
        $this->estimatedDistanceRaw = $data['estimatedDistanceRaw'] ?? null;
        $this->price = $data['price'] ?? null;
        $this->priceRaw = $data['priceRaw'] ?? null;
        $this->distPickup = $data['distPickup'] ?? null;
        $this->duration = $data['duration'] ?? null;
        $this->cancelReason = $data['cancelReason'] ?? null;
    }

    public function validateStatusTransition(string $newStatus): bool
    {
        $validTransitions = [
            'pending_pickup' => ['in_progress', 'cancelled'],
            'in_progress' => ['completed', 'cancelled'],
            'completed' => [],
            'cancelled' => [],
            'confirmed' => ['cancelled']
        ];

        return in_array($newStatus, $validTransitions[$this->status] ?? []);
    }

    public function canTransitionTo(string $newStatus): bool
    {
        return $this->validateStatusTransition($newStatus);
    }

    public function getStatusDisplay(): string
    {
        $display = [
            'pending_pickup' => 'A caminho do passageiro',
            'in_progress' => 'Em andamento',
            'completed' => 'Concluída',
            'cancelled' => 'Cancelada',
            'confirmed' => 'Confirmada'
        ];
        return $display[$this->status] ?? $this->status;
    }
}
