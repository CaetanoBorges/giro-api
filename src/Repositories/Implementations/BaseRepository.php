<?php

namespace App\Repositories\Implementations;

use App\Repositories\Interfaces\BaseRepositoryInterface;
use App\Models\BaseModel;
use PDO;
use PDOException;

/**
 * Repositório Base Abstrato
 * Implementa métodos comuns para todos os repositórios 
 */
abstract class BaseRepository implements BaseRepositoryInterface
{
    protected PDO $db;
    protected string $table;
    protected string $modelClass;
    protected array $fillable;
    protected array $hidden = [];
    protected string $primaryKey = 'id';
    
    public function __construct(PDO $db)
    {
        $this->db = $db;
        $this->initialize();
    }
    
    abstract protected function initialize(): void;
    abstract protected function mapToModel(array $data): object;
    abstract protected function mapToDatabase(object $model): array;
    
    public function find(string $id): ?object
    {
        $stmt = $this->db->prepare("SELECT * FROM {$this->table} WHERE {$this->primaryKey} = :id AND deleted_at IS NULL");
        $stmt->execute([':id' => $id]);
        $data = $stmt->fetch(PDO::FETCH_ASSOC);
        
        return $data ? $this->mapToModel($data) : null;
    }
    
    public function findAll(array $criteria = [], array $orderBy = [], int $limit = null, int $offset = null): array
    {
        $sql = "SELECT * FROM {$this->table} WHERE deleted_at IS NULL";
        $params = [];
        
        // Aplicar critérios
        foreach ($criteria as $key => $value) {
            if (is_array($value)) {
                $placeholders = implode(',', array_fill(0, count($value), '?'));
                $sql .= " AND {$key} IN ({$placeholders})";
                $params = array_merge($params, $value);
            } else {
                $sql .= " AND {$key} = :{$key}";
                $params[":{$key}"] = $value;
            }
        }
        
        // Aplicar ordenação
        foreach ($orderBy as $column => $direction) {
            $sql .= " ORDER BY {$column} {$direction}";
        }
        
        // Aplicar limites
        if ($limit !== null) {
            $sql .= " LIMIT {$limit}";
            if ($offset !== null) {
                $sql .= " OFFSET {$offset}";
            }
        }
        
        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        $results = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        return array_map([$this, 'mapToModel'], $results);
    }
    
    public function create(array $data): object
    {
        $model = $this->mapToModel($data);
        $dbData = $this->mapToDatabase($model);
        
        // Remover campos não preenchíveis
        $dbData = array_intersect_key($dbData, array_flip($this->fillable));
        
        $columns = implode(', ', array_keys($dbData));
        $placeholders = ':' . implode(', :', array_keys($dbData));
        
        $sql = "INSERT INTO {$this->table} ({$columns}) VALUES ({$placeholders})";
        $stmt = $this->db->prepare($sql);
        
        foreach ($dbData as $key => $value) {
            $stmt->bindValue(":{$key}", $value);
        }
        
        $stmt->execute();
        
        // Para modelos com UUID, o ID já foi gerado
        if (!isset($dbData[$this->primaryKey])) {
            $id = $this->db->lastInsertId();
            return $this->find($id);
        }
        
        return $this->find($dbData[$this->primaryKey]);
    }
    
    public function update(string $id, array $data): object
    {
        $model = $this->find($id);
        if (!$model) {
            throw new \Exception("Registro não encontrado: {$id}");
        }
        
        // Atualizar modelo com novos dados
        foreach ($data as $key => $value) {
            if (property_exists($model, $key)) {
                $model->$key = $value;
            }
        }
        
        $dbData = $this->mapToDatabase($model);
        $dbData = array_intersect_key($dbData, array_flip($this->fillable));
        
        $setClause = [];
        foreach (array_keys($dbData) as $key) {
            $setClause[] = "{$key} = :{$key}";
        }
        
        $sql = "UPDATE {$this->table} SET " . implode(', ', $setClause) . 
               " WHERE {$this->primaryKey} = :id AND deleted_at IS NULL";
        
        $stmt = $this->db->prepare($sql);
        foreach ($dbData as $key => $value) {
            $stmt->bindValue(":{$key}", $value);
        }
        $stmt->bindValue(":id", $id);
        $stmt->execute();
        
        return $this->find($id);
    }
    
    public function delete(string $id): bool
    {
        // Soft delete
        $sql = "UPDATE {$this->table} SET deleted_at = NOW() WHERE {$this->primaryKey} = :id";
        $stmt = $this->db->prepare($sql);
        return $stmt->execute([':id' => $id]);
    }
    
    public function hardDelete(string $id): bool
    {
        $sql = "DELETE FROM {$this->table} WHERE {$this->primaryKey} = :id";
        $stmt = $this->db->prepare($sql);
        return $stmt->execute([':id' => $id]);
    }
    
    public function count(array $criteria = []): int
    {
        $sql = "SELECT COUNT(*) FROM {$this->table} WHERE deleted_at IS NULL";
        $params = [];
        
        foreach ($criteria as $key => $value) {
            if (is_array($value)) {
                $placeholders = implode(',', array_fill(0, count($value), '?'));
                $sql .= " AND {$key} IN ({$placeholders})";
                $params = array_merge($params, $value);
            } else {
                $sql .= " AND {$key} = :{$key}";
                $params[":{$key}"] = $value;
            }
        }
        
        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        return (int) $stmt->fetchColumn();
    }
    
    public function exists(string $id): bool
    {
        $sql = "SELECT COUNT(*) FROM {$this->table} WHERE {$this->primaryKey} = :id AND deleted_at IS NULL";
        $stmt = $this->db->prepare($sql);
        $stmt->execute([':id' => $id]);
        return (int) $stmt->fetchColumn() > 0;
    }
    
    public function beginTransaction(): void
    {
        $this->db->beginTransaction();
    }
    
    public function commitTransaction(): void
    {
        $this->db->commit();
    }
    
    public function rollbackTransaction(): void
    {
        $this->db->rollBack();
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
}