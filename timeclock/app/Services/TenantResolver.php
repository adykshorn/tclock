<?php

declare(strict_types=1);

namespace App\Services;

use PDO;

final class TenantResolver
{
    public function __construct(private PDO $db, private array $appConfig)
    {
    }

    public function isApexHost(string $host): bool
    {
        return in_array(strtolower($host), $this->appConfig['apex_hosts'], true);
    }

    public function resolve(string $host): ?array
    {
        $normalizedHost = strtolower(trim($host));
        if ($normalizedHost === '' || $this->isApexHost($normalizedHost)) {
            return null;
        }

        $stmt = $this->db->prepare(
            'SELECT t.*, d.domain, d.is_primary, d.is_custom_domain
             FROM tenant_domains d
             JOIN tenants t ON t.id = d.tenant_id
             WHERE d.domain = :domain AND t.status = :status
             LIMIT 1'
        );
        $stmt->execute([
            'domain' => $normalizedHost,
            'status' => 'active',
        ]);

        return $stmt->fetch() ?: null;
    }

    public function settings(int $tenantId): array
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
}
