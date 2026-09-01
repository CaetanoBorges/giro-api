<?php

// src/Middlewares/JsonMiddleware.php

namespace App\Middlewares;

/**
 * Middleware de Parse JSON
 * Processa requisições JSON e valida Content-Type
 */
class JsonMiddleware
{
    private array $allowedContentTypes = [
        'application/json',
        'application/json; charset=utf-8'
    ];
    
    private bool $strictMode = true;
    
    public function __construct()
    {
        $this->loadConfig();
    }
    
    /**
     * Carrega configurações
     */
    private function loadConfig(): void
    {
        $this->strictMode = filter_var($_ENV['JSON_STRICT_MODE'] ?? 'true', FILTER_VALIDATE_BOOLEAN);
    }
    
    /**
     * Processa a requisição
     */
    public function handle(): void
    {
        $method = $_SERVER['REQUEST_METHOD'];
        
        // Apenas processar métodos que podem ter body
        if (!in_array($method, ['POST', 'PUT', 'PATCH', 'DELETE'])) {
            return;
        }
        
        $contentType = $_SERVER['CONTENT_TYPE'] ?? '';
        
        // Verificar Content-Type
        if (!$this->isJsonContentType($contentType)) {
            if ($this->strictMode) {
                $this->sendError('Content-Type deve ser application/json', 415);
                return;
            }
            return;
        }
        
        // Obter body da requisição
        $input = file_get_contents('php://input');
        
        if (empty($input)) {
            return;
        }
        
        // Decodificar JSON
        $data = json_decode($input, true);
        
        // Verificar erro de parsing
        if (json_last_error() !== JSON_ERROR_NONE) {
            $this->sendError('JSON inválido: ' . json_last_error_msg(), 400);
            return;
        }
        
        // Armazenar dados parseados para uso posterior
        $_REQUEST['json'] = $data;
        $_REQUEST['json_raw'] = $input;
        
        // Merge com $_POST (para compatibilidade)
        if (is_array($data)) {
            $_POST = array_merge($_POST, $data);
        }
    }
    
    /**
     * Verifica se é um Content-Type JSON
     */
    private function isJsonContentType(string $contentType): bool
    {
        $contentType = strtolower(trim($contentType));
        
        foreach ($this->allowedContentTypes as $allowed) {
            if (str_starts_with($contentType, $allowed)) {
                return true;
            }
        }
        
        return false;
    }
    
    /**
     * Envia resposta de erro
     */
    private function sendError(string $message, int $statusCode): void
    {
        http_response_code($statusCode);
        header('Content-Type: application/json');
        echo json_encode(['error' => $message]);
        exit;
    }
    
    /**
     * Obtém os dados JSON parseados
     */
    public function getJsonData(): ?array
    {
        return $_REQUEST['json'] ?? null;
    }
    
    /**
     * Obtém o JSON raw
     */
    public function getRawJson(): ?string
    {
        return $_REQUEST['json_raw'] ?? null;
    }
    
    /**
     * Adiciona um Content-Type permitido
     */
    public function addAllowedContentType(string $contentType): void
    {
        if (!in_array($contentType, $this->allowedContentTypes)) {
            $this->allowedContentTypes[] = $contentType;
        }
    }
    
    /**
     * Define o modo estrito
     */
    public function setStrictMode(bool $strict): void
    {
        $this->strictMode = $strict;
    }
}