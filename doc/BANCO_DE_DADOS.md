# Banco de Dados

## Estrutura de Tabelas

### Tabela: users

Armazena informações de usuários do sistema.

**Coluna:** `id`
- Tipo: `BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY`
- Descrição: Identificador único do usuário
- Gerado automaticamente ao inserir

**Coluna:** `name`
- Tipo: `VARCHAR(120) NOT NULL`
- Descrição: Nome completo do usuário
- Obrigatório, máximo 120 caracteres

**Coluna:** `email`
- Tipo: `VARCHAR(190) NOT NULL UNIQUE`
- Descrição: Email do usuário
- Único no banco (não pode duplicar)
- Máximo 190 caracteres (limite UNIQUE no InnoDB)

**Coluna:** `password_hash`
- Tipo: `VARCHAR(255) NOT NULL`
- Descrição: Hash bcrypt da senha
- Armazenado com `password_hash(..., PASSWORD_BCRYPT)`

**Coluna:** `role`
- Tipo: `ENUM('passenger', 'driver', 'admin') NOT NULL DEFAULT 'passenger'`
- Descrição: Tipo de usuário no sistema
- Valores permitidos: `passenger`, `driver`, `admin`
- Padrão: `passenger`

**Coluna:** `created_at`
- Tipo: `TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP`
- Descrição: Data/hora de criação do registro
- Preenchido automaticamente

---

### Tabela: taxi_routes

Armazena rotas de táxi em formato GeoJSON.

**Coluna:** `id`
- Tipo: `BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY`
- Descrição: Identificador único da rota

**Coluna:** `name`
- Tipo: `VARCHAR(150) NOT NULL`
- Descrição: Nome descritivo da rota (ex: "Centro -> Aeroporto")

**Coluna:** `geojson`
- Tipo: `JSON NOT NULL`
- Descrição: Geometria completa em formato GeoJSON
- Armazena Feature ou FeatureCollection com LineString/MultiLineString
- Exemplo:
  ```json
  {
    "type": "Feature",
    "geometry": {
      "type": "LineString",
      "coordinates": [[-46.6, -23.5], [-46.4, -23.4]]
    }
  }
  ```

**Coluna:** `created_by`
- Tipo: `BIGINT UNSIGNED NOT NULL`
- Descrição: ID do usuário que criou a rota
- Chave estrangeira → `users(id)`

**Coluna:** `created_at`
- Tipo: `TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP`
- Descrição: Data/hora de criação

---

### Tabela: rides

Armazena corridas solicitadas, representando uma viagem de A para B.

**Coluna:** `id`
- Tipo: `BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY`
- Descrição: Identificador único da corrida

**Coluna:** `passenger_id`
- Tipo: `BIGINT UNSIGNED NOT NULL`
- Descrição: ID do passageiro que solicitou
- Chave estrangeira → `users(id)`

**Coluna:** `driver_id`
- Tipo: `BIGINT UNSIGNED NULL`
- Descrição: ID do motorista aceito (NULL até aceitar)
- Chave estrangeira → `users(id)`

**Coluna:** `route_id`
- Tipo: `BIGINT UNSIGNED NOT NULL`
- Descrição: ID da rota na qual a corrida ocorre
- Chave estrangeira → `taxi_routes(id)`

**Coluna:** `pickup_geojson`
- Tipo: `JSON NOT NULL`
- Descrição: Ponto de coleta em formato GeoJSON Point
- Exemplo:
  ```json
  {
    "type": "Point",
    "coordinates": [-46.6289, -23.5629]
  }
  ```

**Coluna:** `dropoff_geojson`
- Tipo: `JSON NOT NULL`
- Descrição: Ponto de destino em formato GeoJSON Point

**Coluna:** `status`
- Tipo: `ENUM('requested', 'accepted', 'in_progress', 'finished', 'cancelled') NOT NULL DEFAULT 'requested'`
- Descrição: Estado atual da corrida
- Estados:
  - `requested`: Aguardando aceitação
  - `accepted`: Motorista aceitou
  - `in_progress`: Corrida em andamento
  - `finished`: Corrida concluída
  - `cancelled`: Cancelada

**Coluna:** `created_at`
- Tipo: `TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP`
- Descrição: Data/hora de solicitação

---

## Relacionamentos

```
users (1) ──── (N) taxi_routes
                     ↓ created_by

users (1) ──── (N) rides
     ↓ passenger_id │ driver_id

taxi_routes (1) ──── (N) rides
                ↓ route_id
```

## Índices

### users
- `PRIMARY KEY (id)` → Busca por ID
- `UNIQUE KEY (email)` → Evita duplicação, busca por email rápida

### taxi_routes
- `PRIMARY KEY (id)` → Busca por ID
- `FOREIGN KEY (created_by)` → Integridade referencial
- Implícito: Índice em `created_by` para JOIN

### rides
- `PRIMARY KEY (id)` → Busca por ID
- `FOREIGN KEY (passenger_id)` → Filtro por passageiro
- `FOREIGN KEY (driver_id)` → Filtro por motorista
- `FOREIGN KEY (route_id)` → Filtro por rota

## Queries Comuns

### Listar corridas de um passageiro
```sql
SELECT r.* FROM rides r
WHERE r.passenger_id = ?
ORDER BY r.created_at DESC;
```

### Listar corridas aceitas por um motorista
```sql
SELECT r.* FROM rides r
WHERE r.driver_id = ? AND r.status != 'cancelled'
ORDER BY r.created_at DESC;
```

### Detalhes de corrida com nome da rota
```sql
SELECT 
    r.*,
    tr.name AS route_name
FROM rides r
INNER JOIN taxi_routes tr ON tr.id = r.route_id
WHERE r.id = ?;
```

### Validar email único na criação
```sql
SELECT id FROM users WHERE email = ? LIMIT 1;
```

## Considerações

- **UTF-8**: Todas as tabelas usam `utf8mb4_unicode_ci`
- **JSON**: Suporte nativo do MySQL 5.7+
- **Soft Deletes**: Não implementado (pode adicionar coluna `deleted_at`)
- **Auditoria**: Não implementada (pode adicionar `updated_at` com trigger)
