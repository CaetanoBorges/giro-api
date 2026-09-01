<?php

namespace App\Repositories\Implementations;

use App\Repositories\Interfaces\FavoriteRouteRepositoryInterface;
use App\Models\FavoriteRoute;
use PDO;

class FavoriteRouteRepository extends BaseRepository implements FavoriteRouteRepositoryInterface
{
    protected function initialize(): void
    {
        $this->table = 'favorite_routes';
        $this->modelClass = FavoriteRoute::class;
        $this->fillable = [
            'id', 'user_id', 'route_id', 'origem', 'destino', 
            'segments', 'added_at'
        ];
    }
    
    protected function mapToModel(array $data): object
    {
        $favorite = new FavoriteRoute();
        $favorite->id = $data['id'];
        $favorite->origem = $data['origem'];
        $favorite->destino = $data['destino'];
        $favorite->segments = json_decode($data['segments'] ?? '[]', true);
        $favorite->addedAt = $data['added_at'];
        return $favorite;
    }
    
    protected function mapToDatabase(object $model): array
    {
        if (!$model instanceof FavoriteRoute) {
            throw new \InvalidArgumentException('Model must be instance of FavoriteRoute');
        }
        
        return [
            'id' => $model->id ?? $this->generateUuid(),
            'user_id' => $model->userId,
            'route_id' => $model->routeId,
            'origem' => $model->origem,
            'destino' => $model->destino,
            'segments' => json_encode($model->segments),
            'added_at' => $model->addedAt ?? date('Y-m-d H:i:s')
        ];
    }
    
    public function findByDriver(string $driverId): array
    {
        $sql = "
            SELECT f.*, r.geometry, r.style 
            FROM {$this->table} f
            JOIN routes r ON f.route_id = r.id
            WHERE f.user_id = :user_id
            ORDER BY f.added_at DESC
        ";
        $stmt = $this->db->prepare($sql);
        $stmt->execute([':user_id' => $driverId]);
        $results = $stmt->fetchAll(PDO::FETCH_ASSOC);
        return array_map([$this, 'mapToModel'], $results);
    }
    
    public function findByRouteId(string $routeId): ?FavoriteRoute
    {
        $sql = "SELECT * FROM {$this->table} WHERE route_id = :route_id";
        $stmt = $this->db->prepare($sql);
        $stmt->execute([':route_id' => $routeId]);
        $data = $stmt->fetch(PDO::FETCH_ASSOC);
        return $data ? $this->mapToModel($data) : null;
    }
    
    public function addFavorite(string $driverId, string $routeId): FavoriteRoute
    {
        // Verificar se já é favorito
        if ($this->isFavorite($driverId, $routeId)) {
            throw new \Exception("Rota já adicionada aos favoritos");
        }
        
        // Buscar dados da rota
        $stmt = $this->db->prepare("SELECT origem, destino FROM routes WHERE id = :id");
        $stmt->execute([':id' => $routeId]);
        $route = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if (!$route) {
            throw new \Exception("Rota não encontrada");
        }
        
        $data = [
            'user_id' => $driverId,
            'route_id' => $routeId,
            'origem' => $route['origem'],
            'destino' => $route['destino']
        ];
        
        return $this->create($data);
    }
    
    public function removeFavorite(string $driverId, string $routeId): bool
    {
        $sql = "DELETE FROM {$this->table} WHERE user_id = :user_id AND route_id = :route_id";
        $stmt = $this->db->prepare($sql);
        return $stmt->execute([':user_id' => $driverId, ':route_id' => $routeId]);
    }
    
    public function isFavorite(string $driverId, string $routeId): bool
    {
        $sql = "SELECT COUNT(*) FROM {$this->table} WHERE user_id = :user_id AND route_id = :route_id";
        $stmt = $this->db->prepare($sql);
        $stmt->execute([':user_id' => $driverId, ':route_id' => $routeId]);
        return (int) $stmt->fetchColumn() > 0;
    }
    
    public function getFavoriteRoutesWithDetails(string $driverId): array
    {
        $sql = "
            SELECT 
                f.*,
                r.geometry,
                r.style,
                r.distance_km,
                r.duration_minutes
            FROM {$this->table} f
            JOIN routes r ON f.route_id = r.id
            WHERE f.user_id = :user_id
            ORDER BY f.added_at DESC
        ";
        $stmt = $this->db->prepare($sql);
        $stmt->execute([':user_id' => $driverId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }
    
    public function countFavoritesByDriver(string $driverId): int
    {
        $sql = "SELECT COUNT(*) FROM {$this->table} WHERE user_id = :user_id";
        $stmt = $this->db->prepare($sql);
        $stmt->execute([':user_id' => $driverId]);
        return (int) $stmt->fetchColumn();
    }
    
    public function getMostFavoritedRoutes(int $limit = 10): array
    {
        $sql = "
            SELECT 
                r.id,
                r.origem,
                r.destino,
                COUNT(f.id) as favorite_count
            FROM routes r
            JOIN favorite_routes f ON r.id = f.route_id
            WHERE r.active = 1
            GROUP BY r.id, r.origem, r.destino
            ORDER BY favorite_count DESC
            LIMIT :limit
        ";
        $stmt = $this->db->prepare($sql);
        $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }
}