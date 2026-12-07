<?php

declare(strict_types=1);

namespace App\Services;

use DateInterval;
use DatePeriod;
use DateTimeImmutable;
use PDO;

final class TenantPaidTimeOffService
{
    private array $userYearSettingsCache = [];
    private array $recordedUsedHoursCache = [];
    private array $userCreatedYearCache = [];

    public function __construct(
        private PDO $db,
        private TenantSettingsService $settings,
        private TenantTeamService $teams,
    ) {
    }

    public function ensureTables(): void
    {
        $this->db->exec(
            'CREATE TABLE IF NOT EXISTS paid_time_off_requests (
                id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                tenant_id INT UNSIGNED NOT NULL,
                tenant_user_id INT UNSIGNED NOT NULL,
                tenant_team_id INT UNSIGNED NULL,
                category_key VARCHAR(50) NOT NULL,
                start_date DATE NOT NULL,
                end_date DATE NOT NULL,
                hours_per_day DECIMAL(5,2) NOT NULL DEFAULT 8.00,
                reason TEXT NULL,
                status ENUM(\'pending\', \'approved\', \'denied\', \'cancelled\') NOT NULL DEFAULT \'pending\',
                review_note TEXT NULL,
                reviewed_by_user_id INT UNSIGNED NULL,
                reviewed_at DATETIME NULL,
                created_at DATETIME NOT NULL,
                updated_at DATETIME NOT NULL,
                KEY idx_pto_requests_tenant_status (tenant_id, status, start_date),
                CONSTRAINT fk_pto_requests_tenant FOREIGN KEY (tenant_id) REFERENCES tenants(id) ON DELETE CASCADE,
                CONSTRAINT fk_pto_requests_user FOREIGN KEY (tenant_user_id) REFERENCES tenant_users(id),
                CONSTRAINT fk_pto_requests_team FOREIGN KEY (tenant_team_id) REFERENCES tenant_teams(id),
                CONSTRAINT fk_pto_requests_reviewer FOREIGN KEY (reviewed_by_user_id) REFERENCES tenant_users(id)
            )'
        );

        $this->db->exec(
            'CREATE TABLE IF NOT EXISTS paid_time_off_entries (
                id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                tenant_id INT UNSIGNED NOT NULL,
                tenant_user_id INT UNSIGNED NOT NULL,
                tenant_team_id INT UNSIGNED NULL,
                category_key VARCHAR(50) NOT NULL,
                pto_date DATE NOT NULL,
                hours DECIMAL(5,2) NOT NULL DEFAULT 0.00,
                note TEXT NULL,
                audit_note TEXT NULL,
                source_type ENUM(\'request\', \'manual\') NOT NULL DEFAULT \'manual\',
                request_id INT UNSIGNED NULL,
                created_by_user_id INT UNSIGNED NOT NULL,
                updated_by_user_id INT UNSIGNED NOT NULL,
                created_at DATETIME NOT NULL,
                updated_at DATETIME NOT NULL,
                KEY idx_pto_entries_tenant_date (tenant_id, pto_date),
                KEY idx_pto_entries_tenant_user (tenant_id, tenant_user_id, pto_date),
                CONSTRAINT fk_pto_entries_tenant FOREIGN KEY (tenant_id) REFERENCES tenants(id) ON DELETE CASCADE,
                CONSTRAINT fk_pto_entries_user FOREIGN KEY (tenant_user_id) REFERENCES tenant_users(id),
                CONSTRAINT fk_pto_entries_team FOREIGN KEY (tenant_team_id) REFERENCES tenant_teams(id),
                CONSTRAINT fk_pto_entries_request FOREIGN KEY (request_id) REFERENCES paid_time_off_requests(id) ON DELETE SET NULL,
                CONSTRAINT fk_pto_entries_created_by FOREIGN KEY (created_by_user_id) REFERENCES tenant_users(id),
                CONSTRAINT fk_pto_entries_updated_by FOREIGN KEY (updated_by_user_id) REFERENCES tenant_users(id)
            )'
        );

        $this->db->exec(
            'CREATE TABLE IF NOT EXISTS tenant_user_paid_time_off (
                id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                tenant_id INT UNSIGNED NOT NULL,
                tenant_user_id INT UNSIGNED NOT NULL,
                calendar_year SMALLINT UNSIGNED NOT NULL,
                category_key VARCHAR(50) NOT NULL,
                yearly_hours DECIMAL(7,2) NOT NULL DEFAULT 0.00,
                used_adjustment_hours DECIMAL(7,2) NOT NULL DEFAULT 0.00,
                created_at DATETIME NOT NULL,
                updated_at DATETIME NOT NULL,
                UNIQUE KEY uniq_tenant_user_pto_year (tenant_id, tenant_user_id, calendar_year, category_key),
                CONSTRAINT fk_user_pto_tenant FOREIGN KEY (tenant_id) REFERENCES tenants(id) ON DELETE CASCADE,
                CONSTRAINT fk_user_pto_user FOREIGN KEY (tenant_user_id) REFERENCES tenant_users(id) ON DELETE CASCADE
            )'
        );

        $this->db->exec(
            'CREATE TABLE IF NOT EXISTS paid_time_off_adjustments (
                id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                tenant_id INT UNSIGNED NOT NULL,
                tenant_user_id INT UNSIGNED NOT NULL,
                calendar_year SMALLINT UNSIGNED NOT NULL,
                category_key VARCHAR(50) NOT NULL,
                hours DECIMAL(7,2) NOT NULL DEFAULT 0.00,
                note VARCHAR(100) NOT NULL DEFAULT \'Adjustment\',
                audit_note TEXT NULL,
                created_by_user_id INT UNSIGNED NOT NULL,
                created_at DATETIME NOT NULL,
                KEY idx_pto_adjustments_tenant_year (tenant_id, calendar_year, tenant_user_id),
                KEY idx_pto_adjustments_tenant_category (tenant_id, category_key, calendar_year),
                CONSTRAINT fk_pto_adjustments_tenant FOREIGN KEY (tenant_id) REFERENCES tenants(id) ON DELETE CASCADE,
                CONSTRAINT fk_pto_adjustments_user FOREIGN KEY (tenant_user_id) REFERENCES tenant_users(id) ON DELETE CASCADE,
                CONSTRAINT fk_pto_adjustments_created_by FOREIGN KEY (created_by_user_id) REFERENCES tenant_users(id)
            )'
        );

        $this->ensureCancelledRequestStatus();
    }

    public function categoryCatalog(): array
    {
        return paid_time_off_category_catalog();
    }

    public function settingsForTenant(int $tenantId): array
    {
        $storedSettings = array_merge($this->settings->defaults(), $this->settings->all($tenantId));
        $catalog = $this->categoryCatalog();
        $enabled = json_decode((string) ($storedSettings['paid_time_off_enabled_categories'] ?? ''), true);
        if (!is_array($enabled) || $enabled === []) {
            $enabled = array_keys($catalog);
        }

        $enabled = array_values(array_filter(
            array_map('strval', $enabled),
            static fn (string $key): bool => isset($catalog[$key])
        ));

        $categories = [];
        foreach ($catalog as $key => $label) {
            $categories[$key] = [
                'key' => $key,
                'label' => $label,
                'enabled' => in_array($key, $enabled, true),
                'default_yearly_hours' => $this->normalizeHours($storedSettings['paid_time_off_default_' . $key . '_hours'] ?? '0'),
                'rollover_max_hours' => $this->normalizeHours($storedSettings['paid_time_off_rollover_max_' . $key . '_hours'] ?? '0'),
            ];
        }

        return [
            'hours_per_day' => $this->normalizeHours($storedSettings['paid_time_off_hours_per_day'] ?? '8'),
            'categories' => $categories,
            'enabled_categories' => array_values(array_filter(
                $categories,
                static fn (array $category): bool => $category['enabled']
            )),
        ];
    }

    public function hoursPerDayForUser(int $tenantId, int $userId): string
    {
        if ($userId > 0) {
            $stmt = $this->db->prepare(
                'SELECT paid_time_off_hours_per_day
                 FROM tenant_users
                 WHERE tenant_id = :tenant_id AND id = :id
                 LIMIT 1'
            );
            $stmt->execute([
                'tenant_id' => $tenantId,
                'id' => $userId,
            ]);
            $userHours = $stmt->fetchColumn();
            if ($userHours !== false && (float) $userHours > 0) {
                return $this->normalizeHours($userHours);
            }
        }

        return $this->settingsForTenant($tenantId)['hours_per_day'];
    }

    public function userYearSettings(int $tenantId, int $userId, int $calendarYear): array
    {
        $cacheKey = $tenantId . ':' . $userId . ':' . $calendarYear;
        if (isset($this->userYearSettingsCache[$cacheKey])) {
            return $this->userYearSettingsCache[$cacheKey];
        }

        $tenantSettings = $this->settingsForTenant($tenantId);
        $stmt = $this->db->prepare(
            'SELECT category_key, yearly_hours, used_adjustment_hours, created_at, updated_at
             FROM tenant_user_paid_time_off
             WHERE tenant_id = :tenant_id
               AND tenant_user_id = :tenant_user_id
               AND calendar_year = :calendar_year'
        );
        $stmt->execute([
            'tenant_id' => $tenantId,
            'tenant_user_id' => $userId,
            'calendar_year' => $calendarYear,
        ]);

        $rowsByCategory = [];
        foreach ($stmt->fetchAll() as $row) {
            $rowsByCategory[(string) $row['category_key']] = $row;
        }

        $recordedUsedByCategory = $userId > 0
            ? $this->recordedUsedHoursForUser($tenantId, $userId, $calendarYear)
            : [];
        $userCreatedYear = $userId > 0 ? $this->userCreatedYear($tenantId, $userId) : null;
        $previousYearSettings = null;

        $result = [];
        foreach ($tenantSettings['categories'] as $key => $category) {
            $row = $rowsByCategory[$key] ?? null;
            $recordedUsedHours = (float) ($recordedUsedByCategory[$key] ?? 0.0);
            $usedAdjustmentHours = (float) ($row['used_adjustment_hours'] ?? 0.0);
            $rolloverHours = 0.0;
            $yearlyHours = array_key_exists($key, $rowsByCategory)
                ? (float) ($row['yearly_hours'] ?? 0.0)
                : (float) ($category['default_yearly_hours'] ?? 0.0);

            if (!array_key_exists($key, $rowsByCategory) && $userId > 0) {
                $rolloverMaxHours = (float) ($category['rollover_max_hours'] ?? 0.0);
                if ($rolloverMaxHours > 0 && $calendarYear > 2000 && ($userCreatedYear === null || $calendarYear > $userCreatedYear)) {
                    $previousYearSettings ??= $this->userYearSettings($tenantId, $userId, $calendarYear - 1);
                    $rolloverHours = min(
                        max((float) ($previousYearSettings[$key]['remaining_hours'] ?? 0.0), 0.0),
                        $rolloverMaxHours
                    );
                    $yearlyHours += $rolloverHours;
                }
            }

            $totalUsedHours = $recordedUsedHours + $usedAdjustmentHours;
            $remainingHours = $yearlyHours - $totalUsedHours;
            $result[$key] = [
                'key' => $key,
                'label' => $category['label'],
                'enabled' => $category['enabled'],
                'yearly_hours' => $this->normalizeHours($yearlyHours),
                'rollover_hours' => $this->normalizeHours($rolloverHours),
                'used_adjustment_hours' => $this->normalizeSignedHours($usedAdjustmentHours),
                'recorded_used_hours' => $this->normalizeHours($recordedUsedHours),
                'total_used_hours' => $this->normalizeHours($totalUsedHours),
                'remaining_hours' => $this->normalizeSignedHours($remainingHours),
                'created_at' => $row['created_at'] ?? null,
                'updated_at' => $row['updated_at'] ?? null,
            ];
        }

        $this->userYearSettingsCache[$cacheKey] = $result;

        return $result;
    }

    public function saveUserYearSettings(int $tenantId, int $userId, int $calendarYear, array $data, ?array $actor = null): void
    {
        $tenantSettings = $this->settingsForTenant($tenantId);
        $existingSettings = $this->userYearSettings($tenantId, $userId, $calendarYear);
        $insert = $this->db->prepare(
            'INSERT INTO tenant_user_paid_time_off (
                tenant_id, tenant_user_id, calendar_year, category_key, yearly_hours, used_adjustment_hours, created_at, updated_at
             ) VALUES (
                :tenant_id, :tenant_user_id, :calendar_year, :category_key, :yearly_hours, :used_adjustment_hours, NOW(), NOW()
             )
             ON DUPLICATE KEY UPDATE
                yearly_hours = VALUES(yearly_hours),
                used_adjustment_hours = VALUES(used_adjustment_hours),
                updated_at = NOW()'
        );

        $this->db->beginTransaction();
        try {
            foreach ($tenantSettings['categories'] as $key => $category) {
                $yearlyHours = $data[$key]['yearly_hours'] ?? $category['default_yearly_hours'];
                $currentUsedAdjustmentHours = (float) ($existingSettings[$key]['used_adjustment_hours'] ?? 0.0);
                $currentTotalUsedHours = (float) ($existingSettings[$key]['total_used_hours'] ?? 0.0);
                $submittedTotalUsedHours = max((float) ($data[$key]['used_hours'] ?? $data[$key]['used_adjustment_hours'] ?? $currentTotalUsedHours), 0.0);
                $usedHoursDelta = round($submittedTotalUsedHours - $currentTotalUsedHours, 2);
                $newUsedAdjustmentHours = $currentUsedAdjustmentHours + $usedHoursDelta;

                $insert->execute([
                    'tenant_id' => $tenantId,
                    'tenant_user_id' => $userId,
                    'calendar_year' => $calendarYear,
                    'category_key' => $key,
                    'yearly_hours' => $this->normalizeHours($yearlyHours),
                    'used_adjustment_hours' => $this->normalizeSignedHours($newUsedAdjustmentHours),
                ]);

                if ($actor !== null && abs($usedHoursDelta) >= 0.01) {
                    $this->logAdjustment(
                        $actor,
                        $userId,
                        $calendarYear,
                        $key,
                        $usedHoursDelta,
                        $currentTotalUsedHours,
                        $submittedTotalUsedHours
                    );
                }
            }

            $this->db->commit();
        } catch (\Throwable $exception) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $exception;
        }
    }

    public function submitRequest(
        array $actor,
        string $categoryKey,
        string $startDate,
        string $endDate,
        string $reason,
        bool $partialDay = false,
        string|int|float|null $partialDayHours = null
    ): int
    {
        $tenantId = (int) $actor['tenant_id'];
        $category = $this->requireEnabledCategory($tenantId, $categoryKey);
        $range = $partialDay
            ? $this->normalizeDateRange($startDate, $startDate)
            : $this->normalizeDateRange($startDate, $endDate);
        $teamId = $this->teams->firstTeamIdForUser($tenantId, (int) $actor['id']);
        $hoursPerDay = $this->hoursPerDayForUser($tenantId, (int) $actor['id']);

        if ($partialDay) {
            $hoursPerDay = $this->normalizeHours($partialDayHours);
            if ((float) $hoursPerDay <= 0) {
                abort(422, 'Partial day hours must be greater than zero.');
            }

            if ((float) $hoursPerDay > (float) $this->hoursPerDayForUser($tenantId, (int) $actor['id'])) {
                abort(422, 'Partial day hours cannot exceed the user paid time off hours per day setting.');
            }
        }

        $stmt = $this->db->prepare(
            'INSERT INTO paid_time_off_requests (
                tenant_id, tenant_user_id, tenant_team_id, category_key, start_date, end_date, hours_per_day, reason, status, created_at, updated_at
             ) VALUES (
                :tenant_id, :tenant_user_id, :tenant_team_id, :category_key, :start_date, :end_date, :hours_per_day, :reason, :status, NOW(), NOW()
             )'
        );
        $stmt->execute([
            'tenant_id' => $tenantId,
            'tenant_user_id' => (int) $actor['id'],
            'tenant_team_id' => $teamId,
            'category_key' => $category['key'],
            'start_date' => $range['start']->format('Y-m-d'),
            'end_date' => $range['end']->format('Y-m-d'),
            'hours_per_day' => $hoursPerDay,
            'reason' => $reason,
            'status' => 'pending',
        ]);

        return (int) $this->db->lastInsertId();
    }

    public function queue(int $tenantId, ?array $teamIds = null): array
    {
        $sql = 'SELECT r.*, u.full_name, t.name AS team_name
                FROM paid_time_off_requests r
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

        $sql .= ' ORDER BY r.created_at DESC, r.id DESC';
        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    public function pendingForUser(int $tenantId, int $userId, int $limit = 10): array
    {
        return $this->requestsForUser($tenantId, $userId, ['pending'], $limit);
    }

    public function requestsForUser(int $tenantId, int $userId, array $statuses = ['pending', 'approved'], int $limit = 10): array
    {
        $statuses = array_values(array_filter(
            array_map('strval', $statuses),
            static fn (string $status): bool => in_array($status, ['pending', 'approved', 'denied', 'cancelled'], true)
        ));
        if ($statuses === []) {
            return [];
        }

        $placeholders = [];
        $params = [
            'tenant_id' => $tenantId,
            'user_id' => $userId,
        ];
        foreach ($statuses as $index => $status) {
            $key = ':status_' . $index;
            $placeholders[] = $key;
            $params['status_' . $index] = $status;
        }

        $stmt = $this->db->prepare(
            'SELECT r.*, t.name AS team_name
             FROM paid_time_off_requests r
             LEFT JOIN tenant_teams t ON t.id = r.tenant_team_id
             WHERE r.tenant_id = :tenant_id
               AND r.tenant_user_id = :user_id
               AND r.status IN (' . implode(',', $placeholders) . ')
             ORDER BY r.updated_at DESC, r.id DESC
             LIMIT ' . max(1, (int) $limit)
        );
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    public function upcomingRequestsForUser(int $tenantId, int $userId, string $fromDate, array $statuses = ['pending', 'approved'], int $limit = 20): array
    {
        $statuses = array_values(array_filter(
            array_map('strval', $statuses),
            static fn (string $status): bool => in_array($status, ['pending', 'approved', 'denied', 'cancelled'], true)
        ));
        if ($statuses === []) {
            return [];
        }

        $placeholders = [];
        $params = [
            'tenant_id' => $tenantId,
            'user_id' => $userId,
            'from_date' => (new DateTimeImmutable($fromDate))->format('Y-m-d'),
        ];
        foreach ($statuses as $index => $status) {
            $key = ':upcoming_status_' . $index;
            $placeholders[] = $key;
            $params['upcoming_status_' . $index] = $status;
        }

        $stmt = $this->db->prepare(
            'SELECT r.*, t.name AS team_name
             FROM paid_time_off_requests r
             LEFT JOIN tenant_teams t ON t.id = r.tenant_team_id
             WHERE r.tenant_id = :tenant_id
               AND r.tenant_user_id = :user_id
               AND r.status IN (' . implode(',', $placeholders) . ')
               AND r.start_date > :from_date
             ORDER BY r.start_date ASC, r.id ASC
             LIMIT ' . max(1, (int) $limit)
        );
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    public function reviewRequest(array $actor, int $requestId, string $decision, string $reviewNote): ?array
    {
        $stmt = $this->db->prepare(
            'SELECT * FROM paid_time_off_requests WHERE tenant_id = :tenant_id AND id = :id'
        );
        $stmt->execute([
            'tenant_id' => (int) $actor['tenant_id'],
            'id' => $requestId,
        ]);
        $request = $stmt->fetch();
        if (!$request || !in_array((string) ($request['status'] ?? ''), ['pending', 'approved'], true)) {
            return null;
        }

        if (($actor['role'] ?? '') === 'manager') {
            $managedTeamIds = $this->teams->managedTeamIdsForUser((int) $actor['tenant_id'], (int) $actor['id']);
            if (!in_array((int) ($request['tenant_team_id'] ?? 0), $managedTeamIds, true)) {
                return null;
            }
        }

        $approved = $decision === 'approved';
        $wasApproved = (string) $request['status'] === 'approved';

        $this->db->beginTransaction();
        try {
            if ($approved) {
                $this->replaceEntriesForRequest(
                    $request,
                    (int) $actor['id'],
                    trim('Approved by ' . $actor['full_name'] . '. ' . $reviewNote)
                );
            } elseif ($wasApproved) {
                $deleteEntries = $this->db->prepare(
                    'DELETE FROM paid_time_off_entries
                     WHERE tenant_id = :tenant_id AND request_id = :request_id'
                );
                $deleteEntries->execute([
                    'tenant_id' => (int) $request['tenant_id'],
                    'request_id' => (int) $request['id'],
                ]);
            }

            $update = $this->db->prepare(
                'UPDATE paid_time_off_requests
                 SET status = :status,
                     review_note = :review_note,
                     reviewed_by_user_id = :reviewed_by_user_id,
                     reviewed_at = NOW(),
                     updated_at = NOW()
                 WHERE id = :id'
            );
            $update->execute([
                'status' => $approved ? 'approved' : 'denied',
                'review_note' => $reviewNote,
                'reviewed_by_user_id' => (int) $actor['id'],
                'id' => $requestId,
            ]);

            $this->db->commit();
        } catch (\Throwable $exception) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $exception;
        }

        return $approved ? $this->findRequest((int) $actor['tenant_id'], $requestId) : null;
    }

    public function cancelRequestForUser(array $actor, int $requestId): string
    {
        $tenantId = (int) $actor['tenant_id'];
        $userId = (int) $actor['id'];
        $request = $this->findRequest($tenantId, $requestId);
        if (!$request || (int) ($request['tenant_user_id'] ?? 0) !== $userId) {
            return 'Paid time off request not found.';
        }

        if (!in_array((string) ($request['status'] ?? ''), ['pending', 'approved'], true)) {
            return 'This paid time off request cannot be cancelled.';
        }

        $today = current_datetime_for_timezone((string) ($actor['app_timezone'] ?? 'UTC'), 'Y-m-d');
        if ((string) ($request['start_date'] ?? '') <= $today) {
            return 'Only future paid time off requests can be cancelled.';
        }

        $this->db->beginTransaction();
        try {
            if ((string) $request['status'] === 'approved') {
                $deleteEntries = $this->db->prepare(
                    'DELETE FROM paid_time_off_entries
                     WHERE tenant_id = :tenant_id AND request_id = :request_id'
                );
                $deleteEntries->execute([
                    'tenant_id' => $tenantId,
                    'request_id' => $requestId,
                ]);
            }

            $update = $this->db->prepare(
                'UPDATE paid_time_off_requests
                 SET status = :status,
                     review_note = :review_note,
                     reviewed_by_user_id = :reviewed_by_user_id,
                     reviewed_at = NOW(),
                     updated_at = NOW()
                 WHERE tenant_id = :tenant_id AND id = :id'
            );
            $update->execute([
                'status' => 'cancelled',
                'review_note' => trim((string) ($request['review_note'] ?? '') . ' Cancelled by ' . ($actor['full_name'] ?? 'user') . '.'),
                'reviewed_by_user_id' => $userId,
                'tenant_id' => $tenantId,
                'id' => $requestId,
            ]);

            $this->db->commit();
        } catch (\Throwable $exception) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $exception;
        }

        return 'Paid time off request cancelled.';
    }

    public function addManualRange(
        array $actor,
        int $targetUserId,
        int $teamId,
        string $categoryKey,
        string $startDate,
        string $endDate,
        string $note,
        bool $partialDay = false,
        string|int|float|null $partialDayHours = null
    ): void
    {
        $tenantId = (int) $actor['tenant_id'];
        $category = $this->requireEnabledCategory($tenantId, $categoryKey);
        $teamIdsForUser = $this->teams->teamIdsForUser($tenantId, $targetUserId);
        if (!in_array($teamId, $teamIdsForUser, true)) {
            abort(422, 'The selected employee is not assigned to that team.');
        }

        $hoursPerEntry = $this->hoursPerDayForUser($tenantId, $targetUserId);
        $range = $this->normalizeDateRange($startDate, $endDate);

        if ($partialDay) {
            $range = $this->normalizeDateRange($startDate, $startDate);
            $hoursPerEntry = $this->normalizeHours($partialDayHours);
            if ((float) $hoursPerEntry <= 0) {
                abort(422, 'Partial day hours must be greater than zero.');
            }

            if ((float) $hoursPerEntry > (float) $this->hoursPerDayForUser($tenantId, $targetUserId)) {
                abort(422, 'Partial day hours cannot exceed the user paid time off hours per day setting.');
            }
        }

        $insert = $this->db->prepare(
            'INSERT INTO paid_time_off_entries (
                tenant_id, tenant_user_id, tenant_team_id, category_key, pto_date, hours, note, audit_note, source_type, request_id, created_by_user_id, updated_by_user_id, created_at, updated_at
             ) VALUES (
                :tenant_id, :tenant_user_id, :tenant_team_id, :category_key, :pto_date, :hours, :note, :audit_note, :source_type, NULL, :created_by_user_id, :updated_by_user_id, NOW(), NOW()
             )'
        );

        foreach ($this->datesInRange($range['start'], $range['end']) as $date) {
            $insert->execute([
                'tenant_id' => $tenantId,
                'tenant_user_id' => $targetUserId,
                'tenant_team_id' => $teamId,
                'category_key' => $category['key'],
                'pto_date' => $date->format('Y-m-d'),
                'hours' => $hoursPerEntry,
                'note' => $note,
                'audit_note' => trim('Manual PTO entry by ' . $actor['full_name'] . '. ' . $note),
                'source_type' => 'manual',
                'created_by_user_id' => (int) $actor['id'],
                'updated_by_user_id' => (int) $actor['id'],
            ]);
        }
    }

    public function entriesForUserInRange(int $tenantId, int $userId, string $start, string $end, ?array $teamIds = null): array
    {
        $sql = 'SELECT e.*, t.name AS team_name, creator.full_name AS actor_name
                FROM paid_time_off_entries e
                LEFT JOIN tenant_teams t ON t.id = e.tenant_team_id
                LEFT JOIN tenant_users creator ON creator.id = e.updated_by_user_id
                WHERE e.tenant_id = :tenant_id
                  AND e.tenant_user_id = :tenant_user_id
                  AND e.pto_date BETWEEN :start_date AND :end_date';
        $params = [
            'tenant_id' => $tenantId,
            'tenant_user_id' => $userId,
            'start_date' => (new DateTimeImmutable($start))->format('Y-m-d'),
            'end_date' => (new DateTimeImmutable($end))->format('Y-m-d'),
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

            $sql .= ' AND e.tenant_team_id IN (' . implode(',', $placeholders) . ')';
        }

        $sql .= ' ORDER BY e.pto_date DESC, e.id DESC';
        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    public function findEntry(int $tenantId, int $entryId): ?array
    {
        $stmt = $this->db->prepare(
            'SELECT e.*, t.name AS team_name
             FROM paid_time_off_entries e
             LEFT JOIN tenant_teams t ON t.id = e.tenant_team_id
             WHERE e.tenant_id = :tenant_id AND e.id = :id
             LIMIT 1'
        );
        $stmt->execute([
            'tenant_id' => $tenantId,
            'id' => $entryId,
        ]);

        return $stmt->fetch() ?: null;
    }

    public function updateEntryHours(array $actor, int $entryId, string|int|float|null $hours, string $note): void
    {
        $entry = $this->findEntry((int) $actor['tenant_id'], $entryId);
        if (!$entry) {
            return;
        }

        $normalizedHours = $this->normalizeHours($hours);
        if ((float) $normalizedHours <= 0) {
            abort(422, 'Paid time off hours must be greater than zero.');
        }

        $stmt = $this->db->prepare(
            'UPDATE paid_time_off_entries
             SET hours = :hours,
                 note = :note,
                 audit_note = :audit_note,
                 updated_by_user_id = :updated_by,
                 updated_at = NOW()
             WHERE tenant_id = :tenant_id AND id = :id'
        );
        $stmt->execute([
            'tenant_id' => (int) $actor['tenant_id'],
            'id' => $entryId,
            'hours' => $normalizedHours,
            'note' => $note,
            'audit_note' => trim(sprintf(
                'Edited by %s. Hours changed from %s to %s. %s',
                (string) ($actor['full_name'] ?? 'Unknown user'),
                $this->normalizeHours($entry['hours'] ?? 0),
                $normalizedHours,
                $note
            )),
            'updated_by' => (int) $actor['id'],
        ]);
    }

    public function deleteEntry(array $actor, int $entryId, string $note): void
    {
        $entry = $this->findEntry((int) $actor['tenant_id'], $entryId);
        if (!$entry) {
            return;
        }

        $stmt = $this->db->prepare(
            'DELETE FROM paid_time_off_entries
             WHERE tenant_id = :tenant_id AND id = :id'
        );
        $stmt->execute([
            'tenant_id' => (int) $actor['tenant_id'],
            'id' => $entryId,
        ]);
    }

    public function totalsForPeriod(int $tenantId, string $start, string $end, ?int $teamId = null, ?array $teamIds = null): array
    {
        $sql = 'SELECT e.tenant_user_id AS user_id,
                       e.tenant_team_id AS team_id,
                       e.category_key,
                       SUM(e.hours) AS hours
                FROM paid_time_off_entries e
                WHERE e.tenant_id = :tenant_id
                  AND e.pto_date BETWEEN :start_date AND :end_date';
        $params = [
            'tenant_id' => $tenantId,
            'start_date' => (new DateTimeImmutable($start))->format('Y-m-d'),
            'end_date' => (new DateTimeImmutable($end))->format('Y-m-d'),
        ];

        if ($teamId !== null) {
            $sql .= ' AND e.tenant_team_id = :team_id';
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
            $sql .= ' AND e.tenant_team_id IN (' . implode(',', $placeholders) . ')';
        }

        $sql .= ' GROUP BY e.tenant_user_id, e.tenant_team_id, e.category_key';
        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);

        $totals = [];
        foreach ($stmt->fetchAll() as $row) {
            $totals[(int) $row['user_id']][(int) ($row['team_id'] ?? 0)][(string) $row['category_key']] = (float) $row['hours'];
        }

        return $totals;
    }

    public function reportBalances(
        int $tenantId,
        int $calendarYear,
        ?int $teamId = null,
        ?int $userId = null,
        ?array $teamIds = null,
        string $sortBy = 'employee',
        string $sortDirection = 'asc'
    ): array
    {
        $categories = $this->settingsForTenant($tenantId)['categories'];
        $sql = 'SELECT u.id AS user_id,
                       u.full_name,
                       u.email,
                       GROUP_CONCAT(DISTINCT t.name ORDER BY t.name SEPARATOR ", ") AS team_names
                FROM tenant_users u
                LEFT JOIN tenant_team_users tu ON tu.tenant_user_id = u.id
                LEFT JOIN tenant_teams t ON t.id = tu.tenant_team_id
                WHERE u.tenant_id = :tenant_id
                  AND u.is_active = 1';
        $params = ['tenant_id' => $tenantId];

        if ($userId !== null) {
            $sql .= ' AND u.id = :user_id';
            $params['user_id'] = $userId;
        }

        if ($teamId !== null) {
            $sql .= ' AND tu.tenant_team_id = :team_id';
            $params['team_id'] = $teamId;
        } elseif ($teamIds !== null) {
            if ($teamIds === []) {
                return [];
            }
            $placeholders = [];
            foreach (array_values($teamIds) as $index => $allowedTeamId) {
                $key = ':team_filter_' . $index;
                $placeholders[] = $key;
                $params['team_filter_' . $index] = (int) $allowedTeamId;
            }
            $sql .= ' AND tu.tenant_team_id IN (' . implode(',', $placeholders) . ')';
        }

        $sql .= " AND u.role IN ('user', 'self_managed')
                  GROUP BY u.id
                  ORDER BY u.full_name";
        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        $users = $stmt->fetchAll();

        $usedSql = 'SELECT tenant_user_id, category_key, SUM(hours) AS used_hours
                    FROM paid_time_off_entries
                    WHERE tenant_id = :tenant_id
                      AND YEAR(pto_date) = :calendar_year';
        $usedParams = [
            'tenant_id' => $tenantId,
            'calendar_year' => $calendarYear,
        ];
        if ($teamId !== null) {
            $usedSql .= ' AND tenant_team_id = :used_team_id';
            $usedParams['used_team_id'] = $teamId;
        } elseif ($teamIds !== null) {
            $placeholders = [];
            foreach (array_values($teamIds) as $index => $allowedTeamId) {
                $key = ':used_team_filter_' . $index;
                $placeholders[] = $key;
                $usedParams['used_team_filter_' . $index] = (int) $allowedTeamId;
            }
            $usedSql .= ' AND tenant_team_id IN (' . implode(',', $placeholders) . ')';
        }
        $usedSql .= ' GROUP BY tenant_user_id, category_key';
        $usedStmt = $this->db->prepare($usedSql);
        $usedStmt->execute($usedParams);
        $usedByUser = [];
        foreach ($usedStmt->fetchAll() as $row) {
            $usedByUser[(int) $row['tenant_user_id']][(string) $row['category_key']] = (float) $row['used_hours'];
        }

        $detailSql = 'SELECT e.tenant_user_id,
                             e.category_key,
                             e.pto_date,
                             e.hours,
                             e.note,
                             t.name AS team_name
                      FROM paid_time_off_entries e
                      LEFT JOIN tenant_teams t ON t.id = e.tenant_team_id
                      WHERE e.tenant_id = :tenant_id
                        AND YEAR(e.pto_date) = :calendar_year';
        $detailParams = [
            'tenant_id' => $tenantId,
            'calendar_year' => $calendarYear,
        ];
        if ($userId !== null) {
            $detailSql .= ' AND e.tenant_user_id = :detail_user_id';
            $detailParams['detail_user_id'] = $userId;
        }
        if ($teamId !== null) {
            $detailSql .= ' AND e.tenant_team_id = :detail_team_id';
            $detailParams['detail_team_id'] = $teamId;
        } elseif ($teamIds !== null) {
            if ($teamIds === []) {
                return [];
            }

            $placeholders = [];
            foreach (array_values($teamIds) as $index => $allowedTeamId) {
                $key = ':detail_team_filter_' . $index;
                $placeholders[] = $key;
                $detailParams['detail_team_filter_' . $index] = (int) $allowedTeamId;
            }

            $detailSql .= ' AND e.tenant_team_id IN (' . implode(',', $placeholders) . ')';
        }
        $detailSql .= ' ORDER BY e.tenant_user_id, e.pto_date DESC, e.id DESC';
        $detailStmt = $this->db->prepare($detailSql);
        $detailStmt->execute($detailParams);
        $entriesByUser = [];
        foreach ($detailStmt->fetchAll() as $entry) {
            $entriesByUser[(int) $entry['tenant_user_id']][] = [
                'pto_date' => (string) $entry['pto_date'],
                'category_key' => (string) $entry['category_key'],
                'hours' => (float) $entry['hours'],
                'team_name' => (string) ($entry['team_name'] ?: 'Unassigned'),
                'note' => (string) ($entry['note'] ?? ''),
                '_sort_datetime' => (string) $entry['pto_date'] . ' 23:59:59',
            ];
        }

        $adjustmentSql = 'SELECT a.tenant_user_id,
                                 a.category_key,
                                 a.hours,
                                 a.note,
                                 a.created_at
                          FROM paid_time_off_adjustments a
                          WHERE a.tenant_id = :tenant_id
                            AND a.calendar_year = :calendar_year';
        $adjustmentParams = [
            'tenant_id' => $tenantId,
            'calendar_year' => $calendarYear,
        ];
        if ($userId !== null) {
            $adjustmentSql .= ' AND a.tenant_user_id = :adjustment_user_id';
            $adjustmentParams['adjustment_user_id'] = $userId;
        }
        $adjustmentSql .= ' ORDER BY a.tenant_user_id, a.created_at DESC, a.id DESC';
        $adjustmentStmt = $this->db->prepare($adjustmentSql);
        $adjustmentStmt->execute($adjustmentParams);
        $loggedAdjustmentsByUser = [];
        $loggedAdjustmentTotals = [];
        foreach ($adjustmentStmt->fetchAll() as $adjustment) {
            $adjustmentUserId = (int) $adjustment['tenant_user_id'];
            $categoryKey = (string) $adjustment['category_key'];
            $adjustmentHours = (float) $adjustment['hours'];
            $loggedAdjustmentsByUser[$adjustmentUserId][] = [
                'pto_date' => substr((string) $adjustment['created_at'], 0, 10),
                'category_key' => $categoryKey,
                'hours' => $adjustmentHours,
                'team_name' => '—',
                'note' => trim((string) ($adjustment['note'] ?? '')) !== '' ? (string) $adjustment['note'] : 'Adjustment',
                '_sort_datetime' => (string) $adjustment['created_at'],
            ];
            $loggedAdjustmentTotals[$adjustmentUserId][$categoryKey] = ($loggedAdjustmentTotals[$adjustmentUserId][$categoryKey] ?? 0.0) + $adjustmentHours;
        }

        $report = [];
        foreach ($users as $user) {
            $userSettings = $this->userYearSettings($tenantId, (int) $user['user_id'], $calendarYear);
            $userIdValue = (int) $user['user_id'];
            $detailEntries = array_merge(
                $entriesByUser[$userIdValue] ?? [],
                $loggedAdjustmentsByUser[$userIdValue] ?? []
            );
            $row = [
                'user_id' => $userIdValue,
                'full_name' => (string) $user['full_name'],
                'team_names' => (string) ($user['team_names'] ?: 'Unassigned'),
                'entries' => [],
                'categories' => [],
                'total_allocated_hours' => 0.0,
                'total_used_hours' => 0.0,
                'total_remaining_hours' => 0.0,
            ];

            foreach ($categories as $key => $category) {
                if (!$category['enabled']) {
                    continue;
                }

                $allocated = (float) ($userSettings[$key]['yearly_hours'] ?? 0);
                $adjustment = (float) ($userSettings[$key]['used_adjustment_hours'] ?? 0);
                $used = (float) ($usedByUser[$userIdValue][$key] ?? 0);
                $totalUsed = $adjustment + $used;
                $remaining = $allocated - $totalUsed;
                $legacyAdjustment = round($adjustment - (float) ($loggedAdjustmentTotals[$userIdValue][$key] ?? 0.0), 2);

                if (abs($legacyAdjustment) >= 0.01) {
                    $legacyAdjustmentTimestamp = (string) ($userSettings[$key]['created_at'] ?? $userSettings[$key]['updated_at'] ?? sprintf('%04d-01-01 00:00:00', $calendarYear));
                    $detailEntries[] = [
                        'pto_date' => substr($legacyAdjustmentTimestamp, 0, 10),
                        'category_key' => $key,
                        'hours' => $legacyAdjustment,
                        'team_name' => '—',
                        'note' => 'Adjustment',
                        '_sort_datetime' => $legacyAdjustmentTimestamp,
                    ];
                }

                $row['categories'][$key] = [
                    'label' => $category['label'],
                    'allocated_hours' => $allocated,
                    'used_adjustment_hours' => $adjustment,
                    'recorded_used_hours' => $used,
                    'total_used_hours' => $totalUsed,
                    'remaining_hours' => $remaining,
                ];
                $row['total_allocated_hours'] += $allocated;
                $row['total_used_hours'] += $totalUsed;
                $row['total_remaining_hours'] += $remaining;
            }

            usort($detailEntries, static function (array $left, array $right): int {
                return strcmp((string) ($right['_sort_datetime'] ?? ''), (string) ($left['_sort_datetime'] ?? ''));
            });
            foreach ($detailEntries as &$detailEntry) {
                unset($detailEntry['_sort_datetime']);
            }
            unset($detailEntry);
            $row['entries'] = $detailEntries;

            $report[] = $row;
        }

        $this->sortBalanceReport($report, $sortBy, $sortDirection);

        return $report;
    }

    private function sortBalanceReport(array &$report, string $sortBy, string $sortDirection): void
    {
        $direction = strtolower($sortDirection) === 'desc' ? -1 : 1;
        $sortBy = $sortBy !== '' ? $sortBy : 'employee';

        usort($report, function (array $left, array $right) use ($sortBy, $direction): int {
            $comparison = match ($sortBy) {
                'employee_last' => $this->compareText($this->lastNameKey((string) $left['full_name']), $this->lastNameKey((string) $right['full_name'])),
                'teams' => $this->compareText((string) $left['team_names'], (string) $right['team_names']),
                'total_allocated' => $this->compareNumber((float) $left['total_allocated_hours'], (float) $right['total_allocated_hours']),
                'total_used' => $this->compareNumber((float) $left['total_used_hours'], (float) $right['total_used_hours']),
                'total_remaining' => $this->compareNumber((float) $left['total_remaining_hours'], (float) $right['total_remaining_hours']),
                default => $this->compareBalanceCategory($left, $right, $sortBy),
            };

            if ($comparison === 0) {
                $comparison = $this->compareText((string) $left['full_name'], (string) $right['full_name']);
            }

            if ($comparison === 0) {
                $comparison = $this->compareText((string) $left['team_names'], (string) $right['team_names']);
            }

            return $comparison * $direction;
        });
    }

    private function compareBalanceCategory(array $left, array $right, string $sortBy): int
    {
        foreach ([
            'pto_allocated:' => 'allocated_hours',
            'pto_used:' => 'total_used_hours',
            'pto_remaining:' => 'remaining_hours',
        ] as $prefix => $valueKey) {
            if (!str_starts_with($sortBy, $prefix)) {
                continue;
            }

            $categoryKey = substr($sortBy, strlen($prefix));
            return $this->compareNumber(
                (float) ($left['categories'][$categoryKey][$valueKey] ?? 0),
                (float) ($right['categories'][$categoryKey][$valueKey] ?? 0)
            );
        }

        return $this->compareText((string) $left['full_name'], (string) $right['full_name']);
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

    public function approvedRequestUser(int $tenantId, int $requestId): ?array
    {
        $stmt = $this->db->prepare(
            'SELECT u.full_name, u.email, r.category_key, r.start_date, r.end_date
             FROM paid_time_off_requests r
             JOIN tenant_users u ON u.id = r.tenant_user_id
             WHERE r.tenant_id = :tenant_id AND r.id = :id
             LIMIT 1'
        );
        $stmt->execute([
            'tenant_id' => $tenantId,
            'id' => $requestId,
        ]);
        return $stmt->fetch() ?: null;
    }

    public function findRequest(int $tenantId, int $requestId): ?array
    {
        $stmt = $this->db->prepare(
            'SELECT * FROM paid_time_off_requests WHERE tenant_id = :tenant_id AND id = :id LIMIT 1'
        );
        $stmt->execute([
            'tenant_id' => $tenantId,
            'id' => $requestId,
        ]);
        return $stmt->fetch() ?: null;
    }

    private function replaceEntriesForRequest(array $request, int $actorUserId, string $auditNote): void
    {
        $delete = $this->db->prepare(
            'DELETE FROM paid_time_off_entries WHERE tenant_id = :tenant_id AND request_id = :request_id'
        );
        $delete->execute([
            'tenant_id' => (int) $request['tenant_id'],
            'request_id' => (int) $request['id'],
        ]);

        $insert = $this->db->prepare(
            'INSERT INTO paid_time_off_entries (
                tenant_id, tenant_user_id, tenant_team_id, category_key, pto_date, hours, note, audit_note, source_type, request_id, created_by_user_id, updated_by_user_id, created_at, updated_at
             ) VALUES (
                :tenant_id, :tenant_user_id, :tenant_team_id, :category_key, :pto_date, :hours, :note, :audit_note, :source_type, :request_id, :created_by_user_id, :updated_by_user_id, NOW(), NOW()
             )'
        );

        foreach ($this->datesInRange(new DateTimeImmutable((string) $request['start_date']), new DateTimeImmutable((string) $request['end_date'])) as $date) {
            $insert->execute([
                'tenant_id' => (int) $request['tenant_id'],
                'tenant_user_id' => (int) $request['tenant_user_id'],
                'tenant_team_id' => $request['tenant_team_id'] !== null ? (int) $request['tenant_team_id'] : null,
                'category_key' => (string) $request['category_key'],
                'pto_date' => $date->format('Y-m-d'),
                'hours' => $this->normalizeHours($request['hours_per_day'] ?? '8'),
                'note' => (string) ($request['reason'] ?? ''),
                'audit_note' => $auditNote,
                'source_type' => 'request',
                'request_id' => (int) $request['id'],
                'created_by_user_id' => $actorUserId,
                'updated_by_user_id' => $actorUserId,
            ]);
        }
    }

    private function ensureCancelledRequestStatus(): void
    {
        $stmt = $this->db->query("SHOW COLUMNS FROM paid_time_off_requests LIKE 'status'");
        $column = $stmt ? $stmt->fetch() : false;
        if ($column && str_contains((string) ($column['Type'] ?? $column['type'] ?? ''), "'cancelled'")) {
            return;
        }

        $this->db->exec(
            "ALTER TABLE paid_time_off_requests
             MODIFY COLUMN status ENUM('pending', 'approved', 'denied', 'cancelled') NOT NULL DEFAULT 'pending'"
        );
    }

    private function requireEnabledCategory(int $tenantId, string $categoryKey): array
    {
        $settings = $this->settingsForTenant($tenantId);
        $category = $settings['categories'][$categoryKey] ?? null;
        if (!$category || !$category['enabled']) {
            abort(422, 'The selected paid time off category is not enabled.');
        }

        return $category;
    }

    private function normalizeDateRange(string $startDate, string $endDate): array
    {
        $start = new DateTimeImmutable($startDate !== '' ? $startDate : 'today');
        $end = new DateTimeImmutable($endDate !== '' ? $endDate : $start->format('Y-m-d'));
        if ($end < $start) {
            [$start, $end] = [$end, $start];
        }

        return ['start' => $start, 'end' => $end];
    }

    private function datesInRange(DateTimeImmutable $start, DateTimeImmutable $end): iterable
    {
        return new DatePeriod($start, new DateInterval('P1D'), $end->modify('+1 day'));
    }

    private function recordedUsedHoursForUser(int $tenantId, int $userId, int $calendarYear): array
    {
        $cacheKey = $tenantId . ':' . $userId . ':' . $calendarYear;
        if (isset($this->recordedUsedHoursCache[$cacheKey])) {
            return $this->recordedUsedHoursCache[$cacheKey];
        }

        $stmt = $this->db->prepare(
            'SELECT category_key, SUM(hours) AS used_hours
             FROM paid_time_off_entries
             WHERE tenant_id = :tenant_id
               AND tenant_user_id = :tenant_user_id
               AND YEAR(pto_date) = :calendar_year
             GROUP BY category_key'
        );
        $stmt->execute([
            'tenant_id' => $tenantId,
            'tenant_user_id' => $userId,
            'calendar_year' => $calendarYear,
        ]);

        $totals = [];
        foreach ($stmt->fetchAll() as $row) {
            $totals[(string) $row['category_key']] = (float) $row['used_hours'];
        }

        $this->recordedUsedHoursCache[$cacheKey] = $totals;

        return $totals;
    }

    private function userCreatedYear(int $tenantId, int $userId): ?int
    {
        $cacheKey = $tenantId . ':' . $userId;
        if (array_key_exists($cacheKey, $this->userCreatedYearCache)) {
            return $this->userCreatedYearCache[$cacheKey];
        }

        $stmt = $this->db->prepare(
            'SELECT YEAR(created_at) AS created_year
             FROM tenant_users
             WHERE tenant_id = :tenant_id AND id = :id
             LIMIT 1'
        );
        $stmt->execute([
            'tenant_id' => $tenantId,
            'id' => $userId,
        ]);
        $createdYear = $stmt->fetchColumn();
        $this->userCreatedYearCache[$cacheKey] = $createdYear !== false ? (int) $createdYear : null;

        return $this->userCreatedYearCache[$cacheKey];
    }

    private function logAdjustment(
        array $actor,
        int $targetUserId,
        int $calendarYear,
        string $categoryKey,
        float $hoursDelta,
        float $previousTotalUsedHours,
        float $newTotalUsedHours
    ): void {
        $stmt = $this->db->prepare(
            'INSERT INTO paid_time_off_adjustments (
                tenant_id, tenant_user_id, calendar_year, category_key, hours, note, audit_note, created_by_user_id, created_at
             ) VALUES (
                :tenant_id, :tenant_user_id, :calendar_year, :category_key, :hours, :note, :audit_note, :created_by_user_id, NOW()
             )'
        );
        $stmt->execute([
            'tenant_id' => (int) $actor['tenant_id'],
            'tenant_user_id' => $targetUserId,
            'calendar_year' => $calendarYear,
            'category_key' => $categoryKey,
            'hours' => $this->normalizeSignedHours($hoursDelta),
            'note' => 'Adjustment',
            'audit_note' => sprintf(
                'Adjusted by %s. Used hours changed from %s to %s.',
                (string) ($actor['full_name'] ?? 'Unknown user'),
                $this->normalizeHours($previousTotalUsedHours),
                $this->normalizeHours($newTotalUsedHours)
            ),
            'created_by_user_id' => (int) $actor['id'],
        ]);
    }

    private function normalizeHours(string|int|float|null $value): string
    {
        return number_format(max((float) $value, 0), 2, '.', '');
    }

    private function normalizeSignedHours(string|int|float|null $value): string
    {
        return number_format((float) $value, 2, '.', '');
    }
}
