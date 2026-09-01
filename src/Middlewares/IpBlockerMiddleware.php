<?php

namespace App\Middlewares;

/**
 * Middleware de Validação de IP
 * Bloqueia IPs maliciosos
 */
class IpBlockerMiddleware
{
    private array $blockedIps = [];
    private array $whitelistedIps = [];
    private array $config;

    public function __construct()
    {
        $this->loadConfig();
        $this->loadBlockedIps();
    }

    /**
     * Carrega configurações
     */
    private function loadConfig(): void
    {
        $this->config = [
            'enabled' => filter_var($_ENV['IP_BLOCKER_ENABLED'] ?? 'true', FILTER_VALIDATE_BOOLEAN),
            'block_unknown' => filter_var($_ENV['IP_BLOCKER_BLOCK_UNKNOWN'] ?? 'false', FILTER_VALIDATE_BOOLEAN)
        ];
    }

    /**
     * Carrega lista de IPs bloqueados
     */
    private function loadBlockedIps(): void
    {
        // Em produção, carregar do banco ou Redis
        $this->blockedIps = [
            // Exemplos de IPs maliciosos
            // '192.168.1.100',
            // '10.0.0.1',
        ];

        $this->whitelistedIps = [
            // IPs confiáveis
            // '127.0.0.1',
            // '::1'
        ];
    }

    /**
     * Processa a requisição
     */
    public function handle(): void
    {
        if (!$this->config['enabled']) {
            return;
        }

        $ip = $this->getClientIp();

        if (!$ip) {
            if ($this->config['block_unknown']) {
                $this->blockRequest('IP desconhecido');
            }
            return;
        }

        // Verificar whitelist
        if ($this->isWhitelisted($ip)) {
            return;
        }

        // Verificar blacklist
        if ($this->isBlocked($ip)) {
            $this->blockRequest("IP bloqueado: {$ip}");
        }
    }

    /**
     * Obtém IP do cliente
     */
    private function getClientIp(): ?string
    {
        $headers = [
            'HTTP_CLIENT_IP',
            'HTTP_X_FORWARDED_FOR',
            'HTTP_X_FORWARDED',
            'HTTP_X_CLUSTER_CLIENT_IP',
            'HTTP_FORWARDED_FOR',
            'HTTP_FORWARDED',
            'REMOTE_ADDR'
        ];

        foreach ($headers as $header) {
            if (!empty($_SERVER[$header])) {
                $ips = explode(',', $_SERVER[$header]);
                $ip = trim($ips[0]);

                if ($this->isValidIp($ip)) {
                    return $ip;
                }
            }
        }

        return null;
    }

    /**
     * Verifica se é um IP válido
     */
    private function isValidIp(string $ip): bool
    {
        return filter_var($ip, FILTER_VALIDATE_IP) !== false;
    }

    /**
     * Verifica se o IP está na whitelist
     */
    private function isWhitelisted(string $ip): bool
    {
        return in_array($ip, $this->whitelistedIps);
    }

    /**
     * Verifica se o IP está bloqueado
     */
    private function isBlocked(string $ip): bool
    {
        // Verificar IP exato
        if (in_array($ip, $this->blockedIps)) {
            return true;
        }

        // Verificar ranges CIDR
        foreach ($this->blockedIps as $blocked) {
            if (strpos($blocked, '/') !== false) {
                if ($this->ipInRange($ip, $blocked)) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * Verifica se um IP está em um range CIDR
     */
    private function ipInRange(string $ip, string $range): bool
    {
        list($subnet, $bits) = explode('/', $range);
        $ip = ip2long($ip);
        $subnet = ip2long($subnet);
        $mask = -1 << (32 - $bits);
        $subnet &= $mask;

        return ($ip & $mask) == $subnet;
    }

    /**
     * Bloqueia a requisição
     */
    private function blockRequest(string $reason): void
    {
        http_response_code(403);
        header('Content-Type: application/json');
        echo json_encode([
            'error' => 'Acesso negado',
            'message' => $reason
        ]);
        exit;
    }

    /**
     * Adiciona um IP à blacklist
     */
    public function blockIp(string $ip): void
    {
        if (!in_array($ip, $this->blockedIps)) {
            $this->blockedIps[] = $ip;
        }
    }

    /**
     * Remove um IP da blacklist
     */
    public function unblockIp(string $ip): void
    {
        $this->blockedIps = array_diff($this->blockedIps, [$ip]);
    }

    /**
     * Adiciona um IP à whitelist
     */
    public function whitelistIp(string $ip): void
    {
        if (!in_array($ip, $this->whitelistedIps)) {
            $this->whitelistedIps[] = $ip;
        }
    }

    /**
     * Remove um IP da whitelist
     */
    public function removeWhitelistIp(string $ip): void
    {
        $this->whitelistedIps = array_diff($this->whitelistedIps, [$ip]);
    }
}
