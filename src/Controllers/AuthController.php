<?php

namespace App\Controllers;

use App\Repositories\Interfaces\UserRepositoryInterface;
use App\Repositories\Implementations\UserRepository;
use App\Models\Session;
use App\Helpers\ApiRequests;
use \PHPMailer\PHPMailer;

/**
 * Controlador de Autenticação
 */
class AuthController extends BaseController
{
    private UserRepositoryInterface $userRepository;
    private string $jwtSecret;

    protected function initialize(): void
    {

        $this->userRepository = new UserRepository($this->pdo);
        $this->jwtSecret = $_ENV['JWT_SECRET'] ?? '7sKp8xR9vN2mQw5jTfLcXyZ1aB3eF6hU=';
    }

    /**
     * POST /api/auth/register
     * Cria uma nova conta
     */
    public function register(array $data): void
    {
        $rules = [
            'name' => 'required|min:3|max:255',
            'email' => 'required|email|max:255',
            'password' => 'required|min:6|max:255',
            'role' => 'max:255',
            'documentData' => 'required',
            'phone' => 'max:20'
        ];

        $errors = $this->validate($data, $rules);
        if (!empty($errors)) {
            $this->errorResponse('Preencha todos os campos', 400);
        }

        $existingUser = $this->userRepository->findByEmail($data['email']);
        if ($existingUser) {
            $this->errorResponse('Este e-mail já está cadastrado', 409);
        }

        $existingUser = $this->userRepository->findByPhone($data['phone']);
        if ($existingUser) {
            $this->errorResponse('Este telefone já está cadastrado', 409);
        }

        if (!empty($data['documentData']['scanId'])) {
            $existingUser = $this->userRepository->findByDocumentId($data['documentData']['scanId']);
            if ($existingUser) {
                $this->errorResponse('Este BI já está cadastrado', 409);
            }
        } else {
            $this->errorResponse('Escanee o bilhete antes de concluir o cadastro', 400);
        }

        $user =  $this->userRepository->createUser($data);
        $token = $this->generateToken($user);
        unset($user->id);
        

        $this->successResponse([
            'user' => $user,
            'token' => $token
        ], 200);
    }

    /**
     * POST /api/auth/login
     * Realiza login do usuário
     */
    public function login(array $data): void
    {
        $user = null;
        $rules = [
            'email' => 'required|email',
            'phone' => 'required|phone',
            'password' => 'required|min:6'
        ];

        if(isset($data['email'])) {
            unset($rules['phone']);
        } elseif(isset($data['phone'])) {
            unset($rules['email']);
        } else {
            $this->errorResponse('Informe email ou telefone', 400);
        }

        $errors = $this->validate($data, $rules);
        if (!empty($errors)) {
            $this->errorResponse('Credenciais inválidas', 400);
        }

        if(isset($data['phone'])) {
            $user = $this->userRepository->findByPhone($data['phone']);
        } else {
            $user = $this->userRepository->findByEmail($data['email']);
        }

        if (!$user || !password_verify($data['password'], $user->password ?? '')) {
            $this->errorResponse('Credenciais inválidas', 401);
        }

        $token = $this->generateToken($user);

        $this->successResponse([
            'user' => $user,
            'token' => $token
        ], 200);
    }

    /**
     * POST /api/auth/logout
     * Invalida o token
     */
    public function logout(): void
    {
        $user = $this->requireAuth();

        $headers = getallheaders();
        $token = str_replace('Bearer ', '', $headers['Authorization'] ?? '');

        $this->addTokenToBlacklist($token);

        http_response_code(204);
        exit;
    }

    /**
     * GET /api/auth/me
     * Devolve dados da sessão atual
     */
    public function me(): void
    {
        $user = $this->requireAuth();
        $this->successResponse(['user' => $user]);
    }

    /**
     * PATCH /api/auth/account
     * Atualiza email e/ou telefone
     */
    public function updateAccount(array $data): void
    {
        $user = $this->requireAuth();

        $updates = [];

        if (isset($data['email'])) {
            $existingUser = $this->userRepository->findByEmail($data['email']);
            if ($existingUser && $existingUser->id !== $user->id) {
                $this->errorResponse('Este e-mail já está em uso', 409);
            }
            $updates['email'] = $data['email'];
            $updates['email_verified'] = false;
        }

        if (isset($data['phone'])) {
            $existingUser = $this->userRepository->findByPhone($data['phone']);
            if ($existingUser && $existingUser->id !== $user->id) {
                $this->errorResponse('Este telefone já está em uso', 409);
            }
            $updates['phone'] = $data['phone'];
            $updates['phone_verified'] = false;
        }

        if (empty($updates)) {
            $this->errorResponse('Nenhum campo para atualizar', 400);
        }

        $updatedUser = $this->userRepository->update($user->id, $updates);
        $this->successResponse(['user' => $updatedUser]);
    }

    /**
     * POST /api/auth/verify/{type}
     * Verifica email ou telefone
     */
    public function verify(string $type, array $data): void
    {
        $user = $this->requireAuth();
        $resultado = false;
        if (!in_array($type, ['email', 'phone'])) {
            $this->errorResponse('Tipo de verificação inválido', 400);
        }

        if ($type === 'email') {
            $resultado=$this->userRepository->verifyEmail($user->id, $data['codigo']); 
        } else {
            $resultado=$this->userRepository->verifyPhone($user->id, $data['codigo']);
        }

        if (!$resultado) {
            $this->errorResponse('Código inválido ['.$resultado.']', 400);
        }
        $updatedUser = $this->userRepository->find($user->id);
        $this->successResponse(['user' => $updatedUser]);
    }
    /**
     * POST /api/auth/code-to-verify/{type}
     * Verifica email ou telefone
     */
    public function codeToVerify(string $type): void
    {
        $user = $this->requireAuth();
        $resultado = false;
        if (!in_array($type, ['email', 'phone'])) {
            $this->errorResponse('Tipo de codigo inválido', 400);
        }

        if ($type === 'email') {
            $resultado=$this->userRepository->sendCodeEmail($user->id); 
        } else {
            $resultado=$this->userRepository->sendCodePhone($user->id);
        }

        if (!$resultado) {
            $this->errorResponse('Pedido inválido ['.$resultado.']', 400);
        }
        $updatedUser = $this->userRepository->find($user->id);
        $this->successResponse(['user' => $updatedUser]);
    }

    private function generateToken(Session $user): string
    {
        $payload = [
            'sub' => $user->id,
            'email' => $user->email,
            'role' => $user->role,
            'iat' => time(),
            'exp' => time() + (7 * 24 * 60 * 60)
        ];

        return \Firebase\JWT\JWT::encode($payload, $this->jwtSecret, 'HS256');
    }

    private function addTokenToBlacklist(string $token): void
    {
    }
}
