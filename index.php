<?php

declare(strict_types=1);

session_set_cookie_params([
    'lifetime' => 0,
    'path' => '/',
    'secure' => true,
    'httponly' => true,
    'samesite' => 'Lax',
]);

header('Strict-Transport-Security: max-age=31536000; includeSubDomains');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: strict-origin-when-cross-origin');
header('Content-Security-Policy: upgrade-insecure-requests');

session_start();

$config = require __DIR__ . '/timeclock/app/bootstrap.php';

use App\Core\Database;
use App\Core\View;
use App\Services\AuthService;
use App\Services\Mailer;
use App\Services\MissedPunchNotificationService;
use App\Services\PaidTimeOffNotificationService;
use App\Services\TenantPaidTimeOffService;
use App\Services\PlatformSettingsService;
use App\Services\TenantPunchService;
use App\Services\TenantReportService;
use App\Services\TenantRequestService;
use App\Services\TenantSettingsService;
use App\Services\TenantPayPeriodService;
use App\Services\TenantTeamService;
use App\Services\TenantUserService;
use App\Services\TenantResolver;

$db = Database::connection($config['db']);
$tenantResolver = new TenantResolver($db, $config['app']);
$auth = new AuthService($db);
$platformSettingsService = new PlatformSettingsService($db);
$tenantSettingsService = new TenantSettingsService($db);
$tenantTeamService = new TenantTeamService($db);
$tenantUserService = new TenantUserService($db, $tenantTeamService);
$tenantUserService->ensureRoleEnumSupportsSelfManaged();
$tenantUserService->ensureSelfPunchCapabilityColumn();
$tenantUserService->ensureAdminIpBypassColumn();
$tenantUserService->ensurePaidTimeOffHoursPerDayColumn();
$tenantPunchService = new TenantPunchService($db);
$tenantPaidTimeOffService = new TenantPaidTimeOffService($db, $tenantSettingsService, $tenantTeamService);
$mailer = new Mailer($config['mail']);
$missedPunchNotifications = new MissedPunchNotificationService($mailer, $tenantSettingsService, $tenantTeamService);
$paidTimeOffNotifications = new PaidTimeOffNotificationService($mailer, $tenantSettingsService, $tenantTeamService);
$tenantRequestService = new TenantRequestService($db, $tenantPunchService, $tenantTeamService);
$tenantPayPeriods = new TenantPayPeriodService($tenantSettingsService);
$tenantReportService = new TenantReportService($db, $tenantPaidTimeOffService);
$platformSettingsService->ensureTable();
$tenantPaidTimeOffService->ensureTables();
$tenantRequestService->ensureTables();

$tenantUserCanSelfPunch = static function (array $user) use ($tenantUserService): bool {
    return $tenantUserService->canSelfPunch($user);
};

$tenantUserCanBypassIpRestriction = static function (array $user) use ($tenantUserService): bool {
    return $tenantUserService->canBypassIpRestriction($user);
};

$recordTenantAudit = static function (
    int $tenantId,
    int $actorUserId,
    string $action,
    string $entityType,
    int $entityId,
    array $payload = []
) use ($db): void {
    $stmt = $db->prepare(
        'INSERT INTO audit_logs (tenant_id, actor_user_id, action, entity_type, entity_id, payload_json, created_at)
         VALUES (:tenant_id, :actor_user_id, :action, :entity_type, :entity_id, :payload_json, NOW())'
    );
    $stmt->execute([
        'tenant_id' => $tenantId,
        'actor_user_id' => $actorUserId,
        'action' => $action,
        'entity_type' => $entityType,
        'entity_id' => $entityId,
        'payload_json' => json_encode($payload, JSON_THROW_ON_ERROR),
    ]);
};

$resolveTenantAppTimezone = static function (array $resolvedTenant) use ($tenantSettingsService): string {
    return (string) ($tenantSettingsService->get(
        (int) $resolvedTenant['id'],
        'app_timezone',
        (string) ($resolvedTenant['timezone'] ?? 'UTC')
    ) ?? ($resolvedTenant['timezone'] ?? 'UTC'));
};

$storeTenantBrandingUpload = static function (int $tenantId, string $field, string $basename, array $allowedMimeTypes): ?string {
    if (empty($_FILES[$field]) || !is_array($_FILES[$field]) || (int) $_FILES[$field]['error'] === UPLOAD_ERR_NO_FILE) {
        return null;
    }

    if ((int) $_FILES[$field]['error'] !== UPLOAD_ERR_OK) {
        throw new RuntimeException('One of the branding uploads failed. Please try again.');
    }

    $tmpName = (string) $_FILES[$field]['tmp_name'];
    if (!is_uploaded_file($tmpName)) {
        throw new RuntimeException('Invalid upload received.');
    }

    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mimeType = $finfo->file($tmpName) ?: '';
    if (!isset($allowedMimeTypes[$mimeType])) {
        throw new RuntimeException('Please upload a supported image file for the selected branding field.');
    }

    $extension = $allowedMimeTypes[$mimeType];
    $destinationDir = __DIR__ . '/timeclock/public/assets/img/tenants/' . $tenantId;
    if (!is_dir($destinationDir) && !mkdir($destinationDir, 0755, true) && !is_dir($destinationDir)) {
        throw new RuntimeException('Unable to create the branding assets directory.');
    }

    foreach (glob($destinationDir . '/' . $basename . '.*') ?: [] as $existingFile) {
        if (is_file($existingFile)) {
            unlink($existingFile);
        }
    }

    $destinationPath = $destinationDir . '/' . $basename . '.' . $extension;
    if (!move_uploaded_file($tmpName, $destinationPath)) {
        throw new RuntimeException('Unable to save the uploaded file.');
    }
    chmod($destinationPath, 0664);

    return '/timeclock/public/assets/img/tenants/' . $tenantId . '/' . $basename . '.' . $extension;
};

$host = strtolower($_SERVER['HTTP_HOST'] ?? '');
$host = preg_replace('/:\d+$/', '', $host) ?? '';
$path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
$path = $path === '/' ? '/' : rtrim($path, '/');
$method = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');
$page = $_GET['page'] ?? null;
$action = $_GET['action'] ?? $_POST['action'] ?? null;

if ($action === 'admin-login' && $method === 'POST') {
    if ($auth->attemptAdmin((string) ($_POST['username'] ?? ''), (string) ($_POST['password'] ?? ''))) {
        redirect_to('/admin');
    }

    flash('error', 'Invalid administrator credentials.');
    redirect_to('/admin/login');
}

if ($action === 'admin-logout') {
    $auth->logoutAdmin();
    redirect_to('/admin/login');
}

if ($action === 'admin-change-password' && $method === 'POST') {
    $admin = $auth->requireAdmin();
    $message = $auth->changeAdminPassword(
        (int) $admin['id'],
        (string) ($_POST['current_password'] ?? ''),
        (string) ($_POST['new_password'] ?? '')
    );

    if ($message === 'Password updated.') {
        flash('success', $message);
    } else {
        flash('error', $message);
    }

    redirect_to('/admin?page=account');
}

if ($action === 'save-platform-access' && $method === 'POST') {
    $auth->requireAdmin();

    $globalAllowedIps = trim((string) ($_POST['global_allowed_public_ips'] ?? ''));
    foreach (parse_ip_allow_list($globalAllowedIps) as $entry) {
        if (!is_valid_ip_allow_entry($entry)) {
            flash('error', 'Global allowed public IPs must contain only valid IP addresses or CIDR ranges.');
            redirect_to('/admin?page=account');
        }
    }

    $platformSettingsService->setMany([
        'global_allowed_public_ips' => $globalAllowedIps,
    ]);

    flash('success', 'Platform access settings updated.');
    redirect_to('/admin?page=account');
}

if ($action === 'create-tenant' && $method === 'POST') {
    $auth->requireAdmin();

    $slug = slugify((string) ($_POST['slug'] ?? ''));
    $name = trim((string) ($_POST['name'] ?? ''));
    $timezone = trim((string) ($_POST['timezone'] ?? 'America/Chicago'));
    $primaryDomain = strtolower(trim((string) ($_POST['primary_domain'] ?? '')));
    $adminUsername = trim((string) ($_POST['admin_username'] ?? ''));
    $adminPassword = (string) ($_POST['admin_password'] ?? '');
    $adminName = trim((string) ($_POST['admin_name'] ?? 'Tenant Admin'));

    if ($name === '' || $slug === '' || $primaryDomain === '' || $adminUsername === '' || $adminPassword === '') {
        flash('error', 'Name, slug, primary domain, admin username, and admin password are required.');
        redirect_to('/admin');
    }

    $db->beginTransaction();

    try {
        $insertTenant = $db->prepare(
            'INSERT INTO tenants (name, slug, status, timezone, created_at, updated_at)
             VALUES (:name, :slug, :status, :timezone, NOW(), NOW())'
        );
        $insertTenant->execute([
            'name' => $name,
            'slug' => $slug,
            'status' => 'active',
            'timezone' => $timezone,
        ]);

        $tenantId = (int) $db->lastInsertId();

        $insertDomain = $db->prepare(
            'INSERT INTO tenant_domains (tenant_id, domain, is_primary, is_custom_domain, created_at)
             VALUES (:tenant_id, :domain, 1, :is_custom_domain, NOW())'
        );
        $insertDomain->execute([
            'tenant_id' => $tenantId,
            'domain' => $primaryDomain,
            'is_custom_domain' => str_ends_with($primaryDomain, '.tclock.us') ? 0 : 1,
        ]);

        $settings = [
            'app_name' => 'TimeClock',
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

        $insertSetting = $db->prepare(
            'INSERT INTO tenant_settings (tenant_id, setting_key, setting_value, created_at, updated_at)
             VALUES (:tenant_id, :setting_key, :setting_value, NOW(), NOW())
             ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value), updated_at = NOW()'
        );
        foreach ($settings as $settingKey => $settingValue) {
            $insertSetting->execute([
                'tenant_id' => $tenantId,
                'setting_key' => $settingKey,
                'setting_value' => $settingValue,
            ]);
        }

        $insertUser = $db->prepare(
            'INSERT INTO tenant_users (
                tenant_id, full_name, username, email, password_hash, role, is_active, created_at, updated_at
             ) VALUES (
                :tenant_id, :full_name, :username, :email, :password_hash, :role, 1, NOW(), NOW()
             )'
        );
        $insertUser->execute([
            'tenant_id' => $tenantId,
            'full_name' => $adminName,
            'username' => $adminUsername,
            'email' => null,
            'password_hash' => password_hash($adminPassword, PASSWORD_DEFAULT),
            'role' => 'admin',
        ]);

        $db->commit();
        flash('success', 'Tenant created successfully.');
    } catch (Throwable $exception) {
        if ($db->inTransaction()) {
            $db->rollBack();
        }

        flash('error', 'Unable to create tenant. Please verify the slug, domain, and username are unique.');
    }

    redirect_to('/admin');
}

if ($action === 'update-tenant' && $method === 'POST') {
    $auth->requireAdmin();

    $tenantId = (int) ($_POST['tenant_id'] ?? 0);
    $name = trim((string) ($_POST['name'] ?? ''));
    $timezone = trim((string) ($_POST['timezone'] ?? ''));
    $primaryDomain = strtolower(trim((string) ($_POST['primary_domain'] ?? '')));

    if ($tenantId <= 0 || $name === '' || $timezone === '' || $primaryDomain === '') {
        flash('error', 'Tenant name, timezone, and primary domain are required.');
        redirect_to('/admin?page=tenant&id=' . $tenantId);
    }

    $db->beginTransaction();

    try {
        $updateTenant = $db->prepare(
            'UPDATE tenants
             SET name = :name, timezone = :timezone, updated_at = NOW()
             WHERE id = :id'
        );
        $updateTenant->execute([
            'id' => $tenantId,
            'name' => $name,
            'timezone' => $timezone,
        ]);

        $updateDomain = $db->prepare(
            'UPDATE tenant_domains
             SET domain = :domain, is_custom_domain = :is_custom_domain
             WHERE tenant_id = :tenant_id AND is_primary = 1'
        );
        $updateDomain->execute([
            'tenant_id' => $tenantId,
            'domain' => $primaryDomain,
            'is_custom_domain' => str_ends_with($primaryDomain, '.tclock.us') ? 0 : 1,
        ]);

        $db->commit();
        flash('success', 'Tenant updated.');
    } catch (Throwable $exception) {
        if ($db->inTransaction()) {
            $db->rollBack();
        }

        flash('error', 'Unable to update tenant. Please verify the primary domain is unique.');
    }

    redirect_to('/admin?page=tenant&id=' . $tenantId);
}

if ($action === 'save-tenant-admin-access' && $method === 'POST') {
    $auth->requireAdmin();

    $tenantId = (int) ($_POST['tenant_id'] ?? 0);
    if ($tenantId <= 0) {
        flash('error', 'Tenant not found.');
        redirect_to('/admin');
    }

    $allowAllPublicIps = isset($_POST['allow_all_public_ips']) ? '1' : '0';
    $loginAllowedPublicIps = trim((string) ($_POST['login_allowed_public_ips'] ?? ''));
    $loginBlockedPublicIps = trim((string) ($_POST['login_blocked_public_ips'] ?? ''));

    foreach (parse_ip_allow_list($loginAllowedPublicIps) as $entry) {
        if (!is_valid_ip_allow_entry($entry)) {
            flash('error', 'Allowed public IPs must contain only valid IP addresses or CIDR ranges.');
            redirect_to('/admin?page=tenant&id=' . $tenantId);
        }
    }

    foreach (parse_ip_allow_list($loginBlockedPublicIps) as $entry) {
        if (!is_valid_ip_allow_entry($entry)) {
            flash('error', 'Blocked public IPs must contain only valid IP addresses or CIDR ranges.');
            redirect_to('/admin?page=tenant&id=' . $tenantId);
        }
    }

    $tenantSettingsService->setMany($tenantId, [
        'allow_all_public_ips' => $allowAllPublicIps,
        'login_allowed_public_ips' => $loginAllowedPublicIps,
        'login_blocked_public_ips' => $loginBlockedPublicIps,
    ]);

    flash('success', 'Tenant access settings updated.');
    redirect_to('/admin?page=tenant&id=' . $tenantId);
}

if ($action === 'admin-reset-tenant-user-password' && $method === 'POST') {
    $auth->requireAdmin();

    $tenantId = (int) ($_POST['tenant_id'] ?? 0);
    $userId = (int) ($_POST['user_id'] ?? 0);
    $newPassword = (string) ($_POST['new_password'] ?? '');

    if ($tenantId <= 0 || $userId <= 0) {
        flash('error', 'Tenant user not found.');
        redirect_to('/admin');
    }

    if (strlen($newPassword) < 8) {
        flash('error', 'Reset passwords must be at least 8 characters.');
        redirect_to('/admin?page=tenant&id=' . $tenantId);
    }

    $tenantUser = $tenantUserService->find($tenantId, $userId);
    if (!$tenantUser) {
        flash('error', 'Tenant user not found.');
        redirect_to('/admin?page=tenant&id=' . $tenantId);
    }

    $tenantUserService->resetPassword($tenantId, $userId, $newPassword);
    flash('success', 'Password reset for ' . $tenantUser['full_name'] . '.');
    redirect_to('/admin?page=tenant&id=' . $tenantId);
}

if ($action === 'set-tenant-status' && $method === 'POST') {
    $auth->requireAdmin();

    $tenantId = (int) ($_POST['tenant_id'] ?? 0);
    $status = (string) ($_POST['status'] ?? '');
    $allowedStatuses = ['active', 'suspended'];

    if ($tenantId <= 0 || !in_array($status, $allowedStatuses, true)) {
        flash('error', 'Invalid tenant status update.');
        redirect_to('/admin');
    }

    $stmt = $db->prepare('UPDATE tenants SET status = :status, updated_at = NOW() WHERE id = :id');
    $stmt->execute([
        'id' => $tenantId,
        'status' => $status,
    ]);

    flash('success', $status === 'active' ? 'Tenant reactivated.' : 'Tenant suspended.');
    redirect_to('/admin?page=tenant&id=' . $tenantId);
}

if ($action === 'delete-tenant' && $method === 'POST') {
    $auth->requireAdmin();

    $tenantId = (int) ($_POST['tenant_id'] ?? 0);
    $confirmation = trim((string) ($_POST['confirmation_slug'] ?? ''));

    $stmt = $db->prepare('SELECT id, slug, name FROM tenants WHERE id = :id');
    $stmt->execute(['id' => $tenantId]);
    $tenantForDelete = $stmt->fetch();

    if (!$tenantForDelete) {
        flash('error', 'Tenant not found.');
        redirect_to('/admin');
    }

    if ($confirmation !== $tenantForDelete['slug']) {
        flash('error', 'Deletion confirmation did not match the tenant slug.');
        redirect_to('/admin?page=tenant&id=' . $tenantId);
    }

    $usageStmt = $db->prepare(
        'SELECT
            (SELECT COUNT(*) FROM punches WHERE tenant_id = :tenant_id) AS punches_count,
            (SELECT COUNT(*) FROM missed_punch_requests WHERE tenant_id = :tenant_id) AS requests_count,
            (SELECT COUNT(*) FROM paid_time_off_requests WHERE tenant_id = :tenant_id) AS pto_requests_count,
            (SELECT COUNT(*) FROM paid_time_off_entries WHERE tenant_id = :tenant_id) AS pto_entries_count,
            (SELECT COUNT(*) FROM audit_logs WHERE tenant_id = :tenant_id) AS audit_logs_count'
    );
    $usageStmt->execute(['tenant_id' => $tenantId]);
    $usage = $usageStmt->fetch() ?: [];

    $hasOperationalData = ((int) ($usage['punches_count'] ?? 0)) > 0
        || ((int) ($usage['requests_count'] ?? 0)) > 0
        || ((int) ($usage['pto_requests_count'] ?? 0)) > 0
        || ((int) ($usage['pto_entries_count'] ?? 0)) > 0
        || ((int) ($usage['audit_logs_count'] ?? 0)) > 0;

    if ($hasOperationalData) {
        flash('error', 'This tenant has operational history and cannot be deleted. Suspend or archive it instead.');
        redirect_to('/admin?page=tenant&id=' . $tenantId);
    }

    $deleteStmt = $db->prepare('DELETE FROM tenants WHERE id = :id');
    $deleteStmt->execute(['id' => $tenantId]);

    flash('success', 'Tenant deleted.');
    redirect_to('/admin');
}

if ($action === 'tenant-login' && $method === 'POST') {
    $tenant = $tenantResolver->resolve($host);
    if (!$tenant) {
        flash('error', 'Tenant not found for this host.');
        redirect_to('/');
    }

    $tenantSettings = array_merge($tenantSettingsService->defaults(), $tenantResolver->settings((int) $tenant['id']));
    $loginAllowedIps = parse_ip_allow_list($tenantSettings['login_allowed_public_ips'] ?? '');
    $globalAllowedIps = parse_ip_allow_list($platformSettingsService->get('global_allowed_public_ips', ''));
    $loginBlockedIps = parse_ip_allow_list($tenantSettings['login_blocked_public_ips'] ?? '');
    $allowAllPublicIps = ($tenantSettings['allow_all_public_ips'] ?? '0') === '1';
    if (!ip_is_allowed_for_login(request_ip(), array_values(array_unique(array_merge($globalAllowedIps, $loginAllowedIps))), $allowAllPublicIps, $loginBlockedIps)) {
        redirect_to('/');
    }

    $loginMode = $tenantSettings['login_identifier_mode'] ?? 'username';
    $authenticated = $loginMode === 'full_name_select'
        ? $auth->attemptTenantByUserId((int) $tenant['id'], (int) ($_POST['tenant_user_id'] ?? 0), (string) ($_POST['password'] ?? ''))
        : $auth->attemptTenant((int) $tenant['id'], (string) ($_POST['username'] ?? ''), (string) ($_POST['password'] ?? ''));

    if ($authenticated) {
        $redirectPath = safe_local_redirect_path(
            (string) ($_POST['redirect_to'] ?? ($_SESSION['tenant_intended_url'] ?? '/'))
        );
        unset($_SESSION['tenant_intended_url']);
        redirect_to($redirectPath);
    }

    $_SESSION['tenant_intended_url'] = safe_local_redirect_path(
        (string) ($_POST['redirect_to'] ?? ($_SESSION['tenant_intended_url'] ?? '/'))
    );
    flash('error', $loginMode === 'full_name_select' ? 'Invalid user selection or password.' : 'Invalid username or password.');
    redirect_to('/');
}

if ($action === 'tenant-admin-ip-bypass-login' && $method === 'POST') {
    $tenant = $tenantResolver->resolve($host);
    if (!$tenant) {
        flash('error', 'Tenant not found for this host.');
        redirect_to('/');
    }

    $tenantSettings = array_merge($tenantSettingsService->defaults(), $tenantResolver->settings((int) $tenant['id']));
    $loginBlockedIps = parse_ip_allow_list($tenantSettings['login_blocked_public_ips'] ?? '');
    if (ip_is_blocked_for_login(request_ip(), $loginBlockedIps)) {
        flash('error', 'Access from this IP address is explicitly blocked for this tenant.');
        redirect_to('/');
    }

    $authenticatedUser = $auth->attemptTenantAdminIpBypass(
        (int) $tenant['id'],
        (string) ($_POST['username'] ?? ''),
        (string) ($_POST['password'] ?? '')
    );

    if ($authenticatedUser) {
        try {
            $recordTenantAudit(
                (int) $tenant['id'],
                (int) $authenticatedUser['id'],
                'admin_ip_bypass_login',
                'tenant_user',
                (int) $authenticatedUser['id'],
                [
                    'ip' => request_ip(),
                    'host' => $host,
                ]
            );
        } catch (Throwable) {
        }

        $redirectPath = safe_local_redirect_path(
            (string) ($_POST['redirect_to'] ?? ($_SESSION['tenant_intended_url'] ?? '/'))
        );
        unset($_SESSION['tenant_intended_url']);
        redirect_to($redirectPath);
    }

    $_SESSION['tenant_intended_url'] = safe_local_redirect_path(
        (string) ($_POST['redirect_to'] ?? ($_SESSION['tenant_intended_url'] ?? '/'))
    );
    flash('error', 'Invalid administrator username or password, or IP bypass is not enabled for this account.');
    redirect_to('/');
}

if ($action === 'tenant-logout') {
    $auth->logoutTenant();
    redirect_to('/');
}

if ($action === 'save-tenant-user' && $method === 'POST') {
    $hostTenant = $tenantResolver->resolve($host);
    if (!$hostTenant) {
        flash('error', 'Tenant not found.');
        redirect_to('/');
    }

    $actor = $auth->requireTenantUser((int) $hostTenant['id'], ['admin', 'manager']);

    try {
        $managedTeamIds = $actor['role'] === 'manager'
            ? $tenantTeamService->managedTeamIdsForUser((int) $hostTenant['id'], (int) $actor['id'])
            : [];
        $savedUserId = $actor['role'] === 'manager'
            ? $tenantUserService->saveForManager($actor, $_POST, $managedTeamIds)
            : $tenantUserService->save($actor, $_POST);
        $ptoYear = max(2000, (int) ($_POST['paid_time_off_calendar_year'] ?? date('Y')));
        $ptoUserData = [];
        foreach (array_keys(paid_time_off_category_catalog()) as $categoryKey) {
            $ptoUserData[$categoryKey] = [
                'yearly_hours' => (string) ($_POST['paid_time_off_yearly_hours'][$categoryKey] ?? '0'),
                'used_hours' => (string) (
                    $_POST['paid_time_off_used_hours'][$categoryKey]
                    ?? $_POST['paid_time_off_used_adjustment_hours'][$categoryKey]
                    ?? '0'
                ),
            ];
        }
        $tenantPaidTimeOffService->saveUserYearSettings((int) $hostTenant['id'], $savedUserId, $ptoYear, $ptoUserData, $actor);
        flash('success', 'User saved.');
        redirect_to('/?page=users&user_id=' . $savedUserId);
    } catch (Throwable $exception) {
        flash('error', 'Unable to save user. Please verify the username or email is not already in use for this tenant.');
        $target = (int) ($_POST['user_id'] ?? 0);
        redirect_to('/?page=users' . ($target > 0 ? '&user_id=' . $target : ''));
    }
}

if ($action === 'save-tenant-settings' && $method === 'POST') {
    $hostTenant = $tenantResolver->resolve($host);
    if (!$hostTenant) {
        flash('error', 'Tenant not found.');
        redirect_to('/');
    }
    $auth->requireTenantUser((int) $hostTenant['id'], ['admin']);

    $tenantId = (int) $hostTenant['id'];
    $timezone = trim((string) ($_POST['app_timezone'] ?? 'America/Chicago'));
    $timeFormat = normalize_time_format_preference((string) ($_POST['time_format'] ?? '12'));
    $headerColor = trim((string) ($_POST['app_header_color'] ?? '#162949'));
    $backgroundColor = trim((string) ($_POST['app_background_color'] ?? '#b3bdcc'));
    $buttonColor = trim((string) ($_POST['app_button_color'] ?? '#162949'));
    $buttonTextColor = trim((string) ($_POST['app_button_text_color'] ?? '#ffffff'));
    $clockCardColor = trim((string) ($_POST['app_clock_card_color'] ?? '#162949'));
    $loginAllowedPublicIps = trim((string) ($_POST['login_allowed_public_ips'] ?? ''));
    $loginBlockedPublicIps = trim((string) ($_POST['login_blocked_public_ips'] ?? ''));
    $cadence = trim((string) ($_POST['pay_period_cadence'] ?? 'biweekly'));
    $paidTimeOffHoursPerDay = number_format(max((float) ($_POST['paid_time_off_hours_per_day'] ?? 8), 0), 2, '.', '');
    $paidTimeOffEnabledCategories = array_values(array_filter(
        array_map('strval', $_POST['paid_time_off_enabled_categories'] ?? []),
        static fn (string $key): bool => isset(paid_time_off_category_catalog()[$key])
    ));

    if (!in_array($cadence, ['weekly', 'biweekly', 'monthly'], true)) {
        flash('error', 'Invalid pay period cadence.');
        redirect_to('/?page=settings');
    }
    if (!in_array($timezone, DateTimeZone::listIdentifiers(), true)) {
        flash('error', 'Invalid timezone selection.');
        redirect_to('/?page=settings');
    }
    if (
        !preg_match('/^#[0-9a-fA-F]{6}$/', $headerColor)
        || !preg_match('/^#[0-9a-fA-F]{6}$/', $backgroundColor)
        || !preg_match('/^#[0-9a-fA-F]{6}$/', $buttonColor)
        || !preg_match('/^#[0-9a-fA-F]{6}$/', $buttonTextColor)
        || !preg_match('/^#[0-9a-fA-F]{6}$/', $clockCardColor)
    ) {
        flash('error', 'Invalid color selection.');
        redirect_to('/?page=settings');
    }
    foreach (parse_ip_allow_list($loginAllowedPublicIps) as $allowEntry) {
        if (!is_valid_ip_allow_entry($allowEntry)) {
            flash('error', 'Allowed public IPs must contain only valid IP addresses or CIDR ranges.');
            redirect_to('/?page=settings');
        }
    }
    foreach (parse_ip_allow_list($loginBlockedPublicIps) as $blockedEntry) {
        if (!is_valid_ip_allow_entry($blockedEntry)) {
            flash('error', 'Blocked public IPs must contain only valid IP addresses or CIDR ranges.');
            redirect_to('/?page=settings');
        }
    }

    $settings = [
        'app_timezone' => $timezone,
        'time_format' => $timeFormat,
        'app_header_color' => $headerColor,
        'app_background_color' => $backgroundColor,
        'app_button_color' => $buttonColor,
        'app_button_text_color' => $buttonTextColor,
        'app_clock_card_color' => $clockCardColor,
        'allow_all_public_ips' => isset($_POST['allow_all_public_ips']) ? '1' : '0',
        'login_allowed_public_ips' => $loginAllowedPublicIps,
        'login_blocked_public_ips' => $loginBlockedPublicIps,
        'login_identifier_mode' => ($_POST['login_identifier_mode'] ?? 'username') === 'full_name_select' ? 'full_name_select' : 'username',
        'allow_manager_user_delete' => isset($_POST['allow_manager_user_delete']) ? '1' : '0',
        'pay_period_cadence' => $cadence,
        'pay_period_start_date' => date('Y-m-d H:i:s', strtotime((string) ($_POST['pay_period_start_date'] ?? date('Y-m-d 00:00:00')))),
        'paid_time_off_enabled_categories' => json_encode($paidTimeOffEnabledCategories !== [] ? $paidTimeOffEnabledCategories : array_keys(paid_time_off_category_catalog()), JSON_THROW_ON_ERROR),
        'paid_time_off_hours_per_day' => $paidTimeOffHoursPerDay,
    ];

    foreach (array_keys(paid_time_off_category_catalog()) as $categoryKey) {
        $settings['paid_time_off_default_' . $categoryKey . '_hours'] = number_format(max((float) ($_POST['paid_time_off_default_hours'][$categoryKey] ?? 0), 0), 2, '.', '');
        $settings['paid_time_off_rollover_max_' . $categoryKey . '_hours'] = number_format(max((float) ($_POST['paid_time_off_rollover_max_hours'][$categoryKey] ?? 0), 0), 2, '.', '');
    }

    try {
        $uploadedHeaderLogo = $storeTenantBrandingUpload($tenantId, 'app_header_logo_upload', 'logo_header_custom', [
            'image/png' => 'png',
            'image/jpeg' => 'jpg',
            'image/svg+xml' => 'svg',
            'image/webp' => 'webp',
        ]);
        if ($uploadedHeaderLogo !== null) {
            $settings['app_header_logo'] = $uploadedHeaderLogo;
        }

        $uploadedLoginLogo = $storeTenantBrandingUpload($tenantId, 'app_login_logo_upload', 'logo_login_custom', [
            'image/png' => 'png',
            'image/jpeg' => 'jpg',
            'image/svg+xml' => 'svg',
            'image/webp' => 'webp',
        ]);
        if ($uploadedLoginLogo !== null) {
            $settings['app_login_logo'] = $uploadedLoginLogo;
        }
    } catch (RuntimeException $exception) {
        flash('error', $exception->getMessage());
        redirect_to('/?page=settings');
    }

    $tenantSettingsService->setMany($tenantId, $settings);
    flash('success', 'Settings saved.');
    redirect_to('/?page=settings');
}

if ($action === 'save-tenant-team' && $method === 'POST') {
    $hostTenant = $tenantResolver->resolve($host);
    if (!$hostTenant) {
        flash('error', 'Tenant not found.');
        redirect_to('/');
    }

    $auth->requireTenantUser((int) $hostTenant['id'], ['admin']);

    try {
        $teamId = $tenantTeamService->save((int) $hostTenant['id'], $_POST);
        flash('success', 'Team saved.');
        redirect_to('/?page=teams&team_id=' . $teamId);
    } catch (Throwable $exception) {
        flash('error', 'Unable to save team. Please verify the team name is unique for this tenant.');
        $target = (int) ($_POST['team_id'] ?? 0);
        redirect_to('/?page=teams' . ($target > 0 ? '&team_id=' . $target : ''));
    }
}

if ($action === 'delete-tenant-team' && $method === 'POST') {
    $hostTenant = $tenantResolver->resolve($host);
    if (!$hostTenant) {
        flash('error', 'Tenant not found.');
        redirect_to('/');
    }

    $auth->requireTenantUser((int) $hostTenant['id'], ['admin']);
    $message = $tenantTeamService->delete(
        (int) $hostTenant['id'],
        (int) ($_POST['team_id'] ?? 0)
    );

    if ($message === 'Team deleted.') {
        flash('success', $message);
        redirect_to('/?page=teams');
    }

    flash('error', $message);
    redirect_to('/?page=teams&team_id=' . (int) ($_POST['team_id'] ?? 0));
}

if ($action === 'tenant-punch' && $method === 'POST') {
    $hostTenant = $tenantResolver->resolve($host);
    if (!$hostTenant) {
        flash('error', 'Tenant not found.');
        redirect_to('/');
    }

    $actor = $auth->requireTenantUser((int) $hostTenant['id']);
    if (!$tenantUserCanSelfPunch($actor)) {
        flash('error', 'You do not have access to punch in or out.');
        redirect_to('/');
    }
    $actor['app_timezone'] = $resolveTenantAppTimezone($hostTenant);
    $warning = $tenantPunchService->createPunch(
        $actor,
        (string) ($_POST['type'] ?? ''),
        isset($_POST['team_id']) && $_POST['team_id'] !== '' ? (int) $_POST['team_id'] : null,
        isset($_POST['override'])
    );

    if ($warning) {
        $query = [
            'force_type' => (string) ($_POST['type'] ?? ''),
        ];
        if (isset($_POST['team_id']) && $_POST['team_id'] !== '') {
            $query['force_team_id'] = (int) $_POST['team_id'];
        }
        flash('error', $warning);
        redirect_to('/?' . http_build_query($query));
    } else {
        flash('success', 'Punch recorded.');
    }
    redirect_to('/');
}

if ($action === 'self-managed-add-punch' && $method === 'POST') {
    $hostTenant = $tenantResolver->resolve($host);
    if (!$hostTenant) {
        flash('error', 'Tenant not found.');
        redirect_to('/');
    }

    $actor = $auth->requireTenantUser((int) $hostTenant['id'], ['self_managed']);
    $actor['app_timezone'] = $resolveTenantAppTimezone($hostTenant);
    $tenantId = (int) $hostTenant['id'];
    $currentPeriod = $tenantPayPeriods->currentPeriod($tenantId);
    $punchedAtInput = trim((string) ($_POST['punched_at'] ?? ''));
    $punchedAtTimestamp = $punchedAtInput !== '' ? strtotime($punchedAtInput) : false;
    if ($punchedAtTimestamp === false) {
        flash('error', 'Please enter a valid punch time.');
        redirect_to('/?page=pay-periods&period_start=' . urlencode($currentPeriod['start']->format('Y-m-d H:i:s')));
    }

    $punchedAt = date('Y-m-d H:i:s', $punchedAtTimestamp);
    $punchedAtDate = new DateTimeImmutable($punchedAt);
    if ($punchedAtDate < $currentPeriod['start'] || $punchedAtDate > $currentPeriod['end']) {
        flash('error', 'Self-managed punches can only be added in the current pay period.');
        redirect_to('/?page=pay-periods&period_start=' . urlencode($currentPeriod['start']->format('Y-m-d H:i:s')));
    }

    $teamId = (int) ($_POST['team_id'] ?? 0);
    $actorTeamIds = array_map('intval', array_column($tenantTeamService->teamsForUser($tenantId, (int) $actor['id']), 'id'));
    if ($teamId <= 0 || !in_array($teamId, $actorTeamIds, true)) {
        flash('error', 'Please select one of your assigned teams.');
        redirect_to('/?page=pay-periods&period_start=' . urlencode($currentPeriod['start']->format('Y-m-d H:i:s')));
    }

    $type = (string) ($_POST['type'] ?? 'in');
    if (!in_array($type, ['in', 'out'], true)) {
        flash('error', 'Please select a valid punch type.');
        redirect_to('/?page=pay-periods&period_start=' . urlencode($currentPeriod['start']->format('Y-m-d H:i:s')));
    }

    $warning = $tenantPunchService->createManualPunch(
        $actor,
        (int) $actor['id'],
        $teamId,
        $type,
        $punchedAt,
        trim((string) ($_POST['note'] ?? ''))
    );

    if ($warning) {
        flash('error', $warning);
    } else {
        flash('success', 'Missing punch added.');
    }
    redirect_to('/?page=pay-periods&period_start=' . urlencode($currentPeriod['start']->format('Y-m-d H:i:s')));
}

if ($action === 'self-managed-save-punch' && $method === 'POST') {
    $hostTenant = $tenantResolver->resolve($host);
    if (!$hostTenant) {
        flash('error', 'Tenant not found.');
        redirect_to('/');
    }

    $actor = $auth->requireTenantUser((int) $hostTenant['id'], ['self_managed']);
    $tenantId = (int) $hostTenant['id'];
    $currentPeriod = $tenantPayPeriods->currentPeriod($tenantId);
    $redirect = '/?page=pay-periods&period_start=' . urlencode($currentPeriod['start']->format('Y-m-d H:i:s'));
    $punch = $tenantPunchService->findPunch($tenantId, (int) ($_POST['punch_id'] ?? 0));
    if (!$punch || (int) ($punch['tenant_user_id'] ?? 0) !== (int) $actor['id'] || (int) ($punch['is_deleted'] ?? 0) === 1) {
        flash('error', 'Punch not found.');
        redirect_to($redirect);
    }

    $existingPunchedAt = new DateTimeImmutable((string) $punch['punched_at']);
    if ($existingPunchedAt < $currentPeriod['start'] || $existingPunchedAt > $currentPeriod['end']) {
        flash('error', 'Completed pay periods are read-only.');
        redirect_to($redirect);
    }

    $punchedAtInput = trim((string) ($_POST['punched_at'] ?? ''));
    $punchedAtTimestamp = $punchedAtInput !== '' ? strtotime($punchedAtInput) : false;
    if ($punchedAtTimestamp === false) {
        flash('error', 'Please enter a valid punch time.');
        redirect_to($redirect . '&edit_punch=' . (int) $punch['id']);
    }

    $punchedAt = date('Y-m-d H:i:s', $punchedAtTimestamp);
    $punchedAtDate = new DateTimeImmutable($punchedAt);
    if ($punchedAtDate < $currentPeriod['start'] || $punchedAtDate > $currentPeriod['end']) {
        flash('error', 'Self-managed punches can only be edited within the current pay period.');
        redirect_to($redirect . '&edit_punch=' . (int) $punch['id']);
    }

    $teamId = (int) ($_POST['team_id'] ?? 0);
    $actorTeamIds = array_map('intval', array_column($tenantTeamService->teamsForUser($tenantId, (int) $actor['id']), 'id'));
    if ($teamId <= 0 || !in_array($teamId, $actorTeamIds, true)) {
        flash('error', 'Please select one of your assigned teams.');
        redirect_to($redirect . '&edit_punch=' . (int) $punch['id']);
    }

    $type = (string) ($_POST['type'] ?? 'in');
    if (!in_array($type, ['in', 'out'], true)) {
        flash('error', 'Please select a valid punch type.');
        redirect_to($redirect . '&edit_punch=' . (int) $punch['id']);
    }

    $tenantPunchService->updatePunch(
        $actor,
        (int) $punch['id'],
        $teamId,
        $type,
        $punchedAt,
        trim((string) ($_POST['note'] ?? ''))
    );
    flash('success', 'Punch updated.');
    redirect_to($redirect);
}

if ($action === 'submit-missed-punch' && $method === 'POST') {
    $hostTenant = $tenantResolver->resolve($host);
    if (!$hostTenant) {
        flash('error', 'Tenant not found.');
        redirect_to('/');
    }
    $actor = $auth->requireTenantUser((int) $hostTenant['id']);
    if (!$tenantUserCanSelfPunch($actor)) {
        flash('error', 'You do not have access to submit a missed punch request.');
        redirect_to('/');
    }
    if (($actor['role'] ?? '') === 'self_managed') {
        flash('error', 'Self-managed users can add missing punches directly from Pay Periods.');
        redirect_to('/?page=pay-periods');
    }
    $tenantActionTimezone = $resolveTenantAppTimezone($hostTenant);
    $reason = trim((string) ($_POST['reason'] ?? ''));
    $requestedAtInput = trim((string) ($_POST['requested_at'] ?? ''));
    $tenantRequestService->submit(
        $actor,
        (string) ($_POST['type'] ?? 'in'),
        $requestedAtInput !== ''
            ? date('Y-m-d H:i:s', strtotime($requestedAtInput))
            : current_datetime_for_timezone($tenantActionTimezone),
        $reason,
        isset($_POST['team_id']) && $_POST['team_id'] !== '' ? (int) $_POST['team_id'] : null
    );
    $origin = request_origin();
    $missedPunchNotifications->notifyManagers(
        $hostTenant,
        $actor,
        $reason,
        absolute_url($origin, '/?page=requests'),
        $origin,
        isset($_POST['team_id']) && $_POST['team_id'] !== '' ? (int) $_POST['team_id'] : null
    );
    flash('success', 'Missed punch request submitted.');
    redirect_to('/');
}

if ($action === 'submit-paid-time-off' && $method === 'POST') {
    $hostTenant = $tenantResolver->resolve($host);
    if (!$hostTenant) {
        flash('error', 'Tenant not found.');
        redirect_to('/');
    }
    $actor = $auth->requireTenantUser((int) $hostTenant['id'], ['user', 'self_managed']);
    $requestId = $tenantPaidTimeOffService->submitRequest(
        $actor,
        (string) ($_POST['category_key'] ?? ''),
        (string) ($_POST['start_date'] ?? ''),
        (string) ($_POST['end_date'] ?? ''),
        trim((string) ($_POST['reason'] ?? '')),
        ($_POST['partial_day'] ?? '0') === '1',
        $_POST['partial_day_hours'] ?? null
    );
    $submittedRequest = $tenantPaidTimeOffService->findRequest((int) $hostTenant['id'], $requestId);
    if ($submittedRequest) {
        $origin = request_origin();
        $paidTimeOffNotifications->notifyManagers(
            $hostTenant,
            $actor,
            $submittedRequest,
            absolute_url($origin, '/?page=requests'),
            $origin
        );
    }
    flash('success', 'Paid time off request submitted.');
    redirect_to('/');
}

if ($action === 'cancel-paid-time-off' && $method === 'POST') {
    $hostTenant = $tenantResolver->resolve($host);
    if (!$hostTenant) {
        flash('error', 'Tenant not found.');
        redirect_to('/');
    }
    $actor = $auth->requireTenantUser((int) $hostTenant['id'], ['user', 'self_managed']);
    $actor['app_timezone'] = $resolveTenantAppTimezone($hostTenant);
    $message = $tenantPaidTimeOffService->cancelRequestForUser(
        $actor,
        (int) ($_POST['request_id'] ?? 0)
    );

    if ($message === 'Paid time off request cancelled.') {
        flash('success', $message);
    } else {
        flash('error', $message);
    }

    redirect_to('/?page=paid-time-off');
}

if ($action === 'review-missed-punch' && $method === 'POST') {
    $hostTenant = $tenantResolver->resolve($host);
    if (!$hostTenant) {
        flash('error', 'Tenant not found.');
        redirect_to('/');
    }
    $actor = $auth->requireTenantUser((int) $hostTenant['id'], ['admin', 'manager']);
    $message = $tenantRequestService->review(
        $actor,
        (int) ($_POST['request_id'] ?? 0),
        (string) ($_POST['decision'] ?? 'denied'),
        trim((string) ($_POST['review_note'] ?? '')),
        (string) ($_POST['requested_at'] ?? '')
    );
    if (str_contains(strtolower($message), 'not found') || str_contains(strtolower($message), 'can no longer')) {
        flash('error', $message);
    } else {
        flash('success', $message);
    }
    redirect_to('/?page=requests');
}

if ($action === 'review-paid-time-off' && $method === 'POST') {
    $hostTenant = $tenantResolver->resolve($host);
    if (!$hostTenant) {
        flash('error', 'Tenant not found.');
        redirect_to('/');
    }
    $actor = $auth->requireTenantUser((int) $hostTenant['id'], ['admin', 'manager']);
    $approvedRequest = $tenantPaidTimeOffService->reviewRequest(
        $actor,
        (int) ($_POST['request_id'] ?? 0),
        (string) ($_POST['decision'] ?? 'denied'),
        trim((string) ($_POST['review_note'] ?? ''))
    );
    if ($approvedRequest) {
        $recipient = $tenantPaidTimeOffService->approvedRequestUser((int) $hostTenant['id'], (int) $approvedRequest['id']);
        if ($recipient) {
            $paidTimeOffNotifications->notifyApprovedRequest($hostTenant, $recipient, request_origin());
        }
    }
    flash('success', 'Request reviewed.');
    redirect_to('/?page=requests');
}

if ($action === 'add-manual-punch' && $method === 'POST') {
    $hostTenant = $tenantResolver->resolve($host);
    if (!$hostTenant) {
        flash('error', 'Tenant not found.');
        redirect_to('/');
    }
    $actor = $auth->requireTenantUser((int) $hostTenant['id'], ['admin', 'manager']);
    $actor['app_timezone'] = $resolveTenantAppTimezone($hostTenant);
    $tenantId = (int) $hostTenant['id'];
    $targetUserId = (int) ($_POST['user_id'] ?? 0);
    $teamId = (int) ($_POST['team_id'] ?? 0);
    if ($actor['role'] === 'manager') {
        $managedTeamIds = $tenantTeamService->managedTeamIdsForUser($tenantId, (int) $actor['id']);
        $allowedUserTeamIds = $tenantTeamService->userTeamIdsWithinList($tenantId, $targetUserId, $managedTeamIds);
        if ($teamId <= 0 || !in_array($teamId, $allowedUserTeamIds, true)) {
            flash('error', 'Managers can only add punches for users on their teams.');
            redirect_to('/?page=punches');
        }
    }
    $punchedAtInput = (string) ($_POST['punched_at'] ?? 'now');
    $punchedAt = date('Y-m-d H:i:s', strtotime($punchedAtInput));
    $tenantPunchService->createManualPunch(
        $actor,
        $targetUserId,
        $teamId,
        (string) ($_POST['type'] ?? 'in'),
        $punchedAt,
        trim((string) ($_POST['note'] ?? ''))
    );
    flash('success', 'Manual punch added.');
    redirect_to('/?page=punches&user_id=' . (int) ($_POST['user_id'] ?? 0) . '&manual_punched_at=' . urlencode((new DateTimeImmutable($punchedAt))->format('Y-m-d\TH:i')));
}

if ($action === 'add-manual-paid-time-off' && $method === 'POST') {
    $hostTenant = $tenantResolver->resolve($host);
    if (!$hostTenant) {
        flash('error', 'Tenant not found.');
        redirect_to('/');
    }
    $actor = $auth->requireTenantUser((int) $hostTenant['id'], ['admin', 'manager']);
    $tenantId = (int) $hostTenant['id'];
    $targetUserId = (int) ($_POST['user_id'] ?? 0);
    $teamId = (int) ($_POST['team_id'] ?? 0);
    if ($actor['role'] === 'manager') {
        $managedTeamIds = $tenantTeamService->managedTeamIdsForUser($tenantId, (int) $actor['id']);
        $allowedUserTeamIds = $tenantTeamService->userTeamIdsWithinList($tenantId, $targetUserId, $managedTeamIds);
        if ($teamId <= 0 || !in_array($teamId, $allowedUserTeamIds, true)) {
            flash('error', 'Managers can only add paid time off for users on their teams.');
            redirect_to('/?page=punches');
        }
    }
    $tenantPaidTimeOffService->addManualRange(
        $actor,
        $targetUserId,
        $teamId,
        (string) ($_POST['category_key'] ?? ''),
        (string) ($_POST['start_date'] ?? ''),
        (string) ($_POST['end_date'] ?? ''),
        trim((string) ($_POST['note'] ?? '')),
        ($_POST['partial_day'] ?? '0') === '1',
        $_POST['partial_day_hours'] ?? null
    );
    flash('success', 'Paid time off recorded.');
    redirect_to('/?page=punches&user_id=' . $targetUserId);
}

if ($action === 'save-tenant-punch' && $method === 'POST') {
    $hostTenant = $tenantResolver->resolve($host);
    if (!$hostTenant) {
        flash('error', 'Tenant not found.');
        redirect_to('/');
    }
    $actor = $auth->requireTenantUser((int) $hostTenant['id'], ['admin', 'manager']);
    if ($actor['role'] === 'manager') {
        $managedTeamIds = $tenantTeamService->managedTeamIdsForUser((int) $hostTenant['id'], (int) $actor['id']);
        if (!in_array((int) ($_POST['team_id'] ?? 0), $managedTeamIds, true)) {
            flash('error', 'Managers can only edit punches for their teams.');
            redirect_to('/?page=punches');
        }
    }
    $tenantPunchService->updatePunch(
        $actor,
        (int) ($_POST['punch_id'] ?? 0),
        (int) ($_POST['team_id'] ?? 0),
        (string) ($_POST['type'] ?? 'in'),
        date('Y-m-d H:i:s', strtotime((string) ($_POST['punched_at'] ?? 'now'))),
        trim((string) ($_POST['note'] ?? ''))
    );
    flash('success', 'Punch updated.');
    redirect_to('/?page=punches&user_id=' . (int) ($_POST['user_id'] ?? 0) . '&start=' . urlencode((string) ($_POST['start'] ?? '')) . '&end=' . urlencode((string) ($_POST['end'] ?? '')) . '&edit_punch=' . (int) ($_POST['punch_id'] ?? 0));
}

if ($action === 'save-tenant-paid-time-off-entry' && $method === 'POST') {
    $hostTenant = $tenantResolver->resolve($host);
    if (!$hostTenant) {
        flash('error', 'Tenant not found.');
        redirect_to('/');
    }
    $tenantId = (int) $hostTenant['id'];
    $actor = $auth->requireTenantUser($tenantId, ['admin', 'manager']);
    $entryId = (int) ($_POST['entry_id'] ?? 0);
    if ($actor['role'] === 'manager') {
        $managedTeamIds = $tenantTeamService->managedTeamIdsForUser($tenantId, (int) $actor['id']);
        $entry = $tenantPaidTimeOffService->findEntry($tenantId, $entryId);
        if (!$entry || !in_array((int) ($entry['tenant_team_id'] ?? 0), $managedTeamIds, true)) {
            flash('error', 'Managers can only edit paid time off for their teams.');
            redirect_to('/?page=punches');
        }
    }
    $tenantPaidTimeOffService->updateEntryHours(
        $actor,
        $entryId,
        $_POST['hours'] ?? null,
        trim((string) ($_POST['note'] ?? ''))
    );
    flash('success', 'Paid time off entry updated.');
    redirect_to('/?page=punches&user_id=' . (int) ($_POST['user_id'] ?? 0) . '&start=' . urlencode((string) ($_POST['start'] ?? '')) . '&end=' . urlencode((string) ($_POST['end'] ?? '')) . '&edit_pto=' . $entryId);
}

if ($action === 'export-tenant-report') {
    $hostTenant = $tenantResolver->resolve($host);
    if (!$hostTenant) {
        flash('error', 'Tenant not found.');
        redirect_to('/');
    }

    $actor = $auth->requireTenantUser((int) $hostTenant['id'], ['admin', 'manager']);

    $format = $_GET['format'] ?? 'csv';
    $periodStart = $_GET['period_start'] ?? $tenantPayPeriods->currentPeriod((int) $hostTenant['id'])['start']->format('Y-m-d H:i:s');
    $selectedPeriod = $tenantPayPeriods->periodFor((int) $hostTenant['id'], new DateTimeImmutable((string) $periodStart));
    $selectedTeamId = isset($_GET['team_id']) && $_GET['team_id'] !== '' ? (int) $_GET['team_id'] : null;
    $includeDetails = ($_GET['include_details'] ?? '1') === '1';
    $includeIp = isset($_GET['include_ip']) && $_GET['include_ip'] === '1';
    $payrollSortBy = (string) ($_GET['sort'] ?? 'employee');
    $payrollSortDirection = strtolower((string) ($_GET['direction'] ?? 'asc')) === 'desc' ? 'desc' : 'asc';
    $payrollBaseSorts = ['employee', 'employee_last', 'team', 'regular_hours', 'overtime_hours', 'total_payable_hours', 'pto_total'];
    if (!in_array($payrollSortBy, $payrollBaseSorts, true) && preg_match('/^pto:[A-Za-z0-9_-]+$/', $payrollSortBy) !== 1) {
        $payrollSortBy = 'employee';
    }
    $allowedTeamIds = null;
    $teams = $tenantTeamService->allSimple((int) $hostTenant['id']);
    if ($actor['role'] === 'manager') {
        $teams = $tenantTeamService->managedTeamsForUser((int) $hostTenant['id'], (int) $actor['id']);
        $allowedTeamIds = array_map('intval', array_column($teams, 'id'));
        if ($selectedTeamId !== null && !in_array($selectedTeamId, $allowedTeamIds, true)) {
            $selectedTeamId = null;
        }
    }
    $selectedTeamName = null;
    foreach ($teams as $team) {
        if ($selectedTeamId === (int) $team['id']) {
            $selectedTeamName = $team['name'];
            break;
        }
    }

    $report = $tenantReportService->payrollForTeams(
        (int) $hostTenant['id'],
        $selectedPeriod['start']->format('Y-m-d H:i:s'),
        $selectedPeriod['end']->format('Y-m-d H:i:s'),
        $selectedTeamId,
        $allowedTeamIds,
        $payrollSortBy,
        $payrollSortDirection
    );
    $ptoCategories = array_values(array_filter(
        $tenantPaidTimeOffService->settingsForTenant((int) $hostTenant['id'])['categories'],
        static fn (array $category): bool => $category['enabled']
    ));

    $periodSlug = $selectedPeriod['start']->format('Ymd-His');
    $teamSlug = $selectedTeamName ? preg_replace('/[^a-z0-9]+/i', '-', strtolower($selectedTeamName)) : 'all-teams';

    if ($format === 'csv') {
        header('Content-Type: text/csv; charset=UTF-8');
        header('Content-Disposition: attachment; filename="payroll-report-' . $periodSlug . '-' . $teamSlug . '.csv"');
        $out = fopen('php://output', 'wb');
        $headerRow = ['Employee', 'Team', 'Regular'];
        foreach ($ptoCategories as $category) {
            $headerRow[] = $category['label'] . ' Hours';
        }
        $headerRow[] = 'Total PTO Hours';
        $headerRow[] = 'Total Payable';
        $headerRow[] = 'OT';
        if ($includeDetails) {
            $headerRow[] = 'Punch Time';
            $headerRow[] = 'Punch Type';
            $headerRow[] = 'Shift Hours';
            $headerRow[] = 'Meal Break';
            if ($includeIp) {
                $headerRow[] = 'Source IP';
            }
        }
        fputcsv($out, $headerRow);
        foreach ($report as $row) {
            if (!$includeDetails || !$row['entries']) {
                $summaryRow = [$row['full_name'], $row['team_name'], number_format($row['regular_hours'], 2)];
                foreach ($ptoCategories as $category) {
                    $summaryRow[] = number_format((float) ($row['paid_time_off_hours'][$category['key']] ?? 0), 2);
                }
                $summaryRow[] = number_format((float) ($row['paid_time_off_total_hours'] ?? 0), 2);
                $summaryRow[] = number_format((float) ($row['total_payable_hours'] ?? 0), 2);
                $summaryRow[] = number_format($row['overtime_hours'], 2);
                fputcsv($out, $summaryRow);
                continue;
            }

            foreach ($row['entries'] as $index => $entry) {
                $csvRow = [
                    $index === 0 ? $row['full_name'] : '',
                    $index === 0 ? $row['team_name'] : '',
                    $index === 0 ? number_format($row['regular_hours'], 2) : '',
                ];
                foreach ($ptoCategories as $category) {
                    $csvRow[] = $index === 0 ? number_format((float) ($row['paid_time_off_hours'][$category['key']] ?? 0), 2) : '';
                }
                $csvRow[] = $index === 0 ? number_format((float) ($row['paid_time_off_total_hours'] ?? 0), 2) : '';
                $csvRow[] = $index === 0 ? number_format((float) ($row['total_payable_hours'] ?? 0), 2) : '';
                $csvRow[] = $index === 0 ? number_format($row['overtime_hours'], 2) : '';
                $csvRow[] = $entry['punched_at'];
                $csvRow[] = strtoupper($entry['type']);
                $csvRow[] = $entry['shift_hours'] !== null ? number_format((float) $entry['shift_hours'], 2) : '';
                $csvRow[] = $entry['meal_break_display'] ?? '-';
                if ($includeIp) {
                    $csvRow[] = $entry['source_ip'] ?: '';
                }
                fputcsv($out, $csvRow);
            }
        }
        fclose($out);
        exit;
    }

    if ($format === 'pdf') {
        ob_start();
        $templatePath = __DIR__ . '/timeclock/views/tenant/reports_pdf.php';
        extract([
            'report' => $report,
            'selectedPeriod' => $selectedPeriod,
            'selectedTeamName' => $selectedTeamName,
            'includeDetails' => $includeDetails,
            'includeIp' => $includeIp,
            'ptoCategories' => $ptoCategories,
        ], EXTR_SKIP);
        require $templatePath;
        $html = ob_get_clean();

        $htmlFile = sys_get_temp_dir() . '/tenant-report-html-' . bin2hex(random_bytes(6)) . '.html';
        $pdfFile = sys_get_temp_dir() . '/tenant-report-pdf-' . bin2hex(random_bytes(6)) . '.pdf';
        file_put_contents($htmlFile, $html);

        $command = sprintf(
            'wkhtmltopdf --enable-local-file-access --quiet --page-size Letter --orientation Landscape -L 6mm -R 6mm -T 6mm -B 6mm %s %s 2>&1',
            escapeshellarg($htmlFile),
            escapeshellarg($pdfFile)
        );
        exec($command, $output, $exitCode);
        @unlink($htmlFile);

        if ($exitCode !== 0 || !is_file($pdfFile) || filesize($pdfFile) === 0) {
            @unlink($pdfFile);
            flash('error', 'Unable to generate PDF report on the server.');
            redirect_to('/?page=reports');
        }

        header('Content-Type: application/pdf');
        header('Content-Disposition: attachment; filename="payroll-report-' . $periodSlug . '-' . $teamSlug . '.pdf"');
        header('Content-Length: ' . filesize($pdfFile));
        readfile($pdfFile);
        @unlink($pdfFile);
        exit;
    }

    flash('error', 'Unsupported report export format.');
    redirect_to('/?page=reports');
}

if ($action === 'export-tenant-pto-balance-report') {
    $hostTenant = $tenantResolver->resolve($host);
    if (!$hostTenant) {
        flash('error', 'Tenant not found.');
        redirect_to('/');
    }

    $actor = $auth->requireTenantUser((int) $hostTenant['id'], ['admin', 'manager']);

    $format = $_GET['format'] ?? 'csv';
    $ptoReportYear = isset($_GET['pto_year']) ? max(2000, (int) $_GET['pto_year']) : (int) (new DateTimeImmutable('now'))->format('Y');
    $selectedTeamId = isset($_GET['team_id']) && $_GET['team_id'] !== '' ? (int) $_GET['team_id'] : null;
    $selectedUserId = isset($_GET['pto_user_id']) && $_GET['pto_user_id'] !== '' ? (int) $_GET['pto_user_id'] : null;
    $ptoSortBy = (string) ($_GET['pto_sort'] ?? 'employee');
    $ptoSortDirection = strtolower((string) ($_GET['pto_direction'] ?? 'asc')) === 'desc' ? 'desc' : 'asc';
    $ptoBaseSorts = ['employee', 'employee_last', 'teams', 'total_allocated', 'total_used', 'total_remaining'];
    if (!in_array($ptoSortBy, $ptoBaseSorts, true) && preg_match('/^pto_(allocated|used|remaining):[A-Za-z0-9_-]+$/', $ptoSortBy) !== 1) {
        $ptoSortBy = 'employee';
    }
    $allowedTeamIds = null;
    $teams = $tenantTeamService->allSimple((int) $hostTenant['id']);

    if ($actor['role'] === 'manager') {
        $teams = $tenantTeamService->managedTeamsForUser((int) $hostTenant['id'], (int) $actor['id']);
        $allowedTeamIds = array_map('intval', array_column($teams, 'id'));
        if ($selectedTeamId !== null && !in_array($selectedTeamId, $allowedTeamIds, true)) {
            $selectedTeamId = null;
        }
    }

    $selectedTeamName = null;
    foreach ($teams as $team) {
        if ($selectedTeamId === (int) $team['id']) {
            $selectedTeamName = $team['name'];
            break;
        }
    }

    $reportUsers = array_values(array_filter(
        $actor['role'] === 'manager'
            ? $tenantUserService->allForManagedTeams((int) $hostTenant['id'], $allowedTeamIds ?? [])
            : $tenantUserService->allForTenant((int) $hostTenant['id']),
        static fn (array $user): bool => tenant_user_is_employee_role((string) ($user['role'] ?? ''))
    ));

    if ($selectedUserId !== null) {
        $allowedUserIds = array_map('intval', array_column($reportUsers, 'id'));
        if (!in_array($selectedUserId, $allowedUserIds, true)) {
            $selectedUserId = null;
        }
    }

    $selectedUserName = null;
    foreach ($reportUsers as $user) {
        if ($selectedUserId === (int) $user['id']) {
            $selectedUserName = $user['full_name'];
            break;
        }
    }

    $ptoCategories = array_values(array_filter(
        $tenantPaidTimeOffService->settingsForTenant((int) $hostTenant['id'])['categories'],
        static fn (array $category): bool => $category['enabled']
    ));
    $report = $tenantPaidTimeOffService->reportBalances(
        (int) $hostTenant['id'],
        $ptoReportYear,
        $selectedTeamId,
        $selectedUserId,
        $allowedTeamIds,
        $ptoSortBy,
        $ptoSortDirection
    );

    $yearSlug = sprintf('%04d', $ptoReportYear);
    $teamSlug = $selectedTeamName ? preg_replace('/[^a-z0-9]+/i', '-', strtolower($selectedTeamName)) : 'all-teams';
    $userSlug = $selectedUserName ? preg_replace('/[^a-z0-9]+/i', '-', strtolower($selectedUserName)) : 'all-users';

    if ($format === 'csv') {
        header('Content-Type: text/csv; charset=UTF-8');
        header('Content-Disposition: attachment; filename="pto-balance-report-' . $yearSlug . '-' . $teamSlug . '-' . $userSlug . '.csv"');
        $out = fopen('php://output', 'wb');
        $headerRow = ['Employee', 'Teams'];
        foreach ($ptoCategories as $category) {
            $headerRow[] = $category['label'] . ' Allocated';
            $headerRow[] = $category['label'] . ' Used';
            $headerRow[] = $category['label'] . ' Remaining';
        }
        $headerRow[] = 'Allocated';
        $headerRow[] = 'Used';
        $headerRow[] = 'Remaining';
        $headerRow[] = 'Activity Date';
        $headerRow[] = 'Activity Category';
        $headerRow[] = 'Activity Hours';
        $headerRow[] = 'Activity Team';
        $headerRow[] = 'Activity Note';
        fputcsv($out, $headerRow);

        foreach ($report as $row) {
            if (!$row['entries']) {
                $summaryRow = [$row['full_name'], $row['team_names']];
                foreach ($ptoCategories as $category) {
                    $categoryRow = $row['categories'][$category['key']] ?? null;
                    $summaryRow[] = number_format((float) ($categoryRow['allocated_hours'] ?? 0), 2);
                    $summaryRow[] = number_format((float) ($categoryRow['total_used_hours'] ?? 0), 2);
                    $summaryRow[] = number_format((float) ($categoryRow['remaining_hours'] ?? 0), 2);
                }
                $summaryRow[] = number_format((float) $row['total_allocated_hours'], 2);
                $summaryRow[] = number_format((float) $row['total_used_hours'], 2);
                $summaryRow[] = number_format((float) $row['total_remaining_hours'], 2);
                $summaryRow[] = '';
                $summaryRow[] = '';
                $summaryRow[] = '';
                $summaryRow[] = '';
                $summaryRow[] = '';
                fputcsv($out, $summaryRow);
                continue;
            }

            foreach ($row['entries'] as $index => $entry) {
                $csvRow = [
                    $index === 0 ? $row['full_name'] : '',
                    $index === 0 ? $row['team_names'] : '',
                ];
                foreach ($ptoCategories as $category) {
                    $categoryRow = $row['categories'][$category['key']] ?? null;
                    $csvRow[] = $index === 0 ? number_format((float) ($categoryRow['allocated_hours'] ?? 0), 2) : '';
                    $csvRow[] = $index === 0 ? number_format((float) ($categoryRow['total_used_hours'] ?? 0), 2) : '';
                    $csvRow[] = $index === 0 ? number_format((float) ($categoryRow['remaining_hours'] ?? 0), 2) : '';
                }
                $csvRow[] = $index === 0 ? number_format((float) $row['total_allocated_hours'], 2) : '';
                $csvRow[] = $index === 0 ? number_format((float) $row['total_used_hours'], 2) : '';
                $csvRow[] = $index === 0 ? number_format((float) $row['total_remaining_hours'], 2) : '';
                $csvRow[] = $entry['pto_date'];
                $csvRow[] = paid_time_off_category_label((string) $entry['category_key']);
                $csvRow[] = number_format((float) $entry['hours'], 2);
                $csvRow[] = $entry['team_name'];
                $csvRow[] = trim((string) ($entry['note'] ?? '')) !== '' ? (string) $entry['note'] : '-';
                fputcsv($out, $csvRow);
            }
        }

        fclose($out);
        exit;
    }

    if ($format === 'pdf') {
        ob_start();
        $templatePath = __DIR__ . '/timeclock/views/tenant/reports_pto_pdf.php';
        extract([
            'report' => $report,
            'ptoCategories' => $ptoCategories,
            'calendarYear' => $ptoReportYear,
            'selectedTeamName' => $selectedTeamName,
            'selectedUserName' => $selectedUserName,
        ], EXTR_SKIP);
        require $templatePath;
        $html = ob_get_clean();

        $htmlFile = sys_get_temp_dir() . '/tenant-pto-balance-html-' . bin2hex(random_bytes(6)) . '.html';
        $pdfFile = sys_get_temp_dir() . '/tenant-pto-balance-pdf-' . bin2hex(random_bytes(6)) . '.pdf';
        file_put_contents($htmlFile, $html);

        $command = sprintf(
            'wkhtmltopdf --enable-local-file-access --quiet --page-size Letter --orientation Landscape -L 6mm -R 6mm -T 6mm -B 6mm %s %s 2>&1',
            escapeshellarg($htmlFile),
            escapeshellarg($pdfFile)
        );
        exec($command, $output, $exitCode);
        @unlink($htmlFile);

        if ($exitCode !== 0 || !is_file($pdfFile) || filesize($pdfFile) === 0) {
            @unlink($pdfFile);
            flash('error', 'Unable to generate PTO balance PDF report on the server.');
            redirect_to('/?page=reports');
        }

        header('Content-Type: application/pdf');
        header('Content-Disposition: attachment; filename="pto-balance-report-' . $yearSlug . '-' . $teamSlug . '-' . $userSlug . '.pdf"');
        header('Content-Length: ' . filesize($pdfFile));
        readfile($pdfFile);
        @unlink($pdfFile);
        exit;
    }

    flash('error', 'Unsupported PTO balance export format.');
    redirect_to('/?page=reports');
}

if ($action === 'toggle-tenant-meal-break' && $method === 'POST') {
    $hostTenant = $tenantResolver->resolve($host);
    if (!$hostTenant) {
        flash('error', 'Tenant not found.');
        redirect_to('/');
    }
    $actor = $auth->requireTenantUser((int) $hostTenant['id'], ['admin', 'manager']);
    if ($actor['role'] === 'manager') {
        $managedTeamIds = $tenantTeamService->managedTeamIdsForUser((int) $hostTenant['id'], (int) $actor['id']);
        $punch = $tenantPunchService->findPunch((int) $hostTenant['id'], (int) ($_POST['punch_id'] ?? 0));
        if (!$punch || !in_array((int) ($punch['tenant_team_id'] ?? 0), $managedTeamIds, true)) {
            flash('error', 'Managers can only manage punches for their teams.');
            redirect_to('/?page=punches');
        }
    }
    $message = $tenantPunchService->toggleMealBreakOverride(
        $actor,
        (int) ($_POST['punch_id'] ?? 0),
        isset($_POST['waive']) && (string) $_POST['waive'] === '1'
    );
    if (str_contains($message, 'removed') || str_contains($message, 'restored')) {
        flash('success', $message);
    } else {
        flash('error', $message);
    }
    redirect_to('/?page=punches&user_id=' . (int) ($_POST['user_id'] ?? 0) . '&start=' . urlencode((string) ($_POST['start'] ?? '')) . '&end=' . urlencode((string) ($_POST['end'] ?? '')));
}

if ($action === 'delete-tenant-punch' && $method === 'POST') {
    $hostTenant = $tenantResolver->resolve($host);
    if (!$hostTenant) {
        flash('error', 'Tenant not found.');
        redirect_to('/');
    }
    $actor = $auth->requireTenantUser((int) $hostTenant['id'], ['admin', 'manager']);
    if ($actor['role'] === 'manager') {
        $managedTeamIds = $tenantTeamService->managedTeamIdsForUser((int) $hostTenant['id'], (int) $actor['id']);
        $punch = $tenantPunchService->findPunch((int) $hostTenant['id'], (int) ($_POST['punch_id'] ?? 0));
        if (!$punch || !in_array((int) ($punch['tenant_team_id'] ?? 0), $managedTeamIds, true)) {
            flash('error', 'Managers can only manage punches for their teams.');
            redirect_to('/?page=punches');
        }
    }
    $tenantPunchService->deletePunch(
        $actor,
        (int) ($_POST['punch_id'] ?? 0),
        trim((string) ($_POST['note'] ?? ''))
    );
    flash('success', 'Punch deleted.');
    redirect_to('/?page=punches&user_id=' . (int) ($_POST['user_id'] ?? 0) . '&start=' . urlencode((string) ($_POST['start'] ?? '')) . '&end=' . urlencode((string) ($_POST['end'] ?? '')));
}

if ($action === 'delete-tenant-paid-time-off-entry' && $method === 'POST') {
    $hostTenant = $tenantResolver->resolve($host);
    if (!$hostTenant) {
        flash('error', 'Tenant not found.');
        redirect_to('/');
    }
    $tenantId = (int) $hostTenant['id'];
    $actor = $auth->requireTenantUser($tenantId, ['admin', 'manager']);
    $entryId = (int) ($_POST['entry_id'] ?? 0);
    if ($actor['role'] === 'manager') {
        $managedTeamIds = $tenantTeamService->managedTeamIdsForUser($tenantId, (int) $actor['id']);
        $entry = $tenantPaidTimeOffService->findEntry($tenantId, $entryId);
        if (!$entry || !in_array((int) ($entry['tenant_team_id'] ?? 0), $managedTeamIds, true)) {
            flash('error', 'Managers can only manage paid time off for their teams.');
            redirect_to('/?page=punches');
        }
    }
    $tenantPaidTimeOffService->deleteEntry(
        $actor,
        $entryId,
        trim((string) ($_POST['note'] ?? ''))
    );
    flash('success', 'Paid time off entry deleted.');
    redirect_to('/?page=punches&user_id=' . (int) ($_POST['user_id'] ?? 0) . '&start=' . urlencode((string) ($_POST['start'] ?? '')) . '&end=' . urlencode((string) ($_POST['end'] ?? '')));
}

if ($action === 'reset-tenant-user-password' && $method === 'POST') {
    $hostTenant = $tenantResolver->resolve($host);
    if (!$hostTenant) {
        flash('error', 'Tenant not found.');
        redirect_to('/');
    }

    $tenantId = (int) $hostTenant['id'];
    $actor = $auth->requireTenantUser($tenantId, ['admin', 'manager']);
    $targetUserId = (int) ($_POST['user_id'] ?? 0);
    $password = (string) ($_POST['password'] ?? '');

    if (strlen($password) < 8) {
        flash('error', 'New password must be at least 8 characters.');
        redirect_to('/?page=users&user_id=' . $targetUserId);
    }

    if ($actor['role'] === 'manager') {
        $managedTeamIds = $tenantTeamService->managedTeamIdsForUser($tenantId, (int) $actor['id']);
        $targetUser = $tenantUserService->find($tenantId, $targetUserId);
        $targetManagedTeams = $tenantTeamService->userTeamIdsWithinList($tenantId, $targetUserId, $managedTeamIds);
        if (!$targetUser || !tenant_user_is_employee_role((string) $targetUser['role']) || $targetManagedTeams === []) {
            flash('error', 'Managers can only reset passwords for their team members.');
            redirect_to('/?page=users');
        }
    }

    $tenantUserService->resetPassword($tenantId, $targetUserId, $password);
    flash('success', 'Password reset.');
    redirect_to('/?page=users&user_id=' . $targetUserId);
}

if ($action === 'change-tenant-password' && $method === 'POST') {
    $hostTenant = $tenantResolver->resolve($host);
    if (!$hostTenant) {
        flash('error', 'Tenant not found.');
        redirect_to('/');
    }

    $actor = $auth->requireTenantUser((int) $hostTenant['id']);
    $newPassword = (string) ($_POST['new_password'] ?? '');
    if ($newPassword !== (string) ($_POST['confirm_password'] ?? '')) {
        flash('error', 'New password and confirmation do not match.');
        redirect_to('/?page=account');
    }
    if (strlen($newPassword) < 8) {
        flash('error', 'New password must be at least 8 characters.');
        redirect_to('/?page=account');
    }

    $message = $tenantUserService->changeOwnPassword(
        (int) $hostTenant['id'],
        (int) $actor['id'],
        (string) ($_POST['current_password'] ?? ''),
        $newPassword
    );

    if ($message === 'Password updated.') {
        flash('success', $message);
    } else {
        flash('error', $message);
    }
    redirect_to('/?page=account');
}

if ($action === 'toggle-tenant-user-active' && $method === 'POST') {
    $hostTenant = $tenantResolver->resolve($host);
    if (!$hostTenant) {
        flash('error', 'Tenant not found.');
        redirect_to('/');
    }

    $tenantId = (int) $hostTenant['id'];
    $actor = $auth->requireTenantUser($tenantId, ['admin', 'manager']);
    $targetUserId = (int) ($_POST['user_id'] ?? 0);

    if ($actor['role'] === 'manager') {
        $managedTeamIds = $tenantTeamService->managedTeamIdsForUser($tenantId, (int) $actor['id']);
        $targetUser = $tenantUserService->find($tenantId, $targetUserId);
        $targetManagedTeams = $tenantTeamService->userTeamIdsWithinList($tenantId, $targetUserId, $managedTeamIds);
        if (!$targetUser || !tenant_user_is_employee_role((string) $targetUser['role']) || $targetManagedTeams === []) {
            flash('error', 'Managers can only update users on their teams.');
            redirect_to('/?page=users');
        }
    }

    $message = $tenantUserService->setActiveStatus(
        $tenantId,
        $targetUserId,
        (int) $actor['id'],
        (bool) (int) ($_POST['is_active'] ?? 0)
    );

    if (str_contains($message, 'cannot')) {
        flash('error', $message);
    } else {
        flash('success', $message);
    }
    redirect_to('/?page=users');
}

if ($action === 'delete-tenant-user' && $method === 'POST') {
    $hostTenant = $tenantResolver->resolve($host);
    if (!$hostTenant) {
        flash('error', 'Tenant not found.');
        redirect_to('/');
    }

    $tenantId = (int) $hostTenant['id'];
    $actor = $auth->requireTenantUser($tenantId, ['admin', 'manager']);
    $targetUserId = (int) ($_POST['user_id'] ?? 0);
    $purgeHistory = $actor['role'] === 'admin' && isset($_POST['purge_history']) && (string) $_POST['purge_history'] === '1';

    if ($actor['role'] === 'manager') {
        $allowManagerDelete = $tenantSettingsService->get($tenantId, 'allow_manager_user_delete', '0') === '1';
        $managedTeamIds = $tenantTeamService->managedTeamIdsForUser($tenantId, (int) $actor['id']);
        $targetUser = $tenantUserService->find($tenantId, $targetUserId);
        $targetManagedTeams = $tenantTeamService->userTeamIdsWithinList($tenantId, $targetUserId, $managedTeamIds);
        if (!$allowManagerDelete || !$targetUser || !tenant_user_is_employee_role((string) $targetUser['role']) || $targetManagedTeams === []) {
            flash('error', 'Managers are not allowed to delete that user.');
            redirect_to('/?page=users&user_id=' . $targetUserId);
        }
    }

    $message = $tenantUserService->delete(
        $tenantId,
        $targetUserId,
        (int) $actor['id'],
        $purgeHistory
    );

    if ($message === 'User deleted.' || $message === 'User and historical records deleted.') {
        flash('success', $message);
        redirect_to('/?page=users');
    }

    flash('error', $message);
    redirect_to('/?page=users&user_id=' . (int) ($_POST['user_id'] ?? 0));
}

if ($tenantResolver->isApexHost($host)) {
    if ($path === '/admin/login') {
        View::render('auth/admin_login', [
            'title' => 'Super Admin Login',
            'branding' => timeclock_branding(),
        ]);
        exit;
    }

    if ($path === '/admin') {
        $admin = $auth->requireAdmin();
        $tenants = $db->query(
            'SELECT t.*, d.domain AS primary_domain,
                (SELECT COUNT(*) FROM tenant_users tu WHERE tu.tenant_id = t.id) AS users_count,
                (SELECT COUNT(*) FROM punches p WHERE p.tenant_id = t.id) AS punches_count
             FROM tenants t
             LEFT JOIN tenant_domains d ON d.tenant_id = t.id AND d.is_primary = 1
             ORDER BY t.created_at DESC'
        )->fetchAll();

        if (($page ?? 'dashboard') === 'tenant') {
            $tenantId = (int) ($_GET['id'] ?? 0);
            $tenantStmt = $db->prepare(
                'SELECT t.*, d.domain AS primary_domain, d.is_custom_domain,
                    (SELECT COUNT(*) FROM tenant_users tu WHERE tu.tenant_id = t.id) AS users_count,
                    (SELECT COUNT(*) FROM tenant_teams tt WHERE tt.tenant_id = t.id) AS teams_count,
                    (SELECT COUNT(*) FROM punches p WHERE p.tenant_id = t.id) AS punches_count,
                    (SELECT COUNT(*) FROM missed_punch_requests r WHERE r.tenant_id = t.id) AS requests_count,
                    (SELECT COUNT(*) FROM audit_logs a WHERE a.tenant_id = t.id) AS audit_logs_count
                 FROM tenants t
                 LEFT JOIN tenant_domains d ON d.tenant_id = t.id AND d.is_primary = 1
                 WHERE t.id = :id
                 LIMIT 1'
            );
            $tenantStmt->execute(['id' => $tenantId]);
            $tenantDetail = $tenantStmt->fetch();

            if (!$tenantDetail) {
                flash('error', 'Tenant not found.');
                redirect_to('/admin');
            }

            View::render('admin/tenant', [
                'title' => 'Tenant Details',
                'branding' => timeclock_branding(),
                'admin' => $admin,
                'tenant' => $tenantDetail,
                'tenantSettings' => array_merge($tenantSettingsService->defaults(), $tenantResolver->settings((int) $tenantDetail['id'])),
                'tenantUsers' => $tenantUserService->allForTenant((int) $tenantDetail['id']),
            ]);
            exit;
        }

        View::render('admin/dashboard', [
            'title' => 'TimeClock Super Admin',
            'branding' => timeclock_branding(),
            'admin' => $admin,
            'tenants' => $tenants,
            'page' => $page ?: 'dashboard',
            'platformSettings' => [
                'global_allowed_public_ips' => $platformSettingsService->get('global_allowed_public_ips', ''),
            ],
        ]);
        exit;
    }

    View::render('marketing/home', [
        'title' => 'TimeClock',
        'branding' => timeclock_branding(),
    ]);
    exit;
}

$tenant = $tenantResolver->resolve($host);
if (!$tenant) {
    http_response_code(404);
    View::render('tenant/not_found', [
        'title' => 'Tenant Not Found',
        'branding' => timeclock_branding(),
        'host' => $host,
    ]);
    exit;
}

$tenantSettings = $tenantResolver->settings((int) $tenant['id']);
$tenantBranding = array_merge(timeclock_branding(), $tenantSettings);
$tenantUser = $auth->tenantUser((int) $tenant['id']);
$currentPeriod = $tenantPayPeriods->currentPeriod((int) $tenant['id']);
$effectiveTenantSettings = array_merge($tenantSettingsService->defaults(), $tenantSettings);
set_time_format_preference($effectiveTenantSettings['time_format'] ?? '12');
$tenantAppTimezone = (string) ($effectiveTenantSettings['app_timezone'] ?? $tenant['timezone'] ?? 'UTC');
$tenantAllowedIps = parse_ip_allow_list($effectiveTenantSettings['login_allowed_public_ips'] ?? '');
$globalAllowedIps = parse_ip_allow_list($platformSettingsService->get('global_allowed_public_ips', ''));
$tenantBlockedIps = parse_ip_allow_list($effectiveTenantSettings['login_blocked_public_ips'] ?? '');
$tenantRequestIpBlocked = ip_is_blocked_for_login(request_ip(), $tenantBlockedIps);
$tenantAllowsAllPublicIps = ($effectiveTenantSettings['allow_all_public_ips'] ?? '0') === '1';
$tenantRequestIpAllowed = ip_is_allowed_for_login(
    request_ip(),
    array_values(array_unique(array_merge($globalAllowedIps, $tenantAllowedIps))),
    $tenantAllowsAllPublicIps,
    $tenantBlockedIps
);
$tenantIpBypassAllowed = $tenantUser
    && !$tenantRequestIpBlocked
    && $auth->tenantIpBypassActive((int) $tenant['id'])
    && $tenantUserCanBypassIpRestriction($tenantUser);

if (!$tenantRequestIpAllowed && !$tenantIpBypassAllowed) {
    $_SESSION['tenant_intended_url'] = safe_local_redirect_path($_SERVER['REQUEST_URI'] ?? '/');
    http_response_code(403);
    View::render('auth/tenant_access_denied', [
        'title' => $tenant['name'] . ' Access Restricted',
        'branding' => $tenantBranding,
        'tenant' => $tenant,
        'showAdminBypassLogin' => !$tenantRequestIpBlocked,
        'accessDeniedReason' => $tenantRequestIpBlocked ? 'blocked' : 'restricted',
        'redirectTo' => safe_local_redirect_path((string) ($_SESSION['tenant_intended_url'] ?? '/')),
    ]);
    exit;
}

if (!$tenantUser) {
    View::render('auth/tenant_login', [
        'title' => $tenant['name'] . ' Login',
        'branding' => $tenantBranding,
        'tenant' => $tenant,
        'loginMode' => $effectiveTenantSettings['login_identifier_mode'] ?? 'username',
        'redirectTo' => safe_local_redirect_path((string) ($_SESSION['tenant_intended_url'] ?? '/')),
        'loginUsers' => ($effectiveTenantSettings['login_identifier_mode'] ?? 'username') === 'full_name_select'
            ? $tenantUserService->activeLoginOptions((int) $tenant['id'])
            : [],
    ]);
    exit;
}

if (($page ?? 'dashboard') === 'users') {
    if (!in_array($tenantUser['role'], ['admin', 'manager'], true)) {
        flash('error', 'You do not have access to user management.');
        redirect_to('/');
    }

    $managerTeamIds = $tenantUser['role'] === 'manager'
        ? $tenantTeamService->managedTeamIdsForUser((int) $tenant['id'], (int) $tenantUser['id'])
        : null;
    $requestedUserId = isset($_GET['user_id']) ? (int) $_GET['user_id'] : 0;
    $editingUser = $requestedUserId > 0 ? $tenantUserService->find((int) $tenant['id'], $requestedUserId) : null;
    if (
        $tenantUser['role'] === 'manager'
        && $requestedUserId > 0
        && (
            !$editingUser
            || !tenant_user_is_employee_role((string) $editingUser['role'])
            || $tenantTeamService->userTeamIdsWithinList((int) $tenant['id'], (int) $editingUser['id'], $managerTeamIds ?? []) === []
        )
    ) {
        $editingUser = null;
        flash('error', 'Managers can only edit users on their teams.');
        redirect_to('/?page=users');
    }
    $tenantUsers = $managerTeamIds !== null
        ? $tenantUserService->allForManagedTeams((int) $tenant['id'], $managerTeamIds)
        : $tenantUserService->allForTenant((int) $tenant['id']);
    $editingUserTeamIds = $editingUser
        ? (
            $managerTeamIds !== null
                ? $tenantTeamService->userTeamIdsWithinList((int) $tenant['id'], (int) $editingUser['id'], $managerTeamIds)
                : $tenantTeamService->teamIdsForUser((int) $tenant['id'], (int) $editingUser['id'])
        )
        : [];
    $ptoCalendarYear = isset($_GET['pto_year']) ? max(2000, (int) $_GET['pto_year']) : (int) (new DateTimeImmutable('now', new DateTimeZone($tenantAppTimezone)))->format('Y');
    $editingUserPaidTimeOff = $editingUser
        ? $tenantPaidTimeOffService->userYearSettings((int) $tenant['id'], (int) $editingUser['id'], $ptoCalendarYear)
        : $tenantPaidTimeOffService->userYearSettings((int) $tenant['id'], 0, $ptoCalendarYear);

    $paidTimeOffSettings = $tenantPaidTimeOffService->settingsForTenant((int) $tenant['id']);

    View::render('tenant/users', [
        'title' => $tenant['name'] . ' Users',
        'branding' => $tenantBranding,
        'tenant' => $tenant,
        'tenantUser' => $tenantUser,
        'users' => $tenantUsers,
        'editingUser' => $editingUser,
        'teams' => $managerTeamIds !== null
            ? $tenantTeamService->managedTeamsForUser((int) $tenant['id'], (int) $tenantUser['id'])
            : $tenantTeamService->allSimple((int) $tenant['id']),
        'editingUserTeamIds' => $editingUserTeamIds,
        'paidTimeOffCategories' => $paidTimeOffSettings['categories'],
        'paidTimeOffSettings' => $paidTimeOffSettings,
        'editingUserPaidTimeOff' => $editingUserPaidTimeOff,
        'ptoCalendarYear' => $ptoCalendarYear,
    ]);
    exit;
}

if (($page ?? 'dashboard') === 'teams') {
    $auth->requireTenantUser((int) $tenant['id'], ['admin']);

    $editingTeam = isset($_GET['team_id']) ? $tenantTeamService->find((int) $tenant['id'], (int) $_GET['team_id']) : null;
    $editingTeamManagerIds = $editingTeam ? $tenantTeamService->managerIds((int) $editingTeam['id']) : [];

    View::render('tenant/teams', [
        'title' => $tenant['name'] . ' Teams',
        'branding' => $tenantBranding,
        'tenant' => $tenant,
        'tenantUser' => $tenantUser,
        'teams' => $tenantTeamService->allForTenant((int) $tenant['id']),
        'managers' => $tenantTeamService->availableManagers((int) $tenant['id']),
        'editingTeam' => $editingTeam,
        'editingTeamManagerIds' => $editingTeamManagerIds,
    ]);
    exit;
}

if (($page ?? 'dashboard') === 'account') {
    View::render('tenant/account', [
        'title' => $tenant['name'] . ' My Account',
        'branding' => $tenantBranding,
        'tenant' => $tenant,
        'tenantUser' => $tenantUser,
    ]);
    exit;
}

if (($page ?? 'dashboard') === 'settings') {
    $auth->requireTenantUser((int) $tenant['id'], ['admin']);
    $settings = $effectiveTenantSettings;
    View::render('tenant/settings', [
        'title' => $tenant['name'] . ' Settings',
        'branding' => $tenantBranding,
        'tenant' => $tenant,
        'tenantUser' => $tenantUser,
        'settings' => $settings,
        'timezoneOptions' => DateTimeZone::listIdentifiers(),
        'paidTimeOffSettings' => $tenantPaidTimeOffService->settingsForTenant((int) $tenant['id']),
    ]);
    exit;
}

if (($page ?? 'dashboard') === 'requests') {
    $auth->requireTenantUser((int) $tenant['id'], ['admin', 'manager']);
    $requestTeamIds = $tenantUser['role'] === 'manager'
        ? $tenantTeamService->managedTeamIdsForUser((int) $tenant['id'], (int) $tenantUser['id'])
        : null;
    $missedRequests = array_map(static function (array $request): array {
        $request['request_kind'] = 'missed_punch';
        return $request;
    }, $tenantRequestService->queue((int) $tenant['id'], $requestTeamIds));
    $paidTimeOffRequests = array_map(static function (array $request): array {
        $request['request_kind'] = 'paid_time_off';
        return $request;
    }, $tenantPaidTimeOffService->queue((int) $tenant['id'], $requestTeamIds));
    $requests = array_merge($missedRequests, $paidTimeOffRequests);
    usort($requests, static function (array $left, array $right): int {
        $leftDate = (string) ($left['created_at'] ?? $left['requested_at'] ?? $left['start_date'] ?? '');
        $rightDate = (string) ($right['created_at'] ?? $right['requested_at'] ?? $right['start_date'] ?? '');
        return strcmp($rightDate, $leftDate);
    });
    View::render('tenant/requests', [
        'title' => $tenant['name'] . ' Requests',
        'branding' => $tenantBranding,
        'tenant' => $tenant,
        'tenantUser' => $tenantUser,
        'requests' => $requests,
    ]);
    exit;
}

if (($page ?? 'dashboard') === 'punches') {
    $auth->requireTenantUser((int) $tenant['id'], ['admin', 'manager']);
    $managerTeamIds = $tenantUser['role'] === 'manager'
        ? $tenantTeamService->managedTeamIdsForUser((int) $tenant['id'], (int) $tenantUser['id'])
        : null;
    $users = $managerTeamIds !== null
        ? $tenantUserService->allForManagedTeams((int) $tenant['id'], $managerTeamIds)
        : $tenantUserService->allForTenant((int) $tenant['id']);
    $allowedUserIds = array_map('intval', array_column($users, 'id'));
    $selectedUser = isset($_GET['user_id']) ? $tenantUserService->find((int) $tenant['id'], (int) $_GET['user_id']) : null;
    if ($selectedUser && $managerTeamIds !== null && !in_array((int) $selectedUser['id'], $allowedUserIds, true)) {
        $selectedUser = null;
    }
    $selectedUserTeams = [];
    if ($selectedUser) {
        $selectedUserTeams = $managerTeamIds !== null
            ? array_values(array_filter(
                $tenantTeamService->teamsForUser((int) $tenant['id'], (int) $selectedUser['id']),
                static fn (array $team): bool => in_array((int) $team['id'], $managerTeamIds, true)
            ))
            : $tenantTeamService->teamsForUser((int) $tenant['id'], (int) $selectedUser['id']);
    }
    $startInput = $_GET['start'] ?? $currentPeriod['start']->format('Y-m-d\TH:i');
    $endInput = $_GET['end'] ?? $currentPeriod['end']->format('Y-m-d\TH:i');
    $manualPunchInput = $_GET['manual_punched_at'] ?? current_datetime_for_timezone($tenantAppTimezone, 'Y-m-d\TH:i');
    $manualPtoStartInput = $_GET['manual_pto_start'] ?? (new DateTimeImmutable('now', new DateTimeZone($tenantAppTimezone)))->format('Y-m-d');
    $manualPtoEndInput = $_GET['manual_pto_end'] ?? $manualPtoStartInput;
    $punches = $selectedUser
        ? $tenantPunchService->allPunchesForUserInTeams(
            (int) $tenant['id'],
            (int) $selectedUser['id'],
            date('Y-m-d H:i:s', strtotime((string) $startInput)),
            date('Y-m-d H:i:s', strtotime((string) $endInput)),
            $managerTeamIds
        )
        : [];
    $paidTimeOffEntries = $selectedUser
        ? $tenantPaidTimeOffService->entriesForUserInRange(
            (int) $tenant['id'],
            (int) $selectedUser['id'],
            date('Y-m-d H:i:s', strtotime((string) $startInput)),
            date('Y-m-d H:i:s', strtotime((string) $endInput)),
            $managerTeamIds
        )
        : [];
    $editPunch = isset($_GET['edit_punch']) ? $tenantPunchService->findPunch((int) $tenant['id'], (int) $_GET['edit_punch']) : null;
    if ($editPunch && $managerTeamIds !== null && !in_array((int) ($editPunch['tenant_team_id'] ?? 0), $managerTeamIds, true)) {
        $editPunch = null;
    }
    if ($editPunch && (!$selectedUser || (int) $editPunch['tenant_user_id'] !== (int) $selectedUser['id'])) {
        $editPunch = null;
    }
    $editPaidTimeOffEntry = isset($_GET['edit_pto']) ? $tenantPaidTimeOffService->findEntry((int) $tenant['id'], (int) $_GET['edit_pto']) : null;
    if ($editPaidTimeOffEntry && $managerTeamIds !== null && !in_array((int) ($editPaidTimeOffEntry['tenant_team_id'] ?? 0), $managerTeamIds, true)) {
        $editPaidTimeOffEntry = null;
    }
    if ($editPaidTimeOffEntry && (!$selectedUser || (int) $editPaidTimeOffEntry['tenant_user_id'] !== (int) $selectedUser['id'])) {
        $editPaidTimeOffEntry = null;
    }
    $punchMealBreaks = $tenantPunchService->mealBreakStatusesForPunches((int) $tenant['id'], $punches);
    $manualPunchUserTeams = [];
    foreach ($users as $userRow) {
        $userTeams = $tenantTeamService->teamsForUser((int) $tenant['id'], (int) $userRow['id']);
        if ($managerTeamIds !== null) {
            $userTeams = array_values(array_filter(
                $userTeams,
                static fn (array $team): bool => in_array((int) $team['id'], $managerTeamIds, true)
            ));
        }

        $manualPunchUserTeams[(int) $userRow['id']] = array_map(
            static fn (array $team): array => [
                'id' => (int) $team['id'],
                'name' => (string) $team['name'],
            ],
            $userTeams
        );
    }

    View::render('tenant/punches', [
        'title' => $tenant['name'] . ' Punches',
        'branding' => $tenantBranding,
        'tenant' => $tenant,
        'tenantUser' => $tenantUser,
        'users' => $users,
        'selectedUser' => $selectedUser,
        'selectedUserTeams' => $selectedUserTeams,
        'punches' => $punches,
        'editPunch' => $editPunch,
        'editPaidTimeOffEntry' => $editPaidTimeOffEntry,
        'punchMealBreaks' => $punchMealBreaks,
        'startInput' => $startInput,
        'endInput' => $endInput,
        'manualPunchInput' => $manualPunchInput,
        'manualPunchUserTeams' => $manualPunchUserTeams,
        'manualPtoStartInput' => $manualPtoStartInput,
        'manualPtoEndInput' => $manualPtoEndInput,
        'paidTimeOffEntries' => $paidTimeOffEntries,
        'paidTimeOffCategories' => $tenantPaidTimeOffService->settingsForTenant((int) $tenant['id'])['enabled_categories'],
    ]);
    exit;
}

if (($page ?? 'dashboard') === 'reports') {
    $auth->requireTenantUser((int) $tenant['id'], ['admin', 'manager']);
    $periodOptions = $tenantPayPeriods->recentPeriods((int) $tenant['id'], 12);
    $periodStart = $_GET['period_start'] ?? ($periodOptions[0]['start']->format('Y-m-d H:i:s') ?? $currentPeriod['start']->format('Y-m-d H:i:s'));
    $selectedPeriod = $tenantPayPeriods->periodFor((int) $tenant['id'], new DateTimeImmutable($periodStart));
    $reportTeamOptions = $tenantUser['role'] === 'manager'
        ? $tenantTeamService->managedTeamsForUser((int) $tenant['id'], (int) $tenantUser['id'])
        : $tenantTeamService->allSimple((int) $tenant['id']);
    $allowedReportTeamIds = $tenantUser['role'] === 'manager'
        ? array_map('intval', array_column($reportTeamOptions, 'id'))
        : null;
    $selectedTeamId = isset($_GET['team_id']) && $_GET['team_id'] !== '' ? (int) $_GET['team_id'] : null;
    if ($allowedReportTeamIds !== null && $selectedTeamId !== null && !in_array($selectedTeamId, $allowedReportTeamIds, true)) {
        $selectedTeamId = null;
    }
    $includeDetails = ($_GET['include_details'] ?? '1') === '1';
    $includeIp = isset($_GET['include_ip']) && $_GET['include_ip'] === '1';
    $payrollSortBy = (string) ($_GET['sort'] ?? 'employee');
    $payrollSortDirection = strtolower((string) ($_GET['direction'] ?? 'asc')) === 'desc' ? 'desc' : 'asc';
    $payrollBaseSorts = ['employee', 'employee_last', 'team', 'regular_hours', 'overtime_hours', 'total_payable_hours', 'pto_total'];
    if (!in_array($payrollSortBy, $payrollBaseSorts, true) && preg_match('/^pto:[A-Za-z0-9_-]+$/', $payrollSortBy) !== 1) {
        $payrollSortBy = 'employee';
    }
    $report = $tenantReportService->payrollForTeams(
        (int) $tenant['id'],
        $selectedPeriod['start']->format('Y-m-d H:i:s'),
        $selectedPeriod['end']->format('Y-m-d H:i:s'),
        $selectedTeamId,
        $allowedReportTeamIds,
        $payrollSortBy,
        $payrollSortDirection
    );
    $reportUsers = array_values(array_filter(
        $tenantUser['role'] === 'manager'
            ? $tenantUserService->allForManagedTeams((int) $tenant['id'], $allowedReportTeamIds ?? [])
            : $tenantUserService->allForTenant((int) $tenant['id']),
        static fn (array $user): bool => (string) ($user['role'] ?? '') === 'user'
    ));
    $ptoCategories = array_values(array_filter(
        $tenantPaidTimeOffService->settingsForTenant((int) $tenant['id'])['categories'],
        static fn (array $category): bool => $category['enabled']
    ));
    $ptoReportYear = isset($_GET['pto_year']) ? max(2000, (int) $_GET['pto_year']) : (int) $selectedPeriod['start']->format('Y');
    $ptoSelectedUserId = isset($_GET['pto_user_id']) && $_GET['pto_user_id'] !== '' ? (int) $_GET['pto_user_id'] : null;
    $ptoSortBy = (string) ($_GET['pto_sort'] ?? 'employee');
    $ptoSortDirection = strtolower((string) ($_GET['pto_direction'] ?? 'asc')) === 'desc' ? 'desc' : 'asc';
    $ptoBaseSorts = ['employee', 'employee_last', 'teams', 'total_allocated', 'total_used', 'total_remaining'];
    if (!in_array($ptoSortBy, $ptoBaseSorts, true) && preg_match('/^pto_(allocated|used|remaining):[A-Za-z0-9_-]+$/', $ptoSortBy) !== 1) {
        $ptoSortBy = 'employee';
    }
    if ($ptoSelectedUserId !== null) {
        $allowedUserIds = array_map('intval', array_column($reportUsers, 'id'));
        if (!in_array($ptoSelectedUserId, $allowedUserIds, true)) {
            $ptoSelectedUserId = null;
        }
    }
    $ptoBalanceReport = $tenantPaidTimeOffService->reportBalances(
        (int) $tenant['id'],
        $ptoReportYear,
        $selectedTeamId,
        $ptoSelectedUserId,
        $allowedReportTeamIds,
        $ptoSortBy,
        $ptoSortDirection
    );

    View::render('tenant/reports', [
        'title' => $tenant['name'] . ' Reports',
        'branding' => $tenantBranding,
        'tenant' => $tenant,
        'tenantUser' => $tenantUser,
        'periodOptions' => $periodOptions,
        'teams' => $reportTeamOptions,
        'selectedPeriod' => $selectedPeriod,
        'selectedTeamId' => $selectedTeamId,
        'includeDetails' => $includeDetails,
        'includeIp' => $includeIp,
        'payrollSortBy' => $payrollSortBy,
        'payrollSortDirection' => $payrollSortDirection,
        'report' => $report,
        'ptoCategories' => $ptoCategories,
        'ptoBalanceReport' => $ptoBalanceReport,
        'ptoReportYear' => $ptoReportYear,
        'ptoSelectedUserId' => $ptoSelectedUserId,
        'ptoSortBy' => $ptoSortBy,
        'ptoSortDirection' => $ptoSortDirection,
        'reportUsers' => $reportUsers,
    ]);
    exit;
}

if (($page ?? 'dashboard') === 'pay-periods') {
    if (!$tenantUserCanSelfPunch($tenantUser)) {
        flash('error', 'You do not have access to pay period history.');
        redirect_to('/');
    }
    $canSelfManagePunches = ($tenantUser['role'] ?? '') === 'self_managed';
    $allPunches = $tenantPunchService->recentForUser((int) $tenant['id'], (int) $tenantUser['id'], 200);
    $periodOptions = $tenantPayPeriods->previousPeriodsForUser((int) $tenant['id'], (int) $tenantUser['id'], $allPunches);
    $currentPeriod = $tenantPayPeriods->currentPeriod((int) $tenant['id']);
    $currentPeriodStart = $currentPeriod['start']->format('Y-m-d H:i:s');
    $currentPeriodOption = null;
    $completedPeriodOptions = [];
    foreach ($periodOptions as $periodOption) {
        if ($periodOption['start']->format('Y-m-d H:i:s') === $currentPeriodStart) {
            $currentPeriodOption = $periodOption;
            continue;
        }

        $completedPeriodOptions[] = $periodOption;
    }
    if ($canSelfManagePunches && $currentPeriodOption === null) {
        $currentPeriodOption = $currentPeriod;
        array_unshift($periodOptions, $currentPeriod);
    }

    $defaultPeriodStart = $currentPeriodOption !== null
        ? $currentPeriodStart
        : ($completedPeriodOptions !== []
            ? $completedPeriodOptions[0]['start']->format('Y-m-d H:i:s')
            : null);
    $selectedStart = $_GET['period_start'] ?? $defaultPeriodStart;
    $selectedPeriod = null;
    foreach ($periodOptions as $periodOption) {
        if ($periodOption['start']->format('Y-m-d H:i:s') === $selectedStart) {
            $selectedPeriod = $periodOption;
            break;
        }
    }
    $periodPunches = $selectedPeriod
        ? $tenantPunchService->allPunchesForUser(
            (int) $tenant['id'],
            (int) $tenantUser['id'],
            $selectedPeriod['start']->format('Y-m-d H:i:s'),
            $selectedPeriod['end']->format('Y-m-d H:i:s')
        )
        : [];
    $selectedPeriodIsCurrent = $selectedPeriod
        && $selectedPeriod['start']->format('Y-m-d H:i:s') === $currentPeriodStart;
    $editPunch = null;
    if ($canSelfManagePunches && $selectedPeriodIsCurrent && isset($_GET['edit_punch'])) {
        $candidatePunch = $tenantPunchService->findPunch((int) $tenant['id'], (int) $_GET['edit_punch']);
        if (
            $candidatePunch
            && (int) ($candidatePunch['tenant_user_id'] ?? 0) === (int) $tenantUser['id']
            && (int) ($candidatePunch['is_deleted'] ?? 0) === 0
        ) {
            $candidatePunchAt = new DateTimeImmutable((string) $candidatePunch['punched_at']);
            if ($candidatePunchAt >= $currentPeriod['start'] && $candidatePunchAt <= $currentPeriod['end']) {
                $editPunch = $candidatePunch;
            }
        }
    }

    View::render('tenant/pay_periods', [
        'title' => $tenant['name'] . ' Previous Pay Periods',
        'branding' => $tenantBranding,
        'tenant' => $tenant,
        'tenantUser' => $tenantUser,
        'currentPeriodOption' => $currentPeriodOption,
        'completedPeriodOptions' => $completedPeriodOptions,
        'selectedPeriod' => $selectedPeriod,
        'periodPunches' => $periodPunches,
        'canSelfManagePunches' => $canSelfManagePunches,
        'selectedPeriodIsCurrent' => $selectedPeriodIsCurrent,
        'userTeams' => $tenantTeamService->teamsForUser((int) $tenant['id'], (int) $tenantUser['id']),
        'editPunch' => $editPunch,
    ]);
    exit;
}

if (($page ?? 'dashboard') === 'paid-time-off') {
    $auth->requireTenantUser((int) $tenant['id'], ['user', 'self_managed']);
    $ptoBalanceYear = (int) (new DateTimeImmutable('now', new DateTimeZone($tenantAppTimezone)))->format('Y');
    $ptoBalanceSummary = $tenantPaidTimeOffService->reportBalances(
        (int) $tenant['id'],
        $ptoBalanceYear,
        null,
        (int) $tenantUser['id']
    )[0] ?? null;
    $upcomingPaidTimeOffRequests = $tenantPaidTimeOffService->upcomingRequestsForUser(
        (int) $tenant['id'],
        (int) $tenantUser['id'],
        current_datetime_for_timezone($tenantAppTimezone, 'Y-m-d'),
        ['pending', 'approved'],
        20
    );

    View::render('tenant/paid_time_off', [
        'title' => $tenant['name'] . ' Paid Time Off',
        'branding' => $tenantBranding,
        'tenant' => $tenant,
        'tenantUser' => $tenantUser,
        'paidTimeOffCategories' => $tenantPaidTimeOffService->settingsForTenant((int) $tenant['id'])['enabled_categories'],
        'ptoBalanceYear' => $ptoBalanceYear,
        'ptoBalanceSummary' => $ptoBalanceSummary,
        'upcomingPaidTimeOffRequests' => $upcomingPaidTimeOffRequests,
    ]);
    exit;
}

$recentActivity = [];
if ($tenantUserCanSelfPunch($tenantUser)) {
    foreach ($tenantPunchService->recentForUser((int) $tenant['id'], (int) $tenantUser['id']) as $punch) {
        $recentActivity[] = [
            'occurred_at' => (string) $punch['punched_at'],
            'display_at' => format_datetime((string) $punch['punched_at']),
            'team_name' => (string) ($punch['team_name'] ?: 'Unassigned'),
            'type' => (string) $punch['type'],
            'status' => 'recorded',
        ];
    }

    foreach ($tenantRequestService->pendingForUser((int) $tenant['id'], (int) $tenantUser['id']) as $request) {
        $recentActivity[] = [
            'occurred_at' => (string) $request['requested_at'],
            'display_at' => format_datetime((string) $request['requested_at']),
            'team_name' => (string) ($request['team_name'] ?: 'Unassigned'),
            'type' => (string) $request['requested_type'],
            'label' => strtoupper((string) $request['requested_type']),
            'status' => 'pending',
        ];
    }

    foreach (array_filter(
        $tenantPaidTimeOffService->entriesForUserInRange(
        (int) $tenant['id'],
        (int) $tenantUser['id'],
        (new DateTimeImmutable('-90 days'))->format('Y-m-d H:i:s'),
        (new DateTimeImmutable('+1 day'))->format('Y-m-d H:i:s')
    ),
        static fn (array $entry): bool => (string) ($entry['source_type'] ?? '') === 'manual'
    ) as $entry) {
        $recentActivity[] = [
            'occurred_at' => (string) $entry['pto_date'] . ' 00:00:00',
            'display_at' => format_datetime((string) $entry['pto_date'], 'M j, Y'),
            'team_name' => (string) ($entry['team_name'] ?: 'Unassigned'),
            'type' => 'paid_time_off',
            'label' => paid_time_off_category_label((string) $entry['category_key']),
            'status' => 'recorded',
        ];
    }

    foreach ($tenantPaidTimeOffService->requestsForUser((int) $tenant['id'], (int) $tenantUser['id'], ['pending', 'approved'], 20) as $request) {
        $dateRangeLabel = format_datetime((string) $request['start_date'], 'M j, Y');
        if ((string) $request['end_date'] !== (string) $request['start_date']) {
            $dateRangeLabel .= ' to ' . format_datetime((string) $request['end_date'], 'M j, Y');
        }
        $recentActivity[] = [
            'occurred_at' => (string) ($request['updated_at'] ?? $request['created_at'] ?? $request['start_date'] . ' 00:00:00'),
            'display_at' => $dateRangeLabel,
            'team_name' => (string) ($request['team_name'] ?: 'Unassigned'),
            'type' => 'paid_time_off',
            'label' => paid_time_off_category_label((string) $request['category_key']),
            'status' => (string) $request['status'],
        ];
    }

    usort($recentActivity, static fn (array $left, array $right): int => strcmp($right['occurred_at'], $left['occurred_at']));
    $recentActivity = array_slice($recentActivity, 0, 20);
}

$dashboardData = [
    'canSelfPunch' => $tenantUserCanSelfPunch($tenantUser),
    'latestPunch' => $tenantUserCanSelfPunch($tenantUser)
        ? $tenantPunchService->latestPunch((int) $tenant['id'], (int) $tenantUser['id'])
        : null,
    'userTeams' => $tenantUserCanSelfPunch($tenantUser)
        ? $tenantTeamService->teamsForUser((int) $tenant['id'], (int) $tenantUser['id'])
        : [],
    'recentActivity' => $recentActivity,
    'currentlyPunchedIn' => in_array($tenantUser['role'], ['admin', 'manager'], true)
        ? $tenantPunchService->currentlyPunchedInUsers(
            (int) $tenant['id'],
            $tenantUser['role'] === 'manager'
                ? $tenantTeamService->managedTeamIdsForUser((int) $tenant['id'], (int) $tenantUser['id'])
                : null
        )
        : [],
    'period' => $currentPeriod,
    'paidTimeOffCategories' => $tenantPaidTimeOffService->settingsForTenant((int) $tenant['id'])['enabled_categories'],
];

View::render('tenant/dashboard', [
    'title' => $tenant['name'] . ' Dashboard',
    'branding' => $tenantBranding,
    'tenant' => $tenant,
    'tenantUser' => $tenantUser,
    'canSelfPunch' => $dashboardData['canSelfPunch'],
    'latestPunch' => $dashboardData['latestPunch'],
    'userTeams' => $dashboardData['userTeams'],
    'recentActivity' => $dashboardData['recentActivity'],
    'currentlyPunchedIn' => $dashboardData['currentlyPunchedIn'],
    'period' => $dashboardData['period'],
    'paidTimeOffCategories' => $dashboardData['paidTimeOffCategories'],
]);
