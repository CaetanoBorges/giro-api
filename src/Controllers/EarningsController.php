<?php

namespace App\Controllers;

use App\Repositories\Interfaces\EarningsRepositoryInterface;
use App\Repositories\Interfaces\RideRepositoryInterface;

/**
 * Controlador de Ganhos
 */
class EarningsController extends BaseController
{
    private EarningsRepositoryInterface $earningsRepository;
    private RideRepositoryInterface $rideRepository;

    protected function initialize(): void
    {
        $this->earningsRepository = $this->container->earnings();
        $this->rideRepository = $this->container->ride();
    }

    public function getEarningsSummary(): void
    {
        $user = $this->requireRole('motorista');

        $weekly = $this->earningsRepository->getWeeklySummary($user->id);
        $monthly = $this->earningsRepository->getMonthlySummary($user->id);
        $subscription = $this->earningsRepository->getSubscriptionPeriodSummary($user->id);
        $completionRate = $this->earningsRepository->getCompletionRate($user->id);
        $recentRides = $this->earningsRepository->getRecentEarnings($user->id, 5);

        $this->successResponse([
            'summary' => [
                'week' => [
                    'total' => $weekly['total'],
                    'totalFormatted' => 'Kz ' . number_format($weekly['total'], 2, ',', '.'),
                    'ridesCount' => (int) $weekly['rides_count'],
                    'periodStart' => $weekly['period_start'] ?? date('Y-m-d\TH:i:s.000\Z', strtotime('monday this week'))
                ],
                'month' => [
                    'total' => $monthly['total'],
                    'totalFormatted' => 'Kz ' . number_format($monthly['total'], 2, ',', '.'),
                    'ridesCount' => (int) $monthly['rides_count'],
                    'periodStart' => $monthly['period_start'] ?? date('Y-m-01') . 'T00:00:00.000Z'
                ],
                'thisSubscription' => [
                    'total' => $subscription['total'],
                    'totalFormatted' => 'Kz ' . number_format($subscription['total'], 2, ',', '.'),
                    'ridesCount' => (int) $subscription['rides_count']
                ],
                'completionRate' => $completionRate
            ],
            'recentRides' => $recentRides
        ]);
    }

    public function getEarningsDetail(array $params): void
    {
        $user = $this->requireRole('motorista');

        $period = $params['period'] ?? 'week';
        $startDate = $params['startDate'] ?? null;
        $endDate = $params['endDate'] ?? null;

        if ($startDate && $endDate) {
            $earnings = $this->earningsRepository->findByDriver($user->id);
            $filtered = array_filter($earnings, function ($earning) use ($startDate, $endDate) {
                return $earning['created_at'] >= $startDate && $earning['created_at'] <= $endDate;
            });
            $this->successResponse(['earnings' => $filtered]);
        } else {
            $earnings = $this->earningsRepository->getEarningsByPeriod($user->id, $period);
            $this->successResponse(['earnings' => $earnings]);
        }
    }

    public function getEarningsStats(): void
    {
        $user = $this->requireRole('motorista');

        $total = $this->earningsRepository->getTotalEarnings($user->id);
        $weekly = $this->earningsRepository->getWeeklySummary($user->id);
        $monthly = $this->earningsRepository->getMonthlySummary($user->id);
        $completionRate = $this->earningsRepository->getCompletionRate($user->id);
        $rideStats = $this->rideRepository->getRideStats($user->id);

        $this->successResponse([
            'totalEarnings' => $total,
            'totalEarningsFormatted' => 'Kz ' . number_format($total, 2, ',', '.'),
            'weeklyEarnings' => $weekly['total'],
            'monthlyEarnings' => $monthly['total'],
            'completionRate' => $completionRate,
            'ridesCompleted' => (int) ($rideStats['completed'] ?? 0),
            'ridesCancelled' => (int) ($rideStats['cancelled'] ?? 0),
            'averageEarnings' => $rideStats['avg_earnings'] ?? 0,
            'totalDistance' => $rideStats['total_distance'] ?? 0
        ]);
    }
}
