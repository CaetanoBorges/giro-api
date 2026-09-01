<?php

namespace App\Models;
use DateTime;
use JsonSerializable;

/**
 * Review - Avaliação
 */
class Review extends BaseModel
{
    protected array $fillable = [
        'rideId',
        'authorId',
        'authorRole',
        'reviewedId',
        'rating',
        'tags',
        'comment',
        'createdAt'
    ];

    public ?string $rideId;
    public ?string $authorId;
    public string $authorRole;
    public ?string $reviewedId;
    public ?int $rating;
    public array $tags = [];
    public ?string $comment;
    public ?string $createdAt;

    private array $positiveTags = [
        'Pontual', 'Educado', 'Carro limpo', 
        'Boa conversa', 'Direção suave', 'Prestativo'
    ];
    private array $negativeTags = [
        'Atrasado', 'Rota errada', 'Carro sujo', 
        'Condução perigosa', 'Grosseiro'
    ];
    private array $allTags = [];

    public function __construct(array $data = [])
    {
        $this->rideId = $data['rideId'] ?? null;
        $this->authorId = $data['authorId'] ?? null;
        $this->authorRole = $data['authorRole'] ?? 'passageiro';
        $this->reviewedId = $data['reviewedId'] ?? null;
        $this->rating = $data['rating'] ?? null;
        $this->tags = $data['tags'] ?? [];
        $this->comment = $data['comment'] ?? null;
        $this->createdAt = $data['createdAt'] ?? date('Y-m-d\TH:i:s.000\Z');
        $this->allTags = array_merge($this->positiveTags, $this->negativeTags);
    }

    public function validate(): array
    {
        $errors = [];

        if (empty($this->rideId)) {
            $errors['rideId'] = 'ID da corrida é obrigatório';
        }
        if ($this->rating === null || $this->rating < 1 || $this->rating > 5) {
            $errors['rating'] = 'A avaliação é obrigatória (1-5 estrelas)';
        }
        if ($this->comment && strlen($this->comment) > 300) {
            $errors['comment'] = 'Comentário deve ter no máximo 300 caracteres';
        }
        foreach ($this->tags as $tag) {
            if (!in_array($tag, $this->allTags)) {
                $errors['tags'] = "Tag inválida: $tag";
                break;
            }
        }

        return $errors;
    }

    public function isValidTag(string $tag): bool
    {
        return in_array($tag, $this->allTags);
    }

    public function isPositiveTag(string $tag): bool
    {
        return in_array($tag, $this->positiveTags);
    }

    public function isNegativeTag(string $tag): bool
    {
        return in_array($tag, $this->negativeTags);
    }
}
