<?php

/**
 * PONTO DE ENTRADA ÚNICO DA API
 * 
 * Este arquivo é o único entry point para todas as requisições HTTP da aplicação.
 * Centraliza toda lógica de inicialização, roteamento e despacho de requisições.
 * 
 * Fluxo de execução:
 * 1. Carrega autoloader e inicialização global (CORS, headers, OPTIONS)
 * 2. Carrega variáveis de ambiente de .env
 * 3. Instancia dependências (db, JWT, controllers)
 * 4. Registra todas as rotas
 * 5. Captura requisição HTTP atual
 * 6. Despacha para rota correspondente
 * 7. Retorna resposta JSON (sucesso ou erro)
 * 
 * Rotas registradas:
 * - GET /health (verificação de disponibilidade)
 * - POST /auth/register (criar novo usuário)
 * - POST /auth/login (autenticar e receber JWT)
 * - GET /routes (listar rotas de táxi)
 * - GET /routes/{id} (detalhar rota específica)
 * - POST /routes (criar rota, requer autenticação)
 * - POST /rides (solicitar corrida, requer autenticação)
 * - GET /rides (listar corridas, requer autenticação)
 * - GET /rides/{id} (detalhar corrida, requer autenticação)
 */

declare(strict_types=1);

use App\BancoDeDados;
use App\Configuracao;
use App\Controladores\ControladorAutenticacao;
use App\Controladores\ControladorCorrida;
use App\Controladores\ControladorRota;
use App\Http\Requisicao;
use App\Http\Resposta;
use App\Roteador;
use App\Seguranca\TokenJwt;

/**
 * Carrega a inicialização global (CORS, autoload e pré-resposta para OPTIONS).
 * 
 * Este arquivo executa:
 * 1. Define headers CORS (Access-Control-Allow-*)
 * 2. Trata preflight OPTIONS automaticamente
 * 3. Registra autoloader PSR-4 para namespace App\
 * 
 * Localização: src/inicializacao.php
 * Deve ser executado uma única vez, antes de instanciar qualquer classe.
 */
require_once __DIR__ . '/../src/inicializacao.php';

/**
 * Carrega variáveis de ambiente do arquivo .env local.
 * 
 * Configuracao::carregarAmbiente() lê arquivo .env linha por linha:
 * - Procura por pares chave=valor
 * - Pula comentários (#) e linhas vazias
 * - Popula $_ENV, getenv() e cache interno
 * 
 * Exemplo .env:
 * ```
 * DB_HOST=localhost
 * DB_USER=root
 * JWT_SECRET=meu-super-secret-key-com-no-minimo-32-caracteres
 * ```
 */
Configuracao::carregarAmbiente(__DIR__ . '/../.env');

/**
 * Lê configurações e inicializa dependências principais.
 * 
 * Configuracao::todas() retorna array com todas as variáveis:
 * - APP_ENV, APP_DEBUG, APP_URL
 * - DB_HOST, DB_PORT, DB_NAME, DB_USER, DB_PASS
 * - JWT_SECRET, JWT_TTL
 * 
 * BancoDeDados::conectar() cria conexão PDO:
 * - Conecta ao MySQL usando credenciais
 * - Configura charset UTF-8
 * - Habilita modo exception para erros
 * 
 * TokenJwt() instancia gerador/validador de JWT:
 * - Recebe segredo secreto para assinatura HMAC-SHA256
 * - Recebe TTL (time-to-live) em segundos para validade do token
 */
$configuracao = Configuracao::todas();
$bancoDeDados = BancoDeDados::conectar($configuracao);
$tokenJwt = new TokenJwt(
    $configuracao['JWT_SECRET'] ?? '',
    (int) ($configuracao['JWT_TTL'] ?? 3600)
);

/**
 * Instancia os controladores de domínio.
 * 
 * Cada controlador gerencia um domínio de negócio:
 * - ControladorAutenticacao: registrar e login de usuários
 * - ControladorRota: CRUD de rotas de táxi
 * - ControladorCorrida: CRUD de corridas solicitadas
 * 
 * Controladores recebem dependências via construtor (injeção de dependência).
 * Todos recebem PDO $bancoDeDados; alguns também recebem TokenJwt.
 */
$controladorAutenticacao = new ControladorAutenticacao($bancoDeDados, $tokenJwt);
$controladorRota = new ControladorRota($bancoDeDados);
$controladorCorrida = new ControladorCorrida($bancoDeDados);

/**
 * Cria o roteador central da API.
 * 
 * Roteador é responsável por:
 * 1. Registrar rotas (método + caminho + handler)
 * 2. Validar JWT quando preciso
 * 3. Extrair parâmetros de URL
 * 4. Despachar requisição para handler apropriado
 * 5. Retornar 404 se nenhuma rota combina
 * 
 * Uso: $roteador->adicionar(metodo, caminho, handler, autenticacao_obrigatoria)
 */
$roteador = new Roteador();

/**
 * ROTA DE VERIFICAÇÃO DE DISPONIBILIDADE
 * 
 * GET /health
 * Sem autenticação
 * 
 * Retorna JSON simples indicando que serviço está disponível.
 * Útil para health checks de loadbalancer ou monitoramento.
 * 
 * Exemplo resposta (200):
 * ```
 * {
 *   "status": "ok",
 *   "service": "giroapi",
 *   "timestamp": "2024-01-01T12:00:00+00:00"
 * }
 * ```
 */
$roteador->adicionar('GET', '/health', static fn(Requisicao $requisicao, array $contexto) => Resposta::json([
    'status' => 'ok',
    'service' => 'giroapi',
    'timestamp' => date(DATE_ATOM),
]));

/**
 * ROTAS PÚBLICAS DE AUTENTICAÇÃO
 * 
 * POST /auth/register
 * Sem autenticação
 * 
 * Registra novo usuário no sistema.
 * Body: { "name": "...", "email": "...", "password": "...", "role": "..." }
 * Retorna usuário criado com HTTP 201
 * 
 * POST /auth/login
 * Sem autenticação
 * 
 * Autentica usuário existente e retorna JWT token.
 * Body: { "email": "...", "password": "..." }
 * Retorna access_token e dados do usuário com HTTP 200
 */
$roteador->adicionar('POST', '/auth/register', 
    static fn(Requisicao $requisicao, array $contexto) => $controladorAutenticacao->registrar($requisicao),
    false);  // Sem autenticação

$roteador->adicionar('POST', '/auth/login', 
    static fn(Requisicao $requisicao, array $contexto) => $controladorAutenticacao->entrar($requisicao),
    false);  // Sem autenticação

/**
 * ROTAS DE TRAJETOS (ROTAS DE TÁXI)
 * 
 * GET /routes
 * Sem autenticação (público)
 * 
 * Lista todas as rotas de táxi cadastradas.
 * Retorna array de rotas com GeoJSON em corpo.
 * 
 * GET /routes/{id}
 * Sem autenticação (público)
 * 
 * Detalha rota específica por ID.
 * Parâmetro {id} é extraído do URL automaticamente.
 * 
 * POST /routes
 * COM autenticação (requer JWT)
 * 
 * Cria nova rota de táxi.
 * Apenas usuários autenticados podem criar rotas.
 * Body: { "name": "...", "geojson": {...} }
 * Retorna ID da rota criada com HTTP 201
 */
$roteador->adicionar('GET', '/routes', 
    static fn(Requisicao $requisicao, array $contexto) => $controladorRota->listar(),
    false);  // Sem autenticação

$roteador->adicionar('GET', '/routes/{id}', 
    static fn(Requisicao $requisicao, array $contexto) => 
        $controladorRota->detalhar((int) $requisicao->parametro('id')),
    false);  // Sem autenticação

$roteador->adicionar('POST', '/routes', 
    static fn(Requisicao $requisicao, array $contexto) => 
        $controladorRota->criar($requisicao, $contexto),
    true);  // COM autenticação obrigatória

/**
 * ROTAS DE CORRIDAS (RIDES)
 * 
 * POST /rides
 * COM autenticação (requer JWT)
 * 
 * Pede (solicita) nova corrida de táxi.
 * Passageiro autenticado cria solicitação de corrida.
 * Body: { "route_id": ..., "pickup_geojson": {...}, "dropoff_geojson": {...} }
 * Retorna ID da corrida criada com HTTP 201
 * 
 * GET /rides
 * COM autenticação (requer JWT)
 * 
 * Lista corridas visíveis ao usuário autenticado.
 * Admin vê todas, driver vê suas atribuídas, passenger vê as suas.
 * Retorna array de corridas.
 * 
 * GET /rides/{id}
 * COM autenticação (requer JWT)
 * 
 * Detalha corrida específica com autorização.
 * Admin, passageiro ou motorista podem ver.
 * Retorna 403 se usuário não tem permissão.
 */
$roteador->adicionar('POST', '/rides', 
    static fn(Requisicao $requisicao, array $contexto) => 
        $controladorCorrida->criar($requisicao, $contexto),
    true);  // COM autenticação obrigatória

$roteador->adicionar('GET', '/rides', 
    static fn(Requisicao $requisicao, array $contexto) => 
        $controladorCorrida->listar($contexto),
    true);  // COM autenticação obrigatória

$roteador->adicionar('GET', '/rides/{id}', 
    static fn(Requisicao $requisicao, array $contexto) => 
        $controladorCorrida->detalhar((int) $requisicao->parametro('id'), $contexto),
    true);  // COM autenticação obrigatória

/**
 * CAPTURA DA REQUISIÇÃO HTTP ATUAL
 * 
 * Requisicao::capturar() lê:
 * - Método HTTP de $_SERVER['REQUEST_METHOD']
 * - Caminho de $_SERVER['REQUEST_URI']
 * - Headers via getallheaders()
 * - Corpo de php://input (JSON decodificado)
 * 
 * Retorna objeto Requisicao imutável pronto para usar.
 */
$requisicao = Requisicao::capturar();

try {
    /**
     * ENCAMINHA REQUISIÇÃO PARA ROTA CORRESPONDENTE
     * 
     * Roteador tenta casar método HTTP e caminho da requisição
     * com alguma rota registrada acima.
     * 
     * Se correspondência encontrada:
     * 1. Extrai parâmetros dinâmicos (ex: {id} → parametro('id'))
     * 2. Valida JWT se rota exigir (autenticacaoObrigatoria = true)
     * 3. Executa handler da rota passando $requisicao e $contexto
     * 4. Resposta é enviada automaticamente (Resposta::json())
     * 
     * Se nenhuma correspondência:
     * 1. Retorna erro 404 JSON
     */
    $roteador->despachar($requisicao, $tokenJwt);
    
} catch (Throwable $exception) {
    /**
     * TRATAMENTO DE EXCEÇÕES NÃO ESPERADAS
     * 
     * Se alguma exceção for lançada e não capturada internamente,
     * é capturada aqui no try-catch global.
     * 
     * Convertemos para resposta JSON padronizada:
     * - Status HTTP do codigo da exceção (ou 500 se inválido)
     * - Mensagem de erro (mensagem real se APP_DEBUG=true, genérica se false)
     * 
     * Exemplo resposta:
     * ```
     * HTTP/1.1 500 Internal Server Error
     * {
     *   "error": "server_error",
     *   "message": "Erro interno do servidor" (ou mensagem detalhada se debug=true)
     * }
     * ```
     */
    
    // Extrai código HTTP da exceção.
    // Se exceção não tem getCode(), usa 500 (internal server error).
    $code = (int) $exception->getCode();
    
    // Valida que código está na faixa HTTP válida (400-599).
    // Se inválido, usa 500 como padrão.
    $status = $code >= 400 && $code <= 599 ? $code : 500;

    // Retorna resposta JSON com erro.
    // Se APP_DEBUG=true, inclui mensagem real da exceção (útil para desenvolvimento).
    // Se APP_DEBUG=false, inclui mensagem genérica (segurança em produção).
    Resposta::json([
        'error' => 'server_error',
        'message' => $configuracao['APP_DEBUG'] === 'true' 
            ? $exception->getMessage() 
            : 'Erro interno do servidor',
    ], $status);
}
