<?php

namespace App\Models;
use DateTime;
use JsonSerializable;

/**
 * Passenger - Passageiro embutido nas corridas do motorista
 */
class Passenger extends BaseModel
{
    protected array $fillable = [
        'name',
        'initials',
        'rating',
        'phone',
        'img'
    ];

    public ?string $name;
    public ?string $initials;
    public ?float $rating;
    public ?string $phone;
    public ?string $img;

    public function __construct(array $data = [])
    {
        $this->name = $data['name'] ?? null;
        $this->initials = $data['initials'] ?? null;
        $this->rating = $data['rating'] ?? null;
        $this->phone = $data['phone'] ?? null;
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
