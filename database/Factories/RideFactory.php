<?php

// database/factories/RideFactory.php

namespace Database\Factories;

use Ramsey\Uuid\Uuid;

/**
 * Factory para criar corridas de teste
 */
class RideFactory
{
    private array $statuses = ['searching', 'confirmed', 'pending', 'in_progress', 'completed', 'cancelled'];
    private array $vehicleTypes = ['carro', 'moto'];
    private array $whenTypes = ['agora', 'agendar'];
    private array $pickupLocations = [
        'Rocha Pinto, Luanda' => [-8.8381, 13.2341],
        'Talatona, Luanda' => [-8.8600, 13.2600],
        'Centro, Luanda' => [-8.8381, 13.2341],
        'Sambizanga, Luanda' => [-8.8440, 13.2460],
        'Aeroporto 4 de Fevereiro, Luanda' => [-8.8515, 13.2525],
        'Benfica, Luanda' => [-8.8700, 13.2200],
        'Viana, Luanda' => [-8.9000, 13.3000],
        'Cacuaco, Luanda' => [-8.7800, 13.2500],
        'Cazenga, Luanda' => [-8.8300, 13.2700]
    ];
    
    public function create(array $overrides = []): array
    {
        $pickup = $overrides['pickup'] ?? $this->randomPickup();
        $destination = $overrides['destination'] ?? $this->randomPickup();
        
        // Garantir que pickup e destination são diferentes
        while ($destination === $pickup) {
            $destination = $this->randomPickup();
        }
        
        $whenType = $overrides['when_type'] ?? $this->faker()->randomElement($this->whenTypes);
        $status = $overrides['status'] ?? ($whenType === 'agendar' ? 'pending' : 'searching');
        $vehicleType = $overrides['vehicle_type'] ?? $this->faker()->randomElement($this->vehicleTypes);
        $passengers = $overrides['passengers'] ?? $this->faker()->numberBetween(1, 4);
        $distance = $overrides['distance'] ?? $this->faker()->randomFloat(2, 3, 25);
        $price = $this->calculatePrice($vehicleType, $distance, $passengers);
        
        return array_merge([
            'id' => 'CR-' . strtoupper(uniqid()),
            'passenger_id' => $overrides['passenger_id'] ?? null,
            'driver_id' => $overrides['driver_id'] ?? null,
            'status' => $status,
            'rota' => $overrides['rota'] ?? $this->faker()->boolean(80),
            'when_type' => $whenType,
            'scheduled_at' => $whenType === 'agendar' ? 
                $this->faker()->dateTimeBetween('+1 hour', '+7 days')->format('Y-m-d H:i:s') : null,
            'passengers' => $passengers,
            'vehicle_type' => $vehicleType,
            'pickup' => $pickup['name'],
            'pickup_lng' => $pickup['lng'],
            'pickup_lat' => $pickup['lat'],
            'destination' => $destination['name'],
            'destination_lng' => $destination['lng'],
            'destination_lat' => $destination['lat'],
            'estimated_price' => $price,
            'estimated_distance' => $distance,
            'estimated_duration' => $this->formatDuration($this->faker()->numberBetween(15, 60)),
            'stops' => json_encode([$pickup['name'], $destination['name']]),
            'segments' => json_encode($this->generateSegments($pickup, $destination)),
            'created_at' => $this->faker()->dateTimeBetween('-30 days', 'now')->format('Y-m-d H:i:s'),
            'updated_at' => date('Y-m-d H:i:s')
        ], $overrides);
    }
    
    public function createMultiple(int $count, array $overrides = []): array
    {
        $rides = [];
        for ($i = 0; $i < $count; $i++) {
            $rides[] = $this->create($overrides);
        }
        return $rides;
    }
    
    public function createCompleted(array $overrides = []): array
    {
        $price = $this->faker()->randomFloat(2, 500, 5000);
        return $this->create(array_merge([
            'status' => 'completed',
            'final_price' => $price,
            'final_distance' => $this->faker()->randomFloat(2, 3, 25),
            'final_duration' => $this->formatDuration($this->faker()->numberBetween(15, 60)),
            'payment_status' => 'completed',
            'completed_at' => date('Y-m-d H:i:s')
        ], $overrides));
    }
    
    public function createCancelled(array $overrides = []): array
    {
        $reasons = [
            'Mudei de ideia',
            'Motorista não chegou',
            'Encontrei outra opção',
            'Demorou muito'
        ];
        
        return $this->create(array_merge([
            'status' => 'cancelled',
            'cancel_reason' => $this->faker()->randomElement($reasons),
            'cancelled_by' => $this->faker()->randomElement(['passageiro', 'motorista']),
            'cancelled_at' => date('Y-m-d H:i:s')
        ], $overrides));
    }
    
    private function randomPickup(): array
    {
        $keys = array_keys($this->pickupLocations);
        $key = $this->faker()->randomElement($keys);
        
        return [
            'name' => $key,
            'lat' => $this->pickupLocations[$key][0],
            'lng' => $this->pickupLocations[$key][1]
        ];
    }
    
    private function calculatePrice(string $vehicleType, float $distance, int $passengers): float
    {
        if ($vehicleType === 'moto') {
            return 500 + ($distance * 200);
        }
        
        $price = 1000 + ($distance * 300);
        if ($passengers > 1) {
            $price += ($passengers - 1) * 200;
        }
        return round($price, 2);
    }
    
    private function formatDuration(int $minutes): string
    {
        $hours = floor($minutes / 60);
        $mins = $minutes % 60;
        return sprintf('%02d:%02d:00', $hours, $mins);
    }
    
    private function generateSegments(array $pickup, array $destination): array
    {
        $segments = [];
        $steps = $this->faker()->numberBetween(3, 8);
        
        for ($i = 0; $i <= $steps; $i++) {
            $t = $i / $steps;
            $lat = $pickup['lat'] + ($destination['lat'] - $pickup['lat']) * $t + 
                   ($this->faker()->randomFloat(2, -0.01, 0.01));
            $lng = $pickup['lng'] + ($destination['lng'] - $pickup['lng']) * $t + 
                   ($this->faker()->randomFloat(2, -0.01, 0.01));
            $segments[] = [$lng, $lat];
        }
        
        return [
            'type' => 'LineString',
            'coordinates' => $segments
        ];
    }
    
    private function faker(): \Faker\Generator
    {
        return \Faker\Factory::create('pt_PT');
    }
}