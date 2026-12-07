<?php

declare(strict_types=1);

namespace App\Services;

use PDO;

final class PlatformSettingsService
{
    public function __construct(private PDO $db)
    {
    }

    public function ensureTable(): void
    {
        $this->db->exec(
            'CREATE TABLE IF NOT EXISTS platform_settings (
                id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                setting_key VARCHAR(150) NOT NULL UNIQUE,
                setting_value TEXT NOT NULL,
                created_at DATETIME NOT NULL,
                updated_at DATETIME NOT NULL
            )'
        );
    }

    public function get(string $key, ?string $default = null): ?string
    {
        $this->ensureTable();

        $stmt = $this->db->prepare(
            'SELECT setting_value FROM platform_settings WHERE setting_key = :key'
        );
        $stmt->execute(['key' => $key]);
        $value = $stmt->fetchColumn();

        return $value === false ? $default : (string) $value;
    }

    public function setMany(array $settings): void
    {
        $this->ensureTable();

        $stmt = $this->db->prepare(
            'INSERT INTO platform_settings (setting_key, setting_value, created_at, updated_at)
             VALUES (:setting_key, :setting_value, NOW(), NOW())
             ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value), updated_at = NOW()'
        );

        foreach ($settings as $key => $value) {
            $stmt->execute([
                'setting_key' => $key,
                'setting_value' => (string) $value,
            ]);
        }
    }
}
