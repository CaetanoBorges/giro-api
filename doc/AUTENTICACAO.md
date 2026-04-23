# Autenticação e Segurança JWT

## O que é JWT?

JWT (JSON Web Token) é um padrão aberto (RFC 7519) para transmitir informações de forma segura entre partes.

**Estrutura:**
```
header.payload.signature

eyJhbGc...    eyJzdWI...    SflKxw...
[Base64]      [Base64]      [HMAC-SHA256]
```

## Implementação na GiroAPI

### 1. Criação de Token

**Classe:** `App\Seguranca\TokenJwt`
**Método:** `criar(array $claims): string`

**Fluxo:**
```php
// Claims informadas ao método
$claims = [
    'sub' => 1,           // Subject (ID do usuário)
    'email' => 'user@...',
    'role' => 'passenger'
];

// TokenJwt adiciona automaticamente
$payload = [
    'sub' => 1,
    'email' => 'user@...',
    'role' => 'passenger',
    'iat' => 1719154800,           // Issued at (quando foi criado)
    'exp' => 1719158400            // Expiration (iat + ttl)
];

// Retorna: header.payload.signature
return "eyJhbGc...eyJzdWI...SflKxw...";
```

**Algoritmo:** HMAC-SHA256
```
signature = HMAC-SHA256(
    base64url(header) + "." + base64url(payload),
    JWT_SECRET
)
```

### 2. Validação de Token

**Fluxo na requisição autenticada:**

```
Cliente envia:
Authorization: Bearer eyJhbGc...eyJzdWI...SflKxw...
                       ↓
Roteador extrai token:
token = "eyJhbGc...eyJzdWI...SflKxw..."
                       ↓
TokenJwt::decodificar(token)
                       ↓
Divide em 3 partes:
header = decodificarBase64Url("eyJhbGc...")
payload = decodificarBase64Url("eyJzdWI...")
signature = "SflKxw..."
                       ↓
Valida estrutura:
- Exatamente 3 partes? ✓
- header['alg'] == 'HS256'? ✓
- payload é array? ✓
                       ↓
Valida assinatura:
esperada = HMAC-SHA256(header.payload, JWT_SECRET)
recebida = signature
hash_equals(esperada, recebida) ? ✓
                       ↓
Valida expiração:
time() < payload['exp'] ? ✓
                       ↓
Retorna payload como array
Contexto['user'] = payload
```

### 3. Fluxo Completo de Autenticação

#### Registro
```
POST /auth/register
├─ Body: { name, email, password, role }
├─ ControladorAutenticacao::registrar()
│  ├─ Valida: name não vazio, email válido, password >= 6 chars
│  ├─ Valida: role em ['passenger','driver','admin']
│  ├─ Consulta: SELECT id FROM users WHERE email = ?
│  ├─ Se existe: Responde 409 Conflict
│  ├─ Se não: Insere novo usuário com password_hash(password, PASSWORD_BCRYPT)
│  └─ Responde: 201 Created com user data
└─ Cliente recebe ID de novo usuário
```

#### Login
```
POST /auth/login
├─ Body: { email, password }
├─ ControladorAutenticacao::entrar()
│  ├─ Consulta: SELECT * FROM users WHERE email = ?
│  ├─ Se não existe: Responde 401 Unauthorized
│  ├─ Se existe:
│  │  ├─ password_verify(password, user.password_hash)?
│  │  ├─ Se não: Responde 401 Unauthorized
│  │  └─ Se sim:
│  │     ├─ token = TokenJwt::criar({sub, email, role})
│  │     └─ Responde: 200 OK com access_token
└─ Cliente armazena token (localStorage, sessionStorage, etc)
```

#### Acesso Protegido
```
GET /rides
├─ Header: Authorization: Bearer eyJhbGc...
├─ Roteador::despachar()
│  ├─ Rota exige autenticação? Sim
│  ├─ Header Authorization presente e começa com "Bearer "? Sim
│  ├─ token = substr(Authorization, 7)
│  ├─ TokenJwt::decodificar(token)
│  │  ├─ Divide em 3 partes
│  │  ├─ Valida assinatura
│  │  ├─ Valida expiração
│  │  └─ Se OK: retorna payload array
│  ├─ contexto['user'] = payload
│  └─ Executa ControladorCorrida::listar(contexto)
├─ ControladorCorrida::listar()
│  ├─ usuarioId = contexto['user']['sub']
│  ├─ papel = contexto['user']['role']
│  ├─ Se admin: SELECT * FROM rides
│  ├─ Se driver: SELECT * FROM rides WHERE driver_id = ?
│  └─ Se passenger: SELECT * FROM rides WHERE passenger_id = ?
└─ Responde: 200 OK com corridas filtradas
```

## Segurança Implementada

### 1. Hash de Senha
```php
// Armazenar
$hash = password_hash($senha, PASSWORD_BCRYPT);
// Comparar
password_verify($senhaInformada, $hash);
```
- Algoritmo: bcrypt
- Custo: 10 iterações (padrão)
- Resistente a: Rainbow tables, força bruta otimizada
- Futuro-proof: Pode aumentar custo sem quebrar código

### 2. Assinatura JWT
```php
// Usa HMAC-SHA256 com segredo
// Impossível falsificar sem saber JWT_SECRET
signature = HMAC-SHA256(header.payload, JWT_SECRET)
```
- Alternar header ou payload invalida assinatura
- Requer JWT_SECRET forte (256+ bits recomendado)

### 3. Expiração de Token
```php
'exp' => time() + JWT_TTL  // Default 3600 segundos
```
- Token vence após TTL
- Necessário fazer login novamente
- TTL configurável via .env

### 4. Validação com Regex
```php
// Rota de URL validada com regex
// /rides/{id} → /rides/(\d+)
// Previne injeção via URL
```

### 5. Prepared Statements
```php
$stmt = $db->prepare('SELECT * FROM users WHERE email = :email');
$stmt->execute(['email' => $email]);
// Previne SQL Injection
```

### 6. CORS Controlado
```
Access-Control-Allow-Origin: *
// Permite qualquer origem consumir a API
// Em produção, ser mais restritivo
```

## Boas Práticas

### ✓ Implementado
- Senhas hasheadas com bcrypt
- JWT com assinatura HMAC-SHA256
- Expiração de token
- Validação de claims obrigatórias
- Proteção de rotas sensíveis
- Headers CORS

### ⚠ A Considerar para Produção
- HTTPS obrigatório (TLS 1.2+)
- JWT_SECRET muito forte (256 bits)
- Rate limiting em /auth/login
- Refresh tokens (para renovar sem relogin)
- Logging de tentativas de login falhadas
- 2FA (autenticação de dois fatores)
- CORS mais restritivo (origem específica)
- CSRF tokens para state-changing (se usar cookies)

## Variáveis de Ambiente

```dotenv
# Segredo para assinar JWT ⚠ NUNCA publicar
JWT_SECRET=senhoforte_com_256bits_ou_mais

# Tempo de vida do token em segundos
JWT_TTL=3600  # 1 hora

# Banco de dados
DB_HOST=localhost
DB_PORT=3306
DB_NAME=giroapi
DB_USER=root
DB_PASS=senha_do_banco

# Debug (só em desenvolvimento)
APP_DEBUG=true
APP_ENV=development
```

## Exemplos de Uso

### Registrar e Login
```bash
# 1. Registrar
curl -X POST http://localhost:8000/auth/register \
  -H "Content-Type: application/json" \
  -d '{
    "name": "João Silva",
    "email": "joao@example.com",
    "password": "senhaSegura123",
    "role": "passenger"
  }'

# 2. Login
curl -X POST http://localhost:8000/auth/login \
  -H "Content-Type: application/json" \
  -d '{
    "email": "joao@example.com",
    "password": "senhaSegura123"
  }'

# Resposta:
{
  "access_token": "eyJhbGc...",
  "token_type": "Bearer"
}

# 3. Usar token com requisição protegida
curl -X GET http://localhost:8000/rides \
  -H "Authorization: Bearer eyJhbGc..."

# Se token inválido ou expirado:
HTTP 401
{
  "error": "unauthorized",
  "message": "Token expirado"
}
```

## Troubleshooting

### "Token expirado"
- Faça login novamente para obter novo token
- Verifique se JWT_TTL é apropriado

### "Assinatura JWT inválida"
- Token foi modificado
- JWT_SECRET mudou (todos os tokens anteriores invalida)
- Client e server fora de sincronização

### "Token ausente ou inválido"
- Verificar header: `Authorization: Bearer <token>`
- Não enviar como `Bearer: <token>`
- Não enviar sem o prefixo "Bearer "
