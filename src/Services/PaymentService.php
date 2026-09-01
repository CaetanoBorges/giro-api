<?php

// src/Services/PaymentService.php

namespace App\Services;

use App\Repositories\Interfaces\RideRepositoryInterface;
use App\Repositories\Interfaces\EarningsRepositoryInterface;
use App\Repositories\Interfaces\NotificationRepositoryInterface;

/**
 * Serviço de Processamento de Pagamentos
 * Gerencia transações financeiras entre passageiros e motoristas
 */
class PaymentService
{
    private RideRepositoryInterface $rideRepository;
    private EarningsRepositoryInterface $earningsRepository;
    private NotificationRepositoryInterface $notificationRepository;
    private NotificationService $notificationService;
    private array $config;
    
    // Status de pagamento
    public const STATUS_PENDING = 'pending';
    public const STATUS_PROCESSING = 'processing';
    public const STATUS_COMPLETED = 'completed';
    public const STATUS_FAILED = 'failed';
    public const STATUS_REFUNDED = 'refunded';
    public const STATUS_CANCELLED = 'cancelled';
    
    // Métodos de pagamento
    public const METHOD_CASH = 'cash';
    public const METHOD_CARD = 'card';
    public const METHOD_MOBILE_MONEY = 'mobile_money';
    public const METHOD_BANK_TRANSFER = 'bank_transfer';
    public const METHOD_WALLET = 'wallet';
    
    public function __construct(
        RideRepositoryInterface $rideRepository,
        EarningsRepositoryInterface $earningsRepository,
        NotificationRepositoryInterface $notificationRepository,
        NotificationService $notificationService
    ) {
        $this->rideRepository = $rideRepository;
        $this->earningsRepository = $earningsRepository;
        $this->notificationRepository = $notificationRepository;
        $this->notificationService = $notificationService;
        $this->config = $this->loadConfig();
    }
    
    /**
     * Carrega configurações de pagamento
     */
    private function loadConfig(): array
    {
        return [
            'gateway' => $_ENV['PAYMENT_GATEWAY'] ?? 'paython',
            'api_key' => $_ENV['PAYTHON_API_KEY'] ?? '',
            'secret_key' => $_ENV['PAYTHON_SECRET_KEY'] ?? '',
            'api_url' => $_ENV['PAYTHON_API_URL'] ?? 'https://api.paython.com/v1'
        ];
    }
    
    /**
     * Processa pagamento de uma corrida
     */
    public function processRidePayment(
        string $rideId,
        string $paymentMethod,
        array $paymentData = []
    ): array {
        try {
            // Buscar corrida
            $ride = $this->rideRepository->find($rideId);
            if (!$ride) {
                throw new \Exception("Corrida não encontrada: {$rideId}");
            }
            
            if ($ride->status !== 'completed') {
                throw new \Exception("Corrida não está concluída");
            }
            
            $amount = $ride->final_price ?? $ride->estimated_price ?? 0;
            
            if ($amount <= 0) {
                throw new \Exception("Valor de pagamento inválido: {$amount}");
            }
            
            // Processar pagamento conforme método
            $paymentResult = $this->processPayment(
                $amount,
                $paymentMethod,
                $paymentData,
                $ride
            );
            
            if (!$paymentResult['success']) {
                return $this->handlePaymentFailure($rideId, $paymentResult);
            }
            
            // Registrar pagamento bem-sucedido
            return $this->handlePaymentSuccess($rideId, $paymentResult, $paymentMethod);
            
        } catch (\Exception $e) {
            return [
                'success' => false,
                'status' => self::STATUS_FAILED,
                'error' => $e->getMessage()
            ];
        }
    }
    
    /**
     * Processa pagamento via gateway externo
     */
    private function processPayment(float $amount, string $method, array $data, object $ride): array
    {
        switch ($method) {
            case self::METHOD_CASH:
                return $this->processCashPayment($amount, $ride);
                
            case self::METHOD_CARD:
                return $this->processCardPayment($amount, $data, $ride);
                
            case self::METHOD_MOBILE_MONEY:
                return $this->processMobileMoneyPayment($amount, $data, $ride);
                
            case self::METHOD_WALLET:
                return $this->processWalletPayment($amount, $ride);
                
            default:
                return [
                    'success' => false,
                    'error' => "Método de pagamento não suportado: {$method}"
                ];
        }
    }
    
    /**
     * Processa pagamento em dinheiro
     */
    private function processCashPayment(float $amount, object $ride): array
    {
        // Pagamento em dinheiro - apenas registrar
        return [
            'success' => true,
            'transaction_id' => 'CASH-' . uniqid(),
            'method' => self::METHOD_CASH,
            'amount' => $amount,
            'status' => self::STATUS_COMPLETED
        ];
    }
    
    /**
     * Processa pagamento com cartão
     */
    private function processCardPayment(float $amount, array $data, object $ride): array
    {
        // Simulação de pagamento com cartão
        // Em produção, integrar com gateway real (Paython, etc.)
        
        if (empty($data['card_token'])) {
            return [
                'success' => false,
                'error' => 'Token do cartão é obrigatório'
            ];
        }
        
        // Simular processamento
        $success = rand(1, 100) > 5; // 95% de sucesso
        
        if (!$success) {
            return [
                'success' => false,
                'error' => 'Pagamento recusado pelo banco',
                'code' => 'DECLINED'
            ];
        }
        
        return [
            'success' => true,
            'transaction_id' => 'CARD-' . uniqid(),
            'method' => self::METHOD_CARD,
            'amount' => $amount,
            'status' => self::STATUS_COMPLETED,
            'card_last4' => substr($data['card_token'] ?? '****', -4)
        ];
    }
    
    /**
     * Processa pagamento com dinheiro móvel
     */
    private function processMobileMoneyPayment(float $amount, array $data, object $ride): array
    {
        if (empty($data['phone_number'])) {
            return [
                'success' => false,
                'error' => 'Número de telefone é obrigatório'
            ];
        }
        
        // Simular processamento com operadora
        $operators = ['Unitel', 'Movicel', 'Africell'];
        $operator = $data['operator'] ?? $operators[array_rand($operators)];
        
        return [
            'success' => true,
            'transaction_id' => 'MM-' . uniqid(),
            'method' => self::METHOD_MOBILE_MONEY,
            'amount' => $amount,
            'status' => self::STATUS_COMPLETED,
            'operator' => $operator,
            'phone_number' => $data['phone_number']
        ];
    }
    
    /**
     * Processa pagamento com carteira digital
     */
    private function processWalletPayment(float $amount, object $ride): array
    {
        // Verificar saldo da carteira do usuário
        $balance = $this->getUserWalletBalance($ride->passenger_id);
        
        if ($balance < $amount) {
            return [
                'success' => false,
                'error' => 'Saldo insuficiente',
                'balance' => $balance,
                'required' => $amount
            ];
        }
        
        // Deduzir saldo
        $this->deductWalletBalance($ride->passenger_id, $amount);
        
        return [
            'success' => true,
            'transaction_id' => 'WALLET-' . uniqid(),
            'method' => self::METHOD_WALLET,
            'amount' => $amount,
            'status' => self::STATUS_COMPLETED,
            'new_balance' => $balance - $amount
        ];
    }
    
    /**
     * Processa sucesso no pagamento
     */
    private function handlePaymentSuccess(string $rideId, array $paymentResult, string $method): array
    {
        $ride = $this->rideRepository->find($rideId);
        
        // Atualizar status do pagamento na corrida
        $this->rideRepository->update($rideId, [
            'payment_status' => self::STATUS_COMPLETED,
            'payment_method' => $method,
            'payment_transaction_id' => $paymentResult['transaction_id'],
            'payment_completed_at' => date('Y-m-d H:i:s')
        ]);
        
        // Registrar ganhos do motorista
        if ($ride->driver_id) {
            $this->earningsRepository->create([
                'driver_id' => $ride->driver_id,
                'ride_id' => $rideId,
                'amount' => $paymentResult['amount'],
                'distance_km' => $ride->final_distance ?? $ride->estimated_distance ?? 0,
                'duration_minutes' => $this->parseDuration($ride->final_duration ?? $ride->estimated_duration ?? '00:00:00'),
                'week_start' => date('Y-m-d', strtotime('monday this week')),
                'month_start' => date('Y-m-01')
            ]);
        }
        
        // Notificar motorista
        if ($ride->driver_id) {
            $this->notificationService->notifyPaymentReceived(
                $ride->driver_id,
                $paymentResult['amount'],
                $rideId
            );
        }
        
        // Notificar passageiro
        $this->notificationService->notifyRideCompleted(
            $ride->passenger_id,
            $paymentResult['amount'],
            $ride->driver_name ?? 'Motorista'
        );
        
        return [
            'success' => true,
            'status' => self::STATUS_COMPLETED,
            'transaction_id' => $paymentResult['transaction_id'],
            'amount' => $paymentResult['amount'],
            'method' => $paymentResult['method'],
            'message' => 'Pagamento processado com sucesso'
        ];
    }
    
    /**
     * Processa falha no pagamento
     */
    private function handlePaymentFailure(string $rideId, array $paymentResult): array
    {
        $this->rideRepository->update($rideId, [
            'payment_status' => self::STATUS_FAILED,
            'payment_error' => $paymentResult['error'] ?? 'Erro desconhecido'
        ]);
        
        return [
            'success' => false,
            'status' => self::STATUS_FAILED,
            'error' => $paymentResult['error'],
            'message' => 'Falha no processamento do pagamento'
        ];
    }
    
    /**
     * Reembolsa um pagamento
     */
    public function refundPayment(string $rideId, string $reason): array
    {
        $ride = $this->rideRepository->find($rideId);
        if (!$ride) {
            throw new \Exception("Corrida não encontrada: {$rideId}");
        }
        
        if ($ride->payment_status !== self::STATUS_COMPLETED) {
            throw new \Exception("Pagamento não pode ser reembolsado");
        }
        
        // Processar reembolso
        $refundResult = $this->processRefund($ride);
        
        if ($refundResult['success']) {
            // Atualizar status do pagamento
            $this->rideRepository->update($rideId, [
                'payment_status' => self::STATUS_REFUNDED,
                'refund_reason' => $reason,
                'refunded_at' => date('Y-m-d H:i:s')
            ]);
            
            // Notificar usuários
            if ($ride->passenger_id) {
                $this->notificationService->sendToUser(
                    $ride->passenger_id,
                    'payment',
                    'Reembolso processado',
                    "Seu pagamento foi reembolsado. Motivo: {$reason}",
                    [NotificationService::CHANNEL_IN_APP, NotificationService::CHANNEL_EMAIL]
                );
            }
            
            return [
                'success' => true,
                'transaction_id' => $refundResult['transaction_id'],
                'amount' => $refundResult['amount'],
                'message' => 'Reembolso processado com sucesso'
            ];
        }
        
        return [
            'success' => false,
            'error' => $refundResult['error'],
            'message' => 'Falha no processamento do reembolso'
        ];
    }
    
    /**
     * Processa reembolso no gateway
     */
    private function processRefund(object $ride): array
    {
        // Simular processamento de reembolso
        return [
            'success' => true,
            'transaction_id' => 'REF-' . uniqid(),
            'amount' => $ride->final_price ?? $ride->estimated_price ?? 0
        ];
    }
    
    /**
     * Obtém saldo da carteira do usuário
     */
    private function getUserWalletBalance(string $userId): float
    {
        // Em produção, buscar do banco de dados
        return 5000.00; // Simulação
    }
    
    /**
     * Deduz saldo da carteira
     */
    private function deductWalletBalance(string $userId, float $amount): void
    {
        // Em produção, atualizar banco de dados
    }
    
    /**
     * Converte duração para minutos
     */
    private function parseDuration(string $duration): int
    {
        if (strpos($duration, ':') !== false) {
            $parts = explode(':', $duration);
            return ($parts[0] ?? 0) * 60 + ($parts[1] ?? 0);
        }
        
        if (preg_match('/(\d+)\s*min/', $duration, $matches)) {
            return (int) $matches[1];
        }
        
        return 0;
    }
    
    /**
     * Calcula a comissão da plataforma
     */
    public function calculatePlatformFee(float $amount): array
    {
        $feeRate = 0.15; // 15% de comissão
        $fee = $amount * $feeRate;
        
        return [
            'amount' => $amount,
            'fee' => round($fee, 2),
            'fee_rate' => $feeRate * 100 . '%',
            'driver_amount' => round($amount - $fee, 2)
        ];
    }
    
    /**
     * Gera um recibo de pagamento
     */
    public function generateReceipt(string $rideId): array
    {
        $ride = $this->rideRepository->find($rideId);
        if (!$ride) {
            throw new \Exception("Corrida não encontrada: {$rideId}");
        }
        
        $amount = $ride->final_price ?? $ride->estimated_price ?? 0;
        $fee = $this->calculatePlatformFee($amount);
        
        return [
            'receipt_id' => 'REC-' . uniqid(),
            'ride_id' => $rideId,
            'date' => date('Y-m-d H:i:s'),
            'passenger_name' => $ride->passengerName ?? 'Passageiro',
            'driver_name' => $ride->driverName ?? 'Motorista',
            'pickup' => $ride->pickup,
            'destination' => $ride->destination,
            'distance' => $ride->final_distance ?? $ride->estimated_distance ?? 0,
            'duration' => $ride->final_duration ?? $ride->estimated_duration ?? '00:00:00',
            'total' => $amount,
            'platform_fee' => $fee['fee'],
            'driver_amount' => $fee['driver_amount'],
            'payment_method' => $ride->payment_method ?? 'N/A',
            'status' => $ride->payment_status ?? 'pending'
        ];
    }
    
    /**
     * Obtém estatísticas de pagamento
     */
    public function getPaymentStats(array $filters = []): array
    {
        // Em produção, buscar do banco de dados
        return [
            'total_transactions' => 1250,
            'total_amount' => 1250000.00,
            'completed' => 1200,
            'failed' => 30,
            'refunded' => 20,
            'average_ticket' => 1000.00
        ];
    }
}