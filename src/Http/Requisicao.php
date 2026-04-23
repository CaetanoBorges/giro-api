<?php

/**
 * ABSTRAÇÃO DE REQUISIÇÃO HTTP
 * 
 * Classe que encapsula todos os dados de uma requisição HTTP recebida.
 * Fornece interface limpa para acessar método, caminho, corpo, headers,
 * e parâmetros dinâmicos extraídos pelo roteador.
 * 
 * Fluxo: Captura dados de $_SERVER e php://input → Normaliza → Encapsula em objeto
 */

declare(strict_types=1);

namespace App\Http;

/**
 * Representa uma requisição HTTP encapsulada em um objeto.
 * 
 * Responsabilidades:
 * - Capturar método HTTP, caminho, headers e corpo
 * - Decodificar JSON automaticamente
 * - Normalizar nomes de headers para minúsculas
 * - Armazenar parâmetros extraídos pelo roteador ({id}, etc)
 * - Fornecer métodos de acesso simples aos dados
 * 
 * Imutabilidade: Após construção, método/caminho/corpo/headers não mudam.
 * Apenas parâmetros de rota podem ser definidos (pelo Roteador).
 * 
 * Uso:
 * ```
 * // Captura requisição atual do cliente
 * $req = Requisicao::capturar();
 * 
 * // Acessa dados básicos
 * $metodo = $req->metodo();        // "POST"
 * $caminho = $req->caminho();      // "/users/42"
 * $corpo = $req->corpo();          // ['name' => 'João', ...]
 * 
 * // Acessa entrada específica do corpo com fallback
 * $email = $req->entrada('email', 'naodef@example.com');
 * 
 * // Acessa headers
 * $token = $req->cabecalho('authorization', null);
 * 
 * // O roteador injeta parâmetros de rota
 * // Depois você acessa assim:
 * $userId = $req->parametro('id', null);
 * ```
 */
final class Requisicao
{
    /**
     * Parâmetros dinâmicos extraídos da rota pelo roteador.
     * 
     * Exemplo:
     * - Rota: /users/{id}/posts/{postId}
     * - URL: /users/42/posts/789
     * - $params: ['id' => '42', 'postId' => '789']
     * 
     * Inicialmente vazio; populado pelo Roteador via definirParametros().
     */
    private array $params = [];

    /**
     * Construtor private: use método estático capturar() ao invés.
     * 
     * Armazena os 4 pilares da requisição HTTP:
     * - Método HTTP (GET, POST, etc)
     * - Caminho da URL
     * - Corpo da requisição (JSON decodificado ou formulário)
     * - Headers HTTP normalizados
     * 
     * Propriedades readonly garantem que não podem ser mudadas após construção.
     * 
     * @param string $metodo Método HTTP em maiúsculas (GET, POST, PUT, DELETE)
     * @param string $caminho Caminho da URL, e.g., '/users/42'
     * @param array $corpo Array associativo do corpo (JSON decodificado)
     * @param array $cabecalhos Headers com nomes normalizados para minúsculas
     */
    public function __construct(
        private readonly string $metodo,
        private readonly string $caminho,
        private readonly array $corpo,
        private readonly array $cabecalhos
    ) {
    }

    /**
     * Factory estático que captura requisição HTTP atual e retorna objeto.
     * 
     * Processo:
     * 1. Lê método e caminho de $_SERVER['REQUEST_METHOD'] e $_SERVER['REQUEST_URI']
     * 2. Extrai body bruto via php://input stream
     * 3. Tenta decodificar como JSON
     * 4. Se JSON vazio, usa $_POST como fallback
     * 5. Lê todos os headers via getallheaders() ou similar
     * 6. Normaliza nomes de headers para minúsculas
     * 7. Retorna objeto Requisicao pronto para usar
     * 
     * Detalhes:
     * 
     * Método HTTP:
     * - Lido de $_SERVER['REQUEST_METHOD']
     * - Padrão: GET (para compatibilidade)
     * - Convertido para maiúsculas
     * 
     * Caminho:
     * - Lido de $_SERVER['REQUEST_URI']
     * - Exemplo: /api/users/42?filter=active
     * - parse_url() extrai apenas a parte path
     * - Resultado: /api/users/42
     * 
     * Corpo:
     * - php://input stream = corpo bruto (não processado)
     * - json_decode() com second param true converte para array
     * - Se JSON inválido, $decodificado será null
     * - Se null, tenta alternativa: usar $_POST (para form-urlencoded)
     * - Final: array associativo ou vazio
     * 
     * Headers:
     * - getallheaders() função lê todos os headers enviados pelo cliente
     * - Alguns servidores não têm getallheaders() (FastCGI)
     * - Fallback: array vazio (headers não disponíveis)
     * - Todos os nomes são normalizados para minúsculas
     * - Busca posterior é case-insensitive
     * 
     * Exemplo flow:
     * ```
     * Cliente envia:
     *   POST /api/users
     *   Content-Type: application/json
     *   Authorization: Bearer abc123
     *   { "name": "João", "email": "joao@example.com" }
     * 
     * Captura resulta em:
     *   $metodo = "POST"
     *   $caminho = "/api/users"
     *   $corpo = ['name' => 'João', 'email' => 'joao@example.com']
     *   $cabecalhos = [
     *       'content-type' => 'application/json',
     *       'authorization' => 'Bearer abc123'
     *   ]
     * ```
     * 
     * @return self Nova instância Requisicao capturada da requisição atual
     */
    public static function capturar(): self
    {
        // Lê método HTTP padrão do servidor.
        // $_SERVER['REQUEST_METHOD'] contém o método HTTP declarado pelo cliente.
        // Padrão é GET se não especificado (improvável, mais é fallback seguro).
        $metodo = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');
        
        // Lê URI completa incluindo query string.
        // Exemplo: /api/users/42?filter=active&limit=10
        $uri = $_SERVER['REQUEST_URI'] ?? '/';
        
        // Extrai apenas a parte PATH da URI.
        // parse_url() com PHP_URL_PATH remove query string e fragmento.
        // Exemplo: /api/users/42?filter=active → /api/users/42
        // Se parse_url retornar false, usa / como fallback.
        $caminho = parse_url($uri, PHP_URL_PATH) ?: '/';

        // Lê o corpo bruto da requisição do stream php://input.
        // file_get_contents('php://input') é o modo padrão de ler corpo
        // em requisições POST/PUT/PATCH/DELETE.
        // Exemplo corpo bruto: {"name":"João","email":"joao@example.com"}
        // file_get_contents pode retornar false em erro; '' em sucesso vazio.
        // Usa ?: para garantir que $raw é sempre string.
        $raw = file_get_contents('php://input') ?: '';
        
        // Tenta decodificar corpo como JSON.
        // json_decode($raw, true) converte JSON string para array PHP.
        // Sem second param true, retornaria stdClass object.
        // Com true, retorna array associativo.
        // Se JSON inválido, retorna null.
        $decodificado = json_decode($raw, true);
        
        // Se json_decode() retornou array, usa ele; senão vazio.
        // Isso garante que $corpo é sempre um array (nunca null).
        $corpo = is_array($decodificado) ? $decodificado : [];

        // Fallback: se não houve JSON decodificado mas há $_POST,
        // significa a requisição foi form-urlencoded (Content-Type: application/x-www-form-urlencoded).
        // Neste caso, PHP já popula $_POST automaticamente.
        // Copia $_POST para $corpo como fallback para compatibilidade.
        if ($corpo === [] && !empty($_POST)) {
            $corpo = $_POST;
        }

        // Lê TODOS os headers HTTP enviados pelo cliente.
        // getallheaders() é função padrão do PHP, mas pode não existir
        // em algumas configurações (FastCGI, alguns compartilhados).
        // function_exists() valida se função está disponível.
        // Se não existe, fallback é array vazio.
        $headers = function_exists('getallheaders') ? getallheaders() : [];
        
        // Normaliza nomes de headers para minúsculas.
        // HTTP headers são case-insensitive (RFC 7230).
        // Mas para acesso consistente, normalizamos todos para minúsculas.
        // Exemplo:
        //   'Content-Type' → 'content-type'
        //   'Authorization' → 'authorization'
        //   'X-Custom-Header' → 'x-custom-header'
        $cabecalhosNormalizados = [];
        foreach ($headers as $key => $value) {
            // strtolower() converte para minúsculas.
            // Exemplo: 'Content-Type' → 'content-type'
            $cabecalhosNormalizados[strtolower($key)] = $value;
        }

        // Retorna nova instância Requisicao com dados capturados.
        // Objeto é imutável: dados não podem ser alterados depois.
        return new self($metodo, $caminho, $corpo, $cabecalhosNormalizados);
    }

    /**
     * Retorna o método HTTP da requisição.
     * 
     * @return string Método em maiúsculas (GET, POST, PUT, DELETE, PATCH, etc)
     */
    public function metodo(): string
    {
        return $this->metodo;
    }

    /**
     * Retorna o caminho da URL sem query string nem barra final.
     * 
     * Normaliza removendo trailing slash:
     * - '/users/' → '/users'
     * - '/users' → '/users'
     * - '/' → '/' (raiz nunca fica vazia)
     * 
     * @return string Caminho normalizado (nunca vazio, nunca com trailing /)
     */
    public function caminho(): string
    {
        // rtrim() remove barras do final.
        // ?: operator é fallback: se resultado vazio, retorna '/'.
        // Garante que raiz '/' nunca vira string vazia.
        return rtrim($this->caminho, '/') ?: '/';
    }

    /**
     * Retorna o corpo completo da requisição como array.
     * 
     * @return array Array associativo do corpo (JSON decodificado ou $_POST)
     */
    public function corpo(): array
    {
        return $this->corpo;
    }

    /**
     * Lê um campo específico do corpo com valor padrão.
     * 
     * Método de conveniência para acessar um campo do corpo sem
     * checar se existe manualmente.
     * 
     * Exemplo:
     * ```
     * // Requisição: { "name": "João", "email": "joao@example.com" }
     * $nome = $req->entrada('name');        // "João"
     * $idade = $req->entrada('age', 18);    // 18 (padrão)
     * ```
     * 
     * @param string $chave Nome do campo no corpo
     * @param mixed $padrao Valor retornado se campo não existir (padrão: null)
     * @return mixed Valor do campo ou padrão se não existir
     */
    public function entrada(string $chave, mixed $padrao = null): mixed
    {
        // Retorna valor da chave se existir, senão retorna padrão.
        // Syntax ?? é null coalescing operator.
        return $this->corpo[$chave] ?? $padrao;
    }

    /**
     * Lê um header específico da requisição com valor padrão.
     * 
     * Nome do header é normalizado automaticamente para minúsculas
     * antes da busca, então case-insensitive.
     * 
     * Exemplo:
     * ```
     * // Requisição tem header: Authorization: Bearer abc123
     * $token = $req->cabecalho('Authorization');      // "Bearer abc123"
     * $token = $req->cabecalho('AUTHORIZATION');      // mesmo resultado
     * $token = $req->cabecalho('authorization', '');  // mesmo resultado
     * $custom = $req->cabecalho('X-Unknown', null);   // null
     * ```
     * 
     * @param string $nome Nome do header (case-insensitive)
     * @param string|null $padrao Valor se header não existir (padrão: null)
     * @return string|null Valor do header ou padrão se não existir
     */
    public function cabecalho(string $nome, ?string $padrao = null): ?string
    {
        // Busca header após normalizar nome para minúsculas.
        // strtolower() garante busca case-insensitive.
        // Retorna valor ou padrão se não encontrado.
        return $this->cabecalhos[strtolower($nome)] ?? $padrao;
    }

    /**
     * Define os parâmetros dinâmicos extraídos pelo roteador.
     * 
     * Chamado pelo Roteador após casar rota com URL.
     * Popula parâmetros de rota como {id}, {postId}, etc.
     * 
     * Exemplo:
     * ```
     * // Rota: /users/{id}, URL: /users/42
     * $req->definirParametros(['id' => '42']);
     * 
     * // Depois:
     * $userId = $req->parametro('id');  // '42'
     * ```
     * 
     * @param array $parametros Array chave-valor dos parâmetros de rota
     * @return void Não retorna; atualiza estado interno
     */
    public function definirParametros(array $parametros): void
    {
        // Armazena parâmetros extraídos pela rota.
        $this->params = $parametros;
    }

    /**
     * Obtém um parâmetro de rota específico com valor padrão.
     * 
     * Parâmetros são extraídos do caminho pelo Roteador.
     * Exemplo: rota /users/{id} com URL /users/42 extrai id=42.
     * 
     * Exemplo:
     * ```
     * // Rota /users/{id}, URL /users/42
     * $userId = $req->parametro('id');           // '42'
     * $postId = $req->parametro('postId', null); // null (não existe)
     * ```
     * 
     * @param string $nome Nome do parâmetro da rota
     * @param mixed $padrao Valor se parâmetro não existir (padrão: null)
     * @return mixed Valor do parâmetro ou padrão
     */
    public function parametro(string $nome, mixed $padrao = null): mixed
    {
        // Retorna valor do parâmetro ou padrão se não existir.
        return $this->params[$nome] ?? $padrao;
    }
}
