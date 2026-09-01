<?php

namespace App\Middlewares;

/**
 * Middleware de Sanitização
 * Limpa dados de entrada para prevenir XSS e SQL Injection
 */
class SanitizeMiddleware
{
    private array $config;

    public function __construct()
    {
        $this->config = [
            'strip_tags' => true,
            'trim' => true,
            'escape_html' => true
        ];
    }

    /**
     * Processa a requisição
     */
    public function handle(): void
    {
        // Sanitizar GET
        $_GET = $this->sanitizeArray($_GET);

        // Sanitizar POST
        $_POST = $this->sanitizeArray($_POST);

        // Sanitizar JSON (se existir)
        if (isset($_REQUEST['json'])) {
            $_REQUEST['json'] = $this->sanitizeArray($_REQUEST['json']);
        }
    }

    /**
     * Sanitiza um array recursivamente
     */
    private function sanitizeArray(array $data): array
    {
        $result = [];

        foreach ($data as $key => $value) {
            if (is_array($value)) {
                $result[$key] = $this->sanitizeArray($value);
            } else {
                $result[$key] = $this->sanitizeValue($value);
            }
        }

        return $result;
    }

    /**
     * Sanitiza um valor
     */
    private function sanitizeValue($value): string
    {
        if (is_null($value)) {
            return '';
        }

        $value = (string) $value;

        if ($this->config['trim']) {
            $value = trim($value);
        }

        if ($this->config['strip_tags']) {
            $value = strip_tags($value);
        }

        if ($this->config['escape_html']) {
            $value = htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
        }

        return $value;
    }

    /**
     * Ativa/desativa strip_tags
     */
    public function setStripTags(bool $enabled): void
    {
        $this->config['strip_tags'] = $enabled;
    }

    /**
     * Ativa/desativa trim
     */
    public function setTrim(bool $enabled): void
    {
        $this->config['trim'] = $enabled;
    }

    /**
     * Ativa/desativa escape_html
     */
    public function setEscapeHtml(bool $enabled): void
    {
        $this->config['escape_html'] = $enabled;
    }
}
