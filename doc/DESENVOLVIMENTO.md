# Guia de Desenvolvimento

## Configurar Ambiente Local

### 1. Pré-requisitos
- PHP 8.0+ com extensões: `json`, `pdo`, `pdo_mysql`
- MySQL 8.0+
- Servidor: Apache (mod_rewrite) ou servidor embutido do PHP
- Git (opcional)

### 2. Instalação

```bash
# Clonar ou baixar projeto
cd giroapi

# Copiar arquivo de ambiente
cp .env.exemplo .env

# Editar .env com credenciais locais
nano .env
# DB_HOST=127.0.0.1
# DB_USER=seu_usuario
# DB_PASS=sua_senha
# JWT_SECRET=seu_segredo_local
```

### 3. Criar Banco de Dados

```bash
mysql -u root -p

# No prompt do MySQL:
CREATE DATABASE giroapi CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE giroapi;
SOURCE /caminho/para/sql/esquema.sql;

# Verificar criação:
SHOW TABLES;  # Deve listar: users, taxi_routes, rides
```

### 4. Iniciar Servidor (Desenvolvimento)

**Opção 1: Servidor embutido do PHP**
```bash
cd /caminho/para/giroapi
php -S localhost:8000 -t public
```

**Opção 2: Apache**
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

```bash
sudo a2enmod rewrite
sudo systemctl reload apache2
# Adicione "127.0.0.1 giroapi.local" em /etc/hosts
```

### 5. Testar

```bash
# Health check
curl http://localhost:8000/health

# Registrar usuário
curl -X POST http://localhost:8000/auth/register \
  -H "Content-Type: application/json" \
  -d '{
    "name": "Admin",
    "email": "admin@local.test",
    "password": "senha123",
    "role": "admin"
  }'

# Login
curl -X POST http://localhost:8000/auth/login \
  -H "Content-Type: application/json" \
  -d '{
    "email": "admin@local.test",
    "password": "senha123"
  }'
```

## Estrutura de Contribuição

### Adicionar Novo Endpoint

**1. Criar método no controlador apropriado:**

```php
// src/Controladores/NovoControlador.php
namespace App\Controladores;

use App\Http\Requisicao;
use App\Http\Resposta;
use PDO;

// Descrição detalhada do que o controlador faz.
final class NovoControlador
{
    // DocBlock explicando o construtor.
    public function __construct(private readonly PDO $bancoDeDados)
    {
    }

    // DocBlock descrevendo método, parâmetros e retorno.
    // Especificar também validações e possíveis exceções.
    public function metodo(Requisicao $requisicao, array $contexto): never
    {
        // Comentários explicam cada etapa da lógica.
        $dado = $requisicao->entrada('campo', '');
        
        // Validação clara.
        if ($dado === '') {
            Resposta::json(['error' => 'validation_error'], 422);
        }
        
        // Lógica de negócio.
        $resultado = $this->processarDado($dado);
        
        // Resposta estruturada.
        Resposta::json($resultado);
    }
    
    // Método privado contendo lógica reutilizável.
    private function processarDado(string $dado): array
    {
        // Comentário explicando a operação.
        return ['data' => $dado];
    }
}
```

**2. Registrar rota em `public/entrada.php`:**

```php
// Rotas de novo domínio (sempre comentar a seção).
$roteador->adicionar('GET', '/novo/{id}', static fn(...) => $controlador->metodo(...));
$roteador->adicionar('POST', '/novo', static fn(...) => $controlador->criar(...), true);
```

**3. Documentar em `doc/ENDPOINTS.md`:**

Seguir o template de documentação existente.

### Modificar Schema

**1. Criar script SQL com comentários:**

```sql
-- Adiciona coluna para rastreamento de última atualização
ALTER TABLE rides ADD COLUMN updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP;
```

**2. Executar manualmente:**

```bash
mysql -u root -p giroapi < caminho/para/migracao.sql
```

**3. Atualizar documentação em `doc/BANCO_DE_DADOS.md`.**

### Melhorar Teste

O projeto não implementa testes automatizados. Para adicionar PHPUnit:

```bash
composer require --dev phpunit/phpunit
```

Exemplo de teste:

```php
// tests/ControladorAutenticacaoTest.php
use PHPUnit\Framework\TestCase;

class ControladorAutenticacaoTest extends TestCase
{
    public function testRegistrarComDadosValidos()
    {
        // Arrange
        $controller = new ControladorAutenticacao($db, $jwt);
        $requisicao = new Requisicao('POST', '/auth/register', 
            ['name' => 'João', 'email' => 'novo@test', 'password' => 'senha123'],
            []
        );
        
        // Act
        $resultado = $controller->registrar($requisicao);
        
        // Assert
        $this->assertArrayHasKey('user', $resultado);
    }
}
```

## Padrões de Código

### DocBlocks Detalhados

```php
/**
 * Apresenta resumo claro do que o método faz em primeira linha.
 * 
 * Descrição mais longa explicando contexto, situações de uso,
 * pré-condições e pós-condições se aplicáveis.
 * 
 * @param string $chave A chave de configuração a recuperar.
 * @param string|null $padrao Valor padrão se chave não encontrada.
 * @return string|null O valor da configuração ou padrão.
 * @throws RuntimeException Se configuração obrigatória estiver ausente.
 */
public static function obter(string $chave, ?string $padrao = null): ?string
{
    // Implementação...
}
```

### Comentários em Linhas Lógicas

```php
// Antes de bloco de validação claro.
if ($role === '') {
    Resposta::json(['error' => 'invalid_role'], 422);
}

// Antes de consultas ao banco.
$consulta = $db->prepare(
    'SELECT * FROM users WHERE email = :email LIMIT 1'
);
$consulta->execute(['email' => $email]);

// Antes de transformações de dados.
$usuarioFormatado = [
    'id' => (int) $usuario['id'],
    'email' => strtolower($usuario['email']),
];
```

### Nomes Descritivos

```php
// ✓ Bom
$ehGeoJsonValido = $this->validarGeometria($geojson);

// ✗ Evitar
$x = $this->validar($y);
```

## Debugging

### Ver Valores em Tempo de Execução

```php
// Adicione antes de Resposta::json para inspecionar:
error_log(json_encode(['debug' => $variavel]));

// Verifique em logs do servidor:
tail -f /var/log/php-errors.log
```

### Ativar Debug no .env

```dotenv
APP_DEBUG=true
```

Erros então mostram mensagem completa (cuidado em produção!).

### Testar Queries SQL

```php
// Copie a query para MySQL Workbench ou terminal
$sql = 'SELECT * FROM rides WHERE passenger_id = 1';
// Executa manualmente para verificar resultados
```

## Performance

### Índices

Banco já tem índices em:
- `users(id)` - chave primária
- `users(email)` - UNIQUE
- Chaves estrangeiras em `taxi_routes` e `rides`

Adicionar índice se consulta frequente:

```sql
CREATE INDEX idx_rides_status ON rides(status);
SELECT * FROM rides WHERE status = 'requested';
```

### Queries N+1

❌ Evitar:
```php
$passageiros = $db->query('SELECT * FROM users WHERE role = "passenger"');
foreach ($passageiros as $p) {
    $corridas = $db->query("SELECT * FROM rides WHERE passenger_id = {$p['id']}");
    // Executa query uma vez por passageiro!
}
```

✓ Usar JOIN:
```php
$resultado = $db->query('
    SELECT u.*, r.* FROM users u
    LEFT JOIN rides r ON r.passenger_id = u.id
    WHERE u.role = "passenger"
');
```

## Enviar PRs (Pull Requests)

1. **Fork e clonar**
```bash
git clone https://github.com/seu-usuario/giroapi.git
cd giroapi
git checkout -b feature/sua-feature
```

2. **Fazer mudanças com comentários detalhados**

3. **Testar localmente**
```bash
php -S localhost:8000 -t public
# Testar endpoints novo ou modificado
```

4. **Commit com mensagem clara**
```bash
git commit -m "Feat: descrição do que foi adicionado

- Detalhamento mudança 1
- Detalhamento mudança 2
"
```

5. **Deslegar**
```bash
git push origin feature/sua-feature
```

6. **Abrir PR no GitHub**

## Todo/Checklist

- [ ] Código comentado e bem documentado
- [ ] Endpoints testados manualmente com curl
- [ ] Schema DB atualizado se necessário
- [ ] Documentação em `doc/` atualizada
- [ ] Sem erros PHP (`php -l` em novos arquivos)
- [ ] Sem quebra em endpointss existentes
