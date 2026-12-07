<?php

declare(strict_types=1);

namespace App\Services;

use DateInterval;
use DateTimeImmutable;

final class TenantPayPeriodService
{
    public function __construct(private TenantSettingsService $settings)
    {
    }

    public function currentPeriod(int $tenantId): array
    {
        return $this->periodFor($tenantId, new DateTimeImmutable('now'));
    }

    public function periodFor(int $tenantId, DateTimeImmutable $date): array
    {
        $cadence = $this->settings->get($tenantId, 'pay_period_cadence', 'biweekly');
        $startDateValue = $this->settings->get($tenantId, 'pay_period_start_date', date('Y-m-d 00:00:00'));
        $startDate = new DateTimeImmutable($startDateValue ?: date('Y-m-d 00:00:00'));

        return match ($cadence) {
            'weekly' => $this->fixedDayPeriod($date, $startDate, 7, 'Weekly'),
            'monthly' => $this->monthlyPeriod($date, $startDate),
            default => $this->fixedDayPeriod($date, $startDate, 14, 'Every two weeks'),
        };
    }

    public function previousPeriodsForUser(int $tenantId, int $userId, array $punches): array
    {
        $periods = [];
        foreach ($punches as $punch) {
            $period = $this->periodFor($tenantId, new DateTimeImmutable($punch['punched_at']));
            $key = $period['start']->format('Y-m-d H:i:s');
            $periods[$key] ??= $period;
        }

        krsort($periods);
        return array_values($periods);
    }

    public function recentPeriods(int $tenantId, int $count = 12): array
    {
        $count = max(1, $count);
        $periods = [];
        $cursor = $this->currentPeriod($tenantId)['start'];

        for ($i = 0; $i < $count; $i++) {
            $period = $this->periodFor($tenantId, $cursor);
            $key = $period['start']->format('Y-m-d H:i:s');
            $periods[$key] = $period;
            $cursor = $period['start']->modify('-1 day');
        }

        return array_values($periods);
    }

    private function fixedDayPeriod(DateTimeImmutable $date, DateTimeImmutable $startDate, int $days, string $label): array
    {
        $periodSeconds = $days * 24 * 60 * 60;
        $delta = $date->getTimestamp() - $startDate->getTimestamp();
        $periods = (int) floor($delta / $periodSeconds);
        $dayOffset = $periods * $days;
        $start = $startDate->modify(($dayOffset >= 0 ? '+' : '') . $dayOffset . ' days');
        $end = $start->modify('+' . $days . ' days -1 second');

        return [
            'label' => $label,
            'start' => $start,
            'end' => $end,
        ];
    }

    private function monthlyPeriod(DateTimeImmutable $date, DateTimeImmutable $startDate): array
    {
        $months = (
            ((int) $date->format('Y') - (int) $startDate->format('Y')) * 12
        ) + ((int) $date->format('n') - (int) $startDate->format('n'));
        $start = $startDate->modify(($months >= 0 ? '+' : '') . $months . ' months');

        if ($date < $start) {
            $months -= 1;
            $start = $startDate->modify(($months >= 0 ? '+' : '') . $months . ' months');
        }

        $end = $start->add(new DateInterval('P1M'))->modify('-1 second');

        return [
            'label' => 'Monthly',
            'start' => $start,
            'end' => $end,
        ];
    }
}
