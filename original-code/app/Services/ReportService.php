<?php

declare(strict_types=1);

namespace App\Services;

use DateTimeImmutable;
use PDO;

final class ReportService
{
    public function __construct(private PDO $db, private UserService $users)
    {
    }

    public function payroll(array $actor, string $start, string $end, ?int $teamId = null): array
    {
        if ($actor['role'] === 'manager') {
            $allowed = $this->users->managedTeamIds((int) $actor['id']);
            if ($teamId && !in_array($teamId, $allowed, true)) {
                abort(403, 'Forbidden');
            }
            if (!$teamId && $allowed) {
                $teamId = $allowed[0];
            }
        }

        if ($teamId) {
            $sql = "SELECT u.id,
                           u.full_name,
                           t.name AS team_name,
                           t.hours_rounding,
                           t.overtime_mode,
                           t.overtime_threshold_hours,
                           t.meal_break_deduct_hours,
                           t.meal_break_trigger_hours,
                           p.id AS punch_id,
                           p.team_id,
                           p.type,
                           p.punched_at,
                           p.source_ip,
                           p.meal_break_waived
                    FROM punches p
                    JOIN users u ON u.id = p.user_id
                    JOIN teams t ON t.id = p.team_id
                    WHERE p.is_deleted = 0
                      AND p.team_id = :team_id
                      AND p.punched_at BETWEEN :start AND :end";
        } else {
            $sql = "SELECT u.id,
                           u.full_name,
                           t.name AS team_name,
                           t.hours_rounding,
                           t.overtime_mode,
                           t.overtime_threshold_hours,
                           t.meal_break_deduct_hours,
                           t.meal_break_trigger_hours,
                           p.id AS punch_id,
                           p.team_id,
                           p.type,
                           p.punched_at,
                           p.source_ip,
                           p.meal_break_waived
                    FROM punches p
                    JOIN users u ON u.id = p.user_id
                    LEFT JOIN teams t ON t.id = p.team_id
                    WHERE p.is_deleted = 0
                      AND p.punched_at BETWEEN :start AND :end";
        }
        $params = ['start' => $start, 'end' => $end];

        if ($teamId) {
            $params['team_id'] = $teamId;
        }

        $sql .= ' ORDER BY u.full_name, p.punched_at, p.id';
        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        $rows = $stmt->fetchAll();

        $report = [];
        foreach ($rows as $row) {
            $userId = (int) $row['id'];
            $reportKey = $userId . '-' . (int) ($row['team_id'] ?? 0);
            $report[$reportKey] ??= [
                'user_id' => $userId,
                'team_id' => (int) ($row['team_id'] ?? 0),
                'full_name' => $row['full_name'],
                'team_name' => $row['team_name'] ?: 'Unassigned',
                'entries' => [],
                'regular_hours' => 0.0,
                'total_hours' => 0.0,
                'overtime_hours' => 0.0,
                'hours_rounding' => $row['hours_rounding'] ?? 'none',
                'overtime_mode' => $row['overtime_mode'] ?: 'weekly',
                'overtime_threshold_hours' => isset($row['overtime_threshold_hours']) ? (float) $row['overtime_threshold_hours'] : 40.0,
                'meal_break_deduct_hours' => isset($row['meal_break_deduct_hours']) ? (float) $row['meal_break_deduct_hours'] : 0.0,
                'meal_break_trigger_hours' => isset($row['meal_break_trigger_hours']) ? (float) $row['meal_break_trigger_hours'] : 0.0,
            ];
            $row['meal_break_applied'] = false;
            $row['meal_break_display'] = '-';
            $report[$reportKey]['entries'][] = $row;
        }

        foreach ($report as &$userReport) {
            $entries = $userReport['entries'];
            $shifts = $this->buildShifts($entries, $userReport);
            $userReport['entries'] = $entries;
            $totals = $this->calculateOvertimeTotals(
                $shifts,
                new DateTimeImmutable($start),
                $userReport['overtime_mode'],
                $userReport['overtime_threshold_hours']
            );
            $userReport['regular_hours'] = $totals['regular_hours'];
            $userReport['total_hours'] = $totals['total_hours'];
            $userReport['overtime_hours'] = $totals['overtime_hours'];
        }
        unset($userReport);

        return array_values($report);
    }

    public function availablePayPeriods(array $actor, PayPeriodService $payPeriods): array
    {
        $sql = "SELECT DISTINCT p.punched_at
                FROM punches p
                JOIN users u ON u.id = p.user_id
                WHERE p.is_deleted = 0 AND u.role = 'user'";
        $params = [];

        if ($actor['role'] === 'manager') {
            $allowed = $this->users->managedTeamIds((int) $actor['id']);
            if (!$allowed) {
                return [];
            }

            $placeholders = implode(',', array_fill(0, count($allowed), '?'));
            $sql .= " AND p.team_id IN ($placeholders)";
            $params = $allowed;
        }

        $sql .= ' ORDER BY p.punched_at DESC';
        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);

        $periods = [];
        foreach (array_column($stmt->fetchAll(), 'punched_at') as $punchedAt) {
            $period = $payPeriods->periodFor(new DateTimeImmutable($punchedAt));
            $key = $period['start']->format('Y-m-d H:i:s');
            $periods[$key] ??= $period;
        }

        krsort($periods);
        return array_values($periods);
    }

    private function buildShifts(array &$entries, array $teamRule): array
    {
        $shifts = [];
        $openInIndex = null;

        foreach ($entries as $index => &$entry) {
            if ($entry['type'] === 'in') {
                $openInIndex = $index;
                continue;
            }

            if ($openInIndex === null) {
                continue;
            }

            $openIn = $entries[$openInIndex];
            $start = new DateTimeImmutable($openIn['punched_at']);
            $end = new DateTimeImmutable($entry['punched_at']);
            $seconds = $end->getTimestamp() - $start->getTimestamp();
            if ($seconds <= 0) {
                $openInIndex = null;
                continue;
            }

            $rawHours = $seconds / 3600;
            $mealBreakHours = 0.0;
            $mealBreakEligible = (
                $teamRule['meal_break_deduct_hours'] > 0
                && $teamRule['meal_break_trigger_hours'] > 0
                && $rawHours > $teamRule['meal_break_trigger_hours']
            );
            $mealBreakWaived = $mealBreakEligible && (bool) ($entry['meal_break_waived'] ?? false);
            if ($mealBreakEligible && !$mealBreakWaived) {
                $mealBreakHours = min($teamRule['meal_break_deduct_hours'], $rawHours);
            }

            $paidHours = max($rawHours - $mealBreakHours, 0.0);
            $paidHours = $this->applyHoursRounding($paidHours, (string) ($teamRule['hours_rounding'] ?? 'none'));
            $mealBreakApplied = $mealBreakHours > 0;
            $entries[$openInIndex]['meal_break_applied'] = $mealBreakApplied;
            $entries[$openInIndex]['meal_break_display'] = $mealBreakApplied ? 'Applied' : 'Not applied';
            $entry['meal_break_applied'] = $mealBreakApplied;
            $entry['meal_break_display'] = $mealBreakApplied ? 'Applied' : 'Not applied';
            $shifts[] = [
                'start' => $start,
                'end' => $end,
                'paid_hours' => $paidHours,
            ];
            $openInIndex = null;
        }
        unset($entry);

        return $shifts;
    }

    private function applyHoursRounding(float $hours, string $mode): float
    {
        $increment = match ($mode) {
            'tenth' => 0.1,
            'quarter' => 0.25,
            'half' => 0.5,
            default => 0.0,
        };

        if ($increment <= 0) {
            return $hours;
        }

        return round($hours / $increment) * $increment;
    }

    private function calculateOvertimeTotals(array $shifts, DateTimeImmutable $periodStart, string $mode, float $thresholdHours): array
    {
        $thresholdHours = max($thresholdHours, 0.0);
        $totalHours = 0.0;
        $overtimeHours = 0.0;
        $buckets = [];

        foreach ($shifts as $shift) {
            $paidHours = $shift['paid_hours'];
            $totalHours += $paidHours;

            $bucketKey = $mode === 'daily'
                ? $shift['start']->format('Y-m-d')
                : (string) max(0, (int) floor(($shift['start']->getTimestamp() - $periodStart->getTimestamp()) / 604800));

            $usedHours = $buckets[$bucketKey] ?? 0.0;
            $regularHours = min($paidHours, max($thresholdHours - $usedHours, 0.0));
            $overtimeHours += max($paidHours - $regularHours, 0.0);
            $buckets[$bucketKey] = $usedHours + $paidHours;
        }

        return [
            'regular_hours' => max($totalHours - $overtimeHours, 0.0),
            'total_hours' => $totalHours,
            'overtime_hours' => $overtimeHours,
        ];
    }
}
