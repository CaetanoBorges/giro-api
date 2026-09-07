<?php

namespace App\Models;
use DateTime;
use JsonSerializable;

/**
 * DocumentData - Dados do BI escaneado
 */
class DocumentData extends BaseModel
{
    protected array $fillable = [
        'scanId',
        'campos'
    ];

    public ?string $scanId;
    public ?array $campos;

    public function __construct(array $data = [])
    {
        $this->scanId = $data['scanId'] ?? null;
        $this->campos = $data['campos'] ?? [
            'nome' => null,
            'numero' => null,
            'provincia' => null,
            'nascimento' => null,
            'genero' => null,
            'estado' => null,
            'validade' => null
        ];

        return $this->campos;
    }

    public function validate(): array
    {
        $errors = [];
        if (empty($this->scanId)) {
            $errors['scanId'] = 'ScanId é obrigatório';
        }
        if (empty($this->campos['nome'])) {
            $errors['campos.nome'] = 'Nome é obrigatório';
        }
        if (empty($this->campos['numero'])) {
            $errors['campos.numero'] = 'Número do BI é obrigatório';
        }
        return $errors;
    }
}