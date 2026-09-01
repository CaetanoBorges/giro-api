<?php
namespace App\Models;

use DateTime;
use JsonSerializable;

/**
 * Modelo base para todos os modelos
 */
abstract class BaseModel implements JsonSerializable
{
    protected array $fillable = [];
    protected array $hidden = [];
    protected array $casts = [];

    public function jsonSerialize(): array
    {
        $data = [];
        foreach ($this->fillable as $property) {
            if (!in_array($property, $this->hidden)) {
                $data[$property] = $this->$property ?? null;
            }
        }
        return $data;
    }

    protected function formatDateTime(?string $date): ?string
    {
        if (!$date) return null;
        $dt = new DateTime($date);
        return $dt->format('Y-m-d\TH:i:s.000\Z');
    }

    protected function formatMoney(float $value): string
    {
        return number_format($value, 2, ',', '.');
    }

    protected function formatDistance(float $value): string
    {
        return number_format($value, 1, ',', '.') . ' km';
    }
}