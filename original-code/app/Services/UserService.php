<?php

declare(strict_types=1);

namespace App\Services;

use PDO;

final class UserService
{
    public function __construct(private PDO $db)
    {
    }

    public function allActive(): array
    {
        return $this->db->query(
            'SELECT id, full_name, email, role FROM users WHERE is_active = 1 ORDER BY full_name'
        )->fetchAll();
    }

    public function find(int $id): ?array
    {
        $stmt = $this->db->prepare(
            'SELECT u.*,
                GROUP_CONCAT(DISTINCT t.name ORDER BY t.name SEPARATOR ", ") AS teams
             FROM users u
             LEFT JOIN (
                SELECT team_id, user_id FROM team_users
                UNION
                SELECT team_id, user_id FROM team_managers
             ) memberships ON memberships.user_id = u.id
             LEFT JOIN teams t ON t.id = memberships.team_id
             WHERE u.id = :id
             GROUP BY u.id'
        );
        $stmt->execute(['id' => $id]);
        return $stmt->fetch() ?: null;
    }

    public function managedTeamIds(int $managerId): array
    {
        $stmt = $this->db->prepare('SELECT team_id FROM team_managers WHERE user_id = :id');
        $stmt->execute(['id' => $managerId]);
        return array_map('intval', array_column($stmt->fetchAll(), 'team_id'));
    }

    public function userTeamIds(int $userId): array
    {
        $stmt = $this->db->prepare('SELECT team_id FROM team_users WHERE user_id = :id ORDER BY team_id');
        $stmt->execute(['id' => $userId]);
        return array_map('intval', array_column($stmt->fetchAll(), 'team_id'));
    }

    public function userTeams(int $userId): array
    {
        $stmt = $this->db->prepare(
            'SELECT t.id, t.name
             FROM teams t
             JOIN team_users tu ON tu.team_id = t.id
             WHERE tu.user_id = :id
             ORDER BY t.name'
        );
        $stmt->execute(['id' => $userId]);
        return $stmt->fetchAll();
    }

    public function canManageTeam(array $actor, int $teamId): bool
    {
        if ($actor['role'] === 'admin') {
            return true;
        }

        if ($actor['role'] !== 'manager') {
            return false;
        }

        return in_array($teamId, $this->managedTeamIds((int) $actor['id']), true);
    }

    public function manageableUsers(array $actor): array
    {
        if ($actor['role'] === 'admin') {
            return $this->db->query(
                'SELECT u.id, u.full_name, u.email, u.role, u.is_active, GROUP_CONCAT(DISTINCT t.name ORDER BY t.name SEPARATOR ", ") AS teams
                 FROM users u
                 LEFT JOIN (
                    SELECT team_id, user_id FROM team_users
                    UNION
                    SELECT team_id, user_id FROM team_managers
                 ) memberships ON memberships.user_id = u.id
                 LEFT JOIN teams t ON t.id = memberships.team_id
                 GROUP BY u.id
                 ORDER BY u.full_name'
            )->fetchAll();
        }

        $teamIds = $this->managedTeamIds((int) $actor['id']);
        if (!$teamIds) {
            return [];
        }

        $placeholders = implode(',', array_fill(0, count($teamIds), '?'));
        $stmt = $this->db->prepare(
            "SELECT u.id, u.full_name, u.email, u.role, u.is_active, GROUP_CONCAT(DISTINCT t.name ORDER BY t.name SEPARATOR ', ') AS teams
             FROM users u
             JOIN team_users tu ON tu.user_id = u.id
             JOIN teams t ON t.id = tu.team_id
             WHERE tu.team_id IN ($placeholders) AND u.role = 'user'
             GROUP BY u.id
             ORDER BY u.full_name"
        );
        $stmt->execute($teamIds);
        return $stmt->fetchAll();
    }

    public function canManageUser(array $actor, int $targetUserId): bool
    {
        if ($actor['role'] === 'admin') {
            return true;
        }

        if ($actor['role'] !== 'manager') {
            return (int) $actor['id'] === $targetUserId;
        }

        $teamIds = $this->managedTeamIds((int) $actor['id']);
        if (!$teamIds) {
            return false;
        }

        $placeholders = implode(',', array_fill(0, count($teamIds), '?'));
        $params = array_merge([$targetUserId], $teamIds);
        $stmt = $this->db->prepare(
            "SELECT COUNT(*)
             FROM team_users tu
             JOIN users u ON u.id = tu.user_id
             WHERE tu.user_id = ? AND tu.team_id IN ($placeholders) AND u.role = 'user'"
        );
        $stmt->execute($params);

        return (bool) $stmt->fetchColumn();
    }

    public function saveUser(array $actor, array $data): void
    {
        $userId = (int) ($data['user_id'] ?? 0);
        $role = $data['role'];
        $teamIds = array_values(array_filter(array_map('intval', $data['team_ids'] ?? [])));

        if ($actor['role'] === 'manager' && $role !== 'user') {
            abort(403, 'Managers may only create standard users.');
        }
        if ($role !== 'admin' && !$teamIds) {
            abort(422, 'Managers and standard users must be assigned to at least one team.');
        }

        if ($userId > 0) {
            if (!$this->canManageUser($actor, $userId)) {
                abort(403, 'Forbidden');
            }

            $stmt = $this->db->prepare(
                'UPDATE users
                 SET full_name = :full_name, email = :email, role = :role, is_active = :is_active
                 WHERE id = :id'
            );
            $stmt->execute([
                'id' => $userId,
                'full_name' => $data['full_name'],
                'email' => $data['email'],
                'role' => $role,
                'is_active' => isset($data['is_active']) ? 1 : 0,
            ]);
        } else {
            $password = $data['password'] ?: bin2hex(random_bytes(4));
            $stmt = $this->db->prepare(
                'INSERT INTO users (full_name, email, password_hash, role, is_active, created_at, updated_at)
                 VALUES (:full_name, :email, :password_hash, :role, 1, NOW(), NOW())'
            );
            $stmt->execute([
                'full_name' => $data['full_name'],
                'email' => $data['email'],
                'password_hash' => password_hash($password, PASSWORD_DEFAULT),
                'role' => $role,
            ]);
            $userId = (int) $this->db->lastInsertId();
        }

        if ($role === 'manager' && $actor['role'] === 'admin') {
            $this->syncManagedTeams($userId, $teamIds);
            $this->syncTeams($actor, $userId, []);
            return;
        }

        $this->syncManagedTeams($userId, []);
        $this->syncTeams($actor, $userId, $teamIds);
    }

    public function syncTeams(array $actor, int $userId, array $teamIds): void
    {
        if ($actor['role'] === 'manager') {
            $allowed = $this->managedTeamIds((int) $actor['id']);
            $teamIds = array_values(array_intersect($teamIds, $allowed));
        }

        $delete = $this->db->prepare('DELETE FROM team_users WHERE user_id = :user_id');
        $delete->execute(['user_id' => $userId]);

        if (!$teamIds) {
            return;
        }

        $insert = $this->db->prepare('INSERT INTO team_users (team_id, user_id) VALUES (:team_id, :user_id)');
        foreach ($teamIds as $teamId) {
            $insert->execute(['team_id' => $teamId, 'user_id' => $userId]);
        }
    }

    public function syncManagedTeams(int $userId, array $teamIds): void
    {
        $delete = $this->db->prepare('DELETE FROM team_managers WHERE user_id = :user_id');
        $delete->execute(['user_id' => $userId]);

        if (!$teamIds) {
            return;
        }

        $insert = $this->db->prepare('INSERT INTO team_managers (team_id, user_id) VALUES (:team_id, :user_id)');
        foreach ($teamIds as $teamId) {
            $insert->execute(['team_id' => $teamId, 'user_id' => $userId]);
        }
    }

    public function resetPassword(int $userId, string $password): void
    {
        $stmt = $this->db->prepare('UPDATE users SET password_hash = :hash, updated_at = NOW() WHERE id = :id');
        $stmt->execute([
            'hash' => password_hash($password, PASSWORD_DEFAULT),
            'id' => $userId,
        ]);
    }

    public function changeOwnPassword(int $userId, string $currentPassword, string $newPassword): string
    {
        $stmt = $this->db->prepare('SELECT password_hash FROM users WHERE id = :id');
        $stmt->execute(['id' => $userId]);
        $hash = $stmt->fetchColumn();

        if (!$hash || !password_verify($currentPassword, (string) $hash)) {
            return 'Current password is incorrect.';
        }

        $this->resetPassword($userId, $newPassword);
        return 'Password updated.';
    }

    public function setActiveStatus(array $actor, int $targetUserId, bool $isActive): string
    {
        if ((int) $actor['id'] === $targetUserId) {
            return 'You cannot change your own account status.';
        }

        if (!$this->canManageUser($actor, $targetUserId) && $actor['role'] !== 'admin') {
            abort(403, 'Forbidden');
        }

        $target = $this->find($targetUserId);
        if (!$target) {
            return 'User not found.';
        }

        if ($actor['role'] === 'manager' && $target['role'] !== 'user') {
            abort(403, 'Forbidden');
        }

        $stmt = $this->db->prepare('UPDATE users SET is_active = :is_active, updated_at = NOW() WHERE id = :id');
        $stmt->execute([
            'id' => $targetUserId,
            'is_active' => $isActive ? 1 : 0,
        ]);

        return $isActive ? 'User activated.' : 'User marked inactive.';
    }

    public function deleteUser(array $actor, int $targetUserId, bool $allowManagerDelete = false): string
    {
        if ((int) $actor['id'] === $targetUserId) {
            return 'You cannot delete your own account.';
        }

        if (!$this->canManageUser($actor, $targetUserId) && $actor['role'] !== 'admin') {
            abort(403, 'Forbidden');
        }

        $target = $this->find($targetUserId);
        if (!$target) {
            return 'User not found.';
        }

        if ($actor['role'] === 'manager' && (!$allowManagerDelete || $target['role'] !== 'user')) {
            abort(403, 'Forbidden');
        }

        if ($actor['role'] === 'manager' && $this->hasProtectedHistory($targetUserId)) {
            return 'This user has timecard history or audit records and cannot be deleted.';
        }

        $this->db->beginTransaction();

        try {
            $this->db->prepare('DELETE FROM audit_logs WHERE actor_user_id = :id')
                ->execute(['id' => $targetUserId]);

            $this->db->prepare('DELETE FROM password_resets WHERE user_id = :id')
                ->execute(['id' => $targetUserId]);

            $this->db->prepare('DELETE FROM missed_punch_requests WHERE user_id = :id OR reviewed_by_user_id = :id')
                ->execute(['id' => $targetUserId]);

            $this->db->prepare(
                'DELETE FROM punches
                 WHERE user_id = :id
                    OR created_by_user_id = :id
                    OR updated_by_user_id = :id
                    OR deleted_by_user_id = :id'
            )->execute(['id' => $targetUserId]);

            $this->db->prepare('DELETE FROM team_users WHERE user_id = :id')
                ->execute(['id' => $targetUserId]);

            $this->db->prepare('DELETE FROM team_managers WHERE user_id = :id')
                ->execute(['id' => $targetUserId]);

            $this->db->prepare('DELETE FROM users WHERE id = :id')
                ->execute(['id' => $targetUserId]);

            $this->db->commit();
        } catch (\Throwable $e) {
            $this->db->rollBack();
            throw $e;
        }

        return 'User deleted.';
    }

    public function teamsForActor(array $actor): array
    {
        if ($actor['role'] === 'admin') {
            return $this->db->query('SELECT * FROM teams ORDER BY name')->fetchAll();
        }

        $stmt = $this->db->prepare(
            'SELECT t.* FROM teams t
             JOIN team_managers tm ON tm.team_id = t.id
             WHERE tm.user_id = :id
             ORDER BY t.name'
        );
        $stmt->execute(['id' => $actor['id']]);
        return $stmt->fetchAll();
    }

    private function hasProtectedHistory(int $userId): bool
    {
        $checks = [
            'SELECT COUNT(*) FROM punches WHERE user_id = :id OR created_by_user_id = :id OR updated_by_user_id = :id OR deleted_by_user_id = :id',
            'SELECT COUNT(*) FROM missed_punch_requests WHERE user_id = :id OR reviewed_by_user_id = :id',
            'SELECT COUNT(*) FROM password_resets WHERE user_id = :id',
            'SELECT COUNT(*) FROM audit_logs WHERE actor_user_id = :id',
        ];

        foreach ($checks as $sql) {
            $stmt = $this->db->prepare($sql);
            $stmt->execute(['id' => $userId]);
            if ((int) $stmt->fetchColumn() > 0) {
                return true;
            }
        }

        return false;
    }
}
