<?php

// database/factories/VehicleFactory.php

namespace Database\Factories;

use Ramsey\Uuid\Uuid;

/**
 * Factory para criar veículos de teste
 */
class VehicleFactory
{
    private array $brands = ['Toyota', 'Honda', 'Hyundai', 'Kia', 'Nissan', 'Volkswagen', 'Ford', 'Chevrolet'];
    private array $models = ['Corolla', 'Civic', 'Elantra', 'Rio', 'Sentra', 'Golf', 'Focus', 'Cruze'];
    private array $colors = ['Branco', 'Preto', 'Cinzento', 'Prateado', 'Azul', 'Vermelho', 'Verde', 'Amarelo', 'Laranja'];
    private array $categories = ['Carro', 'Moto'];
    
    public function create(array $overrides = []): array
    {
        $brand = $overrides['marca'] ?? $this->faker()->randomElement($this->brands);
        $model = $overrides['modelo'] ?? $this->faker()->randomElement($this->models);
        $category = $overrides['categoria'] ?? $this->faker()->randomElement($this->categories);
        
        return array_merge([
            'id' => Uuid::uuid4()->toString(),
            'user_id' => $overrides['user_id'] ?? null,
            'marca' => $brand,
            'modelo' => $model,
            'ano' => $this->faker()->numberBetween(2015, 2025),
            'matricula' => $this->generatePlate(),
            'cor' => $this->faker()->randomElement($this->colors),
            'categoria' => $category,
            'lugares' => $category === 'Moto' ? '1' : (string) $this->faker()->randomElement([2, 3, 4]),
            'seguro' => 'SEG-' . strtoupper($this->faker()->bothify('???-####')),
            'licenca' => 'LIC-' . strtoupper($this->faker()->bothify('???-####')),
            'first_save_at' => $this->faker()->dateTimeBetween('-60 days', 'now')->format('Y-m-d H:i:s'),
            'status' => $this->faker()->randomElement(['active', 'pending_approval', 'approved']),
            'created_at' => $this->faker()->dateTimeBetween('-60 days', 'now')->format('Y-m-d H:i:s'),
            'updated_at' => date('Y-m-d H:i:s')
        ], $overrides);
    }
    
    public function createMultiple(int $count, array $overrides = []): array
    {
        $vehicles = [];
        for ($i = 0; $i < $count; $i++) {
            $vehicles[] = $this->create($overrides);
        }
        return $vehicles;
    }
    
    public function createCar(array $overrides = []): array
    {
        return $this->create(array_merge(['categoria' => 'Carro'], $overrides));
    }
    
    public function createMoto(array $overrides = []): array
    {
        return $this->create(array_merge(['categoria' => 'Moto', 'lugares' => '1'], $overrides));
    }
    
    private function generatePlate(): string
    {
        $letters = strtoupper($this->faker()->bothify('??'));
        $numbers = $this->faker()->numberBetween(10, 99);
        $letters2 = strtoupper($this->faker()->bothify('??'));
        return $letters . '-' . $numbers . '-' . $numbers . '-' . $letters2;
    }
    
    private function faker(): \Faker\Generator
    {
        return \Faker\Factory::create('pt_PT');
    }
}