<?php

// src/Services/AuthService.php

namespace App\Services;

use App\Repositories\Interfaces\UserRepositoryInterface;
use App\Repositories\Interfaces\NotificationRepositoryInterface;
use App\Models\Session;
use App\Models\DocumentData;
use Firebase\JWT\JWT;
use Firebase\JWT\Key;
use Ramsey\Uuid\Uuid;

/**
 * Serviço de Autenticação
 * Gerencia registro, login, verificação, tokens e recuperação de senha
 */
class AuthService
{
    private UserRepositoryInterface $userRepository;
    private NotificationRepositoryInterface $notificationRepository;
    private NotificationService $notificationService;
    private string $jwtSecret;
    private string $jwtAlgorithm;
    private int $jwtTtl;
    private int $refreshTtl;
    private array $config;
    
    // Tipos de verificação
    public const VERIFY_EMAIL = 'email';
    public const VERIFY_PHONE = 'phone';
    
    // Status de autenticação
    public const AUTH_SUCCESS = 'success';
    public const AUTH_FAILED = 'failed';
    public const AUTH_LOCKED = 'locked';
    public const AUTH_NEEDS_VERIFICATION = 'needs_verification';
    
    public function __construct(
        UserRepositoryInterface $userRepository,
        NotificationRepositoryInterface $notificationRepository,
        NotificationService $notificationService
    ) {
        $this->userRepository = $userRepository;
        $this->notificationRepository = $notificationRepository;
        $this->notificationService = $notificationService;
        $this->loadConfig();
    }
    
    /**
     * Carrega configurações de autenticação
     */
    private function loadConfig(): void
    {
        $this->jwtSecret = $_ENV['JWT_SECRET'] ?? 'default_secret_key_change_this';
        $this->jwtAlgorithm = $_ENV['JWT_ALGORITHM'] ?? 'HS256';
        $this->jwtTtl = (int) ($_ENV['JWT_TTL'] ?? 604800); // 7 dias em segundos
        $this->refreshTtl = (int) ($_ENV['JWT_REFRESH_TTL'] ?? 2592000); // 30 dias
        
        $this->config = [
            'bcrypt_rounds' => (int) ($_ENV['BCRYPT_ROUNDS'] ?? 12),
            'salt_length' => (int) ($_ENV['SALT_LENGTH'] ?? 32),
            'max_login_attempts' => 5,
            'lockout_time' => 900, // 15 minutos
            'otp_length' => 6,
            'otp_expiry' => 300 // 5 minutos
        ];
    }
    
    /**
     * Registra um novo usuário
     */
    public function register(array $data): array
    {
        // Validar dados
        $this->validateRegistrationData($data);
        
        // Verificar duplicatas
        $this->checkDuplicates($data);
        
        // Verificar BI escaneado
        if (empty($data['documentData']['scanId'])) {
            throw new \Exception('Escanee o bilhete antes de concluir o cadastro');
        }
        
        // Normalizar role
        $role = in_array($data['role'] ?? '', ['passageiro', 'motorista']) 
            ? $data['role'] 
            : 'passageiro';
        
        // Gerar UUID
        $userId = Uuid::uuid4()->toString();
        
        // Hash da senha
        $hashedPassword = password_hash(
            $data['password'],
            PASSWORD_BCRYPT,
            ['cost' => $this->config['bcrypt_rounds']]
        );
        
        // Criar usuário
        $userData = [
            'id' => $userId,
            'name' => $data['name'],
            'email' => strtolower(trim($data['email'])),
            'password' => $hashedPassword,
            'phone' => $data['phone'] ?? null,
            'role' => $role,
            'email_verified' => false,
            'phone_verified' => false,
            'provincia' => $data['documentData']['campos']['provincia'] ?? null,
            'avatar' => $data['avatar'] ?? null
        ];
        
        $user = $this->userRepository->create($userData);
        
        // Salvar document_data
        $this->saveDocumentData($userId, $data['documentData']);
        
        // Se for motorista, criar subscrição inicial
        if ($role === 'motorista') {
            $this->createInitialSubscription($userId);
        }
        
        // Gerar token de verificação de email
        $verificationToken = $this->generateVerificationToken($userId, self::VERIFY_EMAIL);
        
        // Enviar email de verificação
        $this->sendVerificationEmail($user->email, $verificationToken);
        
        // Gerar token JWT
        $token = $this->generateJwt($user);
        $refreshToken = $this->generateRefreshToken($user);
        
        return [
            'success' => true,
            'user' => $user,
            'token' => $token,
            'refresh_token' => $refreshToken,
            'requires_verification' => true,
            'message' => 'Cadastro realizado com sucesso. Verifique seu email.'
        ];
    }
    
    /**
     * Realiza login do usuário
     */
    public function login(string $email, string $password, string $ip = null): array
    {
        // Buscar usuário pelo email
        $user = $this->userRepository->findByEmail(strtolower(trim($email)));
        
        if (!$user) {
            return $this->handleFailedLogin(null, $ip);
        }
        
        // Verificar se a conta está bloqueada
        if ($this->isAccountLocked($user->id)) {
            return [
                'success' => false,
                'status' => self::AUTH_LOCKED,
                'message' => 'Conta temporariamente bloqueada. Tente novamente em alguns minutos.',
                'lockout_remaining' => $this->getLockoutRemaining($user->id)
            ];
        }
        
        // Verificar senha
        if (!password_verify($password, $user->password ?? '')) {
            return $this->handleFailedLogin($user->id, $ip);
        }
        
        // Login bem-sucedido
        $this->resetLoginAttempts($user->id);
        
        // Atualizar último login
        $this->userRepository->update($user->id, [
            'last_login_at' => date('Y-m-d H:i:s'),
            'last_login_ip' => $ip
        ]);
        
        // Verificar se precisa de verificação
        if (!$user->emailVerified || !$user->phoneVerified) {
            return [
                'success' => true,
                'status' => self::AUTH_NEEDS_VERIFICATION,
                'user' => $user,
                'message' => 'Login realizado. Verifique seu email e telefone.',
                'verification_required' => [
                    'email' => !$user->emailVerified,
                    'phone' => !$user->phoneVerified
                ]
            ];
        }
        
        // Gerar tokens
        $token = $this->generateJwt($user);
        $refreshToken = $this->generateRefreshToken($user);
        
        return [
            'success' => true,
            'status' => self::AUTH_SUCCESS,
            'user' => $user,
            'token' => $token,
            'refresh_token' => $refreshToken,
            'message' => 'Login realizado com sucesso'
        ];
    }
    
    /**
     * Renova o token JWT
     */
    public function refreshToken(string $refreshToken): array
    {
        try {
            // Decodificar refresh token
            $decoded = JWT::decode($refreshToken, new Key($this->jwtSecret, $this->jwtAlgorithm));
            
            // Verificar se é um refresh token
            if (($decoded->type ?? '') !== 'refresh') {
                throw new \Exception('Token inválido');
            }
            
            // Buscar usuário
            $user = $this->userRepository->find($decoded->sub);
            if (!$user) {
                throw new \Exception('Usuário não encontrado');
            }
            
            // Verificar se o token foi revogado
            if ($this->isTokenRevoked($refreshToken)) {
                throw new \Exception('Token revogado');
            }
            
            // Gerar novo token
            $newToken = $this->generateJwt($user);
            $newRefreshToken = $this->generateRefreshToken($user);
            
            // Revogar token antigo
            $this->revokeToken($refreshToken);
            
            return [
                'success' => true,
                'token' => $newToken,
                'refresh_token' => $newRefreshToken,
                'message' => 'Token renovado com sucesso'
            ];
            
        } catch (\Exception $e) {
            return [
                'success' => false,
                'message' => 'Falha ao renovar token: ' . $e->getMessage()
            ];
        }
    }
    
    /**
     * Valida um token JWT
     */
    public function validateToken(string $token): ?object
    {
        try {
            $decoded = JWT::decode($token, new Key($this->jwtSecret, $this->jwtAlgorithm));
            
            // Verificar se é um token de acesso
            if (($decoded->type ?? '') !== 'access') {
                return null;
            }
            
            // Verificar se o token foi revogado
            if ($this->isTokenRevoked($token)) {
                return null;
            }
            
            // Buscar usuário
            $user = $this->userRepository->find($decoded->sub);
            if (!$user) {
                return null;
            }
            
            return (object) [
                'user' => $user,
                'payload' => $decoded
            ];
            
        } catch (\Exception $e) {
            return null;
        }
    }
    
    /**
     * Realiza logout do usuário
     */
    public function logout(string $token): bool
    {
        try {
            // Revogar token
            $this->revokeToken($token);
            return true;
        } catch (\Exception $e) {
            return false;
        }
    }
    
    /**
     * Verifica email do usuário
     */
    public function verifyEmail(string $userId, string $token): array
    {
        // Validar token
        $valid = $this->validateVerificationToken($userId, $token, self::VERIFY_EMAIL);
        
        if (!$valid) {
            return [
                'success' => false,
                'message' => 'Token de verificação inválido ou expirado'
            ];
        }
        
        // Marcar email como verificado
        $this->userRepository->verifyEmail($userId);
        
        // Invalidar token
        $this->invalidateVerificationToken($userId, self::VERIFY_EMAIL);
        
        // Notificar usuário
        $user = $this->userRepository->find($userId);
        $this->notificationService->sendToUser(
            $userId,
            'verification',
            'Email verificado',
            'Seu email foi verificado com sucesso!',
            [NotificationService::CHANNEL_IN_APP, NotificationService::CHANNEL_EMAIL]
        );
        
        return [
            'success' => true,
            'message' => 'Email verificado com sucesso'
        ];
    }
    
    /**
     * Verifica telefone do usuário
     */
    public function verifyPhone(string $userId, string $code): array
    {
        // Validar OTP
        $valid = $this->validateOtp($userId, $code, self::VERIFY_PHONE);
        
        if (!$valid) {
            return [
                'success' => false,
                'message' => 'Código de verificação inválido ou expirado'
            ];
        }
        
        // Marcar telefone como verificado
        $this->userRepository->verifyPhone($userId);
        
        // Invalidar OTP
        $this->invalidateOtp($userId, self::VERIFY_PHONE);
        
        // Notificar usuário
        $this->notificationService->sendToUser(
            $userId,
            'verification',
            'Telefone verificado',
            'Seu telefone foi verificado com sucesso!',
            [NotificationService::CHANNEL_IN_APP, NotificationService::CHANNEL_SMS]
        );
        
        return [
            'success' => true,
            'message' => 'Telefone verificado com sucesso'
        ];
    }
    
    /**
     * Envia código de verificação por SMS
     */
    public function sendPhoneVerification(string $userId): array
    {
        $user = $this->userRepository->find($userId);
        if (!$user) {
            throw new \Exception('Usuário não encontrado');
        }
        
        if (!$user->phone) {
            throw new \Exception('Telefone não cadastrado');
        }
        
        // Gerar OTP
        $otp = $this->generateOtp($userId, self::VERIFY_PHONE);
        
        // Enviar SMS
        $message = "Seu código de verificação GIRO Ride é: {$otp}";
        $this->notificationService->sendToUser(
            $userId,
            'verification',
            'Código de verificação',
            $message,
            [NotificationService::CHANNEL_SMS]
        );
        
        return [
            'success' => true,
            'message' => 'Código de verificação enviado para seu telefone',
            'expires_in' => $this->config['otp_expiry']
        ];
    }
    
    /**
     * Reenvia email de verificação
     */
    public function resendVerificationEmail(string $userId): array
    {
        $user = $this->userRepository->find($userId);
        if (!$user) {
            throw new \Exception('Usuário não encontrado');
        }
        
        if ($user->emailVerified) {
            throw new \Exception('Email já verificado');
        }
        
        // Gerar novo token
        $token = $this->generateVerificationToken($userId, self::VERIFY_EMAIL);
        
        // Enviar email
        $this->sendVerificationEmail($user->email, $token);
        
        return [
            'success' => true,
            'message' => 'Email de verificação reenviado'
        ];
    }
    
    /**
     * Solicita redefinição de senha
     */
    public function requestPasswordReset(string $email): array
    {
        $user = $this->userRepository->findByEmail(strtolower(trim($email)));
        
        if (!$user) {
            // Não revelar se o email existe por segurança
            return [
                'success' => true,
                'message' => 'Se o email existir, um link de redefinição será enviado'
            ];
        }
        
        // Gerar token de reset
        $token = $this->generatePasswordResetToken($user->id);
        
        // Enviar email com link
        $this->sendPasswordResetEmail($user->email, $token, $user->name);
        
        return [
            'success' => true,
            'message' => 'Email de redefinição de senha enviado'
        ];
    }
    
    /**
     * Redefine a senha
     */
    public function resetPassword(string $token, string $newPassword): array
    {
        // Validar token
        $userId = $this->validatePasswordResetToken($token);
        
        if (!$userId) {
            return [
                'success' => false,
                'message' => 'Token inválido ou expirado'
            ];
        }
        
        // Validar nova senha
        if (strlen($newPassword) < 6) {
            return [
                'success' => false,
                'message' => 'A senha deve ter pelo menos 6 caracteres'
            ];
        }
        
        // Hash da nova senha
        $hashedPassword = password_hash(
            $newPassword,
            PASSWORD_BCRYPT,
            ['cost' => $this->config['bcrypt_rounds']]
        );
        
        // Atualizar senha
        $this->userRepository->update($userId, [
            'password' => $hashedPassword,
            'password_changed_at' => date('Y-m-d H:i:s')
        ]);
        
        // Invalidar token
        $this->invalidatePasswordResetToken($token);
        
        // Revogar todos os tokens do usuário
        $this->revokeAllUserTokens($userId);
        
        // Notificar usuário
        $this->notificationService->sendToUser(
            $userId,
            'security',
            'Senha alterada',
            'Sua senha foi alterada com sucesso',
            [NotificationService::CHANNEL_IN_APP, NotificationService::CHANNEL_EMAIL]
        );
        
        return [
            'success' => true,
            'message' => 'Senha redefinida com sucesso'
        ];
    }
    
    /**
     * Altera a senha do usuário autenticado
     */
    public function changePassword(string $userId, string $currentPassword, string $newPassword): array
    {
        $user = $this->userRepository->find($userId);
        if (!$user) {
            throw new \Exception('Usuário não encontrado');
        }
        
        // Verificar senha atual
        if (!password_verify($currentPassword, $user->password ?? '')) {
            return [
                'success' => false,
                'message' => 'Senha atual incorreta'
            ];
        }
        
        // Validar nova senha
        if (strlen($newPassword) < 6) {
            return [
                'success' => false,
                'message' => 'A nova senha deve ter pelo menos 6 caracteres'
            ];
        }
        
        if ($currentPassword === $newPassword) {
            return [
                'success' => false,
                'message' => 'A nova senha deve ser diferente da atual'
            ];
        }
        
        // Hash da nova senha
        $hashedPassword = password_hash(
            $newPassword,
            PASSWORD_BCRYPT,
            ['cost' => $this->config['bcrypt_rounds']]
        );
        
        // Atualizar senha
        $this->userRepository->update($userId, [
            'password' => $hashedPassword,
            'password_changed_at' => date('Y-m-d H:i:s')
        ]);
        
        // Revogar todos os tokens do usuário (exceto o atual)
        $this->revokeAllUserTokens($userId);
        
        // Notificar usuário
        $this->notificationService->sendToUser(
            $userId,
            'security',
            'Senha alterada',
            'Sua senha foi alterada com sucesso',
            [NotificationService::CHANNEL_IN_APP, NotificationService::CHANNEL_EMAIL]
        );
        
        return [
            'success' => true,
            'message' => 'Senha alterada com sucesso'
        ];
    }
    
    /**
     * Gera token JWT
     */
    private function generateJwt(object $user): string
    {
        $payload = [
            'sub' => $user->id,
            'email' => $user->email,
            'role' => $user->role,
            'type' => 'access',
            'iat' => time(),
            'exp' => time() + $this->jwtTtl,
            'jti' => Uuid::uuid4()->toString()
        ];
        
        return JWT::encode($payload, $this->jwtSecret, $this->jwtAlgorithm);
    }
    
    /**
     * Gera refresh token
     */
    private function generateRefreshToken(object $user): string
    {
        $payload = [
            'sub' => $user->id,
            'type' => 'refresh',
            'iat' => time(),
            'exp' => time() + $this->refreshTtl,
            'jti' => Uuid::uuid4()->toString()
        ];
        
        return JWT::encode($payload, $this->jwtSecret, $this->jwtAlgorithm);
    }
    
    /**
     * Gera token de verificação
     */
    private function generateVerificationToken(string $userId, string $type): string
    {
        $token = bin2hex(random_bytes(32));
        
        // Salvar token no banco (em produção)
        // INSERT INTO verification_tokens (user_id, token, type, expires_at) VALUES ...
        
        return $token;
    }
    
    /**
     * Valida token de verificação
     */
    private function validateVerificationToken(string $userId, string $token, string $type): bool
    {
        // Em produção, verificar no banco
        // SELECT * FROM verification_tokens WHERE user_id = :userId AND token = :token ...
        return true;
    }
    
    /**
     * Invalida token de verificação
     */
    private function invalidateVerificationToken(string $userId, string $type): void
    {
        // Em produção, marcar como usado no banco
    }
    
    /**
     * Gera OTP
     */
    private function generateOtp(string $userId, string $type): string
    {
        $otp = str_pad((string) rand(0, 999999), 6, '0', STR_PAD_LEFT);
        
        // Salvar OTP no banco
        // INSERT INTO otp_codes (user_id, code, type, expires_at) VALUES ...
        
        return $otp;
    }
    
    /**
     * Valida OTP
     */
    private function validateOtp(string $userId, string $code, string $type): bool
    {
        // Em produção, verificar no banco
        // SELECT * FROM otp_codes WHERE user_id = :userId AND code = :code AND type = :type ...
        return true;
    }
    
    /**
     * Invalida OTP
     */
    private function invalidateOtp(string $userId, string $type): void
    {
        // Em produção, marcar como usado no banco
    }
    
    /**
     * Gera token de redefinição de senha
     */
    private function generatePasswordResetToken(string $userId): string
    {
        $token = bin2hex(random_bytes(32));
        
        // Salvar token no banco
        // INSERT INTO password_resets (user_id, token, expires_at) VALUES ...
        
        return $token;
    }
    
    /**
     * Valida token de redefinição de senha
     */
    private function validatePasswordResetToken(string $token): ?string
    {
        // Em produção, verificar no banco
        // SELECT user_id FROM password_resets WHERE token = :token AND expires_at > NOW()
        return null; // Retornar userId se válido
    }
    
    /**
     * Invalida token de redefinição de senha
     */
    private function invalidatePasswordResetToken(string $token): void
    {
        // Em produção, marcar como usado no banco
    }
    
    /**
     * Envia email de verificação
     */
    private function sendVerificationEmail(string $email, string $token): void
    {
        $subject = 'Verifique seu email - GIRO Ride';
        $message = "
            <html>
            <body>
                <h2>Bem-vindo ao GIRO Ride!</h2>
                <p>Para verificar seu email, clique no link abaixo:</p>
                <p>
                    <a href='{$_ENV['APP_URL']}/verify/email?token={$token}'>
                        Verificar Email
                    </a>
                </p>
                <p>Ou copie o link: {$_ENV['APP_URL']}/verify/email?token={$token}</p>
                <p>Este link expira em 24 horas.</p>
                <hr>
                <p><small>GIRO Ride - Sua corrida, sua conveniência</small></p>
            </body>
            </html>
        ";
        
        mail($email, $subject, $message, "Content-Type: text/html; charset=UTF-8\r\n");
    }
    
    /**
     * Envia email de redefinição de senha
     */
    private function sendPasswordResetEmail(string $email, string $token, string $name): void
    {
        $subject = 'Redefinição de senha - GIRO Ride';
        $message = "
            <html>
            <body>
                <h2>Olá {$name}!</h2>
                <p>Recebemos uma solicitação para redefinir sua senha.</p>
                <p>Clique no link abaixo para criar uma nova senha:</p>
                <p>
                    <a href='{$_ENV['APP_URL']}/reset-password?token={$token}'>
                        Redefinir Senha
                    </a>
                </p>
                <p>Ou copie o link: {$_ENV['APP_URL']}/reset-password?token={$token}</p>
                <p>Este link expira em 1 hora.</p>
                <p>Se você não solicitou esta redefinição, ignore este email.</p>
                <hr>
                <p><small>GIRO Ride - Sua corrida, sua conveniência</small></p>
            </body>
            </html>
        ";
        
        mail($email, $subject, $message, "Content-Type: text/html; charset=UTF-8\r\n");
    }
    
    /**
     * Salva dados do BI
     */
    private function saveDocumentData(string $userId, array $documentData): void
    {
        // Em produção, salvar no banco
        // INSERT INTO document_data (id, user_id, scan_id, nome, ...) VALUES (...)
    }
    
    /**
     * Cria subscrição inicial para motorista
     */
    private function createInitialSubscription(string $userId): void
    {
        // Em produção, criar subscrição inicial (ex: 1 mês grátis)
    }
    
    /**
     * Valida dados de registro
     */
    private function validateRegistrationData(array $data): void
    {
        if (empty($data['name']) || empty($data['email']) || empty($data['password'])) {
            throw new \Exception('Preencha todos os campos');
        }
        
        if (strlen($data['password']) < 6) {
            throw new \Exception('A senha deve ter pelo menos 6 caracteres');
        }
        
        if (!filter_var($data['email'], FILTER_VALIDATE_EMAIL)) {
            throw new \Exception('Email inválido');
        }
    }
    
    /**
     * Verifica duplicatas
     */
    private function checkDuplicates(array $data): void
    {
        $email = strtolower(trim($data['email']));
        $phone = $data['phone'] ?? null;
        
        // Verificar email
        $existing = $this->userRepository->findByEmail($email);
        if ($existing) {
            throw new \Exception('Este e-mail já está cadastrado');
        }
        
        // Verificar telefone
        if ($phone) {
            $existing = $this->userRepository->findByPhone($phone);
            if ($existing) {
                throw new \Exception('Este telefone já está cadastrado');
            }
        }
        
        // Verificar BI
        if (!empty($data['documentData']['scanId'])) {
            $existing = $this->userRepository->findByDocumentId($data['documentData']['scanId']);
            if ($existing) {
                throw new \Exception('Este BI já está cadastrado');
            }
        }
    }
    
    /**
     * Trata tentativa de login falha
     */
    private function handleFailedLogin(?string $userId, ?string $ip): array
    {
        if ($userId) {
            $this->incrementLoginAttempts($userId);
            $attempts = $this->getLoginAttempts($userId);
            
            if ($attempts >= $this->config['max_login_attempts']) {
                $this->lockAccount($userId);
                return [
                    'success' => false,
                    'status' => self::AUTH_LOCKED,
                    'message' => 'Conta bloqueada por muitas tentativas. Tente novamente em 15 minutos.',
                    'attempts' => $attempts,
                    'max_attempts' => $this->config['max_login_attempts']
                ];
            }
            
            return [
                'success' => false,
                'status' => self::AUTH_FAILED,
                'message' => 'Credenciais inválidas',
                'attempts' => $attempts,
                'remaining_attempts' => $this->config['max_login_attempts'] - $attempts
            ];
        }
        
        return [
            'success' => false,
            'status' => self::AUTH_FAILED,
            'message' => 'Credenciais inválidas'
        ];
    }
    
    /**
     * Verifica se a conta está bloqueada
     */
    private function isAccountLocked(string $userId): bool
    {
        // Em produção, verificar no banco
        return false;
    }
    
    /**
     * Obtém tempo restante de bloqueio
     */
    private function getLockoutRemaining(string $userId): int
    {
        // Em produção, calcular no banco
        return 0;
    }
    
    /**
     * Bloqueia a conta
     */
    private function lockAccount(string $userId): void
    {
        // Em produção, atualizar no banco
        // UPDATE users SET locked_until = DATE_ADD(NOW(), INTERVAL 15 MINUTE) WHERE id = :userId
    }
    
    /**
     * Incrementa tentativas de login
     */
    private function incrementLoginAttempts(string $userId): void
    {
        // Em produção, incrementar no banco
    }
    
    /**
     * Obtém número de tentativas de login
     */
    private function getLoginAttempts(string $userId): int
    {
        // Em produção, buscar do banco
        return 0;
    }
    
    /**
     * Reseta tentativas de login
     */
    private function resetLoginAttempts(string $userId): void
    {
        // Em produção, resetar no banco
    }
    
    /**
     * Verifica se o token foi revogado
     */
    private function isTokenRevoked(string $token): bool
    {
        // Em produção, verificar na blacklist
        return false;
    }
    
    /**
     * Revoga um token
     */
    private function revokeToken(string $token): void
    {
        // Em produção, adicionar à blacklist
        // INSERT INTO token_blacklist (token, revoked_at) VALUES (:token, NOW())
    }
    
    /**
     * Revoga todos os tokens de um usuário
     */
    private function revokeAllUserTokens(string $userId): void
    {
        // Em produção, revogar todos os tokens do usuário
        // UPDATE tokens SET revoked = 1 WHERE user_id = :userId
    }
    
    /**
     * Obtém estatísticas de autenticação
     */
    public function getAuthStats(): array
    {
        return [
            'total_users' => $this->userRepository->count(),
            'email_verified' => $this->userRepository->count(['email_verified' => 1]),
            'phone_verified' => $this->userRepository->count(['phone_verified' => 1]),
            'passageiros' => $this->userRepository->count(['role' => 'passageiro']),
            'motoristas' => $this->userRepository->count(['role' => 'motorista']),
            'active_sessions' => 0 // Em produção, contar sessões ativas
        ];
    }
    
    /**
     * Obtém logs de autenticação de um usuário
     */
    public function getAuthLogs(string $userId, int $limit = 50): array
    {
        // Em produção, buscar logs do banco
        return [];
    }
}