<?php

declare(strict_types=1);

namespace App\Services;

use DateInterval;
use DateTimeImmutable;

final class PayPeriodService
{
    public function __construct(private SettingsService $settings)
    {
    }

    public function currentPeriod(): array
    {
        return $this->periodFor(new DateTimeImmutable('now'));
    }

    public function periodFor(DateTimeImmutable $date): array
    {
        $cadence = $this->settings->get('pay_period_cadence', 'biweekly');
        $startDate = new DateTimeImmutable($this->settings->get('pay_period_start_date', date('Y-m-d 00:00:00')));
        $cadence = $cadence === 'monthly_day' ? 'monthly' : $cadence;

        return match ($cadence) {
            'weekly' => $this->fixedDayPeriod($date, $startDate, 7, 'Weekly'),
            'monthly' => $this->monthlyPeriod($date, $startDate),
            default => $this->fixedDayPeriod($date, $startDate, 14, 'Every two weeks'),
        };
    }

    private function fixedDayPeriod(DateTimeImmutable $date, DateTimeImmutable $startDate, int $days, string $label): array
    {
        $periodSeconds = $days * 24 * 60 * 60;
        $delta = $date->getTimestamp() - $startDate->getTimestamp();
        $periods = (int) floor(max(0, $delta) / $periodSeconds);
        $start = $startDate->modify('+' . ($periods * $days) . ' days');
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
        $months = max(0, $months);
        $start = $startDate->add(new DateInterval('P' . $months . 'M'));

        if ($date < $start) {
            $months = max(0, $months - 1);
            $start = $startDate->add(new DateInterval('P' . $months . 'M'));
        }

        $end = $start->add(new DateInterval('P1M'))->modify('-1 second');

        return [
            'label' => 'Monthly',
            'start' => $start,
            'end' => $end,
        ];
    }
}
