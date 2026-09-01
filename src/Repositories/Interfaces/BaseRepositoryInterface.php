<?php

namespace App\Repositories\Interfaces;

/**
 * Interface Base Repository
 * Define os métodos comuns para todos os repositórios
 */
interface BaseRepositoryInterface
{
    public function find(string $id): ?object;
    public function findAll(array $criteria = [], array $orderBy = [], int $limit = null, int $offset = null): array;
    public function create(array $data): object;
    public function update(string $id, array $data): object;
    public function delete(string $id): bool;
    public function count(array $criteria = []): int;
    public function exists(string $id): bool;
    public function beginTransaction(): void;
    public function commitTransaction(): void;
    public function rollbackTransaction(): void;
}