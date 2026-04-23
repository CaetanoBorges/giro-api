# Endpoints da API

## Autenticação

### POST /auth/register
Registra novo usuário no sistema.

**Requisição:**
```json
{
  "name": "João Silva",
  "email": "joao@example.com",
  "password": "senhaSegura123",
  "role": "passenger"
}
```

**Parâmetros obrigatórios:**
- `name` (string): Nome completo, não vazio
- `email` (string): Email válido e único
- `password` (string): Mínimo 6 caracteres
- `role` (string): `passenger`, `driver` ou `admin`

**Resposta de sucesso (201):**
```json
{
  "message": "Usuário criado com sucesso.",
  "user": {
    "id": 1,
    "name": "João Silva",
    "email": "joao@example.com",
    "role": "passenger"
  }
}
```

**Erros possíveis:**
- `422`: Dados inválidos
- `409`: Email já cadastrado

---

### POST /auth/login
Autentica usuário e retorna token JWT.

**Requisição:**
```json
{
  "email": "joao@example.com",
  "password": "senhaSegura123"
}
```

**Parâmetros obrigatórios:**
- `email` (string): Email cadastrado
- `password` (string): Senha correspondente

**Resposta de sucesso (200):**
```json
{
  "access_token": "eyJhbGc...",
  "token_type": "Bearer",
  "user": {
    "id": 1,
    "name": "João Silva",
    "email": "joao@example.com",
    "role": "passenger"
  }
}
```

**Erros possíveis:**
- `401`: Email ou senha inválidos

---

## Rotas (GeoJSON)

### GET /routes
Lista todas as rotas cadastradas.

**Sem autenticação**: Público

**Resposta de sucesso (200):**
```json
{
  "data": [
    {
      "id": 1,
      "name": "Centro -> Aeroporto",
      "geojson": {
        "type": "Feature",
        "geometry": {
          "type": "LineString",
          "coordinates": [[-46.6333, -23.5505], [-46.4731, -23.4356]]
        }
      },
      "created_by": 1,
      "created_at": "2026-04-23T10:00:00+00:00"
    }
  ]
}
```

---

### GET /routes/{id}
Obtém detalhes de uma rota específica.

**Parâmetros de rota:**
- `id` (integer): ID da rota

**Sem autenticação**: Público

**Resposta de sucesso (200):**
```json
{
  "data": {
    "id": 1,
    "name": "Centro -> Aeroporto",
    "geojson": { ... },
    "created_by": 1,
    "created_at": "2026-04-23T10:00:00+00:00"
  }
}
```

**Erros possíveis:**
- `404`: Rota não encontrada

---

### POST /routes
Cria nova rota com geometria GeoJSON.

**Requer autenticação**: Sim (JWT)

**Requisição:**
```json
{
  "name": "Centro -> Aeroporto",
  "geojson": {
    "type": "Feature",
    "geometry": {
      "type": "LineString",
      "coordinates": [[-46.6333, -23.5505], [-46.4731, -23.4356]]
    }
  }
}
```

**Parâmetros obrigatórios:**
- `name` (string): Nome descritivo da rota
- `geojson` (object): Feature ou FeatureCollection com LineString/MultiLineString

**Resposta de sucesso (201):**
```json
{
  "message": "Rota criada com sucesso.",
  "id": 2
}
```

**Erros possíveis:**
- `401`: Token ausente ou inválido
- `422`: GeoJSON inválido ou nome vazio

---

## Corridas

### POST /rides
Cria nova corrida vinculada a uma rota.

**Requer autenticação**: Sim (JWT)

**Requisição:**
```json
{
  "route_id": 1,
  "pickup_geojson": {
    "type": "Point",
    "coordinates": [-46.6289, -23.5629]
  },
  "dropoff_geojson": {
    "type": "Point",
    "coordinates": [-46.4731, -23.4356]
  }
}
```

**Parâmetros obrigatórios:**
- `route_id` (integer): ID de rota existente
- `pickup_geojson` (object): Point com coordenadas de coleta
- `dropoff_geojson` (object): Point com coordenadas de destino

**Resposta de sucesso (201):**
```json
{
  "message": "Corrida criada com sucesso.",
  "id": 5
}
```

**Erros possíveis:**
- `401`: Token ausente ou inválido
- `404`: Rota não encontrada
- `422`: GeoJSON inválido

---

### GET /rides
Lista corridas (filtradas conforme permissão do usuário).

**Requer autenticação**: Sim (JWT)

**Filtragem por papel:**
- `admin`: Vê todas as corridas
- `driver`: Vê apenas corridas atribuídas a ele
- `passenger`: Vê apenas as próprias corridas

**Resposta de sucesso (200):**
```json
{
  "data": [
    {
      "id": 5,
      "passenger_id": 1,
      "driver_id": null,
      "route_id": 1,
      "route_name": "Centro -> Aeroporto",
      "pickup_geojson": { "type": "Point", "coordinates": [...] },
      "dropoff_geojson": { "type": "Point", "coordinates": [...] },
      "status": "requested",
      "created_at": "2026-04-23T11:30:00+00:00"
    }
  ]
}
```

**Erros possíveis:**
- `401`: Token inválido ou expirado

---

### GET /rides/{id}
Obtém detalhes de uma corrida específica.

**Requer autenticação**: Sim (JWT)

**Parâmetros de rota:**
- `id` (integer): ID da corrida

**Permissões:**
- Admin vê qualquer corrida
- Passageiro/driver vê apenas se for parte da corrida

**Resposta de sucesso (200):**
```json
{
  "data": {
    "id": 5,
    "passenger_id": 1,
    "driver_id": null,
    "route_id": 1,
    "route_name": "Centro -> Aeroporto",
    "pickup_geojson": { ... },
    "dropoff_geojson": { ... },
    "status": "requested",
    "created_at": "2026-04-23T11:30:00+00:00"
  }
}
```

**Erros possíveis:**
- `401`: Token inválido
- `403`: Sem permissão para visualizar
- `404`: Corrida não encontrada

---

## Health Check

### GET /health
Verifica disponibilidade do serviço.

**Sem autenticação**: Público

**Resposta de sucesso (200):**
```json
{
  "status": "ok",
  "service": "giroapi",
  "timestamp": "2026-04-23T12:00:00+00:00"
}
```
