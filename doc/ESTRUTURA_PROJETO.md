# Estrutura do Projeto

## Diretórios e Arquivos

```
giroapi/
├── public/
│   ├── entrada.php              # Ponto de entrada único da API
│   └── .htaccess                # Reescrita de URL para Apache
├── src/
│   ├── inicializacao.php        # Bootstrap: autoload, CORS, headers
│   ├── Configuracao.php         # Gerenciador de variáveis .env
│   ├── BancoDeDados.php         # Factory de conexão PDO
│   ├── Roteador.php             # Roteador HTTP com regex
│   ├── Controladores/
│   │   ├── ControladorAutenticacao.php    # Registro e login
│   │   ├── ControladorRota.php            # CRUD de rotas
│   │   └── ControladorCorrida.php         # CRUD de corridas
│   ├── Http/
│   │   ├── Requisicao.php       # Captura e normaliza requisição
│   │   └── Resposta.php         # Serializa respostas JSON
│   └── Seguranca/
│       └── TokenJwt.php         # Geração e validação JWT
├── sql/
│   └── esquema.sql              # DDL + INSERT inicial
├── doc/
│   ├── ARQUITETURA.md           # Visão geral de design
│   ├── ENDPOINTS.md             # Documentação de rotas
│   ├── BANCO_DE_DADOS.md        # Schema e relacionamentos
│   ├── ESTRUTURA_PROJETO.md     # Este arquivo
│   ├── AUTENTICACAO.md          # Fluxo JWT
│   └── DESENVOLVIMENTO.md       # Guia para contribuir
├── .env.exemplo                 # Template de variáveis
├── LEIAME.md                    # Documentação principal
└── .htaccess (no public/)       # Reescrita de URL
```

## Resumo de Responsabilidades

### public/entrada.php
**Tipo:** Script de bootstrapping
**Responsabilidade:** Ponto único de entrada para toda requisição HTTP
**Funções:**
- Importar inicialização global
- Carregar configurações do .env
- Instanciar dependências (PDO, JWT)
- Instanciar controladores
- Registrar todas as rotas
- Capturar requisição
- Despachar para rota/controlador apropriado
- Capturar exceções e retornar JSON

### src/inicializacao.php
**Tipo:** Bootstrap global
**Responsabilidade:** Preparar ambiente PHP da aplicação
**Funções:**
- Definir headers globais (Content-Type, CORS)
- Responder pré-voo CORS (OPTIONS)
- Registrar autoloader PSR-4 para namespace App\

### src/Configuracao.php
**Tipo:** Singleton
**Responsabilidade:** Gerenciar configurações da aplicação
**Funções:**
- Carregar arquivo .env linha a linha
- Armazenar variáveis em cache
- Fornecer acesso via `obter(chave, padrao)`
- Retornar conjunto completo com `todas()`

### src/BancoDeDados.php
**Tipo:** Factory
**Responsabilidade:** Criar conexão com banco de dados
**Funções:**
- Montar string DSN (MySQL)
- Criar instância PDO com configurações
- Ativar `ATTR_ERRMODE` (exceções)
- Ativar `ATTR_DEFAULT_FETCH_MODE` (arrays associativos)
- Capturar e re-lançar erros de conexão

### src/Roteador.php
**Tipo:** Router/Dispatcher
**Responsabilidade:** Mapear URLs para controladores
**Funções:**
- Registrar rotas com método HTTP + caminho
- Compilar placeholders {id} em regex
- Encontrar rota que casua com requisição atual
- Extrair parâmetros dinâmicos da URL
- Validar JWT antes de executar rota autenticada
- Executar manipulador da rota
- Retornar 404 quando nenhuma rota casa

### src/Http/Requisicao.php
**Tipo:** Value Object
**Responsabilidade:** Representar e normalizar requisição HTTP
**Funções:**
- Capturar método, caminho, corpo, cabeçalhos
- Decodificar JSON do corpo
- Normalizar cabeçalhos para minúsculas
- Fornecer acesso a: método(), caminho(), corpo(), entrada(chave)
- Definir/recuperar parâmetros de rota

### src/Http/Resposta.php
**Tipo:** Response Handler
**Responsabilidade:** Padronizar respostas HTTP em JSON
**Funções:**
- Receber array de dados
- Definir código HTTP
- Serializar para JSON sem escapar caracteres unicode
- Encerrar execução (exit)

### src/Seguranca/TokenJwt.php
**Tipo:** Security Service
**Responsabilidade:** Gerenciar JWT (criar + validar)
**Funções:**
- Gerar token assinado com HMAC-SHA256
- Adicionar claims (sub, email, role) + metadados (iat, exp)
- Codificar segmentos em Base64URL
- Decodificar e validar assinatura
- Verificar expiração
- Lançar exceção em caso de fraude ou expiração

### src/Controladores/ControladorAutenticacao.php
**Tipo:** Controller
**Responsabilidade:** Lógica de registro e login
**Funções:**
- `registrar()`: Validar dados, criptografar senha, inserir usuário
- `entrar()`: Validar credenciais, gerar JWT, retornar token

### src/Controladores/ControladorRota.php
**Tipo:** Controller
**Responsabilidade:** CRUD de rotas em GeoJSON
**Funções:**
- `listar()`: Retornar todas as rotas com GeoJSON decodificado
- `detalhar()`: Buscar rota por ID, validar existência
- `criar()`: Validar GeoJSON, inserir rota com usuário autenticado

### src/Controladores/ControladorCorrida.php
**Tipo:** Controller
**Responsabilidade:** CRUD de corridas (viagens)
**Funções:**
- `criar()`: Validar pontos GeoJSON, inserir corrida com passageiro
- `listar()`: Retornar corridas filtradas por role (admin/driver/passenger)
- `detalhar()`: Buscar corrida por ID, validar permissões

## Fluxo de Vida da Requisição

```
1. Apache recebe requisição GET /rides/1
2. .htaccess redireciona para entrada.php
3. entrada.php é executado
4. bootstrap.php registra autoload
5. Configuracao carrega .env
6. BancoDeDados criado
7. TokenJwt criado
8. Roteador criado
9. Métodos registram rotas
10. Requisicao captura método GET, caminho /rides/1
11. Roteador tenta casar GET /rides/1 com cada rota
12. Encontra 'GET /rides/{id}'
13. Extrai parametro: id=1
14. Verifica se rota requer JWT: sim
15. Valida header Authorization
16. TokenJwt::decodificar() valida token
17. Contexto['user'] preenchido
18. Executa: ControladorCorrida::detalhar(1, contexto)
19. Controller valida permissões
20. Consulta banco de dados
21. Resposta::json(dados) serializa e encerra
```

## Convenções de Código

### Nomes em Português
- Classes: `ControladorCorrida`, `TokenJwt`, `BancoDeDados`
- Métodos: `criar()`, `detalhar()`, `decodificar()`
- Variáveis: `bancoDeDados`, `tokenJwt`, `requisicao`

### Tipos Estritos
Todo arquivo começa com `declare(strict_types=1);`

### Imutabilidade
Propriedades de classes usam `private readonly` quando possível

### Métodos Estáticos
Usados para factory (`BancoDeDados::conectar()`) e agregadores (`Configuracao::todas()`)

## Ambiente de Desenvolvimento

### Servidora Embutido do PHP
```bash
php -S localhost:8000 -t public
```

### Apache em Produção
- DocumentRoot: `/var/www/giroapi/public`
- AllowOverride: All
- mod_rewrite: Ativado

### MySQL
- Versão: 8.0+
- Charset: utf8mb4
- Collation: utf8mb4_unicode_ci
