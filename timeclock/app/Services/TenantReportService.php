<?php

declare(strict_types=1);

namespace App\Services;

use DateTimeImmutable;
use PDO;

final class TenantReportService
{
    public function __construct(private PDO $db, private TenantPaidTimeOffService $paidTimeOff)
    {
    }

    public function payroll(int $tenantId, string $start, string $end, ?int $teamId = null, string $sortBy = 'employee', string $sortDirection = 'asc'): array
    {
        return $this->payrollForTeams($tenantId, $start, $end, $teamId, null, $sortBy, $sortDirection);
    }

    public function payrollForTeams(
        int $tenantId,
        string $start,
        string $end,
        ?int $teamId = null,
        ?array $teamIds = null,
        string $sortBy = 'employee',
        string $sortDirection = 'asc'
    ): array
    {
        $sql = 'SELECT u.id AS user_id,
                       u.full_name,
                       t.id AS team_id,
                       t.name AS team_name,
                       t.hours_rounding,
                       t.overtime_mode,
                       t.overtime_threshold_hours,
                       t.meal_break_deduct_hours,
                       t.meal_break_trigger_hours,
                       p.id AS punch_id,
                       p.type,
                       p.punched_at,
                       p.source_ip,
                       p.meal_break_waived
                FROM punches p
                JOIN tenant_users u ON u.id = p.tenant_user_id
                LEFT JOIN tenant_teams t ON t.id = p.tenant_team_id
                WHERE p.tenant_id = :tenant_id
                  AND p.is_deleted = 0
                  AND p.punched_at BETWEEN :start AND :end';

        $params = [
            'tenant_id' => $tenantId,
            'start' => $start,
            'end' => $end,
        ];

        if ($teamId) {
            $sql .= ' AND p.tenant_team_id = :team_id';
            $params['team_id'] = $teamId;
        } elseif ($teamIds !== null) {
            if ($teamIds === []) {
                return [];
            }

            $placeholders = [];
            foreach (array_values($teamIds) as $index => $allowedTeamId) {
                $key = ':allowed_team_id_' . $index;
                $placeholders[] = $key;
                $params['allowed_team_id_' . $index] = (int) $allowedTeamId;
            }

            $sql .= ' AND p.tenant_team_id IN (' . implode(',', $placeholders) . ')';
        }

        $sql .= ' ORDER BY u.full_name, p.punched_at, p.id';
        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        $rows = $stmt->fetchAll();
        $ptoTotals = $this->paidTimeOff->totalsForPeriod($tenantId, $start, $end, $teamId, $teamIds);
        $ptoCategories = array_values(array_filter(
            $this->paidTimeOff->settingsForTenant($tenantId)['categories'],
            static fn (array $category): bool => $category['enabled']
        ));

        $report = [];
        foreach ($rows as $row) {
            $reportKey = (int) $row['user_id'] . '-' . (int) ($row['team_id'] ?? 0);
            $report[$reportKey] ??= [
                'user_id' => (int) $row['user_id'],
                'team_id' => (int) ($row['team_id'] ?? 0),
                'full_name' => $row['full_name'],
                'team_name' => $row['team_name'] ?: 'Unassigned',
                'entries' => [],
                'regular_hours' => 0.0,
                'overtime_hours' => 0.0,
                'total_hours' => 0.0,
                'total_payable_hours' => 0.0,
                'hours_rounding' => $row['hours_rounding'] ?? 'none',
                'overtime_mode' => $row['overtime_mode'] ?? 'weekly',
                'overtime_threshold_hours' => isset($row['overtime_threshold_hours']) ? (float) $row['overtime_threshold_hours'] : 40.0,
                'meal_break_deduct_hours' => isset($row['meal_break_deduct_hours']) ? (float) $row['meal_break_deduct_hours'] : 0.0,
                'meal_break_trigger_hours' => isset($row['meal_break_trigger_hours']) ? (float) $row['meal_break_trigger_hours'] : 0.0,
                'paid_time_off_hours' => [],
                'paid_time_off_total_hours' => 0.0,
            ];
            $report[$reportKey]['entries'][] = $row;
        }

        foreach ($ptoTotals as $userId => $teamRows) {
            foreach ($teamRows as $teamRowId => $categoryTotals) {
                $reportKey = (int) $userId . '-' . (int) $teamRowId;
                if (!isset($report[$reportKey])) {
                    $identityStmt = $this->db->prepare(
                        'SELECT u.full_name, t.name AS team_name
                         FROM tenant_users u
                         LEFT JOIN tenant_teams t ON t.id = :team_id
                         WHERE u.id = :user_id AND u.tenant_id = :tenant_id
                         LIMIT 1'
                    );
                    $identityStmt->execute([
                        'tenant_id' => $tenantId,
                        'user_id' => $userId,
                        'team_id' => $teamRowId > 0 ? $teamRowId : null,
                    ]);
                    $identity = $identityStmt->fetch();
                    if (!$identity) {
                        continue;
                    }

                    $report[$reportKey] = [
                        'user_id' => (int) $userId,
                        'team_id' => (int) $teamRowId,
                        'full_name' => $identity['full_name'],
                        'team_name' => $identity['team_name'] ?: 'Unassigned',
                        'entries' => [],
                        'regular_hours' => 0.0,
                        'overtime_hours' => 0.0,
                        'total_hours' => 0.0,
                        'total_payable_hours' => 0.0,
                        'hours_rounding' => 'none',
                        'overtime_mode' => 'weekly',
                        'overtime_threshold_hours' => 40.0,
                        'meal_break_deduct_hours' => 0.0,
                        'meal_break_trigger_hours' => 0.0,
                        'paid_time_off_hours' => [],
                        'paid_time_off_total_hours' => 0.0,
                    ];
                }

                foreach ($ptoCategories as $category) {
                    $hours = (float) ($categoryTotals[$category['key']] ?? 0.0);
                    $report[$reportKey]['paid_time_off_hours'][$category['key']] = $hours;
                    $report[$reportKey]['paid_time_off_total_hours'] += $hours;
                }
            }
        }

        foreach ($report as &$userReport) {
            $shifts = $this->buildShifts($userReport['entries'], $userReport);
            $totals = $this->calculateOvertimeTotals(
                $shifts,
                new DateTimeImmutable($start),
                $userReport['overtime_mode'],
                $userReport['overtime_threshold_hours']
            );
            $this->annotateEntries($userReport['entries'], $shifts);
            $userReport['regular_hours'] = $totals['regular_hours'];
            $userReport['overtime_hours'] = $totals['overtime_hours'];
            $userReport['total_hours'] = $totals['total_hours'];
            $userReport['total_payable_hours'] = $totals['regular_hours'] + (float) ($userReport['paid_time_off_total_hours'] ?? 0.0);
            foreach ($ptoCategories as $category) {
                $userReport['paid_time_off_hours'][$category['key']] = (float) ($userReport['paid_time_off_hours'][$category['key']] ?? 0.0);
            }
        }
        unset($userReport);

        $report = array_values($report);
        $this->sortPayrollReport($report, $sortBy, $sortDirection);

        return $report;
    }

    private function sortPayrollReport(array &$report, string $sortBy, string $sortDirection): void
    {
        $direction = strtolower($sortDirection) === 'desc' ? -1 : 1;
        $sortBy = $sortBy !== '' ? $sortBy : 'employee';

        usort($report, function (array $left, array $right) use ($sortBy, $direction): int {
            $comparison = match ($sortBy) {
                'employee_last' => $this->compareText($this->lastNameKey((string) $left['full_name']), $this->lastNameKey((string) $right['full_name'])),
                'team' => $this->compareText((string) $left['team_name'], (string) $right['team_name']),
                'regular_hours' => $this->compareNumber((float) $left['regular_hours'], (float) $right['regular_hours']),
                'overtime_hours' => $this->compareNumber((float) $left['overtime_hours'], (float) $right['overtime_hours']),
                'total_hours' => $this->compareNumber((float) $left['total_hours'], (float) $right['total_hours']),
                'total_payable_hours' => $this->compareNumber((float) ($left['total_payable_hours'] ?? 0), (float) ($right['total_payable_hours'] ?? 0)),
                'pto_total' => $this->compareNumber((float) ($left['paid_time_off_total_hours'] ?? 0), (float) ($right['paid_time_off_total_hours'] ?? 0)),
                default => str_starts_with($sortBy, 'pto:')
                    ? $this->compareNumber(
                        (float) ($left['paid_time_off_hours'][substr($sortBy, 4)] ?? 0),
                        (float) ($right['paid_time_off_hours'][substr($sortBy, 4)] ?? 0)
                    )
                    : $this->compareText((string) $left['full_name'], (string) $right['full_name']),
            };

            if ($comparison === 0) {
                $comparison = $this->compareText((string) $left['full_name'], (string) $right['full_name']);
            }

            if ($comparison === 0) {
                $comparison = $this->compareText((string) $left['team_name'], (string) $right['team_name']);
            }

            return $comparison * $direction;
        });
    }

    private function compareText(string $left, string $right): int
    {
        return strcasecmp($left, $right);
    }

    private function compareNumber(float $left, float $right): int
    {
        return $left <=> $right;
    }

    private function lastNameKey(string $fullName): string
    {
        $fullName = trim(preg_replace('/\s+/', ' ', $fullName) ?? $fullName);
        if ($fullName === '') {
            return '';
        }

        if (str_contains($fullName, ',')) {
            return trim(strtok($fullName, ',') ?: $fullName);
        }

        $parts = explode(' ', $fullName);
        return (string) end($parts);
    }

    private function buildShifts(array &$entries, array $teamRule): array
    {
        $shifts = [];
        $openIn = null;

        foreach ($entries as $entry) {
            if ($entry['type'] === 'in') {
                $openIn = $entry;
                continue;
            }

            if ($openIn === null) {
                continue;
            }

            $start = new DateTimeImmutable($openIn['punched_at']);
            $end = new DateTimeImmutable($entry['punched_at']);
            $seconds = $end->getTimestamp() - $start->getTimestamp();
            if ($seconds <= 0) {
                $openIn = null;
                continue;
            }

            $rawHours = $seconds / 3600;
            $mealBreakHours = 0.0;
            $mealBreakEligible = $teamRule['meal_break_deduct_hours'] > 0
                && $teamRule['meal_break_trigger_hours'] > 0
                && $rawHours > $teamRule['meal_break_trigger_hours'];

            if ($mealBreakEligible && !(bool) ($entry['meal_break_waived'] ?? false)) {
                $mealBreakHours = min($teamRule['meal_break_deduct_hours'], $rawHours);
            }

            $paidHours = max($rawHours - $mealBreakHours, 0.0);
            $paidHours = $this->applyHoursRounding($paidHours, (string) $teamRule['hours_rounding']);

            $shifts[] = [
                'start' => $start,
                'end' => $end,
                'paid_hours' => $paidHours,
                'meal_break_display' => $mealBreakHours > 0 ? 'Applied' : 'Not applied',
            ];
            $openIn = null;
        }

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

    private function annotateEntries(array &$entries, array $shifts): void
    {
        foreach ($entries as &$entry) {
            $entry['meal_break_display'] = '-';
            $entry['shift_hours'] = null;
        }
        unset($entry);

        $outIndex = 0;
        foreach ($entries as $index => $entry) {
            if ($entry['type'] !== 'out') {
                continue;
            }

            $entries[$index]['meal_break_display'] = $shifts[$outIndex]['meal_break_display'] ?? '-';
            $entries[$index]['shift_hours'] = $shifts[$outIndex]['paid_hours'] ?? null;
            $outIndex++;
        }
    }
}
