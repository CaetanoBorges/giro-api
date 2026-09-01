<?php

namespace App\Models;
use DateTime;
use JsonSerializable;


/**
 * Driver - Motorista embutido nas corridas do passageiro
 */
class Driver extends BaseModel
{
    protected array $fillable = [
        'name',
        'phone',
        'vehicleBrand',
        'vehicleColor',
        'plate',
        'initials',
        'rating',
        'img'
    ];

    public ?string $name;
    public ?string $phone;
    public ?string $vehicleBrand;
    public ?string $vehicleColor;
    public ?string $plate;
    public ?string $initials;
    public ?float $rating;
    public ?string $img;

    public function __construct(array $data = [])
    {
        $this->name = $data['name'] ?? null;
        $this->phone = $data['phone'] ?? null;
        $this->vehicleBrand = $data['vehicleBrand'] ?? null;
        $this->vehicleColor = $data['vehicleColor'] ?? null;
        $this->plate = $data['plate'] ?? null;
        $this->initials = $data['initials'] ?? null;
        $this->rating = $data['rating'] ?? null;
        $this->img = $data['img'] ?? null;
    }

    public function getInitials(): string
    {
        if ($this->initials) return $this->initials;
        if (!$this->name) return '';
        $parts = explode(' ', trim($this->name));
        $initials = '';
        foreach ($parts as $part) {
            if (!empty($part)) {
                $initials .= strtoupper($part[0]);
            }
        }
        return substr($initials, 0, 2);
    }
}
