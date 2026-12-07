<?php

declare(strict_types=1);

namespace App\Services;

use PDO;

final class TenantSettingsService
{
    public function __construct(private PDO $db)
    {
    }

    public function all(int $tenantId): array
    {
        $stmt = $this->db->prepare(
            'SELECT setting_key, setting_value FROM tenant_settings WHERE tenant_id = :tenant_id'
        );
        $stmt->execute(['tenant_id' => $tenantId]);

        $settings = [];
        foreach ($stmt->fetchAll() as $row) {
            $settings[$row['setting_key']] = $row['setting_value'];
        }

        return $settings;
    }

    public function get(int $tenantId, string $key, ?string $default = null): ?string
    {
        $stmt = $this->db->prepare(
            'SELECT setting_value FROM tenant_settings WHERE tenant_id = :tenant_id AND setting_key = :key'
        );
        $stmt->execute([
            'tenant_id' => $tenantId,
            'key' => $key,
        ]);
        $value = $stmt->fetchColumn();
        return $value === false ? $default : (string) $value;
    }

    public function setMany(int $tenantId, array $settings): void
    {
        $stmt = $this->db->prepare(
            'INSERT INTO tenant_settings (tenant_id, setting_key, setting_value, created_at, updated_at)
             VALUES (:tenant_id, :setting_key, :setting_value, NOW(), NOW())
             ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value), updated_at = NOW()'
        );

        foreach ($settings as $key => $value) {
            $stmt->execute([
                'tenant_id' => $tenantId,
                'setting_key' => $key,
                'setting_value' => (string) $value,
            ]);
        }
    }

    public function defaults(): array
    {
        return [
            'app_name' => 'TimeClock',
            'app_timezone' => 'America/Chicago',
            'time_format' => '12',
            'app_header_color' => '#162949',
            'app_background_color' => '#b3bdcc',
            'app_button_color' => '#162949',
            'app_button_text_color' => '#ffffff',
            'app_clock_card_color' => '#162949',
            'app_header_logo' => '/timeclock/public/assets/img/logo-darkbg.png',
            'app_login_logo' => '/timeclock/public/assets/img/logo-lightbg.png',
            'app_favicon' => '/timeclock/public/assets/img/icon.png',
            'allow_all_public_ips' => '1',
            'login_allowed_public_ips' => '',
            'login_blocked_public_ips' => '',
            'login_identifier_mode' => 'username',
            'allow_manager_user_delete' => '0',
            'pay_period_cadence' => 'biweekly',
            'pay_period_start_date' => date('Y-m-d 00:00:00'),
            'paid_time_off_enabled_categories' => '["vacation","sick","holiday","personal_days","pto"]',
            'paid_time_off_hours_per_day' => '8.00',
            'paid_time_off_default_vacation_hours' => '0.00',
            'paid_time_off_default_sick_hours' => '0.00',
            'paid_time_off_default_holiday_hours' => '0.00',
            'paid_time_off_default_personal_days_hours' => '0.00',
            'paid_time_off_default_pto_hours' => '0.00',
            'paid_time_off_rollover_max_vacation_hours' => '0.00',
            'paid_time_off_rollover_max_sick_hours' => '0.00',
            'paid_time_off_rollover_max_holiday_hours' => '0.00',
            'paid_time_off_rollover_max_personal_days_hours' => '0.00',
            'paid_time_off_rollover_max_pto_hours' => '0.00',
        ];
    }
}
