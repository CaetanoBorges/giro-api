<?php

/**
 * CONTROLADOR DE AUTENTICAÇÃO
 * 
 * Gerencia operações de autenticação: registrar novos usuários e autenticar (fazer login).
 * Valida dados, consulta database, gera tokens JWT para autenticação stateless.
 * 
 * Responsabilidades:
 * - Registrar: validar entrada, verificar duplicidade, hash senha, criar usuário
 * - Entrar (login): buscar usuário, validar senha, gerar JWT token
 * 
 * Endpoints:
 * - POST /auth/register → registrar()
 * - POST /auth/login →  entrar()
 */

declare(strict_types=1);

namespace App\Controladores;

use App\Http\Requisicao;
use App\Http\Resposta;
use App\Seguranca\TokenJwt;
use PDO;

/**
 * Controlador responsável por autenticação de usuários.
 * 
 * Implementa dois fluxos:
 * 1. Registro (sign-up): novos usuários criam conta com email e senha
 * 2. Login (sign-in): usuários existentes recebem JWT token
 * 
 * Segurança:
 * - Senhas são hasheadas com bcrypt (não armazenadas em texto)
 * - Email é validado (filter_var) e verificado para duplicidade
 * - Papel (role) restrito a valores conhecidos
 * - Mensagens de erro genéricas (não revela se email existe)
 * - Senhas nunca são retornadas em respostas (apenas hashes quando necessário)
 */
final class ControladorAutenticacao
{
    /**
     * Construtor que injeta dependências.
     * 
     * @param PDO $bancoDeDados Conexão PDO com banco de dados MySQL
     * @param TokenJwt $tokenJwt Serviço JWT para criar tokens de autenticação
     */
    public function __construct(
        private readonly PDO $bancoDeDados,
        private readonly TokenJwt $tokenJwt
    ) {
    }

    /**
     * Registra um novo usuário no sistema.
     * 
     * Fluxo de validação:
     * 1. Lê e normaliza nome, email, senha, papel de entrada
     * 2. Valida campos obrigatórios e formato
     * 3. Verifica se email já existe
     * 4. Insere novo usuário com senha hasheada
     * 5. Retorna usuário criado com ID
     * 
     * Validações:
     * - name: não vazio, normalizado (trim)
     * - email: válido (filter_var VALIDATE_EMAIL), não duplicado, minúsculas
     * - password: mínimo 6 caracteres
     * - role: restrita a 'passenger', 'driver', 'admin'
     * 
     * Criptografia:
     * - Senha é hasheada com bcrypt (password_hash com PASSWORD_BCRYPT)
     * - Hash nunca é reversível; apenas verify compara
     * - Senha original não é armazenada ou retornada
     * 
     * Código HTTP:
     * - 201: Usuário criado com sucesso
     * - 409: Email já cadastrado (conflito)
     * - 422: Dados inválidos (validação falhou)
     * 
     * Exemplo de requisição:
     * ```
     * POST /auth/register
     * Content-Type: application/json
     * 
     * {
     *   "name": "João Silva",
     *   "email": "joao@example.com",
     *   "password": "senha123",
     *   "role": "passenger"
     * }
     * ```
     * 
     * Exemplo de resposta (201):
     * ```
     * {
     *   "message": "Usuário criado com sucesso.",
     *   "user": {
     *     "id": 42,
     *     "name": "João Silva",
     *     "email": "joao@example.com",
     *     "role": "passenger"
     *   }
     * }
     * ```
     * 
     * @param Requisicao $requisicao Requisição HTTP contendo dados de registro
     * @return never Esta função sempre encerra com Resposta::json(), nunca retorna
     */
    public function registrar(Requisicao $requisicao): never
    {
        // Lê e normaliza dados de entrada do corpo da requisição.
        // - trim() remove espaços antes e depois
        // - (string) cast garante que é sempre string (nunca null)
        // - Valores padrão são usados se campos estão faltando
        $nome = trim((string) $requisicao->entrada('name', ''));
        // Email em minúsculas para comparação case-insensitive
        $email = strtolower(trim((string) $requisicao->entrada('email', '')));
        // Senha não é normalizada (pode ter espaços intencionais)
        $senha = (string) $requisicao->entrada('password', '');
        // Papel com padrão 'passenger' se não fornecido
        $papel = trim((string) $requisicao->entrada('role', 'passenger'));

        // Valida que campos obrigatórios estão preenchidos e com formato válido.
        // Validações simultâneas:
        // - nome não vazio
        // - email válido (filter_var com FILTER_VALIDATE_EMAIL)
        // - senha mínimo 6 caracteres de comprimento
        if ($nome === '' || !filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($senha) < 6) {
            // Retorna erro 422 (Unprocessable Entity) com mensagem detalhada.
            // Não revela qual validação falhou para evitar information leakage.
            Resposta::json([
                'error' => 'validation_error',
                'message' => 'Dados inválidos. Informe name, email válido e password com pelo menos 6 caracteres.',
            ], 422);
        }

        // Restringe papéis permitidos a valores conhecidos.
        // - passenger: usuário que pede corridas
        // - driver: usuário que fornece corridas
        // - admin: gerencia o sistema
        // in_array(..., true) = busca estrita (tipo + valor)
        if (!in_array($papel, ['passenger', 'driver', 'admin'], true)) {
            // Retorna erro 422 indicando papel inválido.
            Resposta::json([
                'error' => 'validation_error',
                'message' => 'Role inválida. Use passenger, driver ou admin.',
            ], 422);
        }

        // Verifica se email já foi cadastrado para evitar duplicidade.
        // Prepara query parametrizada para evitar SQL injection.
        // LIMIT 1 para performance (fetch apenas primeira linha).
        $consultaExistente = $this->bancoDeDados->prepare(
            'SELECT id FROM users WHERE email = :email LIMIT 1'
        );
        // execute() substitui placeholders :email com valores seguros
        $consultaExistente->execute(['email' => $email]);

        // fetch() retorna primeiro resultado ou false se nenhum encontrado.
        // Se email já existe, fetch() retorna array (truthy).
        if ($consultaExistente->fetch()) {
            // Email já cadastrado, conflito HTTP 409.
            Resposta::json([
                'error' => 'conflict',
                'message' => 'Email já cadastrado.',
            ], 409);
        }

        // Insere novo usuário no banco de dados.
        // Preparação de statement para evitar SQL injection.
        // password_hash() com PASSWORD_BCRYPT cria hash seguro.
        //   - Bcrypt é iterativo (computacionalmente caro)
        //   - Resiste a força bruta e ataques de arco-íris
        //   - Trabalho aumenta automaticamente ao longo dos anos
        // NOW() function do MySQL: timestamp de criação automático
        $insercao = $this->bancoDeDados->prepare(
            'INSERT INTO users (name, email, password_hash, role, created_at) 
             VALUES (:name, :email, :password_hash, :role, NOW())'
        );
        
        // Executa INSERT com valores parametrizados.
        // Seguro contra SQL injection pois valores não são concatenados.
        $insercao->execute([
            'name' => $nome,
            'email' => $email,
            'password_hash' => password_hash($senha, PASSWORD_BCRYPT),
            'role' => $papel,
        ]);

        // Recupera ID do usuário recém-inserido.
        // lastInsertId() retorna o ID gerado pelo AUTO_INCREMENT da tabela.
        // Cast (int) garante que é número inteiro (PDO retorna string).
        $id = (int) $this->bancoDeDados->lastInsertId();

        // Retorna usuário criado com HTTP 201 (Created).
        // Aqui não incluímos password_hash na resposta (nunca exposição de hashes).
        // Cliente pode usar 'id' e 'email' retornados para login posterior.
        Resposta::json([
            'message' => 'Usuário criado com sucesso.',
            'user' => [
                'id' => $id,
                'name' => $nome,
                'email' => $email,
                'role' => $papel,
            ],
        ], 201);
    }

    /**
     * Autentica usuário existente e retorna JWT token.
     * 
     * Fluxo de autenticação:
     * 1. Lê email e senha da requisição
     * 2. Busca usuário no banco por email
     * 3. Valida senha com bcrypt password_verify
     * 4. Cria JWT token com claims (id, email, role)
     * 5. Retorna token e dados do usuário
     * 
     * Segurança:
     * - password_verify() é timing-safe (resiste timing attacks)
     * - Mensagem de erro genérica (não revela se email existe ou senha está errada)
     * - Password nunca é retornado
     * - JWT tem TTL (time-to-live) fixo
     * 
     * JWT Claims incluídos:
     * - sub: user ID (subject)
     * - email: e-mail do usuário
     * - role: papel do usuário
     * - iat: issued at (timestamp de emissão, automático)
     * - exp: expiration (timestamp de expiração, automático)
     * 
     * Código HTTP:
     * - 200: Autenticação bem-sucedida, token retornado
     * - 401: Credenciais inválidas (email não existe ou senha errada)
     * 
     * Exemplo de requisição:
     * ```
     * POST /auth/login
     * Content-Type: application/json
     * 
     * {
     *   "email": "joao@example.com",
     *   "password": "senha123"
     * }
     * ```
     * 
     * Exemplo de resposta (200):
     * ```
     * {
     *   "access_token": "eyJhbGc...", 
     *   "token_type": "Bearer",
     *   "user": {
     *     "id": 42,
     *     "name": "João Silva",
     *     "email": "joao@example.com",
     *     "role": "passenger"
     *   }
     * }
     * ```
     * 
     * Uso do token:
     * Cliente armazena token retornado e envia em requisições subsequentes:
     * ```
     * Authorization: Bearer eyJhbGc...
     * ```
     * 
     * @param Requisicao $requisicao Requisição HTTP contendo email e password
     * @return never Esta função sempre encerra com Resposta::json(), nunca retorna
     */
    public function entrar(Requisicao $requisicao): never
    {
        // Lê credenciais enviadas no corpo da requisição.
        // Email é normalizado para minúsculas (case-insensitive).
        $email = strtolower(trim((string) $requisicao->entrada('email', '')));
        // Senha não é trimada (pode ter espaços intencionais que fazem parte da senha)
        $senha = (string) $requisicao->entrada('password', '');

        // Busca usuário existente pelo email informado.
        // SELECT todas as colunas necessárias para validação e resposta:
        // - id: para criar claim 'sub' no JWT
        // - name: para retornar ao cliente
        // - email: para criar claim no JWT
        // - password_hash: para validar senha com password_verify
        // - role: para criar claim 'role' no JWT
        // LIMIT 1 para performance (há índice unique em email).
        $consultaUsuario = $this->bancoDeDados->prepare(
            'SELECT id, name, email, password_hash, role FROM users WHERE email = :email LIMIT 1'
        );
        // execute com email parametrizado (seguro contra SQL injection)
        $consultaUsuario->execute(['email' => $email]);
        // fetch() retorna array com colunas da linha ou false se não encontrado
        $usuario = $consultaUsuario->fetch();

        // Valida credenciais.
        // password_verify() é timing-safe: leva tempo similar mesmo se senha está errada.
        // Sem isto, atacante poderia medir tempo de resposta para adivinhar prefixos de senha.
        // Duas condições para falha:
        // 1. $usuario é false (email não existe)
        // 2. password_verify falha (senha não combina com hash)
        // Ambos são reportados com mesma mensagem genérica para segurança.
        if (!$usuario || !password_verify($senha, $usuario['password_hash'])) {
            // Retorna erro 401 (Unauthorized) com mensagem genérica.
            // Não especificamos se email não existe ou senha está errada
            // (isso evita que atacante descubra quais emails são válidos).
            Resposta::json([
                'error' => 'invalid_credentials',
                'message' => 'Email ou senha inválidos.',
            ], 401);
        }

        // Cria JWT token com dados do usuário autenticado.
        // Claims (dados) incluídos no token:
        // - 'sub': subject = ID do usuário (convenção JWT)
        // - 'email': email do usuário (custom claim)
        // - 'role': papel do usuário (custom claim para autorização)
        // Claims 'iat' (issued at) e 'exp' (expiration) são adicionados automaticamente
        // pelo TokenJwt->criar().
        $token = $this->tokenJwt->criar([
            'sub' => (int) $usuario['id'],
            'email' => $usuario['email'],
            'role' => $usuario['role'],
        ]);

        // Retorna token e dados do usuário com HTTP 200 (OK).
        // 'access_token': o JWT token que cliente deve armazenar e usar
        // 'token_type': 'Bearer' é o scheme padrão do OAuth 2.0 (RFC 6750)
        // 'user': dados públicos do usuário (nunca password_hash!)
        // Cliente usará token assim: "Authorization: Bearer {access_token}"
        Resposta::json([
            'access_token' => $token,
            'token_type' => 'Bearer',
            'user' => [
                'id' => (int) $usuario['id'],
                'name' => $usuario['name'],
                'email' => $usuario['email'],
                'role' => $usuario['role'],
            ],
        ]);
    }
}
