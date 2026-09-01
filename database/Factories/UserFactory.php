<?php

// database/factories/UserFactory.php

namespace Database\Factories;

use Ramsey\Uuid\Uuid;

/**
 * Factory para criar usuários de teste
 */
class UserFactory
{
    private array $roles = ['passageiro', 'motorista'];
    private array $names = [
        'João Silva', 'Maria Santos', 'Pedro Costa', 'Ana Ferreira',
        'Carlos Mendes', 'Sofia Oliveira', 'Miguel Rodrigues', 'Paula Fernandes',
        'António Gomes', 'Teresa Lopes', 'Rui Martins', 'Carla Santos',
        'José Almeida', 'Cristina Pereira', 'Manuel Costa', 'Isabel Monteiro'
    ];
    private array $provinces = [
        'Luanda', 'Benguela', 'Huíla', 'Bié', 'Malanje',
        'Uíge', 'Zaire', 'Cunene', 'Namibe', 'Huambo'
    ];
    
    public function create(array $overrides = []): array
    {
        $name = $overrides['name'] ?? $this->faker()->name();
        $role = $overrides['role'] ?? $this->faker()->randomElement($this->roles);
        
        return array_merge([
            'id' => Uuid::uuid4()->toString(),
            'name' => $name,
            'email' => strtolower(str_replace(' ', '.', $name)) . '@email.com',
            'password' => password_hash('password123', PASSWORD_BCRYPT, ['cost' => 12]),
            'phone' => $this->generatePhone(),
            'role' => $role,
            'email_verified' => $this->faker()->boolean(80),
            'phone_verified' => $this->faker()->boolean(70),
            'avatar' => $this->faker()->boolean(30) ? $this->generateAvatar() : null,
            'provincia' => $this->faker()->randomElement($this->provinces),
            'created_at' => $this->faker()->dateTimeBetween('-1 year', 'now')->format('Y-m-d H:i:s'),
            'updated_at' => date('Y-m-d H:i:s')
        ], $overrides);
    }
    
    public function createMultiple(int $count, array $overrides = []): array
    {
        $users = [];
        for ($i = 0; $i < $count; $i++) {
            $users[] = $this->create($overrides);
        }
        return $users;
    }
    
    public function createDriver(array $overrides = []): array
    {
        return $this->create(array_merge(['role' => 'motorista'], $overrides));
    }
    
    public function createPassenger(array $overrides = []): array
    {
        return $this->create(array_merge(['role' => 'passageiro'], $overrides));
    }
    
    private function generatePhone(): string
    {
        $operators = ['923', '924', '925', '926', '927', '928', '929', '930', '931', '932'];
        return '+244 ' . $this->faker()->randomElement($operators) . ' ' . 
               str_pad($this->faker()->numberBetween(100, 999), 3, '0', STR_PAD_LEFT) . ' ' .
               str_pad($this->faker()->numberBetween(10, 99), 2, '0', STR_PAD_LEFT);
    }
    
    private function generateAvatar(): string
    {
        $colors = ['blue', 'green', 'red', 'purple', 'orange', 'teal', 'pink'];
        return 'https://ui-avatars.com/api/?name=' . urlencode($this->faker()->name()) . 
               '&background=' . $this->faker()->randomElement($colors) . '&color=fff&size=128';
    }
    
    private function faker(): \Faker\Generator
    {
        return \Faker\Factory::create('pt_PT');
    }
}