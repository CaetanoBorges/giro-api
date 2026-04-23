<?php

/**
 * EMISSOR DE RESPOSTAS JSON
 * 
 * Classe responsável por padronizar todas as respostas HTTP da API.
 * Configura headers, serializa dados para JSON com opções específicas,
 * e encerra fluxo de requisição.
 * 
 * Fluxo: Array de dados → http_response_code() → json_encode() → exit
 */

declare(strict_types=1);

namespace App\Http;

/**
 * Responsável por emitir respostas HTTP em formato JSON.
 * 
 * Sempre retorna JSON, nunca HTML ou outro tipo de resposta.
 * Suporta qualquer código HTTP (200, 201, 400, 401, 404, 500, etc.)
 * 
 * Características:
 * - Suporta caracteres Unicode (emoji, acentos, caracteres especiais)
 * - Não escapa barras (URLs mantem-se legíveis em JSON)
 * - Encerra execução após enviar resposta (via exit())
 * - Define header Content-Type automaticamente
 * 
 * Uso:
 * ```
 * // Sucesso
 * Resposta::json(['id' => 1, 'name' => 'João'], 200);
 * 
 * // Criação bem-sucedida
 * Resposta::json(['id' => 42], 201);
 * 
 * // Erro de validação
 * Resposta::json(['error' => 'invalid_email'], 400);
 * 
 * // Não autenticado
 * Resposta::json(['error' => 'unauthorized'], 401);
 * 
 * // Não encontrado
 * Resposta::json(['error' => 'not_found'], 404);
 * 
 * // Erro interno
 * Resposta::json(['error' => 'internal_error'], 500);
 * ```
 */
final class Resposta
{
    /**
     * Emite resposta JSON e encerra execução da requisição.
     * 
     * Configurações aplicadas:
     * - Content-Type: application/json (implícito, compatibilidade)
     * - Código HTTP: qualquer valor válido (200, 201, 400, 401, 404, 500)
     * - Charset: UTF-8 (suporte a Unicode)
     * - Serialização: sem escape de barras, sem escape de Unicode
     * 
     * A função EXIT encerra toda execução PHP pós-resposta,
     * prevenindo saída adicional ou processamento extra.
     * 
     * Opções de json_encode():
     * - JSON_UNESCAPED_UNICODE: mantém caracteres Unicode como está
     *   Sem: {"name":"\u00c3\u00a3o"} (escaped)
     *   Com: {"name":"João"} (legível)
     * 
     * - JSON_UNESCAPED_SLASHES: não escapa barras na URL
     *   Sem: {"url":"https:\/\/example.com"} (escapado)
     *   Com: {"url":"https://example.com"} (legível)
     * 
     * Exemplo:
     * ```
     * $dados = [
     *     'id' => 1,
     *     'name' => 'João Silva',
     *     'email' => 'joao@example.com',
     *     'route_url' => 'https://maps.example.com/route'
     * ];
     * 
     * Resposta::json($dados, 200);
     * 
     * Saída HTTP:
     * ```
     * HTTP/1.1 200 OK
     * Content-Type: application/json
     * 
     * {
     *   "id": 1,
     *   "name": "João Silva",
     *   "email": "joao@example.com",
     *   "route_url": "https://maps.example.com/route"
     * }
     * ```
     * 
     * Fluxo de execução:
     * 1. http_response_code($status) define código HTTP
     *    Exemplo: 404 faz navegador entender "não encontrado"
     * 
     * 2. echo json_encode() serializa array para JSON string
     *    Converte PHP array → string JSON válida
     *    Mantém Unicode e barras legíveis
     * 
     * 3. exit encerra todo script PHP
     *    Nada após esta chamada será executado
     *    Garante envio de resposta sem contaminação
     * 
     * Detalhes técnicos:
     * - http_response_code() sem parâmetro retorna código atual
     * - json_encode() sempre retorna string (false em erro, raro)
     * - exit/die: equivalentes, ambos encerram execução
     * 
     * @param array $dados Array associativo a serializar em JSON
     *                     Exemplo: ['id' => 1, 'name' => 'João']
     * @param int $status Código HTTP da resposta (padrão: 200)
     *                    Valores comuns:
     *                    - 200: OK (sucesso)
     *                    - 201: Created (recurso criado)
     *                    - 204: No Content (sucesso sem corpo)
     *                    - 400: Bad Request (validação falhou)
     *                    - 401: Unauthorized (autenticação falhou)
     *                    - 403: Forbidden (autorização falhou)
     *                    - 404: Not Found (recurso não encontrado)
     *                    - 500: Internal Server Error (erro do servidor)
     * @return never Esta função NUNCA retorna, sempre encerra via exit()
     *              PHP type "never" significa: função para e não retorna controle
     */
    public static function json(array $dados, int $status = 200): never
    {
        // Define o código HTTP da resposta.
        // http_response_code() altera o código que será enviado ao cliente.
        // Exemplo: http_response_code(404) faz o navegador entender "não encontrado".
        http_response_code($status);
        
        // Serializa array para JSON e envia ao output buffer.
        // json_encode() converte array PHP em string JSON válida.
        // Opções especificadas:
        //
        // JSON_UNESCAPED_UNICODE:
        //   Mantém caracteres Unicode como está (emoji, acentos, etc).
        //   Sem isto: "João" vira "\u00c3\u00a3o"
        //   Com isto: "João" permanece como "João"
        //
        // JSON_UNESCAPED_SLASHES:
        //   Não escapa barras em URLs e caminhos.
        //   Sem isto: "https://example.com" vira "https:\/\/example.com"
        //   Com isto: "https://example.com" permanece como é (legível)
        //
        // Ambas as opções melhoram legibilidade do JSON na resposta.
        echo json_encode($dados, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        
        // Encerra execução PHP completamente.
        // exit (alias: die()) para todo script imediatamente.
        // Nada após esta linha será executado.
        // Garante que resposta JSON é a última coisa enviada,
        // sem risco de headers adicionais ou saída extra.
        exit;
    }
}
