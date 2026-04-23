# Arquitetura GiroAPI

## Visão Geral

GiroAPI é uma API REST pura em PHP 8+ sem frameworks, projetada para gerenciar um sistema de táxi com roteamento por geolocalização. A arquitetura segue padrões de separação de responsabilidades com camadas bem definidas.

## Fluxo de Requisição

```
Cliente HTTP
    ↓
public/entrada.php (Ponto de entrada)
    ↓
src/inicializacao.php (Bootstrap: CORS, Autoload, Headers)
    ↓
src/Roteador.php (Roteamento URL)
    ↓
src/Seguranca/TokenJwt.php (Validação JWT se necessário)
    ↓
src/Controladores/* (Lógica de negócio)
    ↓
src/BancoDeDados.php + PDO (Persistência)
    ↓
src/Http/Resposta.php (Serialização JSON)
    ↓
Cliente HTTP (Resposta)
```

## Camadas da Aplicação

### 1. Camada de Entrada (Public)
- **arquivo**: `public/entrada.php`
- **responsabilidade**: Ponto único de entrada para todas as requisições
- **funções**: Instanciar dependências, registrar rotas, despachar requisições

### 2. Camada de Inicialização (Bootstrap)
- **arquivo**: `src/inicializacao.php`
- **responsabilidade**: Configurar ambiente e autoload
- **funções**: 
  - Definir headers CORS
  - Registrar autoloader PSR-4
  - Responder pré-voo CORS

### 3. Camada de Configuração
- **arquivo**: `src/Configuracao.php`
- **responsabilidade**: Gerenciar variáveis de ambiente
- **funções**: 
  - Carregar arquivo .env
  - Fornecer acesso a variáveis globais
  - Aplicar valores padrão

### 4. Camada de Roteamento
- **arquivo**: `src/Roteador.php`
- **responsabilidade**: Mapear URLs para controladores
- **funções**: 
  - Registrar rotas (método HTTP + caminho)
  - Encontrar rota correspondente via regex
  - Executar manipulador com contexto JWT

### 5. Camada de Segurança
- **arquivo**: `src/Seguranca/TokenJwt.php`
- **responsabilidade**: Geração e validação de JWT
- **funções**: 
  - Criar tokens com claims
  - Validar assinatura HMAC-SHA256
  - Verificar expiração
  - Codificar/decodificar Base64URL

### 6. Camada HTTP
- **arquivo**: `src/Http/Requisicao.php`
- **arquivo**: `src/Http/Resposta.php`
- **responsabilidade**: Encapsular requisição e resposta HTTP
- **funções**: 
  - Capturar método, caminho, corpo, cabeçalhos
  - Normalizar entrada (JSON ou form)
  - Serializar respostas em JSON

### 7. Camada de Controle (Controladores)
- **diretório**: `src/Controladores/`
- **responsabilidade**: Lógica de negócio por domínio
- **arquivos**:
  - `ControladorAutenticacao.php` → Registro e login
  - `ControladorRota.php` → CRUD de rotas GeoJSON
  - `ControladorCorrida.php` → CRUD de corridas

### 8. Camada de Persistência
- **arquivo**: `src/BancoDeDados.php`
- **responsabilidade**: Conexão PDO com MySQL
- **funções**: 
  - Estabelecer conexão
  - Configurar fetch mode
  - Tratar exceções

## Fluxo de Autenticação

```
POST /auth/login
    ↓
ControladorAutenticacao::entrar()
    ↓
Valida email + senha
    ↓
Cria JWT com sub, email, role
    ↓
Retorna token + user data
    ↓
Cliente armazena token
    ↓
Client envia: Authorization: Bearer <token>
    ↓
Roteador extrai token
    ↓
TokenJwt::decodificar() valida assinatura + expiração
    ↓
Contexto['user'] preenchido com claims
    ↓
Controlador recebe contexto autenticado
```

## Padrões de Design Utilizados

### Dependency Injection (Injeção de Dependência)
Controladores recebem PDO e JWT no construtor, facilitando testes e manutenção.

```php
public function __construct(
    private readonly PDO $bancoDeDados,
    private readonly TokenJwt $tokenJwt
) {}
```

### Singleton para Configuração
`Configuracao` é um singleton que centraliza leitura de .env.

### Factory Pattern
`BancoDeDados::conectar()` cria instância única de PDO.

### Service Layer
Controladores orquestram lógica, separando comandos de consultas.

## Estrutura de Dados (GeoJSON)

A API trabalha com GeoJSON para rotas e pontos de embarque/desembarque.

### Rota (LineString)
```json
{
  "type": "Feature",
  "geometry": {
    "type": "LineString",
    "coordinates": [[-46.6, -23.5], [-46.4, -23.4]]
  }
}
```

### Embarque/Desembarque (Point)
```json
{
  "type": "Point",
  "coordinates": [-46.6289, -23.5629]
}
```

## Segurança

### Autenticação JWT
- Algoritmo: HS256 (HMAC + SHA256)
- Secret: Configurável via `JWT_SECRET`
- TTL: Configurável via `JWT_TTL`
- Claims obrigatórias: `sub` (user ID), `email`, `role`

### Proteção de Rotas
Rotas sensíveis exigem header `Authorization: Bearer <token>`.

### Hash de Senha
Senhas são armazenadas com `password_hash(PASSWORD_BCRYPT)`.

### CORS
Habilitado para facilitar integração com apps cliente.

## Tratamento de Erros

Todas as exceções não capturadas retornam JSON estruturado:

```json
{
  "error": "server_error",
  "message": "Descrição detalhada quando APP_DEBUG=true"
}
```

Códigos HTTP utilizados:
- `200`: Sucesso
- `201`: Recurso criado
- `204`: Sem conteúdo (pré-voo CORS)
- `401`: Autenticação inválida
- `403`: Sem permissão
- `404`: Não encontrado
- `409`: Conflito (email duplicado)
- `422`: Validação falhou
- `500`: Erro servidor
