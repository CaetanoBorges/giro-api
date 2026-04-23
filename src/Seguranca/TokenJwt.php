<?php

/**
 * GERADOR E VALIDADOR DE TOKENS JWT (HS256)
 * 
 * Implementação de JWT (JSON Web Token) com algoritmo HMAC-SHA256
 * sem dependências externas. Cria tokens assinados e valida tickets recebidos.
 * 
 * Estrutura JWT: header.payload.signature (3 partes separadas por ponto)
 * 
 * Fluxo de criação:
 * 1. Cria header {"alg":"HS256","typ":"JWT"}
 * 2. Cria payload com claims + iat (issued at) + exp (expiration)
 * 3. Codifica ambos em Base64URL
 * 4. Assina header.payload com HMAC-SHA256 + secret
 * 5. Codifica assinatura em Base64URL
 * 6. Retorna: header.payload.signature
 * 
 * Fluxo de validação:
 * 1. Divide token em 3 partes
 * 2. Decodifica e valida estrutura
 * 3. Recalcula assinatura HMAC-SHA256
 * 4. Compara com assinatura do token (timing-safe)
 * 5. Valida expiração (exp claim)
 * 6. Retorna payload se válido, lança exceção se não
 */

declare(strict_types=1);

namespace App\Seguranca;

use RuntimeException;

/**
 * Gerenciador de tokens JWT com suporte a HS256.
 * 
 * JWT (JSON Web Token) é um padrão aberto (RFC 7519) para transmitir
 * informações seguras entre partes como objeto JSON.
 * 
 * Características:
 * - Assinado digitalmente (não pode ser alterado sem invalidar assinatura)
 * - Auto-contido (dados estão no próprio token, sem db lookup)
 * - Sem criptografia de dados (apenas há hash HMAC)
 * - Stateless (servidor não precisa armazenar sessão)
 * 
 * Uso típico em APIs:
 * 1. Cliente faz login → recebe token JWT
 * 2. Cliente enviam token em header "Authorization: Bearer {token}"
 * 3. Servidor valida assinatura (sem db)
 * 4. Servidor acesso aos claims dentro do token
 * 
 * Segurança:
 * - Segredo (JWT_SECRET) deve ter mínimo 32 caracteres
 * - Segredo deve ser guardado de forma segura (nunca em git, env vars)
 * - HTTPS é obrigatório em produção (tokens em header HTTP)
 * - Expiração curta (1-24h) reduz risco se token for vázado
 * 
 * Estrutura token:
 * eyJhbGciOiJIUzI1NiIsInR5cCI6IkpXVCJ9.eyJzdWIiOjEsInJvbGUiOiJhZG1pbiIsImlhdCI6MTcwNDEwNDAwMCwiZXhwIjoxNzA0MTA3NjAwfQ.abc123xyz...
 * └─────────────────────────────────┘ └─────────────────────────────────────────────────────────────┘ └──────────────┘
 *           Header (Base64URL)                       Payload (Base64URL)                                Signature
 * 
 * Exemplo uso:
 * ```
 * $jwt = new TokenJwt('meu-super-secret-key-com-no-minimo-32-caracteres', 3600);
 * 
 * // Criar token
 * $token = $jwt->criar(['sub' => 1, 'role' => 'admin']);
 * // Retorna: eyJhbGc...
 * 
 * // Validar e extrair dados
 * try {
 *     $payload = $jwt->decodificar($token);
 *     // $payload = ['sub' => 1, 'role' => 'admin', 'iat' => 1704104000, 'exp' => 1704107600]
 * } catch (RuntimeException $e) {
 *     // Token inválido, expirado ou corrompido
 *     echo $e->getMessage(); // "Token expirado", "Assinatura JWT inválida", etc
 * }
 * ```
 */
final class TokenJwt
{
    /**
     * Construtor que inicializa segredo e tempo de vida do token.
     * 
     * Validações:
     * - Segredo não pode estar vazio (configuração obrigatória)
     * - Se vazio, lança RuntimeException
     * 
     * @param string $segredo Chave secreta para assinar tokens
     *                        Deve ter mínimo 32 caracteres para segurança adequada
     *                        Exemplo: 'X8h5pQ2zL1vNmK9jD4bR6sY3nM7xC2wE8qT'
     *                        Nunca deve estar em código-fonte; usar variável de ambiente
     * @param int $tempoDeVida Duração do token em segundos
     *                         Exemplo: 3600 (1 hora), 86400 (24 horas), 604800 (7 dias)
     *                         Recomendado: 3600-86400 para segurança
     * 
     * @throws RuntimeException Se JWT_SECRET estiver vazio/não configurado
     */
    public function __construct(
        private readonly string $segredo,
        private readonly int $tempoDeVida
    ) {
        // Valida que segredo foi configurado.
        // Se vazio, significa JWT_SECRET não foi definido em variáveis de ambiente.
        // Sem segredo, tokens não podem ser assinados de forma segura.
        if ($this->segredo === '') {
            // Lança exceção indicando erro de configuração (status 500).
            throw new RuntimeException('JWT_SECRET não configurado', 500);
        }
    }

    /**
     * Cria um token JWT assinado com os dados fornecidos.
     * 
     * Processo:
     * 1. Cria header padrão: {"alg":"HS256","typ":"JWT"}
     * 2. Combina claims fornecidas com metadados (iat, exp)
     * 3. Codifica header e payload em Base64URL
     * 4. Assina header.payload com HMAC-SHA256 + segredo
     * 5. Codifica assinatura em Base64URL
     * 6. Retorna token completo: header.payload.signature
     * 
     * Exemplo:
     * ```
     * $claims = [
     *     'sub' => '42',      // Subject (usuário ID)
     *     'role' => 'admin',  // Custom claim: role
     *     'name' => 'João'    // Custom claim: name
     * ];
     * 
     * $token = $jwt->criar($claims);
     * 
     * // $token algo como:
     * // eyJhbGciOiJIUzI1NiIsInR5cCI6IkpXVCJ9.eyJzdWIiOiI0MiIsInJvbGUiOiJhZG1pbiIsIm5hbWUiOiJKb8OjbyIsImlhdCI6MTcwNDEwNDAwMCwiZXhwIjoxNzA0MTA3NjAwfQ.ASDF1234...
     * ```
     * 
     * Payload decodificado seria:
     * ```
     * {
     *   "sub": "42",
     *   "role": "admin",
     *   "name": "João",
     *   "iat": 1704104000,     // Issued at timestamp
     *   "exp": 1704107600      // Expiration timestamp (iat + 3600)
     * }
     * ```
     * 
     * @param array $claims Array associativo com dados do usuário/aplicação
     *                      Exemplos:
     *                      - 'sub' (subject): ID do usuário (RECOMENDADO)
     *                      - 'role' (role): papel do usuário (admin, user, etc)
     *                      - 'email': email do usuário
     *                      - 'name': nome do usuário
     *                      - Qualquer outro dado necessário na aplicação
     * @return string Token JWT assinado (formato: header.payload.signature)
     *                Pode ser armazenado no cliente e enviado em requests
     */
    public function criar(array $claims): string
    {
        // Define header padrão JWT.
        // alg: algoritmo de assinatura (sempre HS256 nesta implementação)
        // typ: tipo de token (JWT por convenção)
        $header = ['alg' => 'HS256', 'typ' => 'JWT'];
        
        // Captura timestamp atual em segundos (unix timestamp).
        // Usado como "issued at" (iat) - quando token foi criado.
        // Exemplo: 1704104000 (2024-01-01 12:00:00 UTC)
        $iat = time();

        // Mescla claims fornecidas com metadados de emissão e expiração.
        // array_merge() combina dois arrays em um.
        // Claims fornecidas têm prioridade (ficam primeiro).
        // Exemplo:
        //   Claims: ['sub' => 1, 'role' => 'admin']
        //        +  ['iat' => 1704104000, 'exp' => 1704107600]
        //        =  ['sub' => 1, 'role' => 'admin', 'iat' => 1704104000, 'exp' => 1704107600]
        $payload = array_merge($claims, [
            'iat' => $iat,       // Issued at: quando token foi criado
            'exp' => $iat + $this->tempoDeVida,  // Expiration: quando expira (iat + 3600 para 1h)
        ]);

        // Codifica header e payload para Base64URL (partes 1 e 2 do token).
        // json_encode() serializa array para string JSON.
        // JSON_UNESCAPED_SLASHES: não escapa "/" em URLs.
        // ?: fallback para '{}' se json_encode retornar false (improvável).
        // codificarBase64Url(): converte string para Base64URL sem padding.
        $segments = [
            // Segmento 1: header codificado
            $this->codificarBase64Url(json_encode($header, JSON_UNESCAPED_SLASHES) ?: '{}'),
            // Segmento 2: payload codificado
            $this->codificarBase64Url(json_encode($payload, JSON_UNESCAPED_SLASHES) ?: '{}'),
        ];

        // Assina os dois primeiros segmentos com HMAC-SHA256.
        // implode('.', $segments) junta header.payload com ponto.
        // hash_hmac('sha256', ..., $this->segredo, true) cria assinatura HMAC-SHA256.
        //   Terceiro param true: retorna dados brutos (bytes), não hexadecimal.
        // Exemplo:
        //   Entrada: "eyJhbGc....eyJzdWI..."
        //   Segredo: "meu-secret-key"
        //   Saída: sequência de bytes (16 caracteres quando Base64URL)
        $assinatura = hash_hmac('sha256', implode('.', $segments), $this->segredo, true);
        
        // Adiciona assinatura codificada (segmento 3) ao array de segmentos.
        $segments[] = $this->codificarBase64Url($assinatura);

        // Junta 3 segmentos com pontos e retorna token completo.
        // Formato final: header.payload.signature
        // Exemplo: eyJhbGc....eyJzdWI....ASDF1234...
        return implode('.', $segments);
    }

    /**
     * Decodifica e valida um token JWT recebido.
     * 
     * Validações executadas:
     * 1. Formato (3 segmentos separados por ponto)
     * 2. Estrutura (header e payload são JSON válido)
     * 3. Algoritmo (deve ser HS256)
     * 4. Assinatura (recalculada com HMAC-SHA256 + segredo)
     * 5. Expiração (timestamp exp deve ser futuro)
     * 
     * Se qualquer validação falhar, lança RuntimeException com mensagem descritiva.
     * Se todas passarem, retorna payload decodificado.
     * 
     * Exemplo uso:
     * ```
     * try {
     *     $payload = $jwt->decodificar($tokenRecebido);
     *     // $payload = ['sub' => 1, 'role' => 'admin', 'iat' => 1704104000, 'exp' => 1704107600]
     *     $userId = $payload['sub'];
     *     $userRole = $payload['role'];
     * } catch (RuntimeException $e) {
     *     // Trata erro de validação
     *     echo $e->getMessage(); // "Token expirado", "Assinatura JWT inválida", etc
     * }
     * ```
     * 
     * @param string $token Token JWT a validar
     *                      Esperado: header.payload.signature (3 segmentos)
     * @return array Payload decodificado com todos os claims
     *               Inclui 'iat' (issued at) e 'exp' (expiration)
     *               Qualquer outro claim fornecido na criação também está presente
     * 
     * @throws RuntimeException Se token for inválido (em qualquer forma)
     *                          Mensagens possíveis:
     *                          - "Formato de token inválido" (não é 3 segmentos)
     *                          - "Token inválido" (header/payload não são JSON)
     *                          - "Assinatura JWT inválida" (HMAC não confere)
     *                          - "Token expirado" (exp timestamp é passado)
     */
    public function decodificar(string $token): array
    {
        // Divide token em suas 3 partes segmentadas por ponto.
        // JWT deve ter exatamente 3 segmentos: header.payload.signature
        // explode('.', $token) retorna array com as partes.
        $parts = explode('.', $token);
        
        // Valida que há exatamente 3 partes.
        // Se não houver, formato está inválido.
        // Exemplo formato inválido: "xyz" (1 parte), "xyz.abc" (2 partes)
        if (count($parts) !== 3) {
            // Lança exceção indicando formato inválido.
            throw new RuntimeException('Formato de token inválido');
        }

        // Separa as 3 partes em variáveis descritivas.
        // Lista assignment: [$a, $b, $c] = $array
        [$cabecalhoCodificado, $payloadCodificado, $assinaturaCodificada] = $parts;

        // Decodifica header (segmento 1) de Base64URL para JSON, depois para array.
        // decodificarBase64Url() reverte codificação Base64URL.
        // json_decode(..., true) converte JSON string para array associativo.
        // Exemplo:
        //   Entrada codificada: "eyJhbGciOiJIUzI1NiIsInR5cCI6IkpXVCJ9"
        //   Após decodificar: '{"alg":"HS256","typ":"JWT"}'
        //   Após json_decode: ['alg' => 'HS256', 'typ' => 'JWT']
        $header = json_decode($this->decodificarBase64Url($cabecalhoCodificado), true);
        
        // Decodifica payload (segmento 2) de Base64URL para JSON, depois para array.
        // Processo idêntico ao header acima.
        $payload = json_decode($this->decodificarBase64Url($payloadCodificado), true);

        // Valida que header e payload são arrays válidos (json_decode sucedeu).
        // Também valida que algoritmo no header é HS256 (esperado).
        // Se json_decode falhar, retorna null (não array).
        // Exemplos de falha:
        //   - decodificarBase64Url() retorna string inválida
        //   - json_decode() falha ao parsear (string não é JSON)
        //   - header['alg'] é diferente de 'HS256'
        if (!is_array($header) || !is_array($payload) || ($header['alg'] ?? null) !== 'HS256') {
            // Estrutura não é válida ou algoritmo não é HS256.
            throw new RuntimeException('Token inválido');
        }

        // Recalcula a assinatura esperada com HMAC-SHA256 e nosso segredo.
        // Usa os dois primeiros segmentos codificados (exatamente como foram assinados).
        // Se cliente modificou header ou payload, assinatura será diferente.
        // hash_hmac('sha256', ..., true) retorna bytes brutos (não hex).
        // codificarBase64Url() converte para formato Base64URL.
        $assinaturaEsperada = $this->codificarBase64Url(
            hash_hmac('sha256', "$cabecalhoCodificado.$payloadCodificado", $this->segredo, true)
        );

        // Compara assinatura esperada com assinatura no token.
        // hash_equals() compara de forma timing-safe (protege contra timing attacks).
        // Timing-safe significa: leva tempo similar independente de quantos caracteres diferem.
        // Sem isto, atacante poderia medir tempo de comparação para adivinhar assinatura.
        if (!hash_equals($assinaturaEsperada, $assinaturaCodificada)) {
            // Assinatura não confere = token foi modificado ou segredo está errado.
            throw new RuntimeException('Assinatura JWT inválida');
        }

        // Valida expiração do token.
        // Payload deve ter claim 'exp' com timestamp de expiração.
        // time() retorna timestamp atual em segundos.
        // Se timestamp atual >= exp, token expirou.
        // Exemplo:
        //   Token criado: 2024-01-01 12:00 (exp = 12:00 + 3600 = 13:00)
        //   Verificado: 2024-01-01 14:00 (agora > exp, então expirado)
        if (!isset($payload['exp']) || time() >= (int) $payload['exp']) {
            // Token não tem expiração ou já expirou.
            throw new RuntimeException('Token expirado');
        }

        // Se chegou aqui, todas as validações passaram.
        // Token é válido, assinado e não expirado.
        // Retorna payload completo com todos os claims.
        return $payload;
    }

    /**
     * Codifica string em Base64URL (RFC 4648 sem padding).
     * 
     * Base64 padrão usa caracteres 0-9a-zA-Z+/
     * Base64URL usa caracteres 0-9a-zA-Z-_ (substitui + por - e / por _)
     * Sem padding (remove = do final)
     * 
     * Por que Base64URL?
     * - Seguro para usar em URLs (sem caracteres especiais)
     * - Seguro para usar em JSON (sem quotes/escapes necessários)
     * - Reduz tamanho (sem padding)
     * 
     * Conversão:
     * ```
     * "Hello" (5 bytes)
     *   ↓ base64_encode()
     * "SGVsbG8=" (Base64 padrão com padding)
     *   ↓ strtr() substitui + e /
     * "SGVsbG8=" (neste caso, sem + ou /)
     *   ↓ rtrim() remove =
     * "SGVsbG8" (Base64URL sem padding)
     * ```
     * 
     * @param string $dados String a codificar
     *                      Esperado: qualquer string, inclusive bytes brutos
     * @return string String codificada em Base64URL sem padding
     */
    private function codificarBase64Url(string $dados): string
    {
        // base64_encode() codifica string em Base64 padrão.
        // Exemplo: "Hello" → "SGVsbG8="
        // Resultado sempre terá padding (= ou ==) no final.
        
        // strtr() substitui caracteres (tradução).
        // strtr('SGVsbG8=', '+/', '-_') substitui:
        //   + by -
        //   / by _
        // Converte Base64 padrão para Base64URL.
        // Exemplo: "AB+/CD=" → "AB-_CD="
        
        // rtrim() remove caracteres do final.
        // rtrim(..., '=') remove padding (0, 1, ou 2 '=' no final).
        // RFC 4648 especifica que Base64URL não usa padding.
        // Exemplo: "SGVsbG8=" → "SGVsbG8"
        //          "AB-_CD=" → "AB-_CD"
        //          "ABC=" → "ABC"
        
        return rtrim(strtr(base64_encode($dados), '+/', '-_'), '=');
    }

    /**
     * Decodifica string Base64URL para conteúdo original.
     * 
     * Processo reverso de codificarBase64Url():
     * 1. Adiciona padding (=) conforme necessário
     * 2. Substitui caracteres Base64URL por Base64 padrão
     * 3. Decodifica Base64 para string original
     * 
     * Por que é necessário adicionar padding?
     * Base64URL é armazenado sem padding por brevidade.
     * Mas base64_decode() do PHP requer padding para funcionar corretamente.
     * Padding é sempre 0, 1, ou 2 '=' dependendo do comprimento.
     * 
     * Exemplo:
     * ```
     * "SGVsbG8" (7 caracteres, falta padding)
     *   → comprimento % 4 = 7 % 4 = 3 (falta 1 char)
     *   → adiciona 1 '=' → "SGVsbG8="
     *   → strtr() não faz nada (nenhum - ou _)
     *   → base64_decode() → "Hello"
     * ```
     * 
     * @param string $dados String codificada em Base64URL sem padding
     * @return string String original decodificada
     */
    private function decodificarBase64Url(string $dados): string
    {
        // Calcula quanto de padding é necessário.
        // Base64 tem comprimento múltiplo de 4.
        // strlen($dados) % 4 retorna resto: 0, 1, 2, ou 3.
        // - Se 0: já é múltiplo de 4, sem padding necessário
        // - Se 1: invalido (sempre acontece em pairs)
        // - Se 2: precisa de 2 '='
        // - Se 3: precisa de 1 '='
        $resto = strlen($dados) % 4;
        
        // Se há resto, adiciona padding para tornar múltiplo de 4.
        // "$resto > 0" significa que não é múltiplo de 4.
        // "4 - $resto" calcula quantos '=' adicionar.
        // str_repeat('=', ...) cria string com N '='.
        // Exemplo:
        //   $dados = "SGVsbG8" (7 chars)
        //   $resto = 7 % 4 = 3
        //   adiciona 4 - 3 = 1 '='
        //   resultado: "SGVsbG8="
        if ($resto > 0) {
            $dados .= str_repeat('=', 4 - $resto);
        }

        // Substitui caracteres Base64URL de volta para Base64 padrão.
        // strtr() traduz '-' para '+' e '_' para '/'.
        // Exemplo: "AB-_CD=" → "AB+/CD="
        // Agora está em Base64 padrão válido.
        
        // base64_decode() decodifica Base64 para string original.
        // Retorna string decodificada ou false em erro.
        // (string) cast garante que retorna sempre string (nunca false para tipo).
        return (string) base64_decode(strtr($dados, '-_', '+/'));
    }
}
