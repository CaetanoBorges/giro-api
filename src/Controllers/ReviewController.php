<?php

namespace App\Controllers;

use App\Repositories\Interfaces\ReviewRepositoryInterface;
use App\Repositories\Interfaces\RideRepositoryInterface;
use App\Repositories\Interfaces\UserRepositoryInterface;

/**
 * Controlador de Avaliações
 */
class ReviewController extends BaseController
{
    private ReviewRepositoryInterface $reviewRepository;
    private RideRepositoryInterface $rideRepository;
    private UserRepositoryInterface $userRepository;

    protected function initialize(): void
    {
        $this->reviewRepository = $this->container->review();
        $this->rideRepository = $this->container->ride();
        $this->userRepository = $this->container->user();
    }

    public function createPassengerReview(string $id, array $data): void
    {
        $user = $this->requireRole('passageiro');

        $this->createReview($id, $user->id, 'passageiro', $data);
    }

    public function createDriverReview(string $id, array $data): void
    {
        $user = $this->requireRole('motorista');

        $this->createReview($id, $user->id, 'motorista', $data);
    }

    private function createReview(string $rideId, string $authorId, string $role, array $data): void
    {
        $rules = [
            'rating' => 'required|numeric|min:1|max:5',
            'tags' => 'array'
        ];

        $errors = $this->validate($data, $rules);
        if (!empty($errors)) {
            $this->errorResponse('A avaliação é obrigatória (1-5 estrelas)', 400);
        }

        $canReview = $this->reviewRepository->canReviewRide($rideId, $authorId, $role);
        if (!$canReview) {
            $this->errorResponse('Não é possível avaliar esta corrida', 422);
        }

        $ride = $this->rideRepository->find($rideId);
        if (!$ride) {
            $this->errorResponse('Corrida não encontrada', 404);
        }

        $reviewedId = $role === 'passageiro' ? $ride->driver_id : $ride->passenger_id;

        if (!$reviewedId) {
            $this->errorResponse('Não é possível avaliar esta corrida', 422);
        }

        $reviewData = [
            'ride_id' => $rideId,
            'author_id' => $authorId,
            'author_role' => $role,
            'reviewed_id' => $reviewedId,
            'rating' => (int) $data['rating'],
            'tags' => $data['tags'] ?? [],
            'comment' => $data['comment'] ?? null
        ];

        $review = $this->reviewRepository->create($reviewData);

        $this->successResponse(['review' => $review], 201);
    }

    public function getUserRatings(string $id): void
    {
        $this->requireAuth();

        $user = $this->userRepository->find($id);
        if (!$user) {
            $this->errorResponse('Usuário não encontrado', 404);
        }

        $role = $user->role;
        $ratings = $role === 'motorista' ?
            $this->reviewRepository->getDriverRatings($id) :
            $this->reviewRepository->getPassengerRatings($id);

        $average = $this->reviewRepository->getAverageRating($id, $role);
        $distribution = $this->reviewRepository->getRatingDistribution($id, $role);

        $this->successResponse([
            'ratings' => $ratings,
            'average' => $average,
            'distribution' => $distribution,
            'total' => count($ratings)
        ]);
    }
}
