<?php

// src/Services/PricingService.php

namespace App\Services;

/**
 * Serviço de Cálculo de Preços
 * Responsável por calcular tarifas baseadas em distância, veículo, passageiros, etc.
 */
class PricingService
{
    private array $config;
    private array $surgeMultipliers = [];
    private array $dynamicPricingFactors = [];
    
    // Tarifas base (configuráveis via .env)
    private float $carroBase;
    private float $carroPerKm;
    private float $carroExtraPassenger;
    private float $motoBase;
    private float $motoPerKm;
    
    public function __construct()
    {
        $this->loadConfig();
        $this->initializeSurgeMultipliers();
    }
    
    /**
     * Carrega configurações do .env
     */
    private function loadConfig(): void
    {
        $this->carroBase = (float) ($_ENV['PRICING_CARRO_BASE'] ?? 1000.00);
        $this->carroPerKm = (float) ($_ENV['PRICING_CARRO_PER_KM'] ?? 300.00);
        $this->carroExtraPassenger = (float) ($_ENV['PRICING_CARRO_EXTRA_PASSENGER'] ?? 200.00);
        $this->motoBase = (float) ($_ENV['PRICING_MOTO_BASE'] ?? 500.00);
        $this->motoPerKm = (float) ($_ENV['PRICING_MOTO_PER_KM'] ?? 200.00);
    }
    
    /**
     * Inicializa multiplicadores de surge pricing
     */
    private function initializeSurgeMultipliers(): void
    {
        $this->surgeMultipliers = [
            'normal' => 1.0,
            'high_demand' => 1.2,
            'peak_hour' => 1.5,
            'holiday' => 1.8,
            'special_event' => 2.0,
            'emergency' => 2.5
        ];
    }
    
    /**
     * Calcula o preço estimado para uma corrida
     */
    public function calculatePrice(
        string $vehicleType,
        float $distance,
        int $passengers = 1,
        ?string $surgeType = null,
        array $additionalFactors = []
    ): float {
        // Preço base
        $basePrice = $this->calculateBasePrice($vehicleType, $distance, $passengers);
        
        // Aplicar surge pricing
        $surgeMultiplier = $this->getSurgeMultiplier($surgeType);
        $price = $basePrice * $surgeMultiplier;
        
        // Aplicar fatores dinâmicos adicionais
        $price = $this->applyDynamicFactors($price, $additionalFactors);
        
        // Aplicar desconto de subscrição (se houver)
        if (isset($additionalFactors['subscription_id'])) {
            $price = $this->applySubscriptionDiscount($price, $additionalFactors['subscription_id']);
        }
        
        // Arredondar para 2 casas decimais
        return round($price, 2);
    }
    
    /**
     * Calcula o preço base sem fatores dinâmicos
     */
    private function calculateBasePrice(string $vehicleType, float $distance, int $passengers): float
    {
        $basePrice = 0;
        
        if ($vehicleType === 'moto') {
            $basePrice = $this->motoBase + ($distance * $this->motoPerKm);
        } else {
            // Carro
            $basePrice = $this->carroBase + ($distance * $this->carroPerKm);
            
            // Passageiros extras (apenas carro)
            if ($passengers > 1) {
                $basePrice += ($passengers - 1) * $this->carroExtraPassenger;
            }
        }
        
        return $basePrice;
    }
    
    /**
     * Obtém o multiplicador de surge
     */
    private function getSurgeMultiplier(?string $surgeType): float
    {
        if (!$surgeType || !isset($this->surgeMultipliers[$surgeType])) {
            return $this->surgeMultipliers['normal'];
        }
        
        return $this->surgeMultipliers[$surgeType];
    }
    
    /**
     * Aplica fatores dinâmicos de preço
     */
    private function applyDynamicFactors(float $price, array $factors): float
    {
        // Fatores de clima
        if (isset($factors['weather']) && $factors['weather'] === 'rain') {
            $price *= 1.1; // +10% em dias de chuva
        }
        
        // Fatores de tráfego
        if (isset($factors['traffic']) && $factors['traffic'] === 'heavy') {
            $price *= 1.15; // +15% em tráfego intenso
        }
        
        // Fatores de horário (noturno)
        $hour = (int) date('H');
        if ($hour >= 22 || $hour <= 5) {
            $price *= 1.2; // +20% à noite
        }
        
        return $price;
    }
    
    /**
     * Aplica desconto para assinantes
     */
    private function applySubscriptionDiscount(float $price, string $subscriptionId): float
    {
        // Desconto base de 10% para assinantes
        $discountRate = 0.10;
        
        // Desconto adicional dependendo do plano
        $planDiscounts = [
            'basic' => 0.10,
            'premium' => 0.15,
            'enterprise' => 0.20
        ];
        
        // Buscar plano do motorista (simplificado)
        $plan = $this->getSubscriptionPlan($subscriptionId);
        $totalDiscount = $planDiscounts[$plan] ?? 0.10;
        
        return $price * (1 - $totalDiscount);
    }
    
    /**
     * Busca o plano de um assinante
     */
    private function getSubscriptionPlan(string $subscriptionId): string
    {
        // Em produção, buscar do banco
        return 'premium';
    }
    
    /**
     * Calcula o preço mínimo para uma corrida
     */
    public function getMinimumPrice(string $vehicleType): float
    {
        return $vehicleType === 'moto' ? $this->motoBase : $this->carroBase;
    }
    
    /**
     * Calcula o preço máximo para uma corrida
     */
    public function getMaximumPrice(string $vehicleType, float $maxDistance = 50): float
    {
        return $this->calculatePrice($vehicleType, $maxDistance, 4);
    }
    
    /**
     * Verifica se uma corrida é elegível para surge pricing
     */
    public function isEligibleForSurge(array $rideData): bool
    {
        $hour = (int) date('H');
        $dayOfWeek = (int) date('N');
        
        // Surge em horários de pico (7-9, 17-19)
        if (($hour >= 7 && $hour <= 9) || ($hour >= 17 && $hour <= 19)) {
            return true;
        }
        
        // Surge em finais de semana
        if ($dayOfWeek >= 6) {
            return true;
        }
        
        return false;
    }
    
    /**
     * Determina o tipo de surge baseado no contexto
     */
    public function determineSurgeType(array $context): string
    {
        $hour = (int) date('H');
        $dayOfWeek = (int) date('N');
        $date = date('Y-m-d');
        
        // Verificar feriados
        $holidays = $this->getHolidays();
        if (in_array($date, $holidays)) {
            return 'holiday';
        }
        
        // Verificar horário de pico
        if (($hour >= 7 && $hour <= 9) || ($hour >= 17 && $hour <= 19)) {
            return 'peak_hour';
        }
        
        // Verificar alta demanda
        $demandLevel = $this->getCurrentDemandLevel($context);
        if ($demandLevel > 0.8) {
            return 'high_demand';
        }
        
        return 'normal';
    }
    
    /**
     * Obtém o nível atual de demanda
     */
    private function getCurrentDemandLevel(array $context): float
    {
        // Em produção, calcular baseado em:
        // - Número de motoristas ativos
        // - Número de pedidos pendentes
        // - Histórico de demanda na região
        return 0.6; // Simulação
    }
    
    /**
     * Retorna lista de feriados em Angola
     */
    private function getHolidays(): array
    {
        return [
            '2026-01-01', // Ano Novo
            '2026-02-04', // Dia da Libertação
            '2026-03-08', // Dia da Mulher
            '2026-04-04', // Dia da Paz
            '2026-05-01', // Dia do Trabalhador
            '2026-09-17', // Dia do Herói Nacional
            '2026-11-11', // Dia da Independência
            '2026-12-25'  // Natal
        ];
    }
    
    /**
     * Formata preço para exibição
     */
    public function formatPrice(float $price): string
    {
        return 'Kz ' . number_format($price, 2, ',', '.');
    }
    
    /**
     * Obtém o preço por quilômetro para um tipo de veículo
     */
    public function getPricePerKm(string $vehicleType): float
    {
        return $vehicleType === 'moto' ? $this->motoPerKm : $this->carroPerKm;
    }
    
    /**
     * Obtém a tarifa base para um tipo de veículo
     */
    public function getBaseFare(string $vehicleType): float
    {
        return $vehicleType === 'moto' ? $this->motoBase : $this->carroBase;
    }
    
    /**
     * Calcula a tarifa de cancelamento
     */
    public function calculateCancellationFee(
        string $rideId,
        string $cancelledBy,
        string $status
    ): float {
        // Se já passou de um certo tempo, cobrar taxa
        $fee = 0;
        
        if ($status === 'confirmed' || $status === 'in_progress') {
            $fee = 100.00; // Taxa fixa de cancelamento
        }
        
        if ($cancelledBy === 'motorista') {
            $fee = 0; // Motorista não paga taxa de cancelamento
        }
        
        return $fee;
    }
}