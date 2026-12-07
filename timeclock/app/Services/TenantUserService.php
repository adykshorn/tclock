<?php

declare(strict_types=1);

namespace App\Services;

use PDO;

final class TenantUserService
{
    private const EMPLOYEE_ROLES = ['user', 'self_managed'];

    public function __construct(private PDO $db, private TenantTeamService $teams)
    {
    }

    public function ensureRoleEnumSupportsSelfManaged(): void
    {
        $stmt = $this->db->query("SHOW COLUMNS FROM tenant_users LIKE 'role'");
        $column = $stmt ? $stmt->fetch() : null;
        if ($column && str_contains((string) ($column['Type'] ?? ''), "'self_managed'")) {
            return;
        }

        $this->db->exec(
            "ALTER TABLE tenant_users
             MODIFY COLUMN role ENUM('admin', 'manager', 'user', 'self_managed') NOT NULL DEFAULT 'user'"
        );
    }

    public function ensureSelfPunchCapabilityColumn(): void
    {
        $stmt = $this->db->query("SHOW COLUMNS FROM tenant_users LIKE 'can_self_punch'");
        if ($stmt && $stmt->fetch()) {
            $this->db->exec("UPDATE tenant_users SET can_self_punch = 1 WHERE role IN ('user', 'self_managed') AND can_self_punch = 0");
            return;
        }

        $this->db->exec(
            'ALTER TABLE tenant_users
             ADD COLUMN can_self_punch TINYINT(1) NOT NULL DEFAULT 0
             AFTER role'
        );
        $this->db->exec("UPDATE tenant_users SET can_self_punch = 1 WHERE role IN ('user', 'self_managed')");
    }

    public function ensureAdminIpBypassColumn(): void
    {
        $stmt = $this->db->query("SHOW COLUMNS FROM tenant_users LIKE 'can_bypass_ip_restriction'");
        if ($stmt && $stmt->fetch()) {
            return;
        }

        $this->db->exec(
            'ALTER TABLE tenant_users
             ADD COLUMN can_bypass_ip_restriction TINYINT(1) NOT NULL DEFAULT 0
             AFTER can_self_punch'
        );
    }

    public function ensurePaidTimeOffHoursPerDayColumn(): void
    {
        $stmt = $this->db->query("SHOW COLUMNS FROM tenant_users LIKE 'paid_time_off_hours_per_day'");
        if ($stmt && $stmt->fetch()) {
            return;
        }

        $this->db->exec(
            'ALTER TABLE tenant_users
             ADD COLUMN paid_time_off_hours_per_day DECIMAL(5,2) NULL
             AFTER can_bypass_ip_restriction'
        );
    }

    public function canSelfPunch(array $user): bool
    {
        return in_array((string) ($user['role'] ?? ''), self::EMPLOYEE_ROLES, true)
            || (int) ($user['can_self_punch'] ?? 0) === 1;
    }

    public function canBypassIpRestriction(array $user): bool
    {
        return (string) ($user['role'] ?? '') === 'admin'
            && (int) ($user['can_bypass_ip_restriction'] ?? 0) === 1;
    }

    public function allForTenant(int $tenantId): array
    {
        $stmt = $this->db->prepare(
            'SELECT u.id, u.full_name, u.username, u.email, u.role, u.is_active, u.last_login_at, u.created_at,
                GROUP_CONCAT(DISTINCT t.name ORDER BY t.name SEPARATOR ", ") AS teams
             FROM tenant_users
             u
             LEFT JOIN tenant_team_users tu ON tu.tenant_user_id = u.id
             LEFT JOIN tenant_teams t ON t.id = tu.tenant_team_id
             WHERE u.tenant_id = :tenant_id
             GROUP BY u.id
             ORDER BY u.full_name, u.username'
        );
        $stmt->execute(['tenant_id' => $tenantId]);
        return $stmt->fetchAll();
    }

    public function activeLoginOptions(int $tenantId): array
    {
        $stmt = $this->db->prepare(
            'SELECT id, full_name, username
             FROM tenant_users
             WHERE tenant_id = :tenant_id AND is_active = 1
             ORDER BY full_name, username'
        );
        $stmt->execute(['tenant_id' => $tenantId]);
        $users = $stmt->fetchAll();

        $nameCounts = [];
        foreach ($users as $user) {
            $name = strtolower(trim((string) $user['full_name']));
            if ($name === '') {
                continue;
            }
            $nameCounts[$name] = ($nameCounts[$name] ?? 0) + 1;
        }

        foreach ($users as &$user) {
            $fullName = trim((string) $user['full_name']);
            $key = strtolower($fullName);
            $user['login_label'] = ($nameCounts[$key] ?? 0) > 1
                ? $fullName . ' (' . $user['username'] . ')'
                : $fullName;
        }
        unset($user);

        return $users;
    }

    public function find(int $tenantId, int $userId): ?array
    {
        $stmt = $this->db->prepare(
            'SELECT *
             FROM tenant_users
             WHERE tenant_id = :tenant_id AND id = :id
             LIMIT 1'
        );
        $stmt->execute([
            'tenant_id' => $tenantId,
            'id' => $userId,
        ]);
        return $stmt->fetch() ?: null;
    }

    public function allForManagedTeams(int $tenantId, array $teamIds): array
    {
        if ($teamIds === []) {
            return [];
        }

        $placeholders = implode(',', array_fill(0, count($teamIds), '?'));
        $stmt = $this->db->prepare(
            "SELECT u.id, u.full_name, u.username, u.email, u.role, u.is_active, u.last_login_at, u.created_at,
                GROUP_CONCAT(DISTINCT t.name ORDER BY t.name SEPARATOR ', ') AS teams
             FROM tenant_users u
             JOIN tenant_team_users tu ON tu.tenant_user_id = u.id
             JOIN tenant_teams t ON t.id = tu.tenant_team_id
             WHERE u.tenant_id = ?
               AND u.role IN ('user', 'self_managed')
               AND tu.tenant_team_id IN ($placeholders)
             GROUP BY u.id
             ORDER BY u.full_name, u.username"
        );
        $stmt->execute(array_merge([$tenantId], array_map('intval', $teamIds)));

        return $stmt->fetchAll();
    }

    public function save(array $actor, array $data): int
    {
        $tenantId = (int) $actor['tenant_id'];
        $userId = (int) ($data['user_id'] ?? 0);
        $fullName = trim((string) ($data['full_name'] ?? ''));
        $username = trim((string) ($data['username'] ?? ''));
        $email = trim((string) ($data['email'] ?? ''));
        $role = (string) ($data['role'] ?? 'user');
        $isActive = isset($data['is_active']) ? 1 : 0;
        $canSelfPunch = $this->normalizeSelfPunchValue($role, $data);
        $canBypassIpRestriction = $this->normalizeIpBypassValue($role, $data);
        $paidTimeOffHoursPerDay = $this->normalizePaidTimeOffHoursPerDay($data);
        $teamIds = array_values(array_unique(array_map('intval', $data['team_ids'] ?? [])));

        if ($fullName === '' || $username === '') {
            abort(422, 'Full name and username are required.');
        }

        if (!in_array($role, ['admin', 'manager', 'user', 'self_managed'], true)) {
            abort(422, 'Invalid role.');
        }

        if ($userId > 0) {
            $existing = $this->find($tenantId, $userId);
            if (!$existing) {
                abort(404, 'User not found.');
            }

            $this->db->beginTransaction();
            try {
                $stmt = $this->db->prepare(
                    'UPDATE tenant_users
                    SET full_name = :full_name,
                         username = :username,
                         email = :email,
                         role = :role,
                         can_self_punch = :can_self_punch,
                         can_bypass_ip_restriction = :can_bypass_ip_restriction,
                         paid_time_off_hours_per_day = :paid_time_off_hours_per_day,
                         is_active = :is_active,
                         updated_at = NOW()
                     WHERE tenant_id = :tenant_id AND id = :id'
                );
                $stmt->execute([
                    'tenant_id' => $tenantId,
                    'id' => $userId,
                    'full_name' => $fullName,
                    'username' => $username,
                    'email' => $email !== '' ? $email : null,
                    'role' => $role,
                    'can_self_punch' => $canSelfPunch,
                    'can_bypass_ip_restriction' => $canBypassIpRestriction,
                    'paid_time_off_hours_per_day' => $paidTimeOffHoursPerDay,
                    'is_active' => $isActive,
                ]);

                $this->teams->syncUserTeams($tenantId, $userId, $teamIds);
                $this->syncManagerAssignments($tenantId, $userId, $role);
                $this->db->commit();
            } catch (\Throwable $exception) {
                if ($this->db->inTransaction()) {
                    $this->db->rollBack();
                }
                throw $exception;
            }

            return $userId;
        }

        $password = (string) ($data['password'] ?? '');
        if ($password === '') {
            abort(422, 'An initial password is required for new users.');
        }

        $this->db->beginTransaction();
        try {
            $stmt = $this->db->prepare(
                'INSERT INTO tenant_users (
                    tenant_id, full_name, username, email, password_hash, role, can_self_punch, can_bypass_ip_restriction, paid_time_off_hours_per_day, is_active, created_at, updated_at
                 ) VALUES (
                    :tenant_id, :full_name, :username, :email, :password_hash, :role, :can_self_punch, :can_bypass_ip_restriction, :paid_time_off_hours_per_day, :is_active, NOW(), NOW()
                 )'
            );
            $stmt->execute([
                'tenant_id' => $tenantId,
                'full_name' => $fullName,
                'username' => $username,
                'email' => $email !== '' ? $email : null,
                'password_hash' => password_hash($password, PASSWORD_DEFAULT),
                'role' => $role,
                'can_self_punch' => $canSelfPunch,
                'can_bypass_ip_restriction' => $canBypassIpRestriction,
                'paid_time_off_hours_per_day' => $paidTimeOffHoursPerDay,
                'is_active' => $isActive,
            ]);

            $userId = (int) $this->db->lastInsertId();
            $this->teams->syncUserTeams($tenantId, $userId, $teamIds);
            $this->syncManagerAssignments($tenantId, $userId, $role);
            $this->db->commit();
        } catch (\Throwable $exception) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $exception;
        }

        return $userId;
    }

    public function saveForManager(array $actor, array $data, array $managedTeamIds): int
    {
        $tenantId = (int) $actor['tenant_id'];
        $userId = (int) ($data['user_id'] ?? 0);
        $fullName = trim((string) ($data['full_name'] ?? ''));
        $username = trim((string) ($data['username'] ?? ''));
        $email = trim((string) ($data['email'] ?? ''));
        $isActive = isset($data['is_active']) ? 1 : 0;
        $paidTimeOffHoursPerDay = $this->normalizePaidTimeOffHoursPerDay($data);
        $teamIds = array_values(array_unique(array_map('intval', $data['team_ids'] ?? [])));
        $managedTeamIds = array_values(array_unique(array_map('intval', $managedTeamIds)));

        if ($managedTeamIds === []) {
            abort(403, 'You are not assigned to manage any teams.');
        }

        if ($fullName === '' || $username === '') {
            abort(422, 'Full name and username are required.');
        }

        if ($teamIds === []) {
            abort(422, 'At least one team is required.');
        }

        foreach ($teamIds as $teamId) {
            if (!in_array($teamId, $managedTeamIds, true)) {
                abort(403, 'Managers can only assign users to their own teams.');
            }
        }

        if ($userId > 0) {
            $existing = $this->find($tenantId, $userId);
            if (!$existing || !in_array((string) $existing['role'], self::EMPLOYEE_ROLES, true)) {
                abort(404, 'User not found.');
            }

            $existingManagedTeams = $this->teams->userTeamIdsWithinList($tenantId, $userId, $managedTeamIds);
            if ($existingManagedTeams === []) {
                abort(403, 'Managers can only edit users on their teams.');
            }

            $this->db->beginTransaction();
            try {
                $stmt = $this->db->prepare(
                    'UPDATE tenant_users
                     SET full_name = :full_name,
                         username = :username,
                         email = :email,
                         can_self_punch = 1,
                         paid_time_off_hours_per_day = :paid_time_off_hours_per_day,
                         is_active = :is_active,
                         updated_at = NOW()
                     WHERE tenant_id = :tenant_id AND id = :id'
                );
                $stmt->execute([
                    'tenant_id' => $tenantId,
                    'id' => $userId,
                    'full_name' => $fullName,
                    'username' => $username,
                    'email' => $email !== '' ? $email : null,
                    'paid_time_off_hours_per_day' => $paidTimeOffHoursPerDay,
                    'is_active' => $isActive,
                ]);

                $this->teams->syncUserTeamsWithinList($tenantId, $userId, $teamIds, $managedTeamIds);
                $this->db->commit();
            } catch (\Throwable $exception) {
                if ($this->db->inTransaction()) {
                    $this->db->rollBack();
                }
                throw $exception;
            }

            return $userId;
        }

        $password = (string) ($data['password'] ?? '');
        if ($password === '') {
            abort(422, 'An initial password is required for new users.');
        }

        $this->db->beginTransaction();
        try {
            $stmt = $this->db->prepare(
                'INSERT INTO tenant_users (
                    tenant_id, full_name, username, email, password_hash, role, can_self_punch, paid_time_off_hours_per_day, is_active, created_at, updated_at
                 ) VALUES (
                    :tenant_id, :full_name, :username, :email, :password_hash, :role, :can_self_punch, :paid_time_off_hours_per_day, :is_active, NOW(), NOW()
                 )'
            );
            $stmt->execute([
                'tenant_id' => $tenantId,
                'full_name' => $fullName,
                'username' => $username,
                'email' => $email !== '' ? $email : null,
                'password_hash' => password_hash($password, PASSWORD_DEFAULT),
                'role' => 'user',
                'can_self_punch' => 1,
                'paid_time_off_hours_per_day' => $paidTimeOffHoursPerDay,
                'is_active' => $isActive,
            ]);

            $userId = (int) $this->db->lastInsertId();
            $this->teams->syncUserTeamsWithinList($tenantId, $userId, $teamIds, $managedTeamIds);
            $this->db->commit();
        } catch (\Throwable $exception) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $exception;
        }

        return $userId;
    }

    public function resetPassword(int $tenantId, int $userId, string $password): void
    {
        $stmt = $this->db->prepare(
            'UPDATE tenant_users
             SET password_hash = :password_hash, updated_at = NOW()
             WHERE tenant_id = :tenant_id AND id = :id'
        );
        $stmt->execute([
            'tenant_id' => $tenantId,
            'id' => $userId,
            'password_hash' => password_hash($password, PASSWORD_DEFAULT),
        ]);
    }

    public function changeOwnPassword(int $tenantId, int $userId, string $currentPassword, string $newPassword): string
    {
        $stmt = $this->db->prepare(
            'SELECT password_hash
             FROM tenant_users
             WHERE tenant_id = :tenant_id AND id = :id'
        );
        $stmt->execute([
            'tenant_id' => $tenantId,
            'id' => $userId,
        ]);
        $hash = $stmt->fetchColumn();

        if (!$hash || !password_verify($currentPassword, (string) $hash)) {
            return 'Current password is incorrect.';
        }

        $this->resetPassword($tenantId, $userId, $newPassword);
        return 'Password updated.';
    }

    public function setActiveStatus(int $tenantId, int $targetUserId, int $actorUserId, bool $isActive): string
    {
        if ($targetUserId === $actorUserId) {
            return 'You cannot change your own account status.';
        }

        $stmt = $this->db->prepare(
            'UPDATE tenant_users
             SET is_active = :is_active, updated_at = NOW()
             WHERE tenant_id = :tenant_id AND id = :id'
        );
        $stmt->execute([
            'tenant_id' => $tenantId,
            'id' => $targetUserId,
            'is_active' => $isActive ? 1 : 0,
        ]);

        return $isActive ? 'User activated.' : 'User marked inactive.';
    }

    public function delete(int $tenantId, int $targetUserId, int $actorUserId, bool $purgeHistory = false): string
    {
        if ($targetUserId === $actorUserId) {
            return 'You cannot delete your own account.';
        }

        $target = $this->find($tenantId, $targetUserId);
        if (!$target) {
            return 'User not found.';
        }

        if (!$purgeHistory && $this->hasProtectedHistory($tenantId, $targetUserId)) {
            return 'This user has timecard history or audit records and cannot be deleted.';
        }

        $this->db->beginTransaction();
        try {
            if ($purgeHistory) {
                $this->purgeUserHistory($tenantId, $targetUserId, $actorUserId);
            }

            $this->db->prepare('DELETE FROM password_resets WHERE tenant_id = :tenant_id AND tenant_user_id = :user_id')
                ->execute(['tenant_id' => $tenantId, 'user_id' => $targetUserId]);
            $this->db->prepare('DELETE FROM tenant_team_users WHERE tenant_user_id = :user_id')
                ->execute(['user_id' => $targetUserId]);
            $this->db->prepare('DELETE FROM tenant_team_managers WHERE tenant_user_id = :user_id')
                ->execute(['user_id' => $targetUserId]);
            $this->db->prepare('DELETE FROM tenant_users WHERE tenant_id = :tenant_id AND id = :id')
                ->execute(['tenant_id' => $tenantId, 'id' => $targetUserId]);
            $this->db->commit();
        } catch (\Throwable $exception) {
            $this->db->rollBack();
            throw $exception;
        }

        return $purgeHistory
            ? 'User and historical records deleted.'
            : 'User deleted.';
    }

    private function hasProtectedHistory(int $tenantId, int $userId): bool
    {
        $checks = [
            'SELECT COUNT(*) FROM punches WHERE tenant_id = :tenant_id AND (tenant_user_id = :user_id OR created_by_user_id = :user_id OR updated_by_user_id = :user_id OR deleted_by_user_id = :user_id)',
            'SELECT COUNT(*) FROM missed_punch_requests WHERE tenant_id = :tenant_id AND (tenant_user_id = :user_id OR reviewed_by_user_id = :user_id)',
            'SELECT COUNT(*) FROM paid_time_off_requests WHERE tenant_id = :tenant_id AND (tenant_user_id = :user_id OR reviewed_by_user_id = :user_id)',
            'SELECT COUNT(*) FROM paid_time_off_entries WHERE tenant_id = :tenant_id AND (tenant_user_id = :user_id OR created_by_user_id = :user_id OR updated_by_user_id = :user_id)',
            'SELECT COUNT(*) FROM paid_time_off_adjustments WHERE tenant_id = :tenant_id AND (tenant_user_id = :user_id OR created_by_user_id = :user_id)',
            'SELECT COUNT(*) FROM tenant_user_paid_time_off WHERE tenant_id = :tenant_id AND tenant_user_id = :user_id',
            'SELECT COUNT(*) FROM audit_logs WHERE tenant_id = :tenant_id AND actor_user_id = :user_id',
        ];

        foreach ($checks as $sql) {
            $stmt = $this->db->prepare($sql);
            $stmt->execute([
                'tenant_id' => $tenantId,
                'user_id' => $userId,
            ]);
            if ((int) $stmt->fetchColumn() > 0) {
                return true;
            }
        }

        return false;
    }

    private function syncManagerAssignments(int $tenantId, int $userId, string $role): void
    {
        $managerTeamIds = $role === 'manager'
            ? $this->teams->teamIdsForUser($tenantId, $userId)
            : [];

        $this->teams->syncManagerTeamsForUser($tenantId, $userId, $managerTeamIds);
    }

    private function normalizeSelfPunchValue(string $role, array $data): int
    {
        if (in_array($role, self::EMPLOYEE_ROLES, true)) {
            return 1;
        }

        return isset($data['can_self_punch']) ? 1 : 0;
    }

    private function normalizeIpBypassValue(string $role, array $data): int
    {
        return $role === 'admin' && isset($data['can_bypass_ip_restriction']) ? 1 : 0;
    }

    private function normalizePaidTimeOffHoursPerDay(array $data): ?string
    {
        if (!isset($data['change_user_defaults'])) {
            return null;
        }

        $hours = max((float) ($data['paid_time_off_hours_per_day'] ?? 0), 0);
        if ($hours <= 0) {
            abort(422, 'Paid time off hours per day must be greater than zero.');
        }

        return number_format($hours, 2, '.', '');
    }

    private function purgeUserHistory(int $tenantId, int $targetUserId, int $actorUserId): void
    {
        $this->db->prepare(
            'UPDATE punches
             SET created_by_user_id = :actor_user_id
             WHERE tenant_id = :tenant_id
               AND created_by_user_id = :target_user_id
               AND tenant_user_id <> :target_user_id'
        )->execute([
            'tenant_id' => $tenantId,
            'target_user_id' => $targetUserId,
            'actor_user_id' => $actorUserId,
        ]);

        $this->db->prepare(
            'UPDATE punches
             SET updated_by_user_id = :actor_user_id
             WHERE tenant_id = :tenant_id
               AND updated_by_user_id = :target_user_id
               AND tenant_user_id <> :target_user_id'
        )->execute([
            'tenant_id' => $tenantId,
            'target_user_id' => $targetUserId,
            'actor_user_id' => $actorUserId,
        ]);

        $this->db->prepare(
            'UPDATE punches
             SET deleted_by_user_id = :actor_user_id
             WHERE tenant_id = :tenant_id
               AND deleted_by_user_id = :target_user_id
               AND tenant_user_id <> :target_user_id'
        )->execute([
            'tenant_id' => $tenantId,
            'target_user_id' => $targetUserId,
            'actor_user_id' => $actorUserId,
        ]);

        $this->db->prepare(
            'UPDATE missed_punch_requests
             SET reviewed_by_user_id = NULL
             WHERE tenant_id = :tenant_id
               AND reviewed_by_user_id = :target_user_id
               AND tenant_user_id <> :target_user_id'
        )->execute([
            'tenant_id' => $tenantId,
            'target_user_id' => $targetUserId,
        ]);

        $this->db->prepare(
            'DELETE FROM punches
             WHERE tenant_id = :tenant_id
               AND tenant_user_id = :target_user_id'
        )->execute([
            'tenant_id' => $tenantId,
            'target_user_id' => $targetUserId,
        ]);

        $this->db->prepare(
            'DELETE FROM missed_punch_requests
             WHERE tenant_id = :tenant_id
               AND (tenant_user_id = :target_user_id OR reviewed_by_user_id = :target_user_id)'
        )->execute([
            'tenant_id' => $tenantId,
            'target_user_id' => $targetUserId,
        ]);

        $this->db->prepare(
            'UPDATE paid_time_off_requests
             SET reviewed_by_user_id = NULL
             WHERE tenant_id = :tenant_id
               AND reviewed_by_user_id = :target_user_id
               AND tenant_user_id <> :target_user_id'
        )->execute([
            'tenant_id' => $tenantId,
            'target_user_id' => $targetUserId,
        ]);

        $this->db->prepare(
            'UPDATE paid_time_off_entries
             SET created_by_user_id = :actor_user_id
             WHERE tenant_id = :tenant_id
               AND created_by_user_id = :target_user_id
               AND tenant_user_id <> :target_user_id'
        )->execute([
            'tenant_id' => $tenantId,
            'target_user_id' => $targetUserId,
            'actor_user_id' => $actorUserId,
        ]);

        $this->db->prepare(
            'UPDATE paid_time_off_entries
             SET updated_by_user_id = :actor_user_id
             WHERE tenant_id = :tenant_id
               AND updated_by_user_id = :target_user_id
               AND tenant_user_id <> :target_user_id'
        )->execute([
            'tenant_id' => $tenantId,
            'target_user_id' => $targetUserId,
            'actor_user_id' => $actorUserId,
        ]);

        $this->db->prepare(
            'DELETE FROM paid_time_off_entries
             WHERE tenant_id = :tenant_id
               AND tenant_user_id = :target_user_id'
        )->execute([
            'tenant_id' => $tenantId,
            'target_user_id' => $targetUserId,
        ]);

        $this->db->prepare(
            'UPDATE paid_time_off_adjustments
             SET created_by_user_id = :actor_user_id
             WHERE tenant_id = :tenant_id
               AND created_by_user_id = :target_user_id
               AND tenant_user_id <> :target_user_id'
        )->execute([
            'tenant_id' => $tenantId,
            'target_user_id' => $targetUserId,
            'actor_user_id' => $actorUserId,
        ]);

        $this->db->prepare(
            'DELETE FROM paid_time_off_adjustments
             WHERE tenant_id = :tenant_id
               AND tenant_user_id = :target_user_id'
        )->execute([
            'tenant_id' => $tenantId,
            'target_user_id' => $targetUserId,
        ]);

        $this->db->prepare(
            'DELETE FROM paid_time_off_requests
             WHERE tenant_id = :tenant_id
               AND (tenant_user_id = :target_user_id OR reviewed_by_user_id = :target_user_id)'
        )->execute([
            'tenant_id' => $tenantId,
            'target_user_id' => $targetUserId,
        ]);

        $this->db->prepare(
            'DELETE FROM tenant_user_paid_time_off
             WHERE tenant_id = :tenant_id
               AND tenant_user_id = :target_user_id'
        )->execute([
            'tenant_id' => $tenantId,
            'target_user_id' => $targetUserId,
        ]);

        $this->db->prepare(
            'DELETE FROM audit_logs
             WHERE tenant_id = :tenant_id
               AND actor_user_id = :target_user_id'
        )->execute([
            'tenant_id' => $tenantId,
            'target_user_id' => $targetUserId,
        ]);
    }
}
