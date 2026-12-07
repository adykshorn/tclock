<?php

declare(strict_types=1);

namespace App\Services;

use PDO;

final class AuthService
{
    public function __construct(private PDO $db)
    {
    }

    public function admin(): ?array
    {
        if (empty($_SESSION['super_admin_id'])) {
            return null;
        }

        $stmt = $this->db->prepare('SELECT * FROM super_admins WHERE id = :id AND is_active = 1');
        $stmt->execute(['id' => (int) $_SESSION['super_admin_id']]);
        return $stmt->fetch() ?: null;
    }

    public function attemptAdmin(string $username, string $password): bool
    {
        $stmt = $this->db->prepare('SELECT * FROM super_admins WHERE username = :username AND is_active = 1');
        $stmt->execute(['username' => trim($username)]);
        $admin = $stmt->fetch();

        if (!$admin || !password_verify($password, $admin['password_hash'])) {
            return false;
        }

        session_regenerate_id(true);
        $_SESSION['super_admin_id'] = (int) $admin['id'];
        unset($_SESSION['tenant_user_id'], $_SESSION['tenant_id']);
        return true;
    }

    public function logoutAdmin(): void
    {
        unset($_SESSION['super_admin_id']);
        session_regenerate_id(true);
    }

    public function requireAdmin(): array
    {
        $admin = $this->admin();
        if (!$admin) {
            flash('error', 'Please sign in as a super administrator.');
            redirect_to('/admin/login');
        }

        return $admin;
    }

    public function tenantUser(int $tenantId): ?array
    {
        if (empty($_SESSION['tenant_user_id']) || empty($_SESSION['tenant_id']) || (int) $_SESSION['tenant_id'] !== $tenantId) {
            return null;
        }

        $stmt = $this->db->prepare(
            'SELECT * FROM tenant_users WHERE id = :id AND tenant_id = :tenant_id AND is_active = 1'
        );
        $stmt->execute([
            'id' => (int) $_SESSION['tenant_user_id'],
            'tenant_id' => $tenantId,
        ]);

        return $stmt->fetch() ?: null;
    }

    public function requireTenantUser(int $tenantId, array $roles = []): array
    {
        $user = $this->tenantUser($tenantId);
        if (!$user) {
            $_SESSION['tenant_intended_url'] = safe_local_redirect_path($_SERVER['REQUEST_URI'] ?? '/');
            flash('error', 'Please sign in.');
            redirect_to('/');
        }

        if ($roles !== [] && !in_array($user['role'], $roles, true)) {
            abort(403, 'Forbidden');
        }

        return $user;
    }

    public function tenantIpBypassActive(int $tenantId): bool
    {
        return !empty($_SESSION['tenant_ip_bypass'])
            && (int) ($_SESSION['tenant_ip_bypass_tenant_id'] ?? 0) === $tenantId;
    }

    public function attemptTenant(int $tenantId, string $username, string $password): bool
    {
        $user = $this->tenantUserForUsername($tenantId, $username);
        if (!$user || !password_verify($password, (string) $user['password_hash'])) {
            return false;
        }

        $this->completeTenantLogin($user);
        return true;
    }

    public function attemptTenantByUserId(int $tenantId, int $userId, string $password): bool
    {
        $stmt = $this->db->prepare(
            'SELECT * FROM tenant_users
             WHERE tenant_id = :tenant_id AND id = :id AND is_active = 1'
        );
        $stmt->execute([
            'tenant_id' => $tenantId,
            'id' => $userId,
        ]);
        $user = $stmt->fetch();

        if (!$user || !password_verify($password, (string) $user['password_hash'])) {
            return false;
        }

        $this->completeTenantLogin($user);
        return true;
    }

    public function attemptTenantAdminIpBypass(int $tenantId, string $username, string $password): ?array
    {
        $user = $this->tenantUserForUsername($tenantId, $username);
        if (
            !$user
            || !password_verify($password, (string) $user['password_hash'])
            || (string) ($user['role'] ?? '') !== 'admin'
            || (int) ($user['can_bypass_ip_restriction'] ?? 0) !== 1
        ) {
            return null;
        }

        $this->completeTenantLogin($user, true);
        return $user;
    }

    public function logoutTenant(): void
    {
        unset($_SESSION['tenant_intended_url']);
        unset($_SESSION['tenant_user_id'], $_SESSION['tenant_id'], $_SESSION['tenant_ip_bypass'], $_SESSION['tenant_ip_bypass_tenant_id']);
        session_regenerate_id(true);
    }

    public function changeAdminPassword(int $adminId, string $currentPassword, string $newPassword): string
    {
        $stmt = $this->db->prepare('SELECT password_hash FROM super_admins WHERE id = :id');
        $stmt->execute(['id' => $adminId]);
        $hash = $stmt->fetchColumn();

        if (!$hash || !password_verify($currentPassword, (string) $hash)) {
            return 'Current password is incorrect.';
        }

        if (strlen($newPassword) < 8) {
            return 'New password must be at least 8 characters.';
        }

        $update = $this->db->prepare(
            'UPDATE super_admins SET password_hash = :password_hash, updated_at = NOW() WHERE id = :id'
        );
        $update->execute([
            'id' => $adminId,
            'password_hash' => password_hash($newPassword, PASSWORD_DEFAULT),
        ]);

        return 'Password updated.';
    }

    private function tenantUserForUsername(int $tenantId, string $username): ?array
    {
        $stmt = $this->db->prepare(
            'SELECT * FROM tenant_users
             WHERE tenant_id = :tenant_id AND username = :username AND is_active = 1'
        );
        $stmt->execute([
            'tenant_id' => $tenantId,
            'username' => trim($username),
        ]);

        return $stmt->fetch() ?: null;
    }

    private function completeTenantLogin(array $user, bool $ipBypass = false): void
    {
        session_regenerate_id(true);
        $_SESSION['tenant_user_id'] = (int) $user['id'];
        $_SESSION['tenant_id'] = (int) $user['tenant_id'];
        if ($ipBypass) {
            $_SESSION['tenant_ip_bypass'] = 1;
            $_SESSION['tenant_ip_bypass_tenant_id'] = (int) $user['tenant_id'];
        } else {
            unset($_SESSION['tenant_ip_bypass'], $_SESSION['tenant_ip_bypass_tenant_id']);
        }
        unset($_SESSION['super_admin_id']);

        $update = $this->db->prepare(
            'UPDATE tenant_users SET last_login_at = NOW(), updated_at = NOW() WHERE id = :id'
        );
        $update->execute(['id' => (int) $user['id']]);
    }
}
