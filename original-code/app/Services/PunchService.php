<?php

declare(strict_types=1);

namespace App\Services;

use DateTimeImmutable;
use PDO;

final class PunchService
{
    public function __construct(private PDO $db, private UserService $users)
    {
    }

    public function latestPunch(int $userId): ?array
    {
        $stmt = $this->db->prepare(
            "SELECT p.*, a.full_name AS actor_name, t.name AS team_name
             FROM punches p
             LEFT JOIN users a ON a.id = p.updated_by_user_id
             LEFT JOIN teams t ON t.id = p.team_id
             WHERE p.user_id = :user_id AND p.is_deleted = 0
             ORDER BY p.punched_at ASC, p.id ASC"
        );
        $stmt->execute(['user_id' => $userId]);
        $punches = $stmt->fetchAll();
        if (!$punches) {
            return null;
        }

        $current = null;
        $pendingIn = null;
        foreach ($punches as $punch) {
            if ($punch['type'] === 'in') {
                $pendingIn = $punch;
                $current = $punch;
                continue;
            }

            $current = $punch;
            if ($pendingIn !== null) {
                $pendingIn = null;
            }
        }

        return $pendingIn ?? $current;
    }

    public function historyForUser(int $userId, string $start, string $end): array
    {
        return $this->historyForUserByActor(null, $userId, $start, $end);
    }

    public function historyForUserByActor(?array $actor, int $userId, string $start, string $end): array
    {
        $sql = "SELECT p.*, actor.full_name AS actor_name, t.name AS team_name
                FROM punches p
                LEFT JOIN users actor ON actor.id = p.updated_by_user_id
                LEFT JOIN teams t ON t.id = p.team_id
                WHERE p.user_id = ?
                  AND p.punched_at BETWEEN ? AND ?";
        $params = [$userId, $start, $end];

        if ($actor && $actor['role'] === 'manager') {
            $teamIds = $this->users->managedTeamIds((int) $actor['id']);
            if (!$teamIds) {
                return [];
            }
            $placeholders = implode(',', array_fill(0, count($teamIds), '?'));
            $sql .= " AND p.team_id IN ($placeholders)";
            $params = array_merge($params, $teamIds);
        }

        $sql .= ' ORDER BY p.punched_at DESC, p.id DESC';
        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    public function punchDatesForUser(int $userId, ?string $before = null): array
    {
        $sql = 'SELECT punched_at FROM punches WHERE user_id = :user_id AND is_deleted = 0';
        $params = ['user_id' => $userId];

        if ($before !== null) {
            $sql .= ' AND punched_at < :before';
            $params['before'] = $before;
        }

        $sql .= ' ORDER BY punched_at DESC, id DESC';
        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);

        return array_column($stmt->fetchAll(), 'punched_at');
    }

    public function currentlyPunchedInUsers(array $actor): array
    {
        $users = $this->db->query("SELECT id, full_name, email FROM users WHERE role = 'user' AND is_active = 1 ORDER BY full_name")->fetchAll();
        $managedTeamIds = $actor['role'] === 'manager' ? $this->users->managedTeamIds((int) $actor['id']) : [];
        if ($actor['role'] === 'manager' && !$managedTeamIds) {
            return [];
        }

        $results = [];
        foreach ($users as $user) {
            $current = $this->latestPunch((int) $user['id']);
            if (!$current || $current['type'] !== 'in') {
                continue;
            }
            if ($actor['role'] === 'manager' && !in_array((int) ($current['team_id'] ?? 0), $managedTeamIds, true)) {
                continue;
            }

            $results[] = [
                'user_id' => (int) $user['id'],
                'full_name' => $user['full_name'],
                'email' => $user['email'],
                'team_name' => $current['team_name'] ?: 'Unassigned',
                'team_id' => (int) ($current['team_id'] ?? 0),
                'type' => $current['type'],
                'punched_at' => $current['punched_at'],
            ];
        }

        usort($results, static function (array $left, array $right): int {
            $byTime = strcmp($left['punched_at'], $right['punched_at']);
            if ($byTime !== 0) {
                return $byTime;
            }
            return strcmp($left['full_name'], $right['full_name']);
        });

        return $results;
    }

    public function payPeriodRows(array $punches, ?int $userId = null): array
    {
        $ordered = $punches;
        usort($ordered, static function (array $left, array $right): int {
            $byTime = strcmp($left['punched_at'], $right['punched_at']);
            if ($byTime !== 0) {
                return $byTime;
            }

            return $left['id'] <=> $right['id'];
        });

        $rows = [];
        $pendingIn = null;
        $totalHours = 0.0;

        foreach ($ordered as $punch) {
            if ($punch['type'] === 'in') {
                if ($pendingIn !== null) {
                    $rows[] = $this->buildPayPeriodRow($pendingIn, null);
                }

                $pendingIn = $punch;
                continue;
            }

            if ($pendingIn !== null) {
                $row = $this->buildPayPeriodRow($pendingIn, $punch);
                if ($row['hours_value'] !== null) {
                    $totalHours += $row['hours_value'];
                }
                $rows[] = $row;
                $pendingIn = null;
                continue;
            }

            $rows[] = $this->buildPayPeriodRow(null, $punch);
        }

        if ($pendingIn !== null) {
            $rows[] = $this->buildPayPeriodRow($pendingIn, null);
        }

        return [
            'rows' => array_reverse($rows),
            'total_hours' => $totalHours,
        ];
    }

    public function createPunch(array $actor, int $targetUserId, string $type, string $punchedAt, string $note = '', bool $override = false, bool $manual = false, ?string $sourceIp = null, ?int $teamId = null): ?string
    {
        if (!$this->users->canManageUser($actor, $targetUserId) && (int) $actor['id'] !== $targetUserId) {
            abort(403, 'Forbidden');
        }

        $latest = $this->latestPunch($targetUserId);
        if ($latest && $latest['type'] === $type && !$override) {
            return sprintf('This user is already punched %s. Use the override option to continue anyway.', $type === 'in' ? 'in' : 'out');
        }

        $auditNote = trim($note);
        if ($manual) {
            $auditNote = trim(($auditNote ? $auditNote . ' ' : '') . 'Manual entry by ' . $actor['full_name'] . '.');
        }

        if ($type === 'in') {
            if ($teamId === null || !in_array($teamId, $this->users->userTeamIds($targetUserId), true)) {
                return 'A valid team must be selected for punch-in.';
            }
        } else {
            if ($teamId === null) {
                $teamId = $latest ? (int) ($latest['team_id'] ?? 0) : 0;
            }
            if ($teamId <= 0) {
                return 'A valid team is required for punch-out.';
            }
        }

        if (!$this->users->canManageTeam($actor, $teamId) && (int) $actor['id'] !== $targetUserId) {
            abort(403, 'Forbidden');
        }

        $stmt = $this->db->prepare(
            'INSERT INTO punches
             (user_id, team_id, type, punched_at, note, audit_note, source_ip, meal_break_waived, created_by_user_id, updated_by_user_id, is_manual, is_deleted, created_at, updated_at)
             VALUES
             (:user_id, :team_id, :type, :punched_at, :note, :audit_note, :source_ip, 0, :created_by, :updated_by, :is_manual, 0, NOW(), NOW())'
        );
        $stmt->execute([
            'user_id' => $targetUserId,
            'team_id' => $teamId,
            'type' => $type,
            'punched_at' => $punchedAt,
            'note' => $note,
            'audit_note' => $auditNote,
            'source_ip' => $sourceIp,
            'created_by' => $actor['id'],
            'updated_by' => $actor['id'],
            'is_manual' => $manual ? 1 : 0,
        ]);

        $this->logAudit('punch_created', $actor['id'], 'punch', (int) $this->db->lastInsertId(), [
            'user_id' => $targetUserId,
            'team_id' => $teamId,
            'type' => $type,
            'punched_at' => $punchedAt,
            'source_ip' => $sourceIp,
        ]);

        return null;
    }

    public function updatePunch(array $actor, int $punchId, int $teamId, string $type, string $punchedAt, string $note): void
    {
        $punch = $this->findPunch($punchId);
        if (!$punch || (!$this->users->canManageUser($actor, (int) $punch['user_id']) && $actor['role'] !== 'admin')) {
            abort(403, 'Forbidden');
        }
        if (!$this->users->canManageTeam($actor, $teamId) && $actor['role'] !== 'admin') {
            abort(403, 'Forbidden');
        }

        $auditNote = trim($note . ' Edited by ' . $actor['full_name'] . '.');
        $stmt = $this->db->prepare(
            'UPDATE punches
             SET team_id = :team_id, type = :type, punched_at = :punched_at, note = :note, audit_note = :audit_note, updated_by_user_id = :updated_by, is_manual = 1, updated_at = NOW()
             WHERE id = :id'
        );
        $stmt->execute([
            'id' => $punchId,
            'team_id' => $teamId,
            'type' => $type,
            'punched_at' => $punchedAt,
            'note' => $note,
            'audit_note' => $auditNote,
            'updated_by' => $actor['id'],
        ]);

        $this->logAudit('punch_updated', $actor['id'], 'punch', $punchId, [
            'team_id' => $teamId,
            'type' => $type,
            'punched_at' => $punchedAt,
            'note' => $note,
        ]);
    }

    public function deletePunch(array $actor, int $punchId, string $note): void
    {
        $punch = $this->findPunch($punchId);
        if (!$punch || (!$this->users->canManageUser($actor, (int) $punch['user_id']) && $actor['role'] !== 'admin')) {
            abort(403, 'Forbidden');
        }

        $auditNote = trim($note . ' Deleted by ' . $actor['full_name'] . '.');
        $stmt = $this->db->prepare(
            'UPDATE punches
             SET is_deleted = 1, deleted_at = NOW(), deleted_by_user_id = :deleted_by, updated_by_user_id = :updated_by, audit_note = :audit_note, updated_at = NOW()
             WHERE id = :id'
        );
        $stmt->execute([
            'id' => $punchId,
            'deleted_by' => $actor['id'],
            'updated_by' => $actor['id'],
            'audit_note' => $auditNote,
        ]);

        $this->logAudit('punch_deleted', $actor['id'], 'punch', $punchId, ['note' => $note]);
    }

    public function findPunch(int $punchId): ?array
    {
        $stmt = $this->db->prepare('SELECT * FROM punches WHERE id = :id');
        $stmt->execute(['id' => $punchId]);
        return $stmt->fetch() ?: null;
    }

    public function toggleMealBreakOverride(array $actor, int $outPunchId, bool $waived): string
    {
        $punch = $this->findPunch($outPunchId);
        if (!$punch || $punch['type'] !== 'out') {
            return 'Meal break overrides can only be applied to punch-out records.';
        }

        if (!$this->users->canManageUser($actor, (int) $punch['user_id']) && $actor['role'] !== 'admin') {
            abort(403, 'Forbidden');
        }

        $pair = $this->mealBreakPairForOutPunch($outPunchId);
        if ($pair === null) {
            return 'This punch-out does not have a matching punch-in.';
        }

        if (!$pair['meal_break_eligible']) {
            return 'This shift does not qualify for an automatic meal break.';
        }

        $auditNote = trim(($punch['audit_note'] ?? '') . ' ' . ($waived
            ? 'Meal break waived by ' . $actor['full_name'] . '.'
            : 'Meal break restored by ' . $actor['full_name'] . '.'));

        $stmt = $this->db->prepare(
            'UPDATE punches
             SET meal_break_waived = :waived, audit_note = :audit_note, updated_by_user_id = :updated_by, updated_at = NOW()
             WHERE id = :id'
        );
        $stmt->execute([
            'id' => $outPunchId,
            'waived' => $waived ? 1 : 0,
            'audit_note' => $auditNote,
            'updated_by' => $actor['id'],
        ]);

        $this->logAudit('punch_meal_break_updated', (int) $actor['id'], 'punch', $outPunchId, [
            'meal_break_waived' => $waived,
        ]);

        return $waived ? 'Meal break removed for this shift.' : 'Meal break restored for this shift.';
    }

    public function submitMissedPunchRequest(array $actor, string $type, string $requestedAt, string $reason): int
    {
        $teamId = $this->db->prepare('SELECT team_id FROM team_users WHERE user_id = :id LIMIT 1');
        $teamId->execute(['id' => $actor['id']]);
        $resolvedTeamId = (int) ($teamId->fetchColumn() ?: 0);

        $stmt = $this->db->prepare(
            'INSERT INTO missed_punch_requests
             (user_id, team_id, requested_type, requested_at, reason, status, created_at, updated_at)
             VALUES
             (:user_id, :team_id, :requested_type, :requested_at, :reason, "pending", NOW(), NOW())'
        );
        $stmt->execute([
            'user_id' => $actor['id'],
            'team_id' => $resolvedTeamId,
            'requested_type' => $type,
            'requested_at' => $requestedAt,
            'reason' => $reason,
        ]);

        return (int) $this->db->lastInsertId();
    }

    public function requestQueue(array $actor): array
    {
        if ($actor['role'] === 'admin') {
            return $this->db->query(
                'SELECT r.*, u.full_name, t.name AS team_name, reviewer.full_name AS reviewer_name
                 FROM missed_punch_requests r
                 JOIN users u ON u.id = r.user_id
                 LEFT JOIN teams t ON t.id = r.team_id
                 LEFT JOIN users reviewer ON reviewer.id = r.reviewed_by_user_id
                 ORDER BY FIELD(r.status, "pending", "approved", "denied"), r.created_at DESC'
            )->fetchAll();
        }

        $teamIds = $this->users->managedTeamIds((int) $actor['id']);
        if (!$teamIds) {
            return [];
        }

        $placeholders = implode(',', array_fill(0, count($teamIds), '?'));
        $stmt = $this->db->prepare(
            "SELECT r.*, u.full_name, t.name AS team_name, reviewer.full_name AS reviewer_name
             FROM missed_punch_requests r
             JOIN users u ON u.id = r.user_id
             LEFT JOIN teams t ON t.id = r.team_id
             LEFT JOIN users reviewer ON reviewer.id = r.reviewed_by_user_id
             WHERE r.team_id IN ($placeholders)
             ORDER BY FIELD(r.status, 'pending', 'approved', 'denied'), r.created_at DESC"
        );
        $stmt->execute($teamIds);
        return $stmt->fetchAll();
    }

    public function reviewRequest(array $actor, int $requestId, string $decision, string $reviewNote): void
    {
        $stmt = $this->db->prepare('SELECT * FROM missed_punch_requests WHERE id = :id');
        $stmt->execute(['id' => $requestId]);
        $request = $stmt->fetch();
        if (!$request) {
            abort(404, 'Request not found');
        }

        if (!$this->users->canManageUser($actor, (int) $request['user_id']) && $actor['role'] !== 'admin') {
            abort(403, 'Forbidden');
        }

        $update = $this->db->prepare(
            'UPDATE missed_punch_requests
             SET status = :status, review_note = :review_note, reviewed_by_user_id = :reviewed_by, reviewed_at = NOW(), updated_at = NOW()
             WHERE id = :id'
        );
        $update->execute([
            'status' => $decision,
            'review_note' => $reviewNote,
            'reviewed_by' => $actor['id'],
            'id' => $requestId,
        ]);

        if ($decision === 'approved') {
            $this->createPunch($actor, (int) $request['user_id'], $request['requested_type'], $request['requested_at'], 'Approved missed punch request. ' . $reviewNote, true, true, null, (int) ($request['team_id'] ?? 0));
        }
    }

    private function logAudit(string $action, int $actorId, string $entityType, int $entityId, array $payload): void
    {
        $stmt = $this->db->prepare(
            'INSERT INTO audit_logs (actor_user_id, action, entity_type, entity_id, payload_json, created_at)
             VALUES (:actor_user_id, :action, :entity_type, :entity_id, :payload_json, NOW())'
        );
        $stmt->execute([
            'actor_user_id' => $actorId,
            'action' => $action,
            'entity_type' => $entityType,
            'entity_id' => $entityId,
            'payload_json' => json_encode($payload, JSON_THROW_ON_ERROR),
        ]);
    }

    private function mealBreakRuleForTeam(int $teamId): array
    {
        if ($teamId <= 0) {
            return [
                'hours_rounding' => 'none',
                'meal_break_deduct_hours' => 0.0,
                'meal_break_trigger_hours' => 0.0,
            ];
        }

        $stmt = $this->db->prepare(
            'SELECT hours_rounding, meal_break_deduct_hours, meal_break_trigger_hours
             FROM teams
             WHERE id = :team_id'
        );
        $stmt->execute(['team_id' => $teamId]);
        $rule = $stmt->fetch();

        return [
            'hours_rounding' => $rule['hours_rounding'] ?? 'none',
            'meal_break_deduct_hours' => isset($rule['meal_break_deduct_hours']) ? (float) $rule['meal_break_deduct_hours'] : 0.0,
            'meal_break_trigger_hours' => isset($rule['meal_break_trigger_hours']) ? (float) $rule['meal_break_trigger_hours'] : 0.0,
        ];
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

    private function mealBreakPairForOutPunch(int $outPunchId): ?array
    {
        $outPunch = $this->findPunch($outPunchId);
        if (!$outPunch || $outPunch['type'] !== 'out' || (int) $outPunch['is_deleted'] === 1) {
            return null;
        }

        $teamRule = $this->mealBreakRuleForTeam((int) ($outPunch['team_id'] ?? 0));
        $stmt = $this->db->prepare(
            'SELECT *
             FROM punches
             WHERE user_id = :user_id
               AND is_deleted = 0
               AND (
                    punched_at < :punched_at
                    OR (punched_at = :punched_at AND id <= :id)
               )
             ORDER BY punched_at ASC, id ASC'
        );
        $stmt->execute([
            'user_id' => $outPunch['user_id'],
            'punched_at' => $outPunch['punched_at'],
            'id' => $outPunchId,
        ]);

        $pendingIn = null;
        foreach ($stmt->fetchAll() as $punch) {
            if ($punch['type'] === 'in') {
                $pendingIn = $punch;
                continue;
            }

            if ($pendingIn === null) {
                continue;
            }

            if ((int) $punch['id'] === $outPunchId) {
                return $this->buildPayPeriodRow($pendingIn, $punch, $teamRule);
            }

            $pendingIn = null;
        }

        return null;
    }

    private function buildPayPeriodRow(?array $inPunch, ?array $outPunch): array
    {
        $teamId = (int) (($outPunch['team_id'] ?? 0) ?: ($inPunch['team_id'] ?? 0));
        $teamRule = $this->mealBreakRuleForTeam($teamId);
        $hoursValue = null;
        $mealBreakApplied = false;
        $mealBreakEligible = false;
        $mealBreakWaived = false;
        if ($inPunch && $outPunch) {
            $seconds = (new DateTimeImmutable($outPunch['punched_at']))->getTimestamp()
                - (new DateTimeImmutable($inPunch['punched_at']))->getTimestamp();
            if ($seconds > 0) {
                $rawHours = $seconds / 3600;
                $mealBreakEligible = (
                    $teamRule['meal_break_deduct_hours'] > 0
                    && $teamRule['meal_break_trigger_hours'] > 0
                    && $rawHours > $teamRule['meal_break_trigger_hours']
                );
                $mealBreakWaived = $mealBreakEligible && (bool) ($outPunch['meal_break_waived'] ?? false);
                if ($mealBreakEligible && !$mealBreakWaived) {
                    $mealBreakApplied = true;
                    $rawHours = max($rawHours - $teamRule['meal_break_deduct_hours'], 0.0);
                }
                $hoursValue = $this->applyHoursRounding($rawHours, (string) ($teamRule['hours_rounding'] ?? 'none'));
            }
        }

        return [
            'in_punch' => $inPunch,
            'out_punch' => $outPunch,
            'team_name' => $outPunch['team_name'] ?? $inPunch['team_name'] ?? 'Unassigned',
            'hours_value' => $hoursValue,
            'hours_display' => $hoursValue === null ? '-' : number_format($hoursValue, 2),
            'meal_break_eligible' => $mealBreakEligible,
            'meal_break_applied' => $mealBreakApplied,
            'meal_break_waived' => $mealBreakWaived,
            'meal_break_display' => ($inPunch && $outPunch) ? ($mealBreakApplied ? 'Applied' : 'Not applied') : '-',
            'meal_break_management_display' => !$inPunch || !$outPunch ? '-' : ($mealBreakApplied ? 'Applied' : ($mealBreakWaived ? 'Waived' : 'Not eligible')),
        ];
    }
}
