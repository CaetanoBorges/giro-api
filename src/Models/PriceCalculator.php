<?php

namespace App\Models;
use DateTime;
use JsonSerializable;

/**
 * PriceCalculator - Calculadora de preços
 */
class PriceCalculator
{
    private const CARRO_BASE = 1000.00;
    private const CARRO_PER_KM = 300.00;
    private const CARRO_EXTRA_PASSENGER = 200.00;
    private const MOTO_BASE = 500.00;
    private const MOTO_PER_KM = 200.00;

    public function calculatePrice(string $vehicle, float $distance, int $passengers = 1): float
    {
        if ($vehicle === 'moto') {
            return self::MOTO_BASE + ($distance * self::MOTO_PER_KM);
        }

        // carro
        $price = self::CARRO_BASE + ($distance * self::CARRO_PER_KM);
        if ($passengers > 1) {
            $price += ($passengers - 1) * self::CARRO_EXTRA_PASSENGER;
        }
        return $price;
    }

    public function getBaseFare(string $vehicle): float
    {
        return $vehicle === 'moto' ? self::MOTO_BASE : self::CARRO_BASE;
    }

    public function getPerKmRate(string $vehicle): float
    {
        return $vehicle === 'moto' ? self::MOTO_PER_KM : self::CARRO_PER_KM;
    }

    public function getExtraPassengerRate(): float
    {
        return self::CARRO_EXTRA_PASSENGER;
    }

    public function formatPrice(float $price): string
    {
        return 'Kz ' . number_format($price, 2, ',', '.');
    }
}
