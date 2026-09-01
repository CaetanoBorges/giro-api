<?php

namespace App\Controllers;

use App\Repositories\Interfaces\UserRepositoryInterface;
use App\Models\Session;

/**
 * Controlador de Autenticação
 */
class AuthController extends BaseController
{
    private UserRepositoryInterface $userRepository;
    private string $jwtSecret;

    protected function initialize(): void
    {
        $this->userRepository = $this->container->user();
        $this->jwtSecret = $_ENV['JWT_SECRET'] ?? 'default_secret_key_change_this';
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
            'role' => 'required|max:255',
            'documentData' => 'required',
            'phone' => 'required|max:20'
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

        $role = in_array($data['role'], ['passageiro', 'motorista']) ? $data['role'] : 'passageiro';

        $userData = [
            'id' => $this->generateUuid(),
            'name' => $data['name'],
            'email' => strtolower($data['email']),
            'password' => password_hash($data['password'], PASSWORD_DEFAULT),
            'phone' => $data['phone'],
            'role' => $role,
            'email_verified' => false,
            'phone_verified' => false,
            'provincia' => $data['documentData']['campos']['provincia'] ?? null
        ];

        $user = $this->userRepository->create($userData);

        $documentData = $data['documentData'];
        $stmt = $this->userRepository->db->prepare("
            INSERT INTO document_data (id, user_id, scan_id, nome, numero, provincia, nascimento, genero, estado, validade)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
        ");
        $stmt->execute([
            $this->generateUuid(),
            $user->id,
            $documentData['scanId'],
            $documentData['campos']['nome'],
            $documentData['campos']['numero'],
            $documentData['campos']['provincia'],
            $documentData['campos']['nascimento'],
            $documentData['campos']['genero'],
            $documentData['campos']['estado'],
            $documentData['campos']['validade']
        ]);

        $token = $this->generateToken($user);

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
        $rules = [
            'email' => 'required|email',
            'password' => 'required|min:6'
        ];

        $errors = $this->validate($data, $rules);
        if (!empty($errors)) {
            $this->errorResponse('Credenciais inválidas', 400);
        }

        $user = $this->userRepository->findByEmail($data['email']);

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

        if (!in_array($type, ['email', 'phone'])) {
            $this->errorResponse('Tipo de verificação inválido', 400);
        }

        if ($type === 'email') {
            $this->userRepository->verifyEmail($user->id);
        } else {
            $this->userRepository->verifyPhone($user->id);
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
