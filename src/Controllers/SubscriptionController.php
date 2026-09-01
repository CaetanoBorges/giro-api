<?php

namespace App\Controllers;

use App\Repositories\Interfaces\SubscriptionRepositoryInterface;

/**
 * Controlador de Subscrição
 */
class SubscriptionController extends BaseController
{
    private SubscriptionRepositoryInterface $subscriptionRepository;

    protected function initialize(): void
    {
        $this->subscriptionRepository = $this->container->subscription();
    }

    public function getSubscription(): void
    {
        $user = $this->requireRole('motorista');

        $subscription = $this->subscriptionRepository->findByDriver($user->id);

        if ($subscription) {
            $this->successResponse([
                'subscription' => [
                    'id' => $subscription->id,
                    'active' => $subscription->isActive(),
                    'start' => $subscription->start,
                    'end' => $subscription->end,
                    'plan' => $subscription->plan,
                    'daysRemaining' => $subscription->getDaysRemaining()
                ]
            ]);
        } else {
            $this->successResponse([
                'subscription' => [
                    'id' => null,
                    'active' => false,
                    'start' => null,
                    'end' => null,
                    'plan' => null,
                    'daysRemaining' => 0
                ]
            ]);
        }
    }

    public function createOrRenewSubscription(array $data): void
    {
        $user = $this->requireRole('motorista');

        $months = (int) ($data['months'] ?? 1);
        $plan = $data['plan'] ?? 'basic';

        if (!in_array($plan, ['basic', 'premium', 'enterprise'])) {
            $this->errorResponse('Plano inválido', 400);
        }

        $subscription = $this->subscriptionRepository->renewSubscription($user->id, $months);

        if ($subscription->plan !== $plan) {
            $subscription = $this->subscriptionRepository->update($subscription->id, ['plan' => $plan]);
        }

        $this->successResponse([
            'subscription' => [
                'id' => $subscription->id,
                'active' => $subscription->isActive(),
                'start' => $subscription->start,
                'end' => $subscription->end,
                'plan' => $subscription->plan,
                'daysRemaining' => $subscription->getDaysRemaining()
            ]
        ]);
    }

    public function cancelSubscription(): void
    {
        $user = $this->requireRole('motorista');

        $subscription = $this->subscriptionRepository->findByDriver($user->id);

        if (!$subscription) {
            $this->errorResponse('Subscrição não encontrada', 404);
        }

        $this->subscriptionRepository->deactivateSubscription($subscription->id);

        $this->successResponse([
            'message' => 'Subscrição cancelada com sucesso',
            'subscription' => [
                'id' => $subscription->id,
                'active' => false
            ]
        ]);
    }

    public function getPlans(): void
    {
        $this->requireRole('motorista');

        $this->successResponse([
            'plans' => [
                [
                    'id' => 'basic',
                    'name' => 'Básico',
                    'price' => 'Kz 2.500,00',
                    'priceRaw' => 2500.00,
                    'features' => [
                        'Até 50 corridas/mês',
                        'Suporte por e-mail',
                        'Relatórios básicos'
                    ]
                ],
                [
                    'id' => 'premium',
                    'name' => 'Premium',
                    'price' => 'Kz 5.000,00',
                    'priceRaw' => 5000.00,
                    'features' => [
                        'Corridas ilimitadas',
                        'Prioridade em pedidos',
                        'Suporte prioritário',
                        'Relatórios avançados',
                        'Acesso a rotas premium'
                    ]
                ],
                [
                    'id' => 'enterprise',
                    'name' => 'Enterprise',
                    'price' => 'Kz 10.000,00',
                    'priceRaw' => 10000.00,
                    'features' => [
                        'Corridas ilimitadas',
                        'Prioridade máxima',
                        'Suporte 24/7',
                        'Relatórios personalizados',
                        'Acesso a todas as rotas',
                        'Gestor de conta dedicado'
                    ]
                ]
            ]
        ]);
    }
}
