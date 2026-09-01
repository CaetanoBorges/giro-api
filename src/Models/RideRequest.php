<?php

namespace App\Models;
use DateTime;
use JsonSerializable;


/**
 * RideRequest - Pedido recebido pelo motorista
 */
class RideRequest extends BaseModel
{
    protected array $fillable = [
        'id',
        'rota',
        'passenger',
        'pickup',
        'pickupCoord',
        'destination',
        'destinationCoord',
        'distance',
        'duration',
        'price',
        'priceRaw',
        'distPickup',
        'expiresAt'
    ];

    public ?string $id;
    public bool $rota = true;
    public ?Passenger $passenger;
    public ?string $pickup;
    public ?array $pickupCoord;
    public ?string $destination;
    public ?array $destinationCoord;
    public ?string $distance;
    public ?string $duration;
    public ?string $price;
    public ?float $priceRaw;
    public ?string $distPickup;
    public ?string $expiresAt;

    public function __construct(array $data = [])
    {
        $this->id = $data['id'] ?? 'REQ-' . time();
        $this->rota = $data['rota'] ?? true;
        $this->passenger = isset($data['passenger']) ? new Passenger($data['passenger']) : null;
        $this->pickup = $data['pickup'] ?? null;
        $this->pickupCoord = $data['pickupCoord'] ?? null;
        $this->destination = $data['destination'] ?? null;
        $this->destinationCoord = $data['destinationCoord'] ?? null;
        $this->distance = $data['distance'] ?? 'Calcula durante a corrida';
        $this->duration = $data['duration'] ?? 'Calcula durante a corrida';
        $this->price = $data['price'] ?? 'Calcula durante a corrida';
        $this->priceRaw = $data['priceRaw'] ?? 0;
        $this->distPickup = $data['distPickup'] ?? null;
        $this->expiresAt = $data['expiresAt'] ?? date('Y-m-d\TH:i:s.000\Z', strtotime('+60 seconds'));
    }

    public function isExpired(): bool
    {
        if (!$this->expiresAt) return false;
        $expires = new DateTime($this->expiresAt);
        $now = new DateTime();
        return $now > $expires;
    }

    public function getTimeToExpire(): int
    {
        if (!$this->expiresAt) return 0;
        $expires = new DateTime($this->expiresAt);
        $now = new DateTime();
        return max(0, $expires->getTimestamp() - $now->getTimestamp());
    }
}
