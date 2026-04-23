# GiroAPI (Serverless + PHP puro + MySQL)

API REST para aplicativo de táxi por rotas, com autenticação JWT e rotas em GeoJSON.

## Tecnologias

- PHP puro (sem framework)
- MySQL 8+
- JWT HS256 implementado manualmente
- Servidor Apache com mod_rewrite

## Estrutura

```
public/
  entrada.php                      # Ponto de entrada único da API
  .htaccess                        # Reescrita de URL para Apache
src/
  Controladores/
  Http/
  Seguranca/
  inicializacao.php
  Configuracao.php
  BancoDeDados.php
  Roteador.php
sql/esquema.sql                    # Estrutura e carga inicial
.env.exemplo
LEIAME.md
```

## Configuração

1. Copie `.env.exemplo` para `.env`.
2. Ajuste as variáveis de conexão com MySQL e `JWT_SECRET`.
3. Crie o banco e execute `sql/esquema.sql`.

Exemplo de criação no MySQL:

```sql
CREATE DATABASE giroapi CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE giroapi;
SOURCE sql/esquema.sql;
```

## Rodar localmente

Na raiz do projeto:

```bash
php -S localhost:8000 -t public
```

Health check:

```bash
GET http://localhost:8000/health
```

## Endpoints

### Autenticação

- `POST /auth/register`
- `POST /auth/login`

### Rotas (GeoJSON)

- `GET /routes`
- `GET /routes/{id}`
- `POST /routes` (JWT)

Payload exemplo para `POST /routes`:

```json
{
  "name": "Centro -> Aeroporto",
  "geojson": {
    "type": "Feature",
    "properties": {
      "distance_km": 18.5
    },
    "geometry": {
      "type": "LineString",
      "coordinates": [
        [-46.6333, -23.5505],
        [-46.4731, -23.4356]
      ]
    }
  }
}
```

### Corridas

- `POST /rides` (JWT)
- `GET /rides` (JWT)
- `GET /rides/{id}` (JWT)

Payload exemplo para `POST /rides`:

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

## Exemplo rápido de login e uso do token

```bash
curl -X POST http://localhost:8000/auth/login \
  -H "Content-Type: application/json" \
  -d '{"email":"admin@giroapi.local","password":"admin123"}'
```

Use o `access_token` no cabeçalho:

```bash
Authorization: Bearer SEU_TOKEN_AQUI
```

## Deploy Apache

1. Aponte o `DocumentRoot` do VirtualHost para a pasta `public/`.
2. Certifique-se de que `mod_rewrite` está habilitado (`a2enmod rewrite`).
3. O arquivo `public/.htaccess` já encaminha todas as requisições para `entrada.php`.
4. Copie `.env.exemplo` para `.env` na raiz do projeto e preencha as variáveis.

Exemplo mínimo de VirtualHost:

```apacheconf
<VirtualHost *:80>
    ServerName giroapi.local
    DocumentRoot /var/www/giroapi/public

    <Directory /var/www/giroapi/public>
        AllowOverride All
        Require all granted
    </Directory>
</VirtualHost>
```
