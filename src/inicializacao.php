<?php

/**
 * INICIALIZAÇÃO GLOBAL DA APLICAÇÃO
 * 
 * Este arquivo é responsável por configurar o ambiente PHP de execução
 * da API antes de qualquer lógica de negócio ser processada.
 * 
 * Responsabilidades:
 * 1. Definir headers HTTP padrão (Content-Type, CORS)
 * 2. Responder automaticamente a pré-voos CORS (requisições OPTIONS)
 * 3. Registrar o autoloader PSR-4 para permitir uso de namespaces
 * 
 * Deve ser incluído OBRIGATORIAMENTE como primeiro arquivo do projeto.
 */

declare(strict_types=1);

// Define o tipo de conteúdo padrão para todas as respostas.
// Garante que clientes web interpretem respostas como JSON UTF-8.
header('Content-Type: application/json; charset=utf-8');

// Habilita acesso à API de qualquer origem (desenvolvimento/teste).
// Em produção, substituir por origem específica:
// header('Access-Control-Allow-Origin: https://seu-dominio.com');
header('Access-Control-Allow-Origin: *');

// Define quais headers personalizados o cliente pode enviar.
// Content-Type é necessário para requisições JSON.
// Authorization é necessário para enviar tokens JWT.
header('Access-Control-Allow-Headers: Content-Type, Authorization');

// Define quais métodos HTTP são permitidos pela API.
header('Access-Control-Allow-Methods: GET, POST, PUT, PATCH, DELETE, OPTIONS');

/**
 * Responde automaticamente a requisições OPTIONS (pré-voo CORS).
 * 
 * Browsers modernos fazem requisição OPTIONS antes de POST/PUT/DELETE
 * com headers customizados. Se a API responder OK, browser permite requisição real.
 * Retornamos 204 (No Content) pois é uma validação, não recurso real.
 */
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'OPTIONS') {
    http_response_code(204);
    exit;
}

/**
 * Registra autoloader PSR-4 para o namespace App\.
 * 
 * Transforma:
 *   App\Http\Requisicao → src/Http/Requisicao.php
 *   App\Controladores\ControladorRota → src/Controladores/ControladorRota.php
 * 
 * Assim não é necessário fazer require/include manual de cada arquivo.
 * PHP carrega automaticamente quando classe é usada.
 */
spl_autoload_register(static function (string $class): void {
    // Prefixo que identifica classes desta aplicação.
    $prefix = 'App\\';
    // Diretório base onde estão os arquivos de código.
    $diretorioBase = __DIR__ . '/';

    // Verifica se a classe começa com nosso prefixo App\.
    // Se não, deixa para outro autoloader tentar.
    if (strncmp($prefix, $class, strlen($prefix)) !== 0) {
        return;
    }

    // Remove prefixo 'App\' do nome completo da classe.
    // Exemplo: App\Http\Requisicao → Http\Requisicao
    $classeRelativa = substr($class, strlen($prefix));
    
    // Converte caracteres \ em / para formar caminho de arquivo.
    // Exemplo: Http\Requisicao → Http/Requisicao
    // Depois adiciona extensão .php.
    $arquivo = $diretorioBase . str_replace('\\', '/', $classeRelativa) . '.php';

    // Só inclui arquivo se realmente existir.
    // Previne erros de arquivo não encontrado.
    if (file_exists($arquivo)) {
        require_once $arquivo;
    }
});
