<?php

// src/Services/NotificationService.php

namespace App\Services;

use App\Repositories\Interfaces\NotificationRepositoryInterface;
use App\Repositories\Interfaces\UserRepositoryInterface;
use Firebase\JWT\JWT;

/**
 * Serviço de Notificações
 * Gerencia o envio de notificações push, SMS e e-mail
 */
class NotificationService
{
    private NotificationRepositoryInterface $notificationRepository;
    private UserRepositoryInterface $userRepository;
    private array $config;
    
    // Tipos de notificação
    public const TYPE_RIDE_CONFIRMED = 'ride_confirmed';
    public const TYPE_RIDE_CANCELLED = 'ride_cancelled';
    public const TYPE_PAYMENT = 'payment';
    public const TYPE_URGENTE = 'urgente';
    public const TYPE_HOTROUTE = 'hotroute';
    public const TYPE_DRIVER_ARRIVED = 'driver_arrived';
    public const TYPE_RIDE_STARTED = 'ride_started';
    public const TYPE_RIDE_COMPLETED = 'ride_completed';
    public const TYPE_SUBSCRIPTION_EXPIRING = 'subscription_expiring';
    public const TYPE_PROMOTION = 'promotion';
    public const TYPE_SYSTEM = 'system';
    
    // Canais de envio
    public const CHANNEL_PUSH = 'push';
    public const CHANNEL_SMS = 'sms';
    public const CHANNEL_EMAIL = 'email';
    public const CHANNEL_IN_APP = 'in_app';
    public const CHANNEL_WHATSAPP = 'whatsapp';
    
    public function __construct(
        NotificationRepositoryInterface $notificationRepository,
        UserRepositoryInterface $userRepository
    ) {
        $this->notificationRepository = $notificationRepository;
        $this->userRepository = $userRepository;
        $this->config = $this->loadConfig();
    }
    
    /**
     * Carrega configurações
     */
    private function loadConfig(): array
    {
        return [
            'firebase_server_key' => $_ENV['FIREBASE_SERVER_KEY'] ?? '',
            'firebase_api_url' => $_ENV['FIREBASE_API_URL'] ?? 'https://fcm.googleapis.com/fcm/send',
            'twilio_sid' => $_ENV['TWILIO_ACCOUNT_SID'] ?? '',
            'twilio_token' => $_ENV['TWILIO_AUTH_TOKEN'] ?? '',
            'twilio_phone' => $_ENV['TWILIO_PHONE_NUMBER'] ?? '',
            'mail_from' => $_ENV['MAIL_FROM_ADDRESS'] ?? 'noreply@giro-ride.com'
        ];
    }
    
    /**
     * Envia notificação para um usuário
     */
    public function sendToUser(
        string $userId,
        string $type,
        string $title,
        string $message,
        array $channels = null,
        array $metadata = null
    ): array {
        $channels = $channels ?? [self::CHANNEL_IN_APP, self::CHANNEL_PUSH];
        $results = [];
        
        // Buscar usuário
        $user = $this->userRepository->find($userId);
        if (!$user) {
            throw new \Exception("Usuário não encontrado: {$userId}");
        }
        
        // Salvar notificação in-app sempre
        if (in_array(self::CHANNEL_IN_APP, $channels)) {
            $notification = $this->notificationRepository->createForUser(
                $userId,
                $type,
                $title,
                $message,
                $metadata
            );
            $results['in_app'] = ['success' => true, 'notification_id' => $notification->id];
        }
        
        // Enviar push notification
        if (in_array(self::CHANNEL_PUSH, $channels)) {
            $pushResult = $this->sendPushNotification($user, $title, $message, $metadata);
            $results['push'] = $pushResult;
        }
        
        // Enviar SMS
        if (in_array(self::CHANNEL_SMS, $channels) && $user->phone) {
            $smsResult = $this->sendSms($user->phone, $message);
            $results['sms'] = $smsResult;
        }
        
        // Enviar E-mail
        if (in_array(self::CHANNEL_EMAIL, $channels) && $user->email) {
            $emailResult = $this->sendEmail($user->email, $title, $message);
            $results['email'] = $emailResult;
        }
        
        return $results;
    }
    
    /**
     * Envia notificação para múltiplos usuários
     */
    public function sendToMultipleUsers(
        array $userIds,
        string $type,
        string $title,
        string $message,
        array $channels = null,
        array $metadata = null
    ): array {
        $results = [];
        
        foreach ($userIds as $userId) {
            $results[$userId] = $this->sendToUser(
                $userId,
                $type,
                $title,
                $message,
                $channels,
                $metadata
            );
        }
        
        return $results;
    }
    
    /**
     * Envia push notification via Firebase Cloud Messaging
     */
    private function sendPushNotification(object $user, string $title, string $message, ?array $metadata): array
    {
        if (empty($this->config['firebase_server_key'])) {
            return ['success' => false, 'error' => 'Firebase não configurado'];
        }
        
        try {
            // Buscar device tokens do usuário
            $tokens = $this->getUserDeviceTokens($user->id);
            
            if (empty($tokens)) {
                return ['success' => false, 'error' => 'Nenhum dispositivo registrado'];
            }
            
            $payload = [
                'registration_ids' => $tokens,
                'notification' => [
                    'title' => $title,
                    'body' => $message,
                    'sound' => 'default',
                    'badge' => 1
                ],
                'data' => array_merge(
                    $metadata ?? [],
                    [
                        'type' => 'notification',
                        'click_action' => 'FLUTTER_NOTIFICATION_CLICK',
                        'screen' => $this->getScreenByType($metadata['type'] ?? '')
                    ]
                ),
                'priority' => 'high',
                'content_available' => true
            ];
            
            $ch = curl_init($this->config['firebase_api_url']);
            curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
            curl_setopt($ch, CURLOPT_POST, true);
            curl_setopt($ch, CURLOPT_HTTPHEADER, [
                'Authorization: key=' . $this->config['firebase_server_key'],
                'Content-Type: application/json'
            ]);
            curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($payload));
            
            $response = curl_exec($ch);
            $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
            curl_close($ch);
            
            if ($httpCode === 200) {
                $result = json_decode($response, true);
                return [
                    'success' => true,
                    'sent' => $result['success'] ?? 0,
                    'failed' => $result['failure'] ?? 0
                ];
            }
            
            return ['success' => false, 'error' => "HTTP {$httpCode}: {$response}"];
            
        } catch (\Exception $e) {
            return ['success' => false, 'error' => $e->getMessage()];
        }
    }
    
    /**
     * Envia SMS via Twilio
     */
    private function sendSms(string $phone, string $message): array
    {
        if (empty($this->config['twilio_sid']) || empty($this->config['twilio_token'])) {
            return ['success' => false, 'error' => 'Twilio não configurado'];
        }
        
        try {
            $accountSid = $this->config['twilio_sid'];
            $authToken = $this->config['twilio_token'];
            $from = $this->config['twilio_phone'];
            
            $ch = curl_init("https://api.twilio.com/2010-04-01/Accounts/{$accountSid}/Messages.json");
            curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
            curl_setopt($ch, CURLOPT_POST, true);
            curl_setopt($ch, CURLOPT_USERPWD, "{$accountSid}:{$authToken}");
            curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query([
                'To' => $phone,
                'From' => $from,
                'Body' => $message
            ]));
            
            $response = curl_exec($ch);
            $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
            curl_close($ch);
            
            if ($httpCode === 201) {
                return ['success' => true, 'sid' => json_decode($response, true)['sid']];
            }
            
            return ['success' => false, 'error' => "HTTP {$httpCode}: {$response}"];
            
        } catch (\Exception $e) {
            return ['success' => false, 'error' => $e->getMessage()];
        }
    }
    
    /**
     * Envia E-mail
     */
    private function sendEmail(string $email, string $subject, string $message): array
    {
        try {
            $headers = [
                'MIME-Version: 1.0',
                'Content-Type: text/html; charset=UTF-8',
                'From: ' . $this->config['mail_from'],
                'Reply-To: ' . $this->config['mail_from']
            ];
            
            $htmlMessage = "<html><body>";
            $htmlMessage .= "<h2>{$subject}</h2>";
            $htmlMessage .= "<p>{$message}</p>";
            $htmlMessage .= "<hr>";
            $htmlMessage .= "<p><small>GIRO Ride - Sua corrida, sua conveniência</small></p>";
            $htmlMessage .= "</body></html>";
            
            $sent = mail($email, $subject, $htmlMessage, implode("\r\n", $headers));
            
            return ['success' => $sent];
            
        } catch (\Exception $e) {
            return ['success' => false, 'error' => $e->getMessage()];
        }
    }
    
    /**
     * Busca os device tokens de um usuário
     */
    private function getUserDeviceTokens(string $userId): array
    {
        // Em produção, buscar do banco de dados
        // Exemplo: SELECT device_token FROM user_devices WHERE user_id = :userId
        return ['mock-device-token-1', 'mock-device-token-2'];
    }
    
    /**
     * Determina a tela de destino baseado no tipo de notificação
     */
    private function getScreenByType(string $type): string
    {
        $screens = [
            'ride_confirmed' => 'ride_details',
            'ride_cancelled' => 'home',
            'payment' => 'payment_history',
            'urgente' => 'notifications',
            'hotroute' => 'route_details',
            'driver_arrived' => 'ride_tracking',
            'ride_started' => 'ride_tracking',
            'ride_completed' => 'ride_review'
        ];
        
        return $screens[$type] ?? 'home';
    }
    
    /**
     * Notifica motorista sobre novo pedido
     */
    public function notifyNewRideRequest(string $driverId, array $rideData): array
    {
        $title = 'Nova corrida disponível!';
        $message = "Corrida de {$rideData['pickup']} para {$rideData['destination']}";
        
        $metadata = [
            'type' => 'ride_request',
            'ride_id' => $rideData['id'],
            'pickup' => $rideData['pickup'],
            'destination' => $rideData['destination'],
            'estimated_price' => $rideData['estimated_price'] ?? 0
        ];
        
        return $this->sendToUser(
            $driverId,
            self::TYPE_HOTROUTE,
            $title,
            $message,
            [self::CHANNEL_IN_APP, self::CHANNEL_PUSH],
            $metadata
        );
    }
    
    /**
     * Notifica passageiro sobre motorista confirmado
     */
    public function notifyDriverConfirmed(string $passengerId, array $driverData): array
    {
        $title = 'Motorista confirmado!';
        $message = "O motorista {$driverData['name']} está a caminho";
        
        $metadata = [
            'type' => 'driver_confirmed',
            'driver_id' => $driverData['id'],
            'driver_name' => $driverData['name'],
            'vehicle' => $driverData['vehicle'] ?? '',
            'plate' => $driverData['plate'] ?? ''
        ];
        
        return $this->sendToUser(
            $passengerId,
            self::TYPE_RIDE_CONFIRMED,
            $title,
            $message,
            [self::CHANNEL_IN_APP, self::CHANNEL_PUSH, self::CHANNEL_SMS],
            $metadata
        );
    }
    
    /**
     * Notifica motorista sobre passageiro embarcado
     */
    public function notifyPassengerBoarded(string $driverId, string $passengerName): array
    {
        $title = 'Passageiro embarcado!';
        $message = "O passageiro {$passengerName} está a bordo";
        
        return $this->sendToUser(
            $driverId,
            self::TYPE_RIDE_STARTED,
            $title,
            $message,
            [self::CHANNEL_IN_APP, self::CHANNEL_PUSH]
        );
    }
    
    /**
     * Notifica passageiro sobre corrida concluída
     */
    public function notifyRideCompleted(string $passengerId, float $price, string $driverName): array
    {
        $title = 'Corrida concluída!';
        $message = "Corrida finalizada. Valor: Kz " . number_format($price, 2, ',', '.');
        
        $metadata = [
            'type' => 'ride_completed',
            'price' => $price
        ];
        
        return $this->sendToUser(
            $passengerId,
            self::TYPE_RIDE_COMPLETED,
            $title,
            $message,
            [self::CHANNEL_IN_APP, self::CHANNEL_PUSH, self::CHANNEL_EMAIL],
            $metadata
        );
    }
    
    /**
     * Notifica motorista sobre pagamento recebido
     */
    public function notifyPaymentReceived(string $driverId, float $amount, string $rideId): array
    {
        $title = 'Pagamento recebido!';
        $message = "Você recebeu Kz " . number_format($amount, 2, ',', '.') . " pela corrida";
        
        $metadata = [
            'type' => 'payment',
            'ride_id' => $rideId,
            'amount' => $amount
        ];
        
        return $this->sendToUser(
            $driverId,
            self::TYPE_PAYMENT,
            $title,
            $message,
            [self::CHANNEL_IN_APP, self::CHANNEL_PUSH, self::CHANNEL_EMAIL],
            $metadata
        );
    }
    
    /**
     * Notifica sobre subscrição expirando
     */
    public function notifySubscriptionExpiring(string $driverId, int $daysLeft): array
    {
        $title = 'Subscrição expirando!';
        $message = "Sua subscrição expira em {$daysLeft} dias. Renove agora!";
        
        return $this->sendToUser(
            $driverId,
            self::TYPE_SUBSCRIPTION_EXPIRING,
            $title,
            $message,
            [self::CHANNEL_IN_APP, self::CHANNEL_PUSH, self::CHANNEL_EMAIL]
        );
    }
    
    /**
     * Notificação de cancelamento
     */
    public function notifyRideCancelled(string $userId, string $cancelledBy, string $reason): array
    {
        $title = 'Corrida cancelada';
        $message = "A corrida foi cancelada por {$cancelledBy}. Motivo: {$reason}";
        
        return $this->sendToUser(
            $userId,
            self::TYPE_RIDE_CANCELLED,
            $title,
            $message,
            [self::CHANNEL_IN_APP, self::CHANNEL_PUSH, self::CHANNEL_SMS]
        );
    }
}