<?php

namespace App\Repositories\Implementations;

use App\Repositories\Interfaces\UserRepositoryInterface;
use App\Models\Session;
use App\Models\DocumentData; 
use PDO;

class UserRepository extends BaseRepository implements UserRepositoryInterface
{
    protected function initialize(): void
    {
        $this->table = 'users';
        $this->modelClass = Session::class;
        $this->fillable = [
            'id', 'name', 'email', 'password', 'phone', 'role',
            'email_verified', 'phone_verified', 'avatar', 'provincia',
            'created_at', 'updated_at', 'deleted_at'
        ];
        $this->hidden = ['password', 'deleted_at'];
    }
    
    protected function mapToModel(array $data): object
    {
        $session = new Session();
        $session->id = $data['id'];
        $session->name = $data['name'];
        $session->email = $data['email'];
        $session->phone = $data['phone'];
        $session->role = $data['role'];
        $session->createdAt = $data['created_at'];
        $session->emailVerified = (bool) $data['email_verified'];
        $session->phoneVerified = (bool) $data['phone_verified'];
        $session->avatar = $data['avatar'];
        $session->provincia = $data['provincia'];
        
        // Buscar document_data se existir
        $stmt = $this->db->prepare("SELECT * FROM document_data WHERE user_id = :user_id");
        $stmt->execute([':user_id' => $data['id']]);
        $docData = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if ($docData) {
            $session->documentData = new DocumentData([
                'scanId' => $docData['scan_id'],
                'campos' => [
                    'nome' => $docData['nome'],
                    'numero' => $docData['numero'],
                    'provincia' => $docData['provincia'],
                    'nascimento' => $docData['nascimento'],
                    'genero' => $docData['genero'],
                    'estado' => $docData['estado'],
                    'validade' => $docData['validade']
                ]
            ]);
        }
        
        // Buscar subscription se for motorista
        if ($data['role'] === 'motorista') {
            $stmt = $this->db->prepare("SELECT * FROM subscriptions WHERE user_id = :user_id");
            $stmt->execute([':user_id' => $data['id']]);
            $sub = $stmt->fetch(PDO::FETCH_ASSOC);
            if ($sub) {
                $session->subscriptionStart = $sub['start_date'];
                $session->subscriptionEnd = $sub['end_date'];
                $session->subscriptionStatus = $sub['active'] ? 'active' : 'inactive';
            }
        }
        
        return $session;
    }
    
    protected function mapToDatabase(object $model): array
    {
        if (!$model instanceof Session) {
            throw new \InvalidArgumentException('Model must be instance of Session');
        }
        
        return [
            'id' => $model->id,
            'name' => $model->name,
            'email' => $model->email,
            'password' => $model->password ?? '',
            'phone' => $model->phone,
            'role' => $model->role,
            'email_verified' => $model->emailVerified ? 1 : 0,
            'phone_verified' => $model->phoneVerified ? 1 : 0,
            'avatar' => $model->avatar,
            'provincia' => $model->provincia,
            'created_at' => $model->createdAt,
            'updated_at' => date('Y-m-d H:i:s')
        ];
    }
    
    //CRIADA MANUALMENTE PARA CRIAR USUÁRIO COM DOCUMENTO
    public function createUser(string $data): array
    {
        $dataArray = json_decode($data, true);
        if (json_last_error() !== JSON_ERROR_NONE) {
            throw new \InvalidArgumentException('Invalid JSON data provided');
        }   
        $id = $this->generateUuid();

        $this->beginTransaction();
        
        try{
            $stmt = $this->db->prepare("
            INSERT INTO {$this->table} (id, name, email, password, phone, role)
            VALUES (:id, :name, :email, :password, :phone, :role) ");
            $stmt->execute([
                ':id' => $id,
                ':name' => $dataArray['name'],
                ':email' => $dataArray['email'],
                ':password' => password_hash($dataArray['password'], PASSWORD_BCRYPT),
                ':phone' => $dataArray['phone'] ?? null,
                ':role' => $dataArray['role']
            ]);

            if (isset($dataArray['documentData'])) {
                $docData = $dataArray['documentData'];
                $stmt = $this->db->prepare("
                    INSERT INTO document_data (user_id, scan_id, nome, numero, provincia, nascimento, genero, estado, validade)
                    VALUES (:user_id, :scan_id, :nome, :numero, :provincia, :nascimento, :genero, :estado, :validade)
                ");
                $stmt->execute([
                    ':user_id' => $id,
                    ':scan_id' => $docData['scanId'],
                    ':nome' => $docData['campos']['nome'],
                    ':numero' => $docData['campos']['numero'],
                    ':provincia' => $docData['campos']['provincia'],
                    ':nascimento' => $docData['campos']['nascimento'],
                    ':genero' => $docData['campos']['genero'],
                    ':estado' => $docData['campos']['estado'],
                    ':validade' => $docData['campos']['validade']
                ]);
                
            }else{
                throw new \Exception("Document data is required for user creation");
            }


            $this->commitTransaction();
        } catch (\Exception $e) {
            $this->rollbackTransaction();
            throw $e;
        }
        
        return $dataArray;
    }
    
    public function findByEmail(string $email): ?Session
    {
        $stmt = $this->db->prepare("SELECT * FROM {$this->table} WHERE email = :email AND deleted_at IS NULL");
        $stmt->execute([':email' => $email]);
        $data = $stmt->fetch(PDO::FETCH_ASSOC);
        return $data ? $this->mapToModel($data) : null;
    }
    
    public function findByPhone(string $phone): ?Session
    {
        $stmt = $this->db->prepare("SELECT * FROM {$this->table} WHERE phone = :phone AND deleted_at IS NULL");
        $stmt->execute([':phone' => $phone]);
        $data = $stmt->fetch(PDO::FETCH_ASSOC);
        return $data ? $this->mapToModel($data) : null;
    }
    
    public function findByDocumentId(string $scanId): ?Session
    {
        $stmt = $this->db->prepare("
            SELECT u.* FROM users u 
            JOIN document_data d ON u.id = d.user_id 
            WHERE d.scan_id = :scan_id AND u.deleted_at IS NULL
        ");
        $stmt->execute([':scan_id' => $scanId]);
        $data = $stmt->fetch(PDO::FETCH_ASSOC);
        return $data ? $this->mapToModel($data) : null;
    }
    
    public function findByRole(string $role, array $criteria = []): array
    {
        $criteria['role'] = $role;
        return $this->findAll($criteria);
    }
    
    public function getDriversWithActiveSubscription(): array
    {
        $sql = "
            SELECT u.* FROM users u 
            JOIN subscriptions s ON u.id = s.user_id 
            WHERE u.role = 'motorista' 
            AND u.deleted_at IS NULL 
            AND s.active = 1 
            AND s.end_date > NOW()
        ";
        $stmt = $this->db->prepare($sql);
        $stmt->execute();
        $results = $stmt->fetchAll(PDO::FETCH_ASSOC);
        return array_map([$this, 'mapToModel'], $results);
    }
    
    public function getPassengersWithRideHistory(int $limit = 10): array
    {
        $sql = "
            SELECT 
                u.*, 
                COUNT(r.id) as total_rides,
                COALESCE(SUM(r.final_price), 0) as total_spent
            FROM users u 
            LEFT JOIN rides r ON u.id = r.passenger_id 
            WHERE u.role = 'passageiro' 
            AND u.deleted_at IS NULL 
            AND r.status = 'completed'
            GROUP BY u.id 
            ORDER BY total_rides DESC 
            LIMIT :limit
        ";
        $stmt = $this->db->prepare($sql);
        $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
        $stmt->execute();
        $results = $stmt->fetchAll(PDO::FETCH_ASSOC);
        return array_map([$this, 'mapToModel'], $results);
    }
    
    public function updateEmail(string $userId, string $newEmail): Session
    {
        $user = $this->find($userId);
        if (!$user) {
            throw new \Exception("Usuário não encontrado");
        }
        
        // Verificar se email já existe
        $existing = $this->findByEmail($newEmail);
        if ($existing && $existing->id !== $userId) {
            throw new \Exception("Este e-mail já está em uso");
        }
        
        return $this->update($userId, [
            'email' => $newEmail,
            'email_verified' => false
        ]);
    }
    
    public function updatePhone(string $userId, string $newPhone): Session
    {
        $user = $this->find($userId);
        if (!$user) {
            throw new \Exception("Usuário não encontrado");
        }
        
        // Verificar se telefone já existe
        $existing = $this->findByPhone($newPhone);
        if ($existing && $existing->id !== $userId) {
            throw new \Exception("Este telefone já está em uso");
        }
        
        return $this->update($userId, [
            'phone' => $newPhone,
            'phone_verified' => false
        ]);
    }
    
    public function verifyEmail(string $userId): bool
    {
        $result = $this->update($userId, ['email_verified' => true]);
        return $result !== null;
    }
    
    public function verifyPhone(string $userId): bool
    {
        $result = $this->update($userId, ['phone_verified' => true]);
        return $result !== null;
    }
    
    public function getDriverStats(string $driverId): array
    {
        $sql = "
            SELECT 
                COUNT(CASE WHEN r.status = 'completed' THEN 1 END) as total_rides,
                COALESCE(SUM(r.final_price), 0) as total_earnings,
                COALESCE(AVG(r.final_price), 0) as avg_earnings,
                COUNT(CASE WHEN r.status = 'cancelled' AND r.cancelled_by = 'motorista' THEN 1 END) as cancelled_rides,
                COALESCE(AVG(rv.rating), 0) as avg_rating,
                COUNT(rv.id) as total_reviews
            FROM users u 
            LEFT JOIN rides r ON u.id = r.driver_id 
            LEFT JOIN reviews rv ON u.id = rv.reviewed_id AND rv.author_role = 'passageiro'
            WHERE u.id = :driver_id
            GROUP BY u.id
        ";
        $stmt = $this->db->prepare($sql);
        $stmt->execute([':driver_id' => $driverId]);
        return $stmt->fetch(PDO::FETCH_ASSOC) ?: [];
    }
    
    public function getPassengerStats(string $passengerId): array
    {
        $sql = "
            SELECT 
                COUNT(r.id) as total_rides,
                COALESCE(SUM(r.final_price), 0) as total_spent,
                COALESCE(AVG(r.final_price), 0) as avg_spent,
                COUNT(CASE WHEN r.status = 'cancelled' THEN 1 END) as cancelled_rides,
                COALESCE(AVG(rv.rating), 0) as avg_rating_given,
                COUNT(rv.id) as total_reviews
            FROM users u 
            LEFT JOIN rides r ON u.id = r.passenger_id 
            LEFT JOIN reviews rv ON u.id = rv.reviewed_id AND rv.author_role = 'motorista'
            WHERE u.id = :passenger_id
            GROUP BY u.id
        ";
        $stmt = $this->db->prepare($sql);
        $stmt->execute([':passenger_id' => $passengerId]);
        return $stmt->fetch(PDO::FETCH_ASSOC) ?: [];
    }
    
    public function searchUsers(string $query, array $filters = []): array
    {
        $sql = "SELECT * FROM {$this->table} WHERE deleted_at IS NULL";
        $params = [];
        
        // Busca por nome, email ou telefone
        $sql .= " AND (name LIKE :query OR email LIKE :query OR phone LIKE :query)";
        $params[':query'] = "%{$query}%";
        
        // Aplicar filtros
        if (!empty($filters['role'])) {
            $sql .= " AND role = :role";
            $params[':role'] = $filters['role'];
        }
        
        if (!empty($filters['provincia'])) {
            $sql .= " AND provincia = :provincia";
            $params[':provincia'] = $filters['provincia'];
        }
        
        if (isset($filters['email_verified'])) {
            $sql .= " AND email_verified = :email_verified";
            $params[':email_verified'] = $filters['email_verified'] ? 1 : 0;
        }
        
        $sql .= " ORDER BY name ASC LIMIT 50";
        
        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        $results = $stmt->fetchAll(PDO::FETCH_ASSOC);
        return array_map([$this, 'mapToModel'], $results);
    }
}