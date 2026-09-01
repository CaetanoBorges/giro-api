<?php

namespace App\Models;
use DateTime;
use JsonSerializable;


/**
 * EarningsSummary - Resumo de ganhos do motorista
 */
class EarningsSummary extends BaseModel
{
    protected array $fillable = [
        'week',
        'month',
        'thisSubscription',
        'completionRate',
        'recentRides'
    ];

    public array $week = [];
    public array $month = [];
    public array $thisSubscription = [];
    public ?float $completionRate;
    public array $recentRides = [];

    public function __construct(array $data = [])
    {
        $this->week = $data['week'] ?? [
            'total' => 0,
            'totalFormatted' => 'Kz 0,00',
            'ridesCount' => 0,
            'periodStart' => date('Y-m-d\TH:i:s.000\Z', strtotime('-7 days'))
        ];
        $this->month = $data['month'] ?? [
            'total' => 0,
            'totalFormatted' => 'Kz 0,00',
            'ridesCount' => 0,
            'periodStart' => date('Y-m-d\TH:i:s.000\Z', strtotime('-30 days'))
        ];
        $this->thisSubscription = $data['thisSubscription'] ?? [
            'total' => 0,
            'totalFormatted' => 'Kz 0,00',
            'ridesCount' => 0
        ];
        $this->completionRate = $data['completionRate'] ?? 0;
        $this->recentRides = $data['recentRides'] ?? [];
    }

    public function addEarnings(float $amount, int $ridesCount): void
    {
        $this->week['total'] += $amount;
        $this->week['totalFormatted'] = $this->formatMoney($this->week['total']);
        $this->week['ridesCount'] += $ridesCount;

        $this->month['total'] += $amount;
        $this->month['totalFormatted'] = $this->formatMoney($this->month['total']);
        $this->month['ridesCount'] += $ridesCount;

        $this->thisSubscription['total'] += $amount;
        $this->thisSubscription['totalFormatted'] = $this->formatMoney($this->thisSubscription['total']);
        $this->thisSubscription['ridesCount'] += $ridesCount;
    }
}
