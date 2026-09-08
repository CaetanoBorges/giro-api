<?php

namespace App\Controllers;

use App\Services\RepositoryService;
use App\Models\Session;
use App\Models\Ride;
use App\Models\Vehicle;
use App\Models\Review;
use App\Models\RideRequest;
use App\Models\Notification;
use App\Models\Subscription;
use App\Models\FavoriteRoute;
use App\Models\PriceCalculator;
use App\Repositories\Implementations\UserRepository;
use App\Repositories\Implementations\RideRepository;
use Firebase\JWT\JWT;
use Firebase\JWT\Key;

/**
 * Controlador Base
 */
abstract class BaseController
{
    protected array $errors = [];
    protected array $validationRules = [];
    protected array $messages = [];
    protected \PDO $pdo;

    public function __construct()
    {

        if (!isset($this->pdo)) {
            $this->pdo = new \PDO('mysql:host=localhost;dbname='.$_ENV['DB_NAME'].';charset='.$_ENV['DB_CHARSET'].'', $_ENV['DB_USER'], $_ENV['DB_PASSWORD'] );
        }
        $this->initialize();
    }

    abstract protected function initialize(): void;

    protected function jsonResponse(array $data, int $statusCode = 200): void
    {
        http_response_code($statusCode);
        header('Content-Type: application/json');
        echo json_encode($data);
        exit;
    }

    protected function errorResponse(string $message, int $statusCode = 400): void
    {
        $this->jsonResponse(['error' => $message], $statusCode);
    }

    protected function successResponse(array $data = [], int $statusCode = 200): void
    {
        $this->jsonResponse($data, $statusCode);
    }

    protected function validate(array $data, array $rules): array
    {
        $errors = [];

        foreach ($rules as $field => $rule) {
            $rulesList = explode('|', $rule);
            $value = $data[$field] ?? null;

            foreach ($rulesList as $ruleName) {
                if ($ruleName === 'required' && empty($value) && $value !== '0') {
                    $errors[$field][] = "O campo {$field} é obrigatório";
                }

                if ($ruleName === 'email' && !empty($value) && !filter_var($value, FILTER_VALIDATE_EMAIL)) {
                    $errors[$field][] = "O campo {$field} deve ser um e-mail válido";
                }

                if (strpos($ruleName, 'min:') === 0) {
                    $min = (int) substr($ruleName, 4);
                    if (strlen($value) < $min) {
                        $errors[$field][] = "O campo {$field} deve ter no mínimo {$min} caracteres";
                    }
                }

                if (strpos($ruleName, 'max:') === 0) {
                    $max = (int) substr($ruleName, 4);
                    if (strlen($value) > $max) {
                        $errors[$field][] = "O campo {$field} deve ter no máximo {$max} caracteres";
                    }
                }

                if ($ruleName === 'numeric' && !is_numeric($value)) {
                    $errors[$field][] = "O campo {$field} deve ser numérico";
                }

                if ($ruleName === 'boolean' && !is_bool($value) && !in_array($value, ['0', '1', 0, 1])) {
                    $errors[$field][] = "O campo {$field} deve ser booleano";
                }
            }
        }

        return $errors;
    }

    protected function getAuthenticatedUser(): ?Session
    {
        $headers = getallheaders();
        $token = str_replace('Bearer ', '', $headers['Authorization'] ?? '');

        if (empty($token)) {
            return null;
        }

        try {
            $decoded = JWT::decode($token, new Key($_ENV['JWT_SECRET'], 'HS256'));

            $userRepo = new UserRepository($this->pdo);
            return $userRepo->find($decoded->sub);
        } catch (\Exception $e) {
            return null;
        }
    }

    protected function requireAuth(): Session
    {
        $user = $this->getAuthenticatedUser();
        if (!$user) {
            $this->errorResponse('Não autenticado '.$user, 401);
        }
        return $user;
    }

    protected function requireRole(string $role): Session
    {
        $user = $this->requireAuth();
        if ($user->role !== $role) {
            $this->errorResponse('Sem permissão para esta ação', 403);
        }
        return $user;
    }

    protected function generateUuid(): string
    {
        return sprintf('%04x%04x-%04x-%04x-%04x-%04x%04x%04x',
            mt_rand(0, 0xffff), mt_rand(0, 0xffff),
            mt_rand(0, 0xffff),
            mt_rand(0, 0x0fff) | 0x4000,
            mt_rand(0, 0x3fff) | 0x8000,
            mt_rand(0, 0xffff), mt_rand(0, 0xffff), mt_rand(0, 0xffff)
        );
    }

    protected function validateRideOwnership(string $rideId, string $userId, string $role): bool
    {
        $rideRepo = new RideRepository($this->pdo);
        $ride = $rideRepo->find($rideId);

        if (!$ride) {
            return false;
        }

        $field = $role === 'passageiro' ? 'passenger_id' : 'driver_id';
        return $ride->$field === $userId;
    }
}
