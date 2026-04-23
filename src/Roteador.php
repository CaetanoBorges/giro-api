<?php

/**
 * ROTEADOR HTTP COM SUPORTE A JWT
 * 
 * Classe responsável por implementar o roteamento HTTP simples da aplicação.
 * Registra rotas em padrão método+caminho, valida JWT quando necessário,
 * extrai parâmetros de URL usando regex com grupos nomeados.
 * 
 * Fluxo: Registra rotas → Despacha requisição → Valida JWT se requerido →
 *        Extrai parâmetros → Executa handler → Retorna resposta JSON
 */

declare(strict_types=1);

namespace App;

use App\Http\Requisicao;
use App\Http\Resposta;
use App\Seguranca\TokenJwt;
use Throwable;

/**
 * Motor de roteamento que gerencia rotas HTTP e executa handlers apropriados.
 * 
 * Recursos:
 * - Suporte a parâmetros de URL: /users/{id}/posts/{postId}
 * - Validação automática de JWT quando configurado
 * - Injeção de contexto (usuário autenticado) aos handlers
 * - Responden 404 automático quando rota não encontrada
 * 
 * Uso:
 * ```
 * $router = new Roteador();
 * $router->adicionar('GET', '/users', $handler, false);
 * $router->adicionar('GET', '/users/{id}', $handler, false);
 * $router->adicionar('POST', '/rides', $handler, true);  // JWT obrigatório
 * $router->despachar($requisicao, $tokenJwt);
 * ```
 */
final class Roteador
{
    /**
     * Array que armazena todas as rotas registradas na aplicação.
     * Cada elemento é um array com:
     * - 'method': método HTTP em maiúsculas (GET, POST, PUT, DELETE)
     * - 'path': padrão de caminho com placeholders (ex: /users/{id})
     * - 'handler': callable que executa lógica da rota
     * - 'authRequired': boolean indicando se JWT é obrigatório
     * 
     * Exemplo:
     * ```
     * [
     *     [
     *         'method' => 'POST',
     *         'path' => '/users',
     *         'handler' => function(Requisicao $req, array $ctx) { ... },
     *         'authRequired' => false,
     *     ],
     *     [
     *         'method' => 'GET',
     *         'path' => '/users/{id}',
     *         'handler' => function(Requisicao $req, array $ctx) { ... },
     *         'authRequired' => false,
     *     ],
     * ]
     * ```
     */
    private array $routes = [];

    /**
     * Registra uma rota na aplicação.
     * 
     * Armazena metadados da rota (método, caminho, handler, requerimento de auth)
     * para posterior matching quando uma requisição chega.
     * 
     * Placeholders em caminho:
     * - {id} captura qualquer coisa exceto / (um segmento)
     * - {postId} funciona igual
     * - Múltiplos suportados: /users/{id}/posts/{postId}
     * 
     * Exemplo de uso:
     * ```
     * // Rota pública (sem autenticação)
     * $router->adicionar('POST', '/auth/login', $loginHandler, false);
     * 
     * // Rota que requer JWT
     * $router->adicionar('POST', '/rides', $createRideHandler, true);
     * 
     * // Rota com múltiplos parâmetros
     * $router->adicionar('GET', '/users/{id}/posts/{postId}', $postHandler, true);
     * ```
     * 
     * @param string $metodo Método HTTP em qualquer caixa (GET, post, Put, DELETE)
     *                        será convertido para maiúsculas
     * @param string $caminho Padrão do caminho com placeholders opcionais
     *                        (ex: '/users', '/users/{id}', '/routes/{id}/points/{pointId}')
     * @param callable $manipulador Função que será executada ao casar rota
     *                              Assinatura: function(Requisicao $req, array $contexto): mixed
     * @param bool $autenticacaoObrigatoria Se true, requisição DEVE ter header
     *                                      Authorization: Bearer {token} válido
     * @return void Não retorna nada; registra rota internamente
     */
    public function adicionar(string $metodo, string $caminho, callable $manipulador, bool $autenticacaoObrigatoria = false): void
    {
        // Armazena metadados da rota para posterior matching na função despachar().
        // Método é convertido para maiúsculas para normalização (GET, não get).
        $this->routes[] = [
            'method' => strtoupper($metodo),
            'path' => $caminho,
            'handler' => $manipulador,
            'authRequired' => $autenticacaoObrigatoria,
        ];
    }

    /**
     * Encontra rota correspondente à requisição e executa seu handler.
     * 
     * Algoritmo:
     * 1. Itera todas as rotas registradas
     * 2. Valida método HTTP (GET, POST, etc)
     * 3. Tenta casar caminho usando regex com grupos nomeados
     * 4. Se authRequired, extrai e valida token JWT do header Authorization
     * 5. Executa handler passando requisição e contexto
     * 6. Se nenhuma rota casar, retorna 404 JSON
     * 
     * Handler pode retornar:
     * - Array: será convertido para JSON e respondido automaticamente
     * - Nada: response já foi enviada internamente pelo handler
     * 
     * Autenticação JWT:
     * - Header esperado: "Authorization: Bearer eyJhbG..."
     * - Se faltando ou inválido: responde 401 JSON
     * - Se válido: dados decodificados são injetados em contexto['user']
     * 
     * @param Requisicao $requisicao Objeto encapsulando HTTP request
     *                               (método, caminho, headers, corpo, etc)
     * @param TokenJwt $tokenJwt Instância para decodificar/validar tokens JWT
     * @return void Não retorna; resposta já foi enviada via Resposta::json()
     * 
     * Exemplo de fluxo:
     * ```
     * Requisição chega: GET /users/123
     * 
     * Loop rotas:
     *   - Rota 1: POST /users (method mismatch, continue)
     *   - Rota 2: GET /users/{id} (method OK, path matches)
     *       → $parametros = ['id' => '123']
     *       → Se authRequired, valida JWT
     *       → Executa handler com contexto['user'] preenchido
     *       → Retorna e sai do loop
     * 
     * Se nenhuma rota bate:
     *   → Responde 404 JSON
     * ```
     */
    public function despachar(Requisicao $requisicao, TokenJwt $tokenJwt): void
    {
        // Itera cada rota registrada até encontrar uma que combina com requisição.
        foreach ($this->routes as $route) {
            // Primeiro filtro: valida se método HTTP combina (GET, POST, etc).
            // Se não combina, pula para próxima rota.
            if ($route['method'] !== $requisicao->metodo()) {
                continue;
            }

            // Segundo filtro: tenta casar padrão de caminho com URL solicitada.
            // Método combinar() retorna null se não combina, ou array com parâmetros.
            // Exemplo:
            //   Rota: /users/{id}
            //   URL: /users/42
            //   Retorna: ['id' => '42']
            $parametros = $this->combinar($route['path'], $requisicao->caminho());
            if ($parametros === null) {
                // Caminho não combinou, tenta próxima rota.
                continue;
            }

            // Rota encontrada! Injeta parâmetros extraídos na requisição.
            // Assim o handler pode acessar via $requisicao->parametro('id').
            $requisicao->definirParametros($parametros);
            
            // Contexto é um array que será passado ao handler.
            // Inicialmente vazio, mas será preenchido com dados do usuário se JWT validado.
            $contexto = [];

            // Se esta rota requer autenticação JWT, processa o header Authorization.
            if ($route['authRequired']) {
                // Tenta ler header Authorization (pode estar faltando ou vazio).
                // Headers são case-insensitive, mas função cabecalho() normaliza.
                $cabecalhoAutorizacao = $requisicao->cabecalho('authorization', '');
                
                // Valida formato esperado: "Bearer {token}"
                // Deve começar com "Bearer " (com espaço) seguido do token.
                if (!is_string($cabecalhoAutorizacao) || !str_starts_with($cabecalhoAutorizacao, 'Bearer ')) {
                    // Formato inválido ou faltando. Responde 401 Unauthorized.
                    Resposta::json([
                        'error' => 'unauthorized',
                        'message' => 'Token JWT ausente ou inválido',
                    ], 401);
                }

                // Extrai token removendo prefixo "Bearer " (7 caracteres).
                // Exemplo: "Bearer abc123def" → "abc123def"
                $token = substr($cabecalhoAutorizacao, 7);

                try {
                    // Decodifica token JWT e extrai dados do usuário.
                    // Se token for inválido (expirado, assinatura errada), exceção é lançada.
                    // Dados decodificados (sub, role, iat, exp) ficam disponíveis em contexto.
                    $contexto['user'] = $tokenJwt->decodificar($token);
                } catch (Throwable $exception) {
                    // Token inválido, expirado ou corrupto.
                    // Responde 401 com mensagem de erro específica.
                    Resposta::json([
                        'error' => 'unauthorized',
                        'message' => $exception->getMessage(),
                    ], 401);
                }
            }

            // Rota encontrada, autenticação validada (se necessário).
            // Executa agora o handler da rota.
            // Handler é uma função que recebe requisição e contexto.
            // Exemplo handler: function(Requisicao $req, array $ctx) { ... }
            $resultado = ($route['handler'])($requisicao, $contexto);

            // Se handler retornou array, converte para JSON e envia resposta.
            // Handlers podem retornar array para resposta automática,
            // ou enviar resposta manualmente via Resposta::json() e não retornar.
            if (is_array($resultado)) {
                Resposta::json($resultado);
            }

            // Rota foi processada e resposta foi enviada. Sai da função.
            return;
        }

        // Nenhuma rota combinou com requisição (método + caminho não conhecidos).
        // Responde com erro 404 padronizado em JSON.
        Resposta::json([
            'error' => 'not_found',
            'message' => 'Rota não encontrada',
        ], 404);
    }

    /**
     * Compara padrão de rota com caminho solicitado e extrai parâmetros nomeados.
     * 
     * Usa regex com grupos nomeados para extrair valores de placeholders.
     * 
     * Conversão de placeholder para regex:
     * - {id} → (?P<id>[^/]+)
     *   (?P<id> ... ) = grupo nomeado "id"
     *   [^/]+ = qualquer coisa exceto "/" (um ou mais caracteres)
     * 
     * - {postId} → (?P<postId>[^/]+)
     * 
     * Exemplo completo:
     * ```
     * Padrão rota: /users/{id}/posts/{postId}
     *   ↓ Após preg_replace
     * Regex: /users/(?P<id>[^/]+)/posts/(?P<postId>[^/]+)
     *   ↓ Testado contra
     * URL: /users/42/posts/789
     *   ↓ Resultado
     * Parâmetros extraídos: ['id' => '42', 'postId' => '789']
     * ```
     * 
     * O regex completo é envolvido com ^ no início e $ final para
     * garantir que a URL inteira combina (não apenas parte).
     * Trailing slashes são removidos (rtrim '/').
     * 
     * @param string $caminhoRota Padrão da rota definida no código
     *                            (ex: '/users/{id}')
     * @param string $caminhoRequisicao URL solicitada pelo cliente
     *                                  (ex: '/users/42')
     * @return array|null Array com parâmetros extraídos se combina,
     *                    ou null se caminho não combina padrão
     *                    Exemplo retorno: ['id' => '42', 'postId' => '789']
     */
    private function combinar(string $caminhoRota, string $caminhoRequisicao): ?array
    {
        // Converte placeholders {nome} em grupos nomeados regex.
        // Regex: preg_replace(regex_find, regex_replace, string)
        // Busca: \{([a-zA-Z_][a-zA-Z0-9_]*)\}
        //   {id} = { + id + } onde id começa com letra ou _
        // Substitui por: (?P<$1>[^/]+)
        //   (?P<id>[^/]+) = grupo nomeado "id" capturando 1+ não-slash
        $padrao = preg_replace('/\{([a-zA-Z_][a-zA-Z0-9_]*)\}/', '(?P<$1>[^/]+)', $caminhoRota);
        
        // Adiciona anchors e flags para regex:
        // - ^ início de string
        // - $ fim de string
        // - Trailing slash removido com rtrim() pois URLs podem terminar com /
        // Exemplo: #^/users/(?P<id>[^/]+)$#
        $padrao = '#^' . rtrim((string) $padrao, '/') . '$#';

        // Testa se URL solicitada combina com padrão regex.
        // preg_match() retorna:
        // - 1 se há match
        // - 0 se não há match
        // - false se erro de regex
        // $combinacoes recebe array com grupos capturados.
        if (preg_match($padrao, rtrim($caminhoRequisicao, '/'), $combinacoes) !== 1) {
            // Não combinou. Retorna null para indicar falha.
            return null;
        }

        // Filtra apenas grupos nomeados (ignora índice inteiro 0).
        // preg_match com grupos nomeados retorna:
        // $combinacoes[0] = url inteira (não queremos)
        // $combinacoes['id'] = valor do grupo "id" (queremos)
        // $combinacoes[1] = valor do primeiro grupo (também não queremos)
        // Filtramos para manter apenas as chaves string (grupos nomeados).
        $parametros = [];
        foreach ($combinacoes as $chave => $valor) {
            // Verifica se chave é string (grupo nomeado) e não inteiro (índice).
            // !is_int() = se não é número inteiro, então é string.
            if (!is_int($chave)) {
                // Recolhe este parâmetro no resultado final.
                $parametros[$chave] = $valor;
            }
        }

        // Retorna parâmetros extraídos.
        // Exemplo: ['id' => '42', 'postId' => '789']
        return $parametros;
    }
}
