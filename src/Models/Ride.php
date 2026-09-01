<?php

namespace App\Models;
use DateTime;
use JsonSerializable;


/**
 * Ride - Corrida do lado do passageiro
 */
class Ride extends BaseModel
{
    protected array $fillable = [
        'id',
        'createdAt',
        'status',
        'rota',
        'when',
        'whenLabel',
        'scheduledAt',
        'routeSummary',
        'passengers',
        'vehicle',
        'vehicleLabel',
        'estimatedPrice',
        'estimatedPriceRaw',
        'estimatedDistance',
        'estimatedDistanceRaw',
        'estimatedDuration',
        'stops',
        'segments',
        'driver',
        'cancelReason',
        'pickup',
        'pickupCoord',
        'destination',
        'destinationCoord'
    ];

    public ?string $id;
    public ?string $createdAt;
    public string $status = 'searching';
    public bool $rota = true;
    public string $when = 'agora';
    public ?string $whenLabel;
    public ?string $scheduledAt;
    public ?string $routeSummary;
    public int $passengers = 1;
    public string $vehicle = 'carro';
    public ?string $vehicleLabel;
    public ?string $estimatedPrice;
    public ?float $estimatedPriceRaw;
    public ?string $estimatedDistance;
    public ?float $estimatedDistanceRaw;
    public ?string $estimatedDuration;
    public array $stops = [];
    public array $segments = [];
    public ?Driver $driver;
    public ?string $cancelReason;
    public ?string $pickup;
    public ?array $pickupCoord;
    public ?string $destination;
    public ?array $destinationCoord;

    private array $validStatus = [
        'searching', 'confirmed', 'pending', 
        'in_progress', 'completed', 'cancelled'
    ];
    private array $validWhen = ['agora', 'agendar'];
    private array $validVehicle = ['carro', 'moto'];
    private array $vehicleLabels = [
        'carro' => 'Carro',
        'moto' => 'Moto'
    ];

    public function __construct(array $data = [])
    {
        $this->id = $data['id'] ?? $this->generateRideId();
        $this->createdAt = $data['createdAt'] ?? date('Y-m-d\TH:i:s.000\Z');
        $this->status = $data['status'] ?? 'searching';
        $this->rota = $data['rota'] ?? true;
        $this->when = $data['when'] ?? 'agora';
        $this->whenLabel = $data['whenLabel'] ?? 'Agora';
        $this->scheduledAt = $data['scheduledAt'] ?? null;
        $this->routeSummary = $data['routeSummary'] ?? null;
        $this->passengers = $data['passengers'] ?? 1;
        $this->vehicle = $data['vehicle'] ?? 'carro';
        $this->vehicleLabel = $data['vehicleLabel'] ?? $this->getDefaultVehicleLabel();
        $this->estimatedPrice = $data['estimatedPrice'] ?? null;
        $this->estimatedPriceRaw = $data['estimatedPriceRaw'] ?? null;
        $this->estimatedDistance = $data['estimatedDistance'] ?? null;
        $this->estimatedDistanceRaw = $data['estimatedDistanceRaw'] ?? null;
        $this->estimatedDuration = $data['estimatedDuration'] ?? null;
        $this->stops = $data['stops'] ?? [];
        $this->segments = $data['segments'] ?? [];
        $this->driver = isset($data['driver']) ? new Driver($data['driver']) : null;
        $this->cancelReason = $data['cancelReason'] ?? null;
        $this->pickup = $data['pickup'] ?? null;
        $this->pickupCoord = $data['pickupCoord'] ?? null;
        $this->destination = $data['destination'] ?? null;
        $this->destinationCoord = $data['destinationCoord'] ?? null;
    }

    private function generateRideId(): string
    {
        return 'CR-' . strtoupper(uniqid());
    }

    private function getDefaultVehicleLabel(): string
    {
        $label = $this->vehicleLabels[$this->vehicle] ?? 'Carro';
        return $label . ' · ' . $this->passengers . ' passageiros';
    }

    public function validate(): array
    {
        $errors = [];

        if ($this->when === 'agendar' && empty($this->scheduledAt)) {
            $errors['scheduledAt'] = 'scheduledAt é obrigatório para corridas agendadas';
        }

        if ($this->when === 'agendar' && $this->scheduledAt) {
            $scheduled = new DateTime($this->scheduledAt);
            $now = new DateTime();
            if ($scheduled <= $now) {
                $errors['scheduledAt'] = 'Data agendada deve ser no futuro';
            }
        }

        if (!in_array($this->status, $this->validStatus)) {
            $errors['status'] = 'Status inválido';
        }

        if (!in_array($this->when, $this->validWhen)) {
            $errors['when'] = 'When deve ser "agora" ou "agendar"';
        }

        if (!in_array($this->vehicle, $this->validVehicle)) {
            $errors['vehicle'] = 'Vehicle deve ser "carro" ou "moto"';
        }

        if ($this->passengers < 1 || $this->passengers > 4) {
            $errors['passengers'] = 'Passageiros deve ser entre 1 e 4';
        }

        if (count($this->stops) < 2) {
            $errors['stops'] = 'Informe pelo menos 2 paragens';
        }

        return $errors;
    }

    public function isActive(): bool
    {
        return in_array($this->status, ['searching', 'confirmed', 'pending', 'in_progress']);
    }

    public function isScheduled(): bool
    {
        return $this->when === 'agendar';
    }

    public function isImmediate(): bool
    {
        return $this->when === 'agora';
    }

    public function setEstimatedValues(float $price, float $distance, string $duration): void
    {
        $this->estimatedPrice = $this->formatMoney($price);
        $this->estimatedPriceRaw = $price;
        $this->estimatedDistance = $this->formatDistance($distance);
        $this->estimatedDistanceRaw = $distance;
        $this->estimatedDuration = $duration;
    }

    public function setWhenLabel(): void
    {
        if ($this->when === 'agora') {
            $this->whenLabel = 'Agora';
        } elseif ($this->scheduledAt) {
            $dt = new DateTime($this->scheduledAt);
            $this->whenLabel = $dt->format('d/m/Y H:i');
        }
    }

    public function getPriceDisplay(): string
    {
        return $this->estimatedPrice ?? 'Calcula durante a corrida';
    }

    public function getDistanceDisplay(): string
    {
        return $this->estimatedDistance ?? 'Calcula durante a corrida';
    }

    public function getDurationDisplay(): string
    {
        return $this->estimatedDuration ?? 'Calcula durante a corrida';
    }
}
