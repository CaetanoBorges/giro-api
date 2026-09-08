<?php

namespace App\Models;
use DateTime;
use JsonSerializable;


/**
 * Session - Utilizador autenticado
 */
class Session extends BaseModel
{
    protected array $fillable = [
        'id',
        'name',
        'email',
        'phone',
        'role',
        'createdAt',
        'documentData',
        'emailVerified',
        'phoneVerified',
        'avatar',
        'subscriptionStart',
        'subscriptionEnd',
        'provincia'
    ];

    protected array $hidden = ['id', 'password','provincia','name'];

    public ?string $id;
    public ?string $name;
    public ?string $email;
    public ?string $phone;
    public string $role;
    public ?string $createdAt;
    public ?DocumentData $documentData;
    public bool $emailVerified = false;
    public bool $phoneVerified = false;
    public ?string $avatar;
    public ?string $subscriptionStart;
    public ?string $subscriptionEnd;
    public ?string $subscriptionStatus;
    public ?string $provincia;
    public ?string $password;

    private array $validRoles = ['passageiro', 'motorista'];

    public function __construct(array $data = [])
    {
        /* $this->id = $data['id'] ?? $this->generateUuid(); */
        $this->name = $data['name'] ?? null;
        $this->email = $data['email'] ?? null;
        $this->phone = $data['phone'] ?? null;
        $this->role = $data['role'] ?? 'passageiro';
        $this->createdAt = $data['createdAt'] ?? date('Y-m-d\TH:i:s.000\Z');
        $this->documentData = isset($data['documentData']) ? new DocumentData($data['documentData']) : null;
        $this->emailVerified = $data['emailVerified'] ?? false;
        $this->phoneVerified = $data['phoneVerified'] ?? false;
        $this->avatar = $data['avatar'] ?? null;
        $this->subscriptionStart = $data['subscriptionStart'] ?? null;
        $this->subscriptionEnd = $data['subscriptionEnd'] ?? null;
        $this->provincia = $data['provincia'] ?? null;
        $this->password = $data['password'] ?? null;
    }

    private function generateUuid(): string
    {
        return sprintf('%04x%04x-%04x-%04x-%04x-%04x%04x%04x',
            mt_rand(0, 0xffff), mt_rand(0, 0xffff),
            mt_rand(0, 0xffff),
            mt_rand(0, 0x0fff) | 0x4000,
            mt_rand(0, 0x3fff) | 0x8000,
            mt_rand(0, 0xffff), mt_rand(0, 0xffff), mt_rand(0, 0xffff)
        );
    }

    public function validate(): array
    {
        $errors = [];
        
        if (empty($this->name)) {
            $errors['name'] = 'Nome é obrigatório';
        }
        if (empty($this->email)) {
            $errors['email'] = 'E-mail é obrigatório';
        } elseif (!filter_var($this->email, FILTER_VALIDATE_EMAIL)) {
            $errors['email'] = 'E-mail inválido';
        }
        if (!in_array($this->role, $this->validRoles)) {
            $errors['role'] = 'Role deve ser "passageiro" ou "motorista"';
        }
        
        return $errors;
    }

    public function isMotorista(): bool
    {
        return $this->role === 'motorista';
    }

    public function isPassageiro(): bool
    {
        return $this->role === 'passageiro';
    }
}