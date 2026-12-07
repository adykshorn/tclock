<?php

declare(strict_types=1);

namespace App\Services;

use DateTimeImmutable;
use PDO;

final class TenantRequestService
{
    public function __construct(
        private PDO $db,
        private TenantPunchService $punches,
        private TenantTeamService $teams,
    )
    {
    }

    public function ensureTables(): void
    {
        $stmt = $this->db->query("SHOW COLUMNS FROM missed_punch_requests LIKE 'approved_punch_id'");
        if ($stmt && $stmt->fetch()) {
            return;
        }

        $this->db->exec(
            'ALTER TABLE missed_punch_requests
             ADD COLUMN approved_punch_id INT UNSIGNED NULL
             AFTER requested_at'
        );
    }

    public function submit(array $actor, string $type, string $requestedAt, string $reason, ?int $teamId = null): int
    {
        $userTeamIds = $this->teams->teamIdsForUser((int) $actor['tenant_id'], (int) $actor['id']);
        if ($userTeamIds === []) {
            abort(422, 'You must be assigned to a team before submitting a missed punch request.');
        }

        $resolvedTeamId = $teamId !== null ? (int) $teamId : 0;
        if ($resolvedTeamId <= 0) {
            if (count($userTeamIds) === 1) {
                $resolvedTeamId = $userTeamIds[0];
            } else {
                abort(422, 'Please select the team for this missed punch request.');
            }
        }

        if (!in_array($resolvedTeamId, $userTeamIds, true)) {
            abort(422, 'The selected team is not assigned to your account.');
        }

        $stmt = $this->db->prepare(
            'INSERT INTO missed_punch_requests (
                tenant_id, tenant_user_id, tenant_team_id, requested_type, requested_at, reason, status, created_at, updated_at
             ) VALUES (
                :tenant_id, :tenant_user_id, :tenant_team_id, :requested_type, :requested_at, :reason, :status, NOW(), NOW()
             )'
        );
        $stmt->execute([
            'tenant_id' => (int) $actor['tenant_id'],
            'tenant_user_id' => (int) $actor['id'],
            'tenant_team_id' => $resolvedTeamId,
            'requested_type' => $type,
            'requested_at' => $requestedAt,
            'reason' => $reason,
            'status' => 'pending',
        ]);

        return (int) $this->db->lastInsertId();
    }

    public function queue(int $tenantId, ?array $teamIds = null): array
    {
        $sql = 'SELECT r.*, u.full_name, t.name AS team_name
                FROM missed_punch_requests r
                JOIN tenant_users u ON u.id = r.tenant_user_id
                LEFT JOIN tenant_teams t ON t.id = r.tenant_team_id
                WHERE r.tenant_id = :tenant_id';
        $params = ['tenant_id' => $tenantId];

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

            $sql .= ' AND r.tenant_team_id IN (' . implode(',', $placeholders) . ')';
        }

        $sql .= ' ORDER BY r.created_at DESC';
        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    public function pendingForUser(int $tenantId, int $userId, int $limit = 10): array
    {
        $stmt = $this->db->prepare(
            'SELECT r.*, t.name AS team_name
             FROM missed_punch_requests r
             LEFT JOIN tenant_teams t ON t.id = r.tenant_team_id
             WHERE r.tenant_id = :tenant_id
               AND r.tenant_user_id = :user_id
               AND r.status = :status
             ORDER BY r.requested_at DESC, r.id DESC
             LIMIT ' . max(1, (int) $limit)
        );
        $stmt->execute([
            'tenant_id' => $tenantId,
            'user_id' => $userId,
            'status' => 'pending',
        ]);

        return $stmt->fetchAll();
    }

    public function review(array $actor, int $requestId, string $decision, string $reviewNote, ?string $requestedAt = null): string
    {
        $stmt = $this->db->prepare(
            'SELECT * FROM missed_punch_requests WHERE tenant_id = :tenant_id AND id = :id'
        );
        $stmt->execute([
            'tenant_id' => (int) $actor['tenant_id'],
            'id' => $requestId,
        ]);
        $request = $stmt->fetch();
        if (!$request) {
            return 'Missed punch request not found.';
        }

        if (($actor['role'] ?? '') === 'manager') {
            $managedTeamIds = $this->teams->managedTeamIdsForUser((int) $actor['tenant_id'], (int) $actor['id']);
            if (!in_array((int) ($request['tenant_team_id'] ?? 0), $managedTeamIds, true)) {
                return 'Missed punch request not found.';
            }
        }

        $currentStatus = (string) ($request['status'] ?? '');
        if (!in_array($currentStatus, ['pending', 'approved'], true)) {
            return 'This missed punch request can no longer be changed.';
        }

        $normalizedDecision = $decision === 'approved' ? 'approved' : 'denied';
        $resolvedRequestedAt = $this->normalizeRequestedAt(
            $requestedAt,
            (string) $request['requested_at']
        );
        $requestLabel = 'Missed punch request #' . $requestId;
        $approvedPunchId = 0;

        $this->db->beginTransaction();
        try {
            if ($normalizedDecision === 'approved') {
                if ($currentStatus === 'approved') {
                    $approvedPunchId = $this->resolveApprovedPunchId($request);
                    if ($approvedPunchId > 0) {
                        $this->punches->updateApprovedMissedPunch(
                            $actor,
                            $approvedPunchId,
                            $resolvedRequestedAt,
                            $reviewNote,
                            $requestLabel . ' edited by ' . $actor['full_name'] . '. ' . $reviewNote
                        );
                    } else {
                        $approvedPunchId = $this->punches->createMissedPunchApproval(
                            (int) $request['tenant_id'],
                            (int) $request['tenant_user_id'],
                            (string) $request['requested_type'],
                            $resolvedRequestedAt,
                            $reviewNote,
                            (int) $actor['id'],
                            $request['tenant_team_id'] !== null ? (int) $request['tenant_team_id'] : null,
                            $requestLabel . ' recreated by ' . $actor['full_name'] . '. ' . $reviewNote
                        );
                    }
                } else {
                    $approvedPunchId = $this->punches->createMissedPunchApproval(
                        (int) $request['tenant_id'],
                        (int) $request['tenant_user_id'],
                        (string) $request['requested_type'],
                        $resolvedRequestedAt,
                        $reviewNote,
                        (int) $actor['id'],
                        $request['tenant_team_id'] !== null ? (int) $request['tenant_team_id'] : null,
                        $requestLabel . ' approved by ' . $actor['full_name'] . '. ' . $reviewNote
                    );
                }
            } elseif ($currentStatus === 'approved') {
                $approvedPunchId = $this->resolveApprovedPunchId($request);
                if ($approvedPunchId > 0) {
                    $this->punches->denyApprovedMissedPunch(
                        $actor,
                        $approvedPunchId,
                        $requestLabel . ' denied by ' . $actor['full_name'] . '. ' . $reviewNote
                    );
                }
            }

            $update = $this->db->prepare(
                'UPDATE missed_punch_requests
                 SET requested_at = :requested_at,
                     approved_punch_id = :approved_punch_id,
                     status = :status,
                     review_note = :review_note,
                     reviewed_by_user_id = :reviewed_by,
                     reviewed_at = NOW(),
                     updated_at = NOW()
                 WHERE id = :id'
            );
            $update->execute([
                'requested_at' => $normalizedDecision === 'approved' ? $resolvedRequestedAt : (string) $request['requested_at'],
                'approved_punch_id' => $normalizedDecision === 'approved' ? ($approvedPunchId > 0 ? $approvedPunchId : null) : null,
                'status' => $normalizedDecision,
                'review_note' => $reviewNote,
                'reviewed_by' => (int) $actor['id'],
                'id' => $requestId,
            ]);

            $this->db->commit();
        } catch (\Throwable $exception) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $exception;
        }

        if ($currentStatus === 'approved' && $normalizedDecision === 'approved') {
            return 'Approved punch updated.';
        }

        if ($currentStatus === 'approved' && $normalizedDecision === 'denied') {
            return 'Approved punch denied.';
        }

        return $normalizedDecision === 'approved' ? 'Request approved.' : 'Request denied.';
    }

    private function normalizeRequestedAt(?string $requestedAt, string $fallback): string
    {
        $value = trim((string) $requestedAt);
        if ($value === '') {
            $value = $fallback;
        }

        try {
            return (new DateTimeImmutable($value))->format('Y-m-d H:i:s');
        } catch (\Throwable) {
            return (new DateTimeImmutable($fallback))->format('Y-m-d H:i:s');
        }
    }

    private function resolveApprovedPunchId(array $request): int
    {
        $linkedPunchId = (int) ($request['approved_punch_id'] ?? 0);
        if ($linkedPunchId > 0) {
            $linkedPunch = $this->punches->findPunch((int) $request['tenant_id'], $linkedPunchId);
            if ($linkedPunch && (int) ($linkedPunch['is_deleted'] ?? 0) === 0) {
                return $linkedPunchId;
            }
        }

        $stmt = $this->db->prepare(
            'SELECT id
             FROM punches
             WHERE tenant_id = :tenant_id
               AND tenant_user_id = :tenant_user_id
               AND type = :type
               AND punched_at = :punched_at
               AND is_manual = 1
               AND is_deleted = 0
             ORDER BY id DESC
             LIMIT 1'
        );
        $stmt->execute([
            'tenant_id' => (int) $request['tenant_id'],
            'tenant_user_id' => (int) $request['tenant_user_id'],
            'type' => (string) $request['requested_type'],
            'punched_at' => (string) $request['requested_at'],
        ]);

        return (int) ($stmt->fetchColumn() ?: 0);
    }
}
