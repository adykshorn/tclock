<?php

declare(strict_types=1);

namespace App\Services;

use PDO;

final class TenantTeamService
{
    public function __construct(private PDO $db)
    {
    }

    public function allForTenant(int $tenantId): array
    {
        $stmt = $this->db->prepare(
            'SELECT t.*,
                GROUP_CONCAT(u.full_name ORDER BY u.full_name SEPARATOR ", ") AS managers
             FROM tenant_teams t
             LEFT JOIN tenant_team_managers tm ON tm.tenant_team_id = t.id
             LEFT JOIN tenant_users u ON u.id = tm.tenant_user_id
             WHERE t.tenant_id = :tenant_id
             GROUP BY t.id
             ORDER BY t.name'
        );
        $stmt->execute(['tenant_id' => $tenantId]);
        return $stmt->fetchAll();
    }

    public function find(int $tenantId, int $teamId): ?array
    {
        $stmt = $this->db->prepare(
            'SELECT *
             FROM tenant_teams
             WHERE tenant_id = :tenant_id AND id = :id
             LIMIT 1'
        );
        $stmt->execute([
            'tenant_id' => $tenantId,
            'id' => $teamId,
        ]);
        return $stmt->fetch() ?: null;
    }

    public function managerIds(int $teamId): array
    {
        $stmt = $this->db->prepare(
            'SELECT tenant_user_id FROM tenant_team_managers WHERE tenant_team_id = :team_id ORDER BY tenant_user_id'
        );
        $stmt->execute(['team_id' => $teamId]);
        return array_map('intval', array_column($stmt->fetchAll(), 'tenant_user_id'));
    }

    public function availableManagers(int $tenantId): array
    {
        $stmt = $this->db->prepare(
            "SELECT id, full_name, role
             FROM tenant_users
             WHERE tenant_id = :tenant_id AND role IN ('admin', 'manager') AND is_active = 1
             ORDER BY full_name"
        );
        $stmt->execute(['tenant_id' => $tenantId]);
        return $stmt->fetchAll();
    }

    public function allSimple(int $tenantId): array
    {
        $stmt = $this->db->prepare(
            'SELECT id, name FROM tenant_teams WHERE tenant_id = :tenant_id ORDER BY name'
        );
        $stmt->execute(['tenant_id' => $tenantId]);
        return $stmt->fetchAll();
    }

    public function managedTeamIdsForUser(int $tenantId, int $userId): array
    {
        $stmt = $this->db->prepare(
            'SELECT tm.tenant_team_id
             FROM tenant_team_managers tm
             JOIN tenant_teams t ON t.id = tm.tenant_team_id
             WHERE t.tenant_id = :tenant_id AND tm.tenant_user_id = :user_id
             ORDER BY tm.tenant_team_id'
        );
        $stmt->execute([
            'tenant_id' => $tenantId,
            'user_id' => $userId,
        ]);

        return array_map('intval', array_column($stmt->fetchAll(), 'tenant_team_id'));
    }

    public function managedTeamsForUser(int $tenantId, int $userId): array
    {
        $stmt = $this->db->prepare(
            'SELECT t.id, t.name
             FROM tenant_team_managers tm
             JOIN tenant_teams t ON t.id = tm.tenant_team_id
             WHERE t.tenant_id = :tenant_id AND tm.tenant_user_id = :user_id
             ORDER BY t.name'
        );
        $stmt->execute([
            'tenant_id' => $tenantId,
            'user_id' => $userId,
        ]);

        return $stmt->fetchAll();
    }

    public function save(int $tenantId, array $data): int
    {
        $teamId = (int) ($data['team_id'] ?? 0);
        $name = trim((string) ($data['name'] ?? ''));
        $description = trim((string) ($data['description'] ?? ''));
        $hoursRounding = (string) ($data['hours_rounding'] ?? 'none');
        $overtimeMode = (string) ($data['overtime_mode'] ?? 'weekly');
        $overtimeThreshold = round((float) ($data['overtime_threshold_hours'] ?? 40), 2);
        $mealBreakDeduct = round((float) ($data['meal_break_deduct_hours'] ?? 0.5), 2);
        $mealBreakTrigger = round((float) ($data['meal_break_trigger_hours'] ?? 5), 2);
        $managerIds = array_values(array_unique(array_map('intval', $data['manager_ids'] ?? [])));

        if ($name === '') {
            abort(422, 'Team name is required.');
        }

        if ($teamId > 0) {
            $stmt = $this->db->prepare(
                'UPDATE tenant_teams
                 SET name = :name,
                     description = :description,
                     hours_rounding = :hours_rounding,
                     overtime_mode = :overtime_mode,
                     overtime_threshold_hours = :overtime_threshold_hours,
                     meal_break_deduct_hours = :meal_break_deduct_hours,
                     meal_break_trigger_hours = :meal_break_trigger_hours,
                     updated_at = NOW()
                 WHERE tenant_id = :tenant_id AND id = :id'
            );
            $stmt->execute([
                'tenant_id' => $tenantId,
                'id' => $teamId,
                'name' => $name,
                'description' => $description !== '' ? $description : null,
                'hours_rounding' => $hoursRounding,
                'overtime_mode' => $overtimeMode,
                'overtime_threshold_hours' => $overtimeThreshold,
                'meal_break_deduct_hours' => $mealBreakDeduct,
                'meal_break_trigger_hours' => $mealBreakTrigger,
            ]);
        } else {
            $stmt = $this->db->prepare(
                'INSERT INTO tenant_teams (
                    tenant_id, name, description, hours_rounding, overtime_mode,
                    overtime_threshold_hours, meal_break_deduct_hours, meal_break_trigger_hours, created_at, updated_at
                 ) VALUES (
                    :tenant_id, :name, :description, :hours_rounding, :overtime_mode,
                    :overtime_threshold_hours, :meal_break_deduct_hours, :meal_break_trigger_hours, NOW(), NOW()
                 )'
            );
            $stmt->execute([
                'tenant_id' => $tenantId,
                'name' => $name,
                'description' => $description !== '' ? $description : null,
                'hours_rounding' => $hoursRounding,
                'overtime_mode' => $overtimeMode,
                'overtime_threshold_hours' => $overtimeThreshold,
                'meal_break_deduct_hours' => $mealBreakDeduct,
                'meal_break_trigger_hours' => $mealBreakTrigger,
            ]);
            $teamId = (int) $this->db->lastInsertId();
        }

        $this->syncManagers($teamId, $managerIds);

        return $teamId;
    }

    public function delete(int $tenantId, int $teamId): string
    {
        $team = $this->find($tenantId, $teamId);
        if (!$team) {
            return 'Team not found.';
        }

        $checks = [
            'SELECT COUNT(*) FROM punches WHERE tenant_id = :tenant_id AND tenant_team_id = :team_id AND is_deleted = 0',
            'SELECT COUNT(*) FROM missed_punch_requests WHERE tenant_id = :tenant_id AND tenant_team_id = :team_id',
            'SELECT COUNT(*) FROM paid_time_off_requests WHERE tenant_id = :tenant_id AND tenant_team_id = :team_id',
            'SELECT COUNT(*) FROM paid_time_off_entries WHERE tenant_id = :tenant_id AND tenant_team_id = :team_id',
        ];

        foreach ($checks as $sql) {
            $stmt = $this->db->prepare($sql);
            $stmt->execute([
                'tenant_id' => $tenantId,
                'team_id' => $teamId,
            ]);

            if ((int) $stmt->fetchColumn() > 0) {
                return 'This team has timecard history or requests and cannot be deleted.';
            }
        }

        $this->db->beginTransaction();
        try {
            $this->db->prepare('DELETE FROM tenant_team_managers WHERE tenant_team_id = :team_id')
                ->execute(['team_id' => $teamId]);
            $this->db->prepare('DELETE FROM tenant_team_users WHERE tenant_team_id = :team_id')
                ->execute(['team_id' => $teamId]);
            $this->db->prepare('DELETE FROM tenant_teams WHERE tenant_id = :tenant_id AND id = :id')
                ->execute(['tenant_id' => $tenantId, 'id' => $teamId]);
            $this->db->commit();
        } catch (\Throwable $exception) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $exception;
        }

        return 'Team deleted.';
    }

    public function syncManagers(int $teamId, array $managerIds): void
    {
        $delete = $this->db->prepare('DELETE FROM tenant_team_managers WHERE tenant_team_id = :team_id');
        $delete->execute(['team_id' => $teamId]);

        if ($managerIds === []) {
            return;
        }

        $insert = $this->db->prepare(
            'INSERT INTO tenant_team_managers (tenant_team_id, tenant_user_id) VALUES (:team_id, :user_id)'
        );
        foreach ($managerIds as $managerId) {
            $insert->execute([
                'team_id' => $teamId,
                'user_id' => $managerId,
            ]);
        }
    }

    public function syncManagerTeamsForUser(int $tenantId, int $userId, array $teamIds): void
    {
        $delete = $this->db->prepare(
            'DELETE tm
             FROM tenant_team_managers tm
             JOIN tenant_teams t ON t.id = tm.tenant_team_id
             WHERE t.tenant_id = :tenant_id AND tm.tenant_user_id = :user_id'
        );
        $delete->execute([
            'tenant_id' => $tenantId,
            'user_id' => $userId,
        ]);

        if ($teamIds === []) {
            return;
        }

        $insert = $this->db->prepare(
            'INSERT INTO tenant_team_managers (tenant_team_id, tenant_user_id) VALUES (:team_id, :user_id)'
        );
        foreach ($teamIds as $teamId) {
            $insert->execute([
                'team_id' => (int) $teamId,
                'user_id' => $userId,
            ]);
        }
    }

    public function teamsForUser(int $tenantId, int $userId): array
    {
        $stmt = $this->db->prepare(
            'SELECT t.id, t.name
             FROM tenant_teams t
             JOIN tenant_team_users tu ON tu.tenant_team_id = t.id
             WHERE t.tenant_id = :tenant_id AND tu.tenant_user_id = :user_id
             ORDER BY t.name'
        );
        $stmt->execute([
            'tenant_id' => $tenantId,
            'user_id' => $userId,
        ]);
        return $stmt->fetchAll();
    }

    public function teamIdsForUser(int $tenantId, int $userId): array
    {
        $stmt = $this->db->prepare(
            'SELECT tu.tenant_team_id
             FROM tenant_team_users tu
             JOIN tenant_teams t ON t.id = tu.tenant_team_id
             WHERE t.tenant_id = :tenant_id AND tu.tenant_user_id = :user_id
             ORDER BY tu.tenant_team_id'
        );
        $stmt->execute([
            'tenant_id' => $tenantId,
            'user_id' => $userId,
        ]);
        return array_map('intval', array_column($stmt->fetchAll(), 'tenant_team_id'));
    }

    public function firstTeamIdForUser(int $tenantId, int $userId): ?int
    {
        $teamIds = $this->teamIdsForUser($tenantId, $userId);
        return $teamIds === [] ? null : $teamIds[0];
    }

    public function managerRecipientsForUser(int $tenantId, int $userId): array
    {
        $stmt = $this->db->prepare(
            "SELECT DISTINCT manager.email, manager.full_name
             FROM tenant_team_users tu
             JOIN tenant_teams t ON t.id = tu.tenant_team_id
             JOIN tenant_team_managers tm ON tm.tenant_team_id = tu.tenant_team_id
             JOIN tenant_users manager ON manager.id = tm.tenant_user_id
             WHERE t.tenant_id = :tenant_id
               AND tu.tenant_user_id = :user_id
               AND manager.tenant_id = :tenant_id
               AND manager.is_active = 1
               AND manager.email IS NOT NULL
               AND manager.email <> ''
             ORDER BY manager.full_name, manager.email"
        );
        $stmt->execute([
            'tenant_id' => $tenantId,
            'user_id' => $userId,
        ]);

        return $stmt->fetchAll();
    }

    public function managerRecipientsForTeam(int $tenantId, int $teamId): array
    {
        $stmt = $this->db->prepare(
            "SELECT DISTINCT manager.email, manager.full_name
             FROM tenant_team_managers tm
             JOIN tenant_teams t ON t.id = tm.tenant_team_id
             JOIN tenant_users manager ON manager.id = tm.tenant_user_id
             WHERE t.tenant_id = :tenant_id
               AND t.id = :team_id
               AND manager.tenant_id = :tenant_id
               AND manager.is_active = 1
               AND manager.email IS NOT NULL
               AND manager.email <> ''
             ORDER BY manager.full_name, manager.email"
        );
        $stmt->execute([
            'tenant_id' => $tenantId,
            'team_id' => $teamId,
        ]);

        return $stmt->fetchAll();
    }

    public function userTeamIdsWithinList(int $tenantId, int $userId, array $teamIds): array
    {
        if ($teamIds === []) {
            return [];
        }

        $placeholders = implode(',', array_fill(0, count($teamIds), '?'));
        $stmt = $this->db->prepare(
            "SELECT tu.tenant_team_id
             FROM tenant_team_users tu
             JOIN tenant_teams t ON t.id = tu.tenant_team_id
             WHERE t.tenant_id = ? AND tu.tenant_user_id = ? AND tu.tenant_team_id IN ($placeholders)
             ORDER BY tu.tenant_team_id"
        );
        $stmt->execute(array_merge([$tenantId, $userId], array_map('intval', $teamIds)));

        return array_map('intval', array_column($stmt->fetchAll(), 'tenant_team_id'));
    }

    public function syncUserTeams(int $tenantId, int $userId, array $teamIds): void
    {
        $validTeamIds = [];
        if ($teamIds !== []) {
            $placeholders = implode(',', array_fill(0, count($teamIds), '?'));
            $stmt = $this->db->prepare(
                "SELECT id FROM tenant_teams WHERE tenant_id = ? AND id IN ($placeholders)"
            );
            $stmt->execute(array_merge([$tenantId], array_map('intval', $teamIds)));
            $validTeamIds = array_map('intval', array_column($stmt->fetchAll(), 'id'));
        }

        $delete = $this->db->prepare('DELETE FROM tenant_team_users WHERE tenant_user_id = :user_id');
        $delete->execute(['user_id' => $userId]);

        if ($validTeamIds === []) {
            return;
        }

        $insert = $this->db->prepare(
            'INSERT INTO tenant_team_users (tenant_team_id, tenant_user_id) VALUES (:team_id, :user_id)'
        );
        foreach ($validTeamIds as $teamId) {
            $insert->execute([
                'team_id' => $teamId,
                'user_id' => $userId,
            ]);
        }
    }

    public function syncUserTeamsWithinList(int $tenantId, int $userId, array $teamIds, array $allowedTeamIds): void
    {
        $allowedTeamIds = array_values(array_unique(array_map('intval', $allowedTeamIds)));
        if ($allowedTeamIds === []) {
            return;
        }

        if ($teamIds !== []) {
            $candidateIds = array_values(array_unique(array_map('intval', $teamIds)));
            $placeholders = implode(',', array_fill(0, count($candidateIds), '?'));
            $stmt = $this->db->prepare(
                "SELECT id
                 FROM tenant_teams
                 WHERE tenant_id = ?
                   AND id IN ($placeholders)"
            );
            $stmt->execute(array_merge([$tenantId], $candidateIds));
            $selectedValidTeamIds = array_map('intval', array_column($stmt->fetchAll(), 'id'));
            $validTeamIds = array_values(array_intersect($selectedValidTeamIds, $allowedTeamIds));
        } else {
            $validTeamIds = [];
        }

        $deletePlaceholders = implode(',', array_fill(0, count($allowedTeamIds), '?'));
        $delete = $this->db->prepare(
            "DELETE FROM tenant_team_users
             WHERE tenant_user_id = ?
               AND tenant_team_id IN ($deletePlaceholders)"
        );
        $delete->execute(array_merge([$userId], $allowedTeamIds));

        if ($validTeamIds === []) {
            return;
        }

        $insert = $this->db->prepare(
            'INSERT INTO tenant_team_users (tenant_team_id, tenant_user_id) VALUES (:team_id, :user_id)'
        );
        foreach ($validTeamIds as $teamId) {
            $insert->execute([
                'team_id' => $teamId,
                'user_id' => $userId,
            ]);
        }
    }

    public function assignUserToTeam(int $teamId, int $userId): void
    {
        $stmt = $this->db->prepare(
            'INSERT IGNORE INTO tenant_team_users (tenant_team_id, tenant_user_id)
             VALUES (:team_id, :user_id)'
        );
        $stmt->execute([
            'team_id' => $teamId,
            'user_id' => $userId,
        ]);
    }
}
