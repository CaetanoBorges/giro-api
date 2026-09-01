<?php

// database/seeds/Seed.php

namespace Database\Seeds;

use Database\Factories\UserFactory;
use Database\Factories\RideFactory;
use Database\Factories\VehicleFactory;
use PDO;

/**
 * Classe base para seeds
 */
abstract class Seed
{
    protected PDO $db;
    
    public function __construct(PDO $db)
    {
        $this->db = $db;
    }
    
    abstract public function run(): void;
    
    protected function insert(string $table, array $data): void
    {
        $columns = implode(', ', array_keys($data));
        $placeholders = ':' . implode(', :', array_keys($data));
        
        $sql = "INSERT INTO {$table} ({$columns}) VALUES ({$placeholders})";
        $stmt = $this->db->prepare($sql);
        
        foreach ($data as $key => $value) {
            $stmt->bindValue(":{$key}", $value);
        }
        
        $stmt->execute();
    }
    
    protected function insertMultiple(string $table, array $rows): void
    {
        foreach ($rows as $row) {
            $this->insert($table, $row);
        }
    }
    
    protected function truncate(string $table): void
    {
        $this->db->exec("SET FOREIGN_KEY_CHECKS = 0");
        $this->db->exec("TRUNCATE TABLE {$table}");
        $this->db->exec("SET FOREIGN_KEY_CHECKS = 1");
    }
    
    protected function randomElement(array $array)
    {
        return $array[array_rand($array)];
    }
}