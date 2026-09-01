<?php

// database/seeds/DatabaseSeeder.php

namespace Database\Seeds;

use Database\Factories\UserFactory;
use Database\Factories\RideFactory;
use Database\Factories\VehicleFactory;
use Ramsey\Uuid\Uuid;
use PDO;

/**
 * Seeder principal - Popula o banco com dados de teste
 */
class DatabaseSeeder extends Seed
{
    private UserFactory $userFactory;
    private RideFactory $rideFactory;
    private VehicleFactory $vehicleFactory;
    
    public function __construct(PDO $db)
    {
        parent::__construct($db);
        $this->userFactory = new UserFactory();
        $this->rideFactory = new RideFactory();
        $this->vehicleFactory = new VehicleFactory();
    }
    
    public function run(): void
    {
        echo "Iniciando seeding do banco de dados...\n";
        
        $this->truncateAll();
        
        // 1. Criar usuários de teste
        echo "Criando usuários...\n";
        $users = $this->createUsers();
        
        // 2. Criar veículos para motoristas
        echo "Criando veículos...\n";
        $vehicles = $this->createVehicles($users);
        
        // 3. Criar rotas
        echo "Criando rotas...\n";
        $routes = $this->createRoutes();
        
        // 4. Criar rotas favoritas
        echo "Criando rotas favoritas...\n";
        $this->createFavoriteRoutes($users, $routes);
        
        // 5. Criar corridas
        echo "Criando corridas...\n";
        $rides = $this->createRides($users);
        
        // 6. Criar avaliações
        echo "Criando avaliações...\n";
        $this->createReviews($rides, $users);
        
        // 7. Criar earnings
        echo "Criando earnings...\n";
        $this->createEarnings($rides);
        
        // 8. Criar notificações
        echo "Criando notificações...\n";
        $this->createNotifications($users);
        
        echo "Seeding concluído com sucesso!\n";
    }
    
    private function truncateAll(): void
    {
        $tables = [
            'reviews', 'earnings', 'notifications', 'favorite_routes',
            'ride_requests', 'rides', 'vehicles', 'document_data',
            'subscriptions', 'auth_tokens', 'activity_logs', 'users'
        ];
        
        foreach ($tables as $table) {
            $this->truncate($table);
        }
    }
    
    private function createUsers(): array
    {
        $users = [];
        
        // Criar usuários específicos para teste
        $testUsers = [
            [
                'name' => 'João Motorista',
                'email' => 'motorista@teste.com',
                'role' => 'motorista',
                'email_verified' => true,
                'phone_verified' => true
            ],
            [
                'name' => 'Maria Passageira',
                'email' => 'passageiro@teste.com',
                'role' => 'passageiro',
                'email_verified' => true,
                'phone_verified' => true
            ],
            [
                'name' => 'Admin GIRO',
                'email' => 'admin@giro-ride.com',
                'role' => 'admin',
                'email_verified' => true,
                'phone_verified' => true
            ]
        ];
        
        foreach ($testUsers as $userData) {
            $user = $this->userFactory->create($userData);
            $this->insert('users', $user);
            $users[] = $user;
            
            // Criar document_data para o usuário
            $this->createDocumentData($user);
            
            // Se for motorista, criar subscrição
            if ($user['role'] === 'motorista') {
                $this->createSubscription($user);
            }
        }
        
        // Criar mais usuários aleatórios
        $randomUsers = $this->userFactory->createMultiple(20);
        foreach ($randomUsers as $user) {
            $this->insert('users', $user);
            $users[] = $user;
            
            $this->createDocumentData($user);
            
            if ($user['role'] === 'motorista') {
                $this->createSubscription($user);
            }
        }
        
        return $users;
    }
    
    private function createDocumentData(array $user): void
    {
        $doc = [
            'id' => Uuid::uuid4()->toString(),
            'user_id' => $user['id'],
            'scan_id' => 'BI-' . strtoupper($this->randomElement(['A', 'B', 'C'])) . 
                         $this->randomElement(range(100000, 999999)),
            'nome' => $user['name'],
            'numero' => str_pad($this->randomElement(range(1000000, 9999999)), 7, '0', STR_PAD_LEFT),
            'provincia' => $user['provincia'] ?? 'Luanda',
            'nascimento' => $this->randomElement(range(1970, 2000)) . '-' . 
                            str_pad($this->randomElement(range(1, 12)), 2, '0', STR_PAD_LEFT) . '-' .
                            str_pad($this->randomElement(range(1, 28)), 2, '0', STR_PAD_LEFT),
            'genero' => $this->randomElement(['Masculino', 'Feminino']),
            'estado' => $this->randomElement(['Solteiro(a)', 'Casado(a)', 'Divorciado(a)', 'Viúvo(a)']),
            'validade' => date('Y-m-d', strtotime('+5 years'))
        ];
        
        $this->insert('document_data', $doc);
    }
    
    private function createSubscription(array $user): void
    {
        $plans = ['basic', 'premium', 'enterprise'];
        $isActive = $this->randomElement([true, false]);
        
        $sub = [
            'id' => Uuid::uuid4()->toString(),
            'user_id' => $user['id'],
            'active' => $isActive ? 1 : 0,
            'start_date' => $isActive ? date('Y-m-d H:i:s', strtotime('-30 days')) : null,
            'end_date' => $isActive ? date('Y-m-d H:i:s', strtotime('+30 days')) : null,
            'plan' => $this->randomElement($plans)
        ];
        
        $this->insert('subscriptions', $sub);
    }
    
    private function createVehicles(array $users): array
    {
        $vehicles = [];
        $drivers = array_filter($users, function($user) {
            return $user['role'] === 'motorista';
        });
        
        foreach ($drivers as $driver) {
            $vehicle = $this->vehicleFactory->create(['user_id' => $driver['id']]);
            $this->insert('vehicles', $vehicle);
            $vehicles[] = $vehicle;
        }
        
        return $vehicles;
    }
    
    private function createRoutes(): array
    {
        $routes = [
            ['Centro', 'Aeroporto 4 de Fevereiro', 8.5, 25],
            ['Aeroporto 4 de Fevereiro', 'Centro', 8.5, 25],
            ['Centro', 'Talatona', 12.4, 28],
            ['Talatona', 'Centro', 12.4, 28],
            ['Rocha Pinto', 'Talatona', 9.2, 22],
            ['Talatona', 'Rocha Pinto', 9.2, 22],
            ['Centro', 'Sambizanga', 3.5, 10],
            ['Sambizanga', 'Centro', 3.5, 10]
        ];
        
        $savedRoutes = [];
        
        foreach ($routes as $route) {
            $id = $route[0] . '-' . $route[1];
            $geo = [
                'type' => 'LineString',
                'coordinates' => $this->generateRouteCoordinates($route[0], $route[1])
            ];
            
            $routeData = [
                'id' => $id,
                'origem' => $route[0],
                'destino' => $route[1],
                'provincia' => 'Luanda',
                'distance_km' => $route[2],
                'duration_minutes' => $route[3],
                'geometry' => json_encode($geo),
                'style' => json_encode([
                    'color' => $this->randomElement(['#3498db', '#2ecc71', '#e74c3c', '#f39c12', '#9b59b6']),
                    'weight' => 3,
                    'opacity' => 0.8,
                    'dashArray' => null
                ]),
                'active' => true
            ];
            
            $this->insert('routes', $routeData);
            $savedRoutes[] = $routeData;
        }
        
        return $savedRoutes;
    }
    
    private function generateRouteCoordinates(string $origin, string $destination): array
    {
        $locations = [
            'Centro' => [13.2341, -8.8381],
            'Aeroporto 4 de Fevereiro' => [13.2525, -8.8515],
            'Talatona' => [13.2600, -8.8600],
            'Rocha Pinto' => [13.2200, -8.8300],
            'Sambizanga' => [13.2460, -8.8440]
        ];
        
        $start = $locations[$origin] ?? $locations['Centro'];
        $end = $locations[$destination] ?? $locations['Centro'];
        
        $coords = [];
        $steps = $this->randomElement(range(4, 8));
        
        for ($i = 0; $i <= $steps; $i++) {
            $t = $i / $steps;
            $lat = $start[0] + ($end[0] - $start[0]) * $t + (rand(-50, 50) / 10000);
            $lng = $start[1] + ($end[1] - $start[1]) * $t + (rand(-50, 50) / 10000);
            $coords[] = [$lng, $lat];
        }
        
        return $coords;
    }
    
    private function createFavoriteRoutes(array $users, array $routes): void
    {
        $drivers = array_filter($users, function($user) {
            return $user['role'] === 'motorista';
        });
        
        foreach ($drivers as $driver) {
            // Cada motorista adiciona 2-4 rotas favoritas
            $numFavorites = $this->randomElement(range(2, 4));
            $selectedRoutes = $this->randomElement($routes);
            
            for ($i = 0; $i < $numFavorites && $i < count($routes); $i++) {
                $route = $routes[$i];
                $fav = [
                    'id' => Uuid::uuid4()->toString(),
                    'user_id' => $driver['id'],
                    'route_id' => $route['id'],
                    'origem' => $route['origem'],
                    'destino' => $route['destino'],
                    'segments' => json_encode($route['geometry'] ?? []),
                    'added_at' => date('Y-m-d H:i:s', strtotime('-' . rand(1, 30) . ' days'))
                ];
                $this->insert('favorite_routes', $fav);
            }
        }
    }
    
    private function createRides(array $users): array
    {
        $rides = [];
        $passengers = array_filter($users, function($user) {
            return $user['role'] === 'passageiro';
        });
        $drivers = array_filter($users, function($user) {
            return $user['role'] === 'motorista';
        });
        
        // Criar corridas para cada passageiro
        foreach ($passengers as $passenger) {
            // 3-8 corridas por passageiro
            $numRides = $this->randomElement(range(3, 8));
            
            for ($i = 0; $i < $numRides; $i++) {
                $driver = $this->randomElement($drivers);
                $status = $this->randomElement(['completed', 'completed', 'completed', 'cancelled']);
                
                if ($status === 'completed') {
                    $ride = $this->rideFactory->createCompleted([
                        'passenger_id' => $passenger['id'],
                        'driver_id' => $driver['id']
                    ]);
                } else {
                    $ride = $this->rideFactory->createCancelled([
                        'passenger_id' => $passenger['id'],
                        'driver_id' => $driver['id']
                    ]);
                }
                
                $this->insert('rides', $ride);
                $rides[] = $ride;
                
                // Criar ride_request
                $this->createRideRequest($ride, $driver);
            }
        }
        
        return $rides;
    }
    
    private function createRideRequest(array $ride, array $driver): void
    {
        $request = [
            'id' => 'REQ-' . time() . rand(100, 999),
            'ride_id' => $ride['id'],
            'driver_id' => $driver['id'],
            'status' => $ride['status'] === 'cancelled' ? 'rejected' : 'accepted',
            'passenger_name' => 'Passageiro',
            'passenger_phone' => '+244 923 000 001',
            'passenger_rating' => $this->randomElement([4.0, 4.5, 5.0]),
            'passenger_img' => null,
            'dist_pickup' => $this->randomFloat(1, 0.5, 5),
            'expires_at' => date('Y-m-d H:i:s', strtotime('+60 seconds')),
            'responded_at' => date('Y-m-d H:i:s'),
            'created_at' => $ride['created_at']
        ];
        
        $this->insert('ride_requests', $request);
    }
    
    private function createReviews(array $rides, array $users): void
    {
        $completedRides = array_filter($rides, function($ride) {
            return $ride['status'] === 'completed';
        });
        
        $passengers = array_filter($users, function($user) {
            return $user['role'] === 'passageiro';
        });
        $drivers = array_filter($users, function($user) {
            return $user['role'] === 'motorista';
        });
        
        $positiveTags = ['Pontual', 'Educado', 'Carro limpo', 'Boa conversa', 'Direção suave', 'Prestativo'];
        $negativeTags = ['Atrasado', 'Rota errada', 'Carro sujo', 'Condução perigosa', 'Grosseiro'];
        $allTags = array_merge($positiveTags, $negativeTags);
        
        foreach ($completedRides as $ride) {
            // Avaliação do passageiro para o motorista
            if ($this->randomElement([true, true, true, false])) {
                $rating = $this->randomElement(range(1, 5));
                $review = [
                    'id' => Uuid::uuid4()->toString(),
                    'ride_id' => $ride['id'],
                    'author_id' => $ride['passenger_id'],
                    'author_role' => 'passageiro',
                    'reviewed_id' => $ride['driver_id'],
                    'rating' => $rating,
                    'tags' => json_encode($this->randomElement([
                        [], 
                        array_slice($positiveTags, 0, 2),
                        array_slice($negativeTags, 0, 2)
                    ])),
                    'comment' => $this->randomElement([
                        null,
                        'Ótimo motorista!',
                        'Corrida tranquila.',
                        'Pegou muito no celular.',
                        'Carro muito limpo.',
                        'Demorou muito para chegar.'
                    ]),
                    'created_at' => date('Y-m-d H:i:s', strtotime('+1 hour', strtotime($ride['created_at'])))
                ];
                $this->insert('reviews', $review);
            }
            
            // Avaliação do motorista para o passageiro
            if ($this->randomElement([true, true, false])) {
                $rating = $this->randomElement(range(1, 5));
                $review = [
                    'id' => Uuid::uuid4()->toString(),
                    'ride_id' => $ride['id'],
                    'author_id' => $ride['driver_id'],
                    'author_role' => 'motorista',
                    'reviewed_id' => $ride['passenger_id'],
                    'rating' => $rating,
                    'tags' => json_encode([]),
                    'comment' => $this->randomElement([
                        null,
                        'Passageiro educado.',
                        'Esperou muito no local.'
                    ]),
                    'created_at' => date('Y-m-d H:i:s', strtotime('+2 hours', strtotime($ride['created_at'])))
                ];
                $this->insert('reviews', $review);
            }
        }
    }
    
    private function createEarnings(array $rides): void
    {
        $completedRides = array_filter($rides, function($ride) {
            return $ride['status'] === 'completed' && isset($ride['driver_id']);
        });
        
        foreach ($completedRides as $ride) {
            $earning = [
                'id' => Uuid::uuid4()->toString(),
                'driver_id' => $ride['driver_id'],
                'ride_id' => $ride['id'],
                'amount' => $ride['final_price'] ?? $ride['estimated_price'],
                'distance_km' => $ride['final_distance'] ?? $ride['estimated_distance'],
                'duration_minutes' => $ride['final_duration'] ?? $ride['estimated_duration'],
                'week_start' => date('Y-m-d', strtotime('monday this week', strtotime($ride['created_at']))),
                'month_start' => date('Y-m-01', strtotime($ride['created_at'])),
                'created_at' => date('Y-m-d H:i:s', strtotime('+5 minutes', strtotime($ride['created_at'])))
            ];
            $this->insert('earnings', $earning);
        }
    }
    
    private function createNotifications(array $users): void
    {
        $types = ['ride_confirmed', 'ride_cancelled', 'payment', 'urgente', 'hotroute'];
        $titles = [
            'ride_confirmed' => 'Corrida confirmada',
            'ride_cancelled' => 'Corrida cancelada',
            'payment' => 'Pagamento recebido',
            'urgente' => 'Alerta urgente',
            'hotroute' => 'Nova rota disponível'
        ];
        
        foreach ($users as $user) {
            // 3-10 notificações por usuário
            $numNotifications = $this->randomElement(range(3, 10));
            
            for ($i = 0; $i < $numNotifications; $i++) {
                $type = $this->randomElement($types);
                $notification = [
                    'id' => Uuid::uuid4()->toString(),
                    'user_id' => $user['id'],
                    'type' => $type,
                    'title' => $titles[$type],
                    'message' => $this->randomElement([
                        'Sua corrida foi confirmada!',
                        'O motorista está a caminho.',
                        'Você recebeu um pagamento de Kz 1.250,00',
                        'Novas rotas disponíveis na sua região.',
                        'Sua corrida foi cancelada pelo motorista.'
                    ]),
                    'is_read' => $this->randomElement([true, true, false]),
                    'read_at' => $this->randomElement([null, date('Y-m-d H:i:s')]),
                    'created_at' => date('Y-m-d H:i:s', strtotime('-' . rand(1, 30) . ' days'))
                ];
                $this->insert('notifications', $notification);
            }
        }
    }
    
    private function randomFloat(int $decimals, float $min, float $max): float
    {
        return round($min + mt_rand() / mt_getrandmax() * ($max - $min), $decimals);
    }
}

