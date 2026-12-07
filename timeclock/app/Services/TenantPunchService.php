<?php

declare(strict_types=1);

namespace App\Services;

use PDO;

final class TenantPunchService
{
    public function __construct(private PDO $db)
    {
    }

    public function latestPunch(int $tenantId, int $userId): ?array
    {
        $stmt = $this->db->prepare(
            'SELECT p.*, t.name AS team_name
             FROM punches p
             LEFT JOIN tenant_teams t ON t.id = p.tenant_team_id
             WHERE p.tenant_id = :tenant_id
               AND p.tenant_user_id = :user_id
               AND p.is_deleted = 0
             ORDER BY p.punched_at DESC, p.id DESC
             LIMIT 1'
        );
        $stmt->execute([
            'tenant_id' => $tenantId,
            'user_id' => $userId,
        ]);
        return $stmt->fetch() ?: null;
    }

    public function recentForUser(int $tenantId, int $userId, int $limit = 20): array
    {
        $stmt = $this->db->prepare(
            'SELECT p.*, t.name AS team_name
             FROM punches p
             LEFT JOIN tenant_teams t ON t.id = p.tenant_team_id
             WHERE p.tenant_id = :tenant_id
               AND p.tenant_user_id = :user_id
               AND p.is_deleted = 0
             ORDER BY p.punched_at DESC, p.id DESC
             LIMIT ' . max(1, (int) $limit)
        );
        $stmt->execute([
            'tenant_id' => $tenantId,
            'user_id' => $userId,
        ]);
        return $stmt->fetchAll();
    }

    public function allPunchesForUser(int $tenantId, int $userId, string $start, string $end): array
    {
        return $this->allPunchesForUserInTeams($tenantId, $userId, $start, $end, null);
    }

    public function allPunchesForUserInTeams(int $tenantId, int $userId, string $start, string $end, ?array $teamIds): array
    {
        $sql = 'SELECT p.*, t.name AS team_name, actor.full_name AS actor_name
                FROM punches p
                LEFT JOIN tenant_teams t ON t.id = p.tenant_team_id
                LEFT JOIN tenant_users actor ON actor.id = p.updated_by_user_id
                WHERE p.tenant_id = :tenant_id
                  AND p.tenant_user_id = :user_id
                  AND p.punched_at BETWEEN :start AND :end';

        $params = [
            'tenant_id' => $tenantId,
            'user_id' => $userId,
            'start' => $start,
            'end' => $end,
        ];

        if ($teamIds !== null) {
            if ($teamIds === []) {
                return [];
            }

            $placeholders = [];
            foreach (array_values($teamIds) as $index => $teamId) {
                $key = ':team_id_' . $index;
                $placeholders[] = $key;
                $params['team_id_' . $index] = (int) $teamId;
            }

            $sql .= ' AND p.tenant_team_id IN (' . implode(',', $placeholders) . ')';
        }

        $sql .= ' ORDER BY p.punched_at DESC, p.id DESC';
        $stmt = $this->db->prepare(
            $sql
        );
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    public function findPunch(int $tenantId, int $punchId): ?array
    {
        $stmt = $this->db->prepare(
            'SELECT p.*, t.name AS team_name
             FROM punches p
             LEFT JOIN tenant_teams t ON t.id = p.tenant_team_id
             WHERE p.tenant_id = :tenant_id AND p.id = :id
             LIMIT 1'
        );
        $stmt->execute([
            'tenant_id' => $tenantId,
            'id' => $punchId,
        ]);

        return $stmt->fetch() ?: null;
    }

    public function currentlyPunchedInUsers(int $tenantId, ?array $teamIds = null): array
    {
        if ($teamIds !== null && $teamIds === []) {
            return [];
        }

        if ($teamIds === null) {
            $usersStmt = $this->db->prepare(
                "SELECT id, full_name, username
                 FROM tenant_users
                 WHERE tenant_id = :tenant_id
                   AND is_active = 1
                   AND (role IN ('user', 'self_managed') OR can_self_punch = 1)
                 ORDER BY full_name"
            );
            $usersStmt->execute(['tenant_id' => $tenantId]);
        } else {
            $placeholders = implode(',', array_fill(0, count($teamIds), '?'));
            $usersStmt = $this->db->prepare(
                "SELECT DISTINCT u.id, u.full_name, u.username
                 FROM tenant_users u
                 JOIN tenant_team_users tu ON tu.tenant_user_id = u.id
                 WHERE u.tenant_id = ?
                   AND u.is_active = 1
                   AND (u.role IN ('user', 'self_managed') OR u.can_self_punch = 1)
                   AND tu.tenant_team_id IN ($placeholders)
                 ORDER BY u.full_name"
            );
            $usersStmt->execute(array_merge([$tenantId], array_map('intval', $teamIds)));
        }
        $users = $usersStmt->fetchAll();

        $results = [];
        foreach ($users as $user) {
            $latest = $this->latestPunch($tenantId, (int) $user['id']);
            if (!$latest || $latest['type'] !== 'in') {
                continue;
            }

            if ($teamIds !== null && !in_array((int) ($latest['tenant_team_id'] ?? 0), $teamIds, true)) {
                continue;
            }

            $results[] = [
                'user_id' => (int) $user['id'],
                'full_name' => $user['full_name'],
                'username' => $user['username'],
                'team_name' => $latest['team_name'] ?: 'Unassigned',
                'punched_at' => $latest['punched_at'],
            ];
        }

        return $results;
    }

    public function createPunch(array $actor, string $type, ?int $teamId = null, bool $override = false): ?string
    {
        $tenantId = (int) $actor['tenant_id'];
        $userId = (int) $actor['id'];
        $latest = $this->latestPunch($tenantId, $userId);
        $punchedAt = current_datetime_for_timezone((string) ($actor['app_timezone'] ?? 'UTC'));

        if ($latest && $latest['type'] === $type && !$override) {
            return sprintf('You are already punched %s.', $type === 'in' ? 'in' : 'out');
        }

        if ($type === 'in' && (!$teamId || !$this->userHasTeam($tenantId, $userId, $teamId))) {
            return 'A valid team must be selected for punch-in.';
        }

        if ($type === 'out') {
            $teamId = $teamId ?: (int) ($latest['tenant_team_id'] ?? 0);
            if ($teamId <= 0) {
                return 'A valid team is required for punch-out.';
            }
        }

        $stmt = $this->db->prepare(
            'INSERT INTO punches (
                tenant_id, tenant_user_id, tenant_team_id, type, punched_at, note, audit_note, source_ip,
                meal_break_waived, created_by_user_id, updated_by_user_id, is_manual, is_deleted, created_at, updated_at
             ) VALUES (
                :tenant_id, :tenant_user_id, :tenant_team_id, :type, :punched_at, :note, :audit_note, :source_ip,
                0, :created_by, :updated_by, 0, 0, NOW(), NOW()
             )'
        );
        $stmt->execute([
            'tenant_id' => $tenantId,
            'tenant_user_id' => $userId,
            'tenant_team_id' => $teamId,
            'type' => $type,
            'punched_at' => $punchedAt,
            'note' => '',
            'audit_note' => $override ? 'Override selected by employee.' : '',
            'source_ip' => request_ip(),
            'created_by' => $userId,
            'updated_by' => $userId,
        ]);

        return null;
    }

    public function createManualPunch(array $actor, int $targetUserId, int $teamId, string $type, string $punchedAt, string $note): ?string
    {
        $tenantId = (int) $actor['tenant_id'];
        if (!$this->userHasTeam($tenantId, $targetUserId, $teamId)) {
            return 'The selected employee is not assigned to that team.';
        }

        $stmt = $this->db->prepare(
            'INSERT INTO punches (
                tenant_id, tenant_user_id, tenant_team_id, type, punched_at, note, audit_note, source_ip,
                meal_break_waived, created_by_user_id, updated_by_user_id, is_manual, is_deleted, created_at, updated_at
             ) VALUES (
                :tenant_id, :tenant_user_id, :tenant_team_id, :type, :punched_at, :note, :audit_note, :source_ip,
                0, :created_by, :updated_by, 1, 0, NOW(), NOW()
             )'
        );
        $stmt->execute([
            'tenant_id' => $tenantId,
            'tenant_user_id' => $targetUserId,
            'tenant_team_id' => $teamId,
            'type' => $type,
            'punched_at' => $punchedAt,
            'note' => $note,
            'audit_note' => trim('Manual entry by ' . $actor['full_name'] . '. ' . $note),
            'source_ip' => request_ip(),
            'created_by' => (int) $actor['id'],
            'updated_by' => (int) $actor['id'],
        ]);

        return null;
    }

    public function deletePunch(array $actor, int $punchId, string $note): void
    {
        $stmt = $this->db->prepare(
            'UPDATE punches
             SET is_deleted = 1, deleted_at = NOW(), deleted_by_user_id = :actor_id, audit_note = :audit_note, updated_by_user_id = :actor_id, updated_at = NOW()
             WHERE tenant_id = :tenant_id AND id = :id'
        );
        $stmt->execute([
            'tenant_id' => (int) $actor['tenant_id'],
            'id' => $punchId,
            'actor_id' => (int) $actor['id'],
            'audit_note' => trim('Deleted by ' . $actor['full_name'] . '. ' . $note),
        ]);
    }

    public function updatePunch(array $actor, int $punchId, int $teamId, string $type, string $punchedAt, string $note): void
    {
        $existingPunch = $this->findPunch((int) $actor['tenant_id'], $punchId);
        if (!$existingPunch) {
            return;
        }

        if (!$this->userHasTeam((int) $actor['tenant_id'], (int) $existingPunch['tenant_user_id'], $teamId)) {
            abort(422, 'The selected employee is not assigned to that team.');
        }

        $stmt = $this->db->prepare(
            'UPDATE punches
             SET tenant_team_id = :team_id,
                 type = :type,
                 punched_at = :punched_at,
                 note = :note,
                 audit_note = :audit_note,
                 updated_by_user_id = :updated_by,
                 is_manual = 1,
                 updated_at = NOW()
             WHERE tenant_id = :tenant_id AND id = :id'
        );
        $stmt->execute([
            'tenant_id' => (int) $actor['tenant_id'],
            'id' => $punchId,
            'team_id' => $teamId,
            'type' => $type,
            'punched_at' => $punchedAt,
            'note' => $note,
            'audit_note' => trim($note . ' Edited by ' . $actor['full_name'] . '.'),
            'updated_by' => (int) $actor['id'],
        ]);
    }

    public function toggleMealBreakOverride(array $actor, int $outPunchId, bool $waived): string
    {
        $punch = $this->findPunch((int) $actor['tenant_id'], $outPunchId);
        if (!$punch || $punch['type'] !== 'out') {
            return 'Meal break overrides can only be applied to punch-out records.';
        }

        $status = $this->mealBreakStatusForPunch((int) $actor['tenant_id'], $outPunchId);
        if ($status === null) {
            return 'This punch-out does not have a matching punch-in.';
        }

        if (!(bool) $status['eligible']) {
            return 'This shift does not qualify for an automatic meal break.';
        }

        $stmt = $this->db->prepare(
            'UPDATE punches
             SET meal_break_waived = :waived,
                 audit_note = :audit_note,
                 updated_by_user_id = :updated_by,
                 updated_at = NOW()
             WHERE tenant_id = :tenant_id AND id = :id'
        );
        $stmt->execute([
            'tenant_id' => (int) $actor['tenant_id'],
            'id' => $outPunchId,
            'waived' => $waived ? 1 : 0,
            'audit_note' => trim(($punch['audit_note'] ?? '') . ' ' . ($waived
                ? 'Meal break waived by ' . $actor['full_name'] . '.'
                : 'Meal break restored by ' . $actor['full_name'] . '.')),
            'updated_by' => (int) $actor['id'],
        ]);

        return $waived ? 'Meal break removed for this shift.' : 'Meal break restored for this shift.';
    }

    public function mealBreakStatusesForPunches(int $tenantId, array $punches): array
    {
        $statuses = [];
        foreach ($punches as $punch) {
            if (($punch['type'] ?? '') !== 'out') {
                continue;
            }

            $statuses[(int) $punch['id']] = $this->mealBreakStatusForPunch($tenantId, (int) $punch['id']);
        }

        return $statuses;
    }

    public function createMissedPunchApproval(
        int $tenantId,
        int $userId,
        string $type,
        string $punchedAt,
        string $note,
        int $reviewerId,
        ?int $teamId = null,
        ?string $auditNote = null
    ): int
    {
        $stmt = $this->db->prepare(
            'INSERT INTO punches (
                tenant_id, tenant_user_id, tenant_team_id, type, punched_at, note, audit_note, source_ip,
                meal_break_waived, created_by_user_id, updated_by_user_id, is_manual, is_deleted, created_at, updated_at
             ) VALUES (
                :tenant_id, :tenant_user_id, :tenant_team_id, :type, :punched_at, :note, :audit_note, :source_ip,
                0, :created_by, :updated_by, 1, 0, NOW(), NOW()
             )'
        );
        $resolvedTeamId = (int) ($teamId ?? 0);
        if ($resolvedTeamId > 0 && !$this->userHasTeam($tenantId, $userId, $resolvedTeamId)) {
            $resolvedTeamId = 0;
        }

        if ($resolvedTeamId <= 0) {
            $latest = $this->latestPunch($tenantId, $userId);
            $resolvedTeamId = (int) ($latest['tenant_team_id'] ?? 0);
        }
        if ($resolvedTeamId <= 0) {
            $resolvedTeamId = $this->firstAssignedTeamId($tenantId, $userId);
        }
        $stmt->execute([
            'tenant_id' => $tenantId,
            'tenant_user_id' => $userId,
            'tenant_team_id' => $resolvedTeamId > 0 ? $resolvedTeamId : null,
            'type' => $type,
            'punched_at' => $punchedAt,
            'note' => $note,
            'audit_note' => trim((string) ($auditNote ?? 'Missed punch request approved.')),
            'source_ip' => null,
            'created_by' => $reviewerId,
            'updated_by' => $reviewerId,
        ]);

        return (int) $this->db->lastInsertId();
    }

    public function updateApprovedMissedPunch(array $actor, int $punchId, string $punchedAt, string $note, string $auditNote): void
    {
        $stmt = $this->db->prepare(
            'UPDATE punches
             SET punched_at = :punched_at,
                 note = :note,
                 audit_note = :audit_note,
                 updated_by_user_id = :updated_by,
                 is_manual = 1,
                 updated_at = NOW()
             WHERE tenant_id = :tenant_id
               AND id = :id
               AND is_deleted = 0'
        );
        $stmt->execute([
            'tenant_id' => (int) $actor['tenant_id'],
            'id' => $punchId,
            'punched_at' => $punchedAt,
            'note' => $note,
            'audit_note' => trim($auditNote),
            'updated_by' => (int) $actor['id'],
        ]);
    }

    public function denyApprovedMissedPunch(array $actor, int $punchId, string $auditNote): void
    {
        $stmt = $this->db->prepare(
            'UPDATE punches
             SET is_deleted = 1,
                 deleted_at = NOW(),
                 deleted_by_user_id = :actor_id,
                 updated_by_user_id = :actor_id,
                 audit_note = :audit_note,
                 updated_at = NOW()
             WHERE tenant_id = :tenant_id
               AND id = :id
               AND is_deleted = 0'
        );
        $stmt->execute([
            'tenant_id' => (int) $actor['tenant_id'],
            'id' => $punchId,
            'actor_id' => (int) $actor['id'],
            'audit_note' => trim($auditNote),
        ]);
    }

    private function firstAssignedTeamId(int $tenantId, int $userId): int
    {
        $stmt = $this->db->prepare(
            'SELECT t.id
             FROM tenant_team_users tu
             JOIN tenant_teams t ON t.id = tu.tenant_team_id
             WHERE tu.tenant_user_id = :user_id AND t.tenant_id = :tenant_id
             ORDER BY t.name, t.id
             LIMIT 1'
        );
        $stmt->execute([
            'tenant_id' => $tenantId,
            'user_id' => $userId,
        ]);

        return (int) ($stmt->fetchColumn() ?: 0);
    }

    private function mealBreakStatusForPunch(int $tenantId, int $outPunchId): ?array
    {
        $outPunch = $this->findPunch($tenantId, $outPunchId);
        if (!$outPunch || $outPunch['type'] !== 'out' || (int) $outPunch['is_deleted'] === 1) {
            return null;
        }

        $stmt = $this->db->prepare(
            'SELECT p.*, t.name AS team_name
             FROM punches p
             LEFT JOIN tenant_teams t ON t.id = p.tenant_team_id
             WHERE p.tenant_id = :tenant_id
               AND p.tenant_user_id = :user_id
               AND p.is_deleted = 0
               AND p.punched_at <= :punched_at
             ORDER BY p.punched_at, p.id'
        );
        $stmt->execute([
            'tenant_id' => $tenantId,
            'user_id' => (int) $outPunch['tenant_user_id'],
            'punched_at' => $outPunch['punched_at'],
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
                return $this->buildMealBreakStatus($pendingIn, $punch);
            }

            $pendingIn = null;
        }

        return null;
    }

    private function buildMealBreakStatus(array $inPunch, array $outPunch): array
    {
        $teamRule = $this->mealBreakRuleForTeam((int) (($outPunch['tenant_team_id'] ?? 0) ?: ($inPunch['tenant_team_id'] ?? 0)));
        $seconds = (new \DateTimeImmutable($outPunch['punched_at']))->getTimestamp()
            - (new \DateTimeImmutable($inPunch['punched_at']))->getTimestamp();

        $eligible = false;
        $applied = false;
        $waived = false;

        if ($seconds > 0) {
            $rawHours = $seconds / 3600;
            $eligible = $teamRule['meal_break_deduct_hours'] > 0
                && $teamRule['meal_break_trigger_hours'] > 0
                && $rawHours > $teamRule['meal_break_trigger_hours'];
            $waived = $eligible && (bool) ($outPunch['meal_break_waived'] ?? false);
            $applied = $eligible && !$waived;
        }

        return [
            'eligible' => $eligible,
            'applied' => $applied,
            'waived' => $waived,
            'display' => $applied ? 'Applied' : ($waived ? 'Removed' : 'Not eligible'),
        ];
    }

    private function mealBreakRuleForTeam(int $teamId): array
    {
        if ($teamId <= 0) {
            return [
                'meal_break_deduct_hours' => 0.0,
                'meal_break_trigger_hours' => 0.0,
            ];
        }

        $stmt = $this->db->prepare(
            'SELECT meal_break_deduct_hours, meal_break_trigger_hours
             FROM tenant_teams
             WHERE id = :id
             LIMIT 1'
        );
        $stmt->execute(['id' => $teamId]);
        $row = $stmt->fetch();

        return [
            'meal_break_deduct_hours' => isset($row['meal_break_deduct_hours']) ? (float) $row['meal_break_deduct_hours'] : 0.0,
            'meal_break_trigger_hours' => isset($row['meal_break_trigger_hours']) ? (float) $row['meal_break_trigger_hours'] : 0.0,
        ];
    }

    private function userHasTeam(int $tenantId, int $userId, int $teamId): bool
    {
        $stmt = $this->db->prepare(
            'SELECT COUNT(*)
             FROM tenant_team_users tu
             JOIN tenant_teams t ON t.id = tu.tenant_team_id
             WHERE t.tenant_id = :tenant_id
               AND tu.tenant_user_id = :user_id
               AND tu.tenant_team_id = :team_id'
        );
        $stmt->execute([
            'tenant_id' => $tenantId,
            'user_id' => $userId,
            'team_id' => $teamId,
        ]);
        return (int) $stmt->fetchColumn() > 0;
    }
}
