<?php

/**
 * FÁBRICA DE CONEXÃO COM BANCO DE DADOS
 * 
 * Classe responsável por criar e configurar uma conexão PDO (PHP Data Objects)
 * com o servidor MySQL da aplicação.
 * 
 * Implementa padrão Factory: método estático que retorna PDO já configurado
 * com opções de segurança e formato de retorno especificadas.
 * 
 * Fluxo: Array de configuração → DSN MySQL → PDO → Opções de erro → Retorno da instância
 */

declare(strict_types=1);

namespace App;

use PDO;
use PDOException;

/**
 * Fábrica para criar e configurar conexão PDO com servidor MySQL.
 * 
 * Encapsula toda lógica de instalação PDO: construção DSN, credenciais,
 * atributos de erro e formato de fetch.
 * 
 * Uso na aplicação:
 * ```
 * $config = Configuracao::todas();
 * $pdo = BancoDeDados::conectar($config);
 * $stmt = $pdo->prepare("SELECT * FROM usuarios WHERE id = ?");
 * ```
 */
final class BancoDeDados
{
    /**
     * Cria e retorna uma conexão PDO com servidor MySQL.
     * 
     * Configurações de segurança aplicadas nesta conexão:
     * - ATTR_ERRMODE: EXCEPTION (lança exceção ao invés de erro silencioso)
     * - ATTR_DEFAULT_FETCH_MODE: ASSOC (retorna arrays ao invés de objects)
     * - charset: utf8mb4 (suporta emoji e caracteres acentuados)
     * 
     * DSN (Data Source Name) gerado: 
     * "mysql:host=localhost;port=3306;dbname=giroapi;charset=utf8mb4"
     * 
     * A conexão é criada imediatamente; se servidor estiver indisponível,
     * exceção PDOException será lançada durante a chamada desta função.
     * 
     * Se a conexão falhar (servidor inativo, credenciais erradas), exceção
     * PDOException é lançada com mensagem amigável de erro.
     * 
     * @param array $configuracao Array com chaves (obrigatórias):
     *                            - DB_HOST: hostname do MySQL (ex: 'localhost')
     *                            - DB_PORT: porta TCP (ex: '3306')
     *                            - DB_NAME: nome do banco de dados (ex: 'giroapi')
     *                            - DB_USER: usuário MySQL (ex: 'root')
     *                            - DB_PASS: senha MySQL (ex: '')
     * @return PDO Instância PDO configurada e conectada ao MySQL,
     *             pronta para prepare() e execute()
     * @throws PDOException Se falhar ao conectar (host inativo, credenciais inválidas)
     */
    public static function conectar(array $configuracao): PDO
    {
        // Constrói DSN (Data Source Name) do MySQL.
        // Inclui charset utf8mb4 para suportar emoji e caracteres acentuados completos.
        // Exemplo resultante: "mysql:host=localhost;port=3306;dbname=giroapi;charset=utf8mb4"
        // sprintf() formata a string com valores da configuração.
        $dsn = sprintf(
            'mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4',
            $configuracao['DB_HOST'],
            $configuracao['DB_PORT'],
            $configuracao['DB_NAME']
        );

        try {
            // Cria instância PDO com credenciais do banco de dados.
            // Parâmetros: DSN, usuário, senha, array de opções do driver.
            // 
            // As opções do driver configuradas são:
            // 1. ATTR_ERRMODE: ERRMODE_EXCEPTION
            //    → Faz PDO lançar exceção quando SQL falha (ao invés de ignorar)
            //    → Sem isto, erros SQL retornariam false silenciosamente
            //
            // 2. ATTR_DEFAULT_FETCH_MODE: FETCH_ASSOC
            //    → Faz fetch() retornar arrays associativos (não objects)
            //    → Exemplo: ['id' => 1, 'nome' => 'João'] (associativo)
            //    → Sem isto: oggetto StdClass com propriedades públicas
            //
            // Estas opções se aplicam a toda sessão PDO criada aqui.
            return new PDO($dsn, $configuracao['DB_USER'], $configuracao['DB_PASS'], [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            ]);
        } catch (PDOException $exception) {
            // Se qualquer erro ocorrer ao conectar, captura PDOException.
            // Re-lança com mensagem melhorada que não expõe credenciais.
            // Status HTTP 500 indica erro interno do servidor (não é culpa do cliente).
            throw new PDOException(
                'Falha na conexão com o banco de dados: ' . $exception->getMessage(),
                500
            );
        }
    }
}
