<?php

/**
 * GERENCIADOR DE CONFIGURAÇÕES
 * 
 * Classe responsável por ler e fornecer acesso a variáveis de ambiente
 * da aplicação. Implementa padrão Singleton para garantir apenas uma
 * instância de configurações em memória.
 * 
 * Fluxo: .env (arquivo) → classe → cache em memória → métodos get()
 */

declare(strict_types=1);

namespace App;

// Centraliza leitura e acesso das variáveis de ambiente da aplicação.
// Uso: Configuracao::obter('DB_HOST') ou Configuracao::todas()
final class Configuracao
{
    /**
     * Cache em memória de variáveis já carregadas.
     * Evita re-parsear arquivo .env múltiplas vezes.
     * Chave: Nome da variável (ex: 'DB_HOST')
     * Valor: Conteúdo da variável (ex: '127.0.0.1')
     */
    private static array $env = [];

    /**
     * Carrega variáveis do arquivo de ambiente (.env) para memória.
     * 
     * Processa o arquivo linha por linha buscando por pares chave=valor.
     * Automaticamente pula linhas vazias e comentários (#).
     * 
     * Também disponibiliza via:
     * - $_ENV array global do PHP
     * - getenv() função do PHP
     * 
     * Exemplo de arquivo .env:
     * ```
     * # Comentário
     * DB_HOST=localhost
     * DB_USERNAME=root
     * 
     * APP_DEBUG=true
     * ```
     * 
     * @param string $caminho Caminho absoluto ou relativo para arquivo .env
     * @return void Não retorna nada; preenche cache interno
     */
    public static function carregarAmbiente(string $caminho): void
    {
        // Se o arquivo não existir, não interrompe execução.
        // Permite usar variáveis do sistema operacional ao invés.
        if (!file_exists($caminho)) {
            return;
        }

        // Lê arquivo em array, ignorando linhas vazias e quebras de linha.
        $linhas = file($caminho, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        if ($linhas === false) {
            return;
        }

        // Processa cada linha do arquivo.
        foreach ($linhas as $linha) {
            // Remove espaços antes e depois da linha (trim).
            $linha = trim($linha);
            
            // Pula linhas vazias (após trim), comentários e linhas sem =.
            if ($linha === '' || str_starts_with($linha, '#') || !str_contains($linha, '=')) {
                continue;
            }

            // Divide a linha em chave e valor usando primeiro = como separador.
            // Máximo 2 partes porque valor pode conter = (ex: URL).
            [$chave, $valor] = explode('=', $linha, 2);
            
            // Remove espaços desnecessários das chave e valor.
            $chave = trim($chave);
            $valor = trim($valor);

            // Copia valor para três locais para máxima compatibilidade:
            // 1. Array interno desta classe (cache mais rápido)
            // 2. Array $_ENV do PHP (padrão do PHP)
            // 3. Via putenv() (para getenv() funcionar)
            self::$env[$chave] = $valor;
            $_ENV[$chave] = $valor;
            putenv("{$chave}={$valor}");
        }
    }

    /**
     * Recupera uma variável de configuração com valor padrão.
     * 
     * Busca na seguinte ordem:
     * 1. Cache interno desta classe (mais rápido)
     * 2. Via getenv() (busca variáveis do SO)
     * 3. Valor padrão informado
     * 
     * @param string $chave Nome da configuração (ex: 'DB_HOST')
     * @param string|null $padrao Valor retornado se chave não existir
     * @return string|null Valor da configuração ou padrão ou null
     */
    public static function obter(string $chave, ?string $padrao = null): ?string
    {
        // Tenta encontrar em cache interno, então via getenv(), então padrão.
        return self::$env[$chave] ?? getenv($chave) ?: $padrao;
    }

    /**
     * Retorna conjunto completo de configurações da aplicação com valores padrão.
     * 
     * Método de conveniência que formata todas as configurações esperadas,
     * aplicando padrões sensatos para cada uma.
     * 
     * Retorna array estruturado usado em toda a aplicação para inicializar
     * dependências (banco, JWT, etc).
     * 
     * @return array Array associativo com todas as configurações:
     *               APP_ENV, APP_DEBUG, DB_*, JWT_*
     */
    public static function todas(): array
    {
        return [
            // Ambiente (development, production, testing)
            'APP_ENV' => self::obter('APP_ENV', 'production'),
            // Debug ativo mostra erros detalhados
            'APP_DEBUG' => self::obter('APP_DEBUG', 'false'),
            // URL base da aplicação
            'APP_URL' => self::obter('APP_URL', 'http://localhost:8000'),
            // Configurações de banco de dados
            'DB_HOST' => self::obter('DB_HOST', '127.0.0.1'),
            'DB_PORT' => self::obter('DB_PORT', '3306'),
            'DB_NAME' => self::obter('DB_NAME', 'giroapi'),
            'DB_USER' => self::obter('DB_USER', 'root'),
            'DB_PASS' => self::obter('DB_PASS', ''),
            // Configurações JWT
            'JWT_SECRET' => self::obter('JWT_SECRET', ''),
            'JWT_TTL' => self::obter('JWT_TTL', '3600'),
        ];
    }
}
