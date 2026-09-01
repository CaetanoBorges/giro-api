<?php

namespace App\Models;
use DateTime;
use JsonSerializable;


/**
 * Vehicle - Veículo do motorista
 */
class Vehicle extends BaseModel
{
    protected array $fillable = [
        'marca',
        'modelo',
        'ano',
        'matricula',
        'cor',
        'categoria',
        'lugares',
        'seguro',
        'licenca',
        'updatedAt'
    ];

    public ?string $marca;
    public ?string $modelo;
    public ?string $ano;
    public ?string $matricula;
    public ?string $cor;
    public string $categoria = 'Carro';
    public string $lugares = '4';
    public ?string $seguro;
    public ?string $licenca;
    public ?string $updatedAt;

    private array $validCores = [
        'Branco', 'Preto', 'Cinzento', 'Prateado', 'Azul', 
        'Vermelho', 'Verde', 'Amarelo', 'Laranja', 'Outro'
    ];
    private array $validCategorias = ['Carro', 'Moto'];
    private array $validLugares = ['1', '2', '3', '4'];
    private array $lockedFields = ['marca', 'modelo', 'ano', 'matricula', 'categoria'];

    private ?DateTime $firstSaveTime = null;
    private bool $isLocked = false;

    public function __construct(array $data = [])
    {
        $this->marca = $data['marca'] ?? null;
        $this->modelo = $data['modelo'] ?? null;
        $this->ano = $data['ano'] ?? null;
        $this->matricula = $data['matricula'] ?? null;
        $this->cor = $data['cor'] ?? null;
        $this->categoria = $data['categoria'] ?? 'Carro';
        $this->lugares = $data['lugares'] ?? '4';
        $this->seguro = $data['seguro'] ?? null;
        $this->licenca = $data['licenca'] ?? null;
        $this->updatedAt = $data['updatedAt'] ?? date('Y-m-d\TH:i:s.000\Z');
    }

    public function validate(): array
    {
        $errors = [];

        if (empty($this->marca)) {
            $errors['marca'] = 'Marca é obrigatória';
        }
        if (empty($this->modelo)) {
            $errors['modelo'] = 'Modelo é obrigatório';
        }
        if (empty($this->ano)) {
            $errors['ano'] = 'Ano é obrigatório';
        }
        if (empty($this->matricula)) {
            $errors['matricula'] = 'Matrícula é obrigatória';
        }
        if (empty($this->cor)) {
            $errors['cor'] = 'Cor é obrigatória';
        } elseif (!in_array($this->cor, $this->validCores)) {
            $errors['cor'] = 'Cor inválida';
        }
        if (!in_array($this->categoria, $this->validCategorias)) {
            $errors['categoria'] = 'Categoria deve ser "Carro" ou "Moto"';
        }
        if (!in_array($this->lugares, $this->validLugares)) {
            $errors['lugares'] = 'Lugares deve ser 1, 2, 3 ou 4';
        }

        return $errors;
    }

    public function isLockedForEdit(): bool
    {
        return $this->isLocked;
    }

    public function checkLockStatus(DateTime $firstSaveTime): void
    {
        $this->firstSaveTime = $firstSaveTime;
        $now = new DateTime();
        $diff = $now->getTimestamp() - $firstSaveTime->getTimestamp();
        $this->isLocked = $diff >= 48 * 3600; // 48 horas
    }

    public function getLockedFields(): array
    {
        if (!$this->isLocked) {
            return [];
        }
        return $this->lockedFields;
    }

    public function canEditField(string $field): bool
    {
        if (!in_array($field, $this->lockedFields)) {
            return true;
        }
        return !$this->isLocked;
    }

    public function getVehicleType(): string
    {
        return $this->categoria === 'Moto' ? 'moto' : 'carro';
    }

    public function getMaxPassengers(): int
    {
        return (int)$this->lugares;
    }
}
