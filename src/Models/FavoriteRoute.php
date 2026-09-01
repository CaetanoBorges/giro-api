<?php

namespace App\Models;
use DateTime;
use JsonSerializable;


/**
 * FavoriteRoute - Rota favorita
 */
class FavoriteRoute extends BaseModel
{
    protected array $fillable = [
        'id',
        'origem',
        'destino',
        'segments',
        'addedAt'
    ];

    public ?string $id;
    public ?string $origem;
    public ?string $destino;
    public array $segments = [];
    public ?string $addedAt;

    public function __construct(array $data = [])
    {
        $this->id = $data['id'] ?? null;
        $this->origem = $data['origem'] ?? null;
        $this->destino = $data['destino'] ?? null;
        $this->segments = $data['segments'] ?? [];
        $this->addedAt = $data['addedAt'] ?? date('Y-m-d\TH:i:s.000\Z');
    }

    public function validate(): array
    {
        $errors = [];
        if (empty($this->id)) {
            $errors['id'] = 'ID da rota é obrigatório';
        }
        if (empty($this->origem)) {
            $errors['origem'] = 'Origem é obrigatória';
        }
        if (empty($this->destino)) {
            $errors['destino'] = 'Destino é obrigatório';
        }
        return $errors;
    }
}
