<?php

declare(strict_types=1);

use App\Core\Auth;
use App\Core\Database;
use App\Core\View;
use App\Services\Mailer;
use App\Services\PayPeriodService;
use App\Services\PunchService;
use App\Services\ReportService;
use App\Services\SettingsService;
use App\Services\UserService;

session_start();
$config = require __DIR__ . '/app/bootstrap.php';

$db = Database::connection($config['db'], $config['app']['timezone']);
$auth = new Auth($db);
$sessionUser = $auth->user();
if ($sessionUser) {
    $idleTimeout = $sessionUser['role'] === 'user' ? 300 : 1800;
    $lastActivityAt = (int) ($_SESSION['last_activity_at'] ?? 0);
    if ($lastActivityAt > 0 && (time() - $lastActivityAt) > $idleTimeout) {
        $auth->logout();
        unset($_SESSION['last_activity_at']);
        flash('error', 'Your session timed out due to inactivity. Please sign in again.');
        redirect_to('/');
    }

    $_SESSION['last_activity_at'] = time();
}
$mailer = new Mailer($config['mail']);
$settingsService = new SettingsService($db);
$appTimezone = $settingsService->get('app_timezone', $config['app']['timezone']) ?: $config['app']['timezone'];
date_default_timezone_set($appTimezone);
Database::applyTimezone($db, $appTimezone);
$payPeriods = new PayPeriodService($settingsService);
$userService = new UserService($db);
$punchService = new PunchService($db, $userService);
$reportService = new ReportService($db, $userService);
$theme = [
    'header_color' => $settingsService->get('app_header_color', '#252328') ?: '#252328',
    'background_color' => $settingsService->get('app_background_color', '#eef2eb') ?: '#eef2eb',
    'button_color' => $settingsService->get('app_button_color', '#252328') ?: '#252328',
    'button_text_color' => $settingsService->get('app_button_text_color', '#ffffff') ?: '#ffffff',
    'clock_card_color' => $settingsService->get('app_clock_card_color', '#355f34') ?: '#355f34',
];
$GLOBALS['theme'] = $theme;
$branding = [
    'header_logo' => $settingsService->get('app_header_logo', '/public/assets/img/logo_header.png') ?: '/public/assets/img/logo_header.png',
    'login_logo' => $settingsService->get('app_login_logo', '/public/assets/img/logo.png') ?: '/public/assets/img/logo.png',
    'favicon' => $settingsService->get('app_favicon', '/public/assets/img/logo.png') ?: '/public/assets/img/logo.png',
];
$GLOBALS['branding'] = $branding;
$loginAllowedIps = parse_ip_allow_list($settingsService->get('login_allowed_public_ips', ''));
$loginBlockedIps = parse_ip_allow_list($settingsService->get('login_blocked_public_ips', ''));
$allowAllPublicIps = $settingsService->get('allow_all_public_ips', '0') === '1';
$requestIp = request_ip();
$loginAllowedForIp = ip_is_allowed_for_login($requestIp, $loginAllowedIps, $allowAllPublicIps, $loginBlockedIps);

$storeBrandingUpload = static function (string $field, string $basename, array $allowedMimeTypes): ?string {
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
    $destinationDir = __DIR__ . '/public/assets/img';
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

    return '/public/assets/img/' . $basename . '.' . $extension;
};

$buildReportContext = static function (array $actor, array $query) use ($reportService, $payPeriods, $userService, $period): array {
    $periodOptions = $reportService->availablePayPeriods($actor, $payPeriods);
    if (!$periodOptions) {
        $periodOptions = [$period];
    }

    $requestedPeriodStart = $query['period_start'] ?? $periodOptions[0]['start']->format('Y-m-d H:i:s');
    $selectedPeriod = null;
    foreach ($periodOptions as $periodOption) {
        if ($periodOption['start']->format('Y-m-d H:i:s') === $requestedPeriodStart) {
            $selectedPeriod = $periodOption;
            break;
        }
    }
    $selectedPeriod ??= $periodOptions[0];

    $selectedTeamId = isset($query['team_id']) && $query['team_id'] !== '' ? (int) $query['team_id'] : null;
    $includeDetails = ($query['include_details'] ?? '1') === '1';
    $includeIp = isset($query['include_ip']) && $query['include_ip'] === '1';
    $teams = $userService->teamsForActor($actor);
    $selectedTeamName = null;
    foreach ($teams as $team) {
        if ($selectedTeamId === (int) $team['id']) {
            $selectedTeamName = $team['name'];
            break;
        }
    }

    return [
        'teams' => $teams,
        'periodOptions' => $periodOptions,
        'selectedPeriod' => $selectedPeriod,
        'selectedTeamId' => $selectedTeamId,
        'selectedTeamName' => $selectedTeamName,
        'includeDetails' => $includeDetails,
        'includeIp' => $includeIp,
        'report' => $reportService->payroll(
            $actor,
            $selectedPeriod['start']->format('Y-m-d H:i:s'),
            $selectedPeriod['end']->format('Y-m-d H:i:s'),
            $selectedTeamId
        ),
    ];
};

$buildPunchesRedirect = static function (array $input): string {
    $page = $input['return_page'] ?? 'users';
    if ($page !== 'punches') {
        return '/index.php?page=users';
    }

    $query = ['page' => 'punches'];
    if (!empty($input['return_user_id'])) {
        $query['user_id'] = (int) $input['return_user_id'];
    }
    if (!empty($input['return_start'])) {
        $query['start'] = (string) $input['return_start'];
    }
    if (!empty($input['return_end'])) {
        $query['end'] = (string) $input['return_end'];
    }

    return '/index.php?' . http_build_query($query);
};

$action = $_GET['action'] ?? $_POST['action'] ?? null;

if ($action === 'login' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!$loginAllowedForIp) {
        flash('error', 'Logins are not allowed from your IP address.');
        redirect_to('/');
    }
    if ($auth->attempt((int) $_POST['user_id'], (string) $_POST['password'])) {
        redirect_to('/index.php');
    }
    flash('error', 'Invalid sign-in.');
    redirect_to('/');
}

if ($action === 'logout') {
    $auth->logout();
    redirect_to('/');
}

if ($action === 'forgot-password' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!$loginAllowedForIp) {
        flash('error', 'Logins are not allowed from your IP address.');
        redirect_to('/');
    }
    $stmt = $db->prepare('SELECT * FROM users WHERE id = :id AND email = :email');
    $stmt->execute(['id' => (int) $_POST['user_id'], 'email' => trim((string) $_POST['email'])]);
    $user = $stmt->fetch();

    if ($user) {
        $code = (string) random_int(100000, 999999);
        $insert = $db->prepare(
            'INSERT INTO password_resets (user_id, code_hash, expires_at, created_at)
             VALUES (:user_id, :code_hash, DATE_ADD(NOW(), INTERVAL 15 MINUTE), NOW())'
        );
        $insert->execute([
            'user_id' => $user['id'],
            'code_hash' => password_hash($code, PASSWORD_DEFAULT),
        ]);

        $mailer->send(
            $user['email'],
            'ICHS Timecard password reset code',
            '<p>Your reset code is <strong>' . e($code) . '</strong>.</p><p>It expires in 15 minutes.</p><p><a href="' . full_url('/index.php?page=reset-password') . '">Reset your password</a></p>'
        );
    }

    flash('success', 'If the email matched, a reset code has been sent.');
    redirect_to('/index.php?page=forgot-password');
}

if ($action === 'reset-password' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!$loginAllowedForIp) {
        flash('error', 'Logins are not allowed from your IP address.');
        redirect_to('/');
    }
    $stmt = $db->prepare(
        'SELECT * FROM password_resets
         WHERE user_id = :user_id AND used_at IS NULL AND expires_at >= NOW()
         ORDER BY id DESC LIMIT 1'
    );
    $stmt->execute(['user_id' => (int) $_POST['user_id']]);
    $reset = $stmt->fetch();

    if (!$reset || !password_verify((string) $_POST['code'], $reset['code_hash'])) {
        flash('error', 'Invalid or expired reset code.');
        redirect_to('/index.php?page=reset-password');
    }

    $userService->resetPassword((int) $_POST['user_id'], (string) $_POST['password']);
    $db->prepare('UPDATE password_resets SET used_at = NOW() WHERE id = :id')->execute(['id' => $reset['id']]);
    flash('success', 'Password updated. You can sign in now.');
    redirect_to('/');
}

$authUser = $auth->user();

if ($action === 'punch' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $authUser = $auth->requireRole(['user']);
    $warning = $punchService->createPunch(
        $authUser,
        (int) $authUser['id'],
        (string) $_POST['type'],
        date('Y-m-d H:i:s'),
        '',
        isset($_POST['override']),
        false,
        request_ip(),
        isset($_POST['team_id']) && $_POST['team_id'] !== '' ? (int) $_POST['team_id'] : null
    );

    if ($warning) {
        flash('error', $warning);
        $query = ['force_type' => (string) $_POST['type']];
        if (!empty($_POST['team_id'])) {
            $query['team_id'] = (int) $_POST['team_id'];
        }
        redirect_to('/index.php?' . http_build_query($query));
    }

    flash('success', 'Punch recorded.');
    redirect_to('/index.php?show_signout=1');
}

if ($action === 'force-punch' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $authUser = $auth->requireRole(['user']);
    $punchService->createPunch($authUser, (int) $authUser['id'], (string) $_POST['type'], date('Y-m-d H:i:s'), 'Override selected by employee.', true, false, request_ip(), isset($_POST['team_id']) && $_POST['team_id'] !== '' ? (int) $_POST['team_id'] : null);
    flash('success', 'Override punch recorded.');
    redirect_to('/index.php?show_signout=1');
}

if ($action === 'missed-punch' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $authUser = $auth->requireRole(['user']);
    $requestId = $punchService->submitMissedPunchRequest(
        $authUser,
        (string) $_POST['type'],
        date('Y-m-d H:i:s', strtotime((string) $_POST['requested_at'])),
        trim((string) $_POST['reason'])
    );

    $teamIds = $userService->managedTeamIds((int) $authUser['id']);
    $stmt = $db->prepare(
        'SELECT DISTINCT u.email, u.full_name
         FROM team_managers tm
         JOIN users u ON u.id = tm.user_id
         JOIN team_users tu ON tu.team_id = tm.team_id
         WHERE tu.user_id = :user_id'
    );
    $stmt->execute(['user_id' => $authUser['id']]);
    foreach ($stmt->fetchAll() as $manager) {
        $mailer->send(
            $manager['email'],
            'Missed punch request submitted',
            '<p>' . e($authUser['full_name']) . ' submitted a missed punch request.</p><p><a href="' . full_url('/index.php?page=requests') . '">Review request #' . $requestId . '</a></p>'
        );
    }

    flash('success', 'Missed punch request submitted.');
    redirect_to('/index.php');
}

if ($action === 'save-user' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $actor = $auth->requireRole(['admin', 'manager']);
    $role = (string) ($_POST['role'] ?? 'user');
    $teamIds = array_filter(array_map('intval', $_POST['team_ids'] ?? []));
    if ($role !== 'admin' && !$teamIds) {
        flash('error', 'At least one team must be assigned for managers and standard users.');
        $redirect = '/index.php?page=users';
        if (!empty($_POST['user_id'])) {
            $redirect .= '&user_id=' . (int) $_POST['user_id'];
        }
        redirect_to($redirect);
    }

    $userService->saveUser($actor, $_POST);
    flash('success', 'User saved.');
    redirect_to('/index.php?page=users');
}

if ($action === 'admin-reset-password' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $actor = $auth->requireRole(['admin', 'manager']);
    $targetId = (int) $_POST['user_id'];
    if (!$userService->canManageUser($actor, $targetId) && $actor['role'] !== 'admin') {
        abort(403, 'Forbidden');
    }

    $userService->resetPassword($targetId, (string) $_POST['password']);
    flash('success', 'Password reset.');
    redirect_to('/index.php?page=users&user_id=' . $targetId);
}

if ($action === 'change-password' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $actor = $auth->requireLogin();
    $newPassword = (string) $_POST['new_password'];
    if ($newPassword !== (string) $_POST['confirm_password']) {
        flash('error', 'New password and confirmation do not match.');
        redirect_to('/index.php?page=account');
    }

    if (strlen($newPassword) < 8) {
        flash('error', 'New password must be at least 8 characters.');
        redirect_to('/index.php?page=account');
    }

    $message = $userService->changeOwnPassword((int) $actor['id'], (string) $_POST['current_password'], $newPassword);
    if ($message === 'Password updated.') {
        flash('success', $message);
    } else {
        flash('error', $message);
    }
    redirect_to('/index.php?page=account');
}

if ($action === 'toggle-user-active' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $actor = $auth->requireRole(['admin', 'manager']);
    $message = $userService->setActiveStatus($actor, (int) $_POST['user_id'], (bool) (int) $_POST['is_active']);
    if (str_contains($message, 'cannot')) {
        flash('error', $message);
    } else {
        flash('success', $message);
    }
    redirect_to('/index.php?page=users');
}

if ($action === 'delete-user' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $actor = $auth->requireRole(['admin', 'manager']);
    $allowManagerDelete = $settingsService->get('allow_manager_user_delete', '0') === '1';
    $message = $userService->deleteUser($actor, (int) $_POST['user_id'], $allowManagerDelete);
    if ($message === 'User deleted.') {
        flash('success', $message);
        redirect_to('/index.php?page=users');
    }

    flash('error', $message);
    redirect_to('/index.php?page=users&user_id=' . (int) $_POST['user_id']);
}

if ($action === 'save-team' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $auth->requireRole(['admin']);
    $teamId = (int) ($_POST['team_id'] ?? 0);
    $hoursRounding = (string) ($_POST['hours_rounding'] ?? 'none');
    $overtimeMode = (string) ($_POST['overtime_mode'] ?? 'weekly');
    $overtimeThreshold = round((float) ($_POST['overtime_threshold_hours'] ?? 40), 2);
    $mealBreakDeduct = round((float) ($_POST['meal_break_deduct_hours'] ?? 0.5), 2);
    $mealBreakTrigger = round((float) ($_POST['meal_break_trigger_hours'] ?? 5), 2);

    if (!in_array($hoursRounding, ['none', 'tenth', 'quarter', 'half'], true)) {
        flash('error', 'Invalid hours rounding option.');
        redirect_to('/index.php?page=teams' . ($teamId ? '&team_id=' . $teamId : ''));
    }
    if (!in_array($overtimeMode, ['weekly', 'daily'], true)) {
        flash('error', 'Invalid overtime mode.');
        redirect_to('/index.php?page=teams' . ($teamId ? '&team_id=' . $teamId : ''));
    }

    if ($overtimeThreshold < 0 || $mealBreakDeduct < 0 || $mealBreakTrigger < 0) {
        flash('error', 'Team overtime and meal break settings must be zero or greater.');
        redirect_to('/index.php?page=teams' . ($teamId ? '&team_id=' . $teamId : ''));
    }

    if ($teamId > 0) {
        $db->prepare(
            'UPDATE teams
             SET name = :name,
                 description = :description,
                 hours_rounding = :hours_rounding,
                 overtime_mode = :overtime_mode,
                 overtime_threshold_hours = :overtime_threshold_hours,
                 meal_break_deduct_hours = :meal_break_deduct_hours,
                 meal_break_trigger_hours = :meal_break_trigger_hours,
                 updated_at = NOW()
             WHERE id = :id'
        )->execute([
            'id' => $teamId,
            'name' => trim((string) $_POST['name']),
            'description' => trim((string) $_POST['description']),
            'hours_rounding' => $hoursRounding,
            'overtime_mode' => $overtimeMode,
            'overtime_threshold_hours' => number_format($overtimeThreshold, 2, '.', ''),
            'meal_break_deduct_hours' => number_format($mealBreakDeduct, 2, '.', ''),
            'meal_break_trigger_hours' => number_format($mealBreakTrigger, 2, '.', ''),
        ]);
    } else {
        $db->prepare(
            'INSERT INTO teams
             (name, description, hours_rounding, overtime_mode, overtime_threshold_hours, meal_break_deduct_hours, meal_break_trigger_hours, created_at, updated_at)
             VALUES
             (:name, :description, :hours_rounding, :overtime_mode, :overtime_threshold_hours, :meal_break_deduct_hours, :meal_break_trigger_hours, NOW(), NOW())'
        )->execute([
            'name' => trim((string) $_POST['name']),
            'description' => trim((string) $_POST['description']),
            'hours_rounding' => $hoursRounding,
            'overtime_mode' => $overtimeMode,
            'overtime_threshold_hours' => number_format($overtimeThreshold, 2, '.', ''),
            'meal_break_deduct_hours' => number_format($mealBreakDeduct, 2, '.', ''),
            'meal_break_trigger_hours' => number_format($mealBreakTrigger, 2, '.', ''),
        ]);
        $teamId = (int) $db->lastInsertId();
    }

    $db->prepare('DELETE FROM team_managers WHERE team_id = :team_id')->execute(['team_id' => $teamId]);
    $insert = $db->prepare('INSERT INTO team_managers (team_id, user_id) VALUES (:team_id, :user_id)');
    foreach (array_map('intval', $_POST['manager_ids'] ?? []) as $managerId) {
        $insert->execute(['team_id' => $teamId, 'user_id' => $managerId]);
    }

    flash('success', $teamId > 0 && isset($_POST['team_id']) && (int) $_POST['team_id'] > 0 ? 'Team updated.' : 'Team created.');
    redirect_to('/index.php?page=teams');
}

if ($action === 'save-settings' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $auth->requireRole(['admin']);
    $timezone = (string) $_POST['app_timezone'];
    $headerColor = (string) $_POST['app_header_color'];
    $backgroundColor = (string) $_POST['app_background_color'];
    $buttonColor = (string) $_POST['app_button_color'];
    $buttonTextColor = (string) $_POST['app_button_text_color'];
    $clockCardColor = (string) $_POST['app_clock_card_color'];
    $loginAllowedPublicIps = trim((string) ($_POST['login_allowed_public_ips'] ?? ''));
    $loginBlockedPublicIps = trim((string) ($_POST['login_blocked_public_ips'] ?? ''));
    $cadence = (string) $_POST['pay_period_cadence'];
    if (!in_array($cadence, ['weekly', 'biweekly', 'monthly'], true)) {
        flash('error', 'Invalid pay period cadence.');
        redirect_to('/index.php?page=settings');
    }
    if (!in_array($timezone, DateTimeZone::listIdentifiers(), true)) {
        flash('error', 'Invalid timezone selection.');
        redirect_to('/index.php?page=settings');
    }
    if (
        !preg_match('/^#[0-9a-fA-F]{6}$/', $headerColor)
        || !preg_match('/^#[0-9a-fA-F]{6}$/', $backgroundColor)
        || !preg_match('/^#[0-9a-fA-F]{6}$/', $buttonColor)
        || !preg_match('/^#[0-9a-fA-F]{6}$/', $buttonTextColor)
        || !preg_match('/^#[0-9a-fA-F]{6}$/', $clockCardColor)
    ) {
        flash('error', 'Invalid color selection.');
        redirect_to('/index.php?page=settings');
    }
    foreach (parse_ip_allow_list($loginAllowedPublicIps) as $allowEntry) {
        if (!is_valid_ip_allow_entry($allowEntry)) {
            flash('error', 'Allowed public IPs must contain only valid IP addresses or CIDR ranges.');
            redirect_to('/index.php?page=settings');
        }
    }
    foreach (parse_ip_allow_list($loginBlockedPublicIps) as $blockedEntry) {
        if (!is_valid_ip_allow_entry($blockedEntry)) {
            flash('error', 'Blocked public IPs must contain only valid IP addresses or CIDR ranges.');
            redirect_to('/index.php?page=settings');
        }
    }

    $settings = [
        'app_timezone' => $timezone,
        'app_header_color' => $headerColor,
        'app_background_color' => $backgroundColor,
        'app_button_color' => $buttonColor,
        'app_button_text_color' => $buttonTextColor,
        'app_clock_card_color' => $clockCardColor,
        'allow_all_public_ips' => isset($_POST['allow_all_public_ips']) ? '1' : '0',
        'login_allowed_public_ips' => $loginAllowedPublicIps,
        'login_blocked_public_ips' => $loginBlockedPublicIps,
        'allow_manager_user_delete' => isset($_POST['allow_manager_user_delete']) ? '1' : '0',
        'pay_period_cadence' => $cadence,
        'pay_period_start_date' => date('Y-m-d H:i:s', strtotime((string) $_POST['pay_period_start_date'])),
    ];

    try {
        $uploadedHeaderLogo = $storeBrandingUpload('app_header_logo_upload', 'logo_header_custom', [
            'image/png' => 'png',
            'image/jpeg' => 'jpg',
            'image/svg+xml' => 'svg',
            'image/webp' => 'webp',
        ]);
        if ($uploadedHeaderLogo !== null) {
            $settings['app_header_logo'] = $uploadedHeaderLogo;
        }

        $uploadedLoginLogo = $storeBrandingUpload('app_login_logo_upload', 'logo_login_custom', [
            'image/png' => 'png',
            'image/jpeg' => 'jpg',
            'image/svg+xml' => 'svg',
            'image/webp' => 'webp',
        ]);
        if ($uploadedLoginLogo !== null) {
            $settings['app_login_logo'] = $uploadedLoginLogo;
        }

        $uploadedFavicon = $storeBrandingUpload('app_favicon_upload', 'favicon_custom', [
            'image/png' => 'png',
            'image/x-icon' => 'ico',
            'image/vnd.microsoft.icon' => 'ico',
            'image/svg+xml' => 'svg',
        ]);
        if ($uploadedFavicon !== null) {
            $settings['app_favicon'] = $uploadedFavicon;
        }
    } catch (RuntimeException $exception) {
        flash('error', $exception->getMessage());
        redirect_to('/index.php?page=settings');
    }

    $settingsService->setMany($settings);
    flash('success', 'Settings updated.');
    redirect_to('/index.php?page=settings');
}

if ($action === 'save-punch' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $actor = $auth->requireRole(['admin', 'manager']);
    $punchService->updatePunch(
        $actor,
        (int) $_POST['punch_id'],
        (int) $_POST['team_id'],
        (string) $_POST['type'],
        date('Y-m-d H:i:s', strtotime((string) $_POST['punched_at'])),
        trim((string) $_POST['note'])
    );
    flash('success', 'Punch updated.');
    redirect_to($buildPunchesRedirect($_POST));
}

if ($action === 'export-report') {
    $actor = $auth->requireRole(['admin', 'manager']);
    $format = $_GET['format'] ?? 'csv';
    $context = $buildReportContext($actor, $_GET);

    $periodSlug = $context['selectedPeriod']['start']->format('Ymd-His');
    $teamSlug = $context['selectedTeamName'] ? preg_replace('/[^a-z0-9]+/i', '-', strtolower($context['selectedTeamName'])) : 'all-teams';

    if ($format === 'csv') {
        header('Content-Type: text/csv; charset=UTF-8');
        header('Content-Disposition: attachment; filename="payroll-report-' . $periodSlug . '-' . $teamSlug . '.csv"');
        $out = fopen('php://output', 'wb');
        $headerRow = ['Employee', 'Team', 'Regular Hours', 'Overtime Hours', 'Total Hours'];
        if ($context['includeDetails']) {
            $headerRow[] = 'Punch Time';
            $headerRow[] = 'Punch Type';
            $headerRow[] = 'Meal Break';
            if ($context['includeIp']) {
                $headerRow[] = 'Source IP';
            }
        }
        fputcsv($out, $headerRow);
        foreach ($context['report'] as $row) {
            if (!$context['includeDetails'] || !$row['entries']) {
                fputcsv($out, [$row['full_name'], $row['team_name'], number_format($row['regular_hours'], 2), number_format($row['overtime_hours'], 2), number_format($row['total_hours'], 2)]);
                continue;
            }

            foreach ($row['entries'] as $index => $entry) {
                $csvRow = [
                    $index === 0 ? $row['full_name'] : '',
                    $index === 0 ? $row['team_name'] : '',
                    $index === 0 ? number_format($row['regular_hours'], 2) : '',
                    $index === 0 ? number_format($row['overtime_hours'], 2) : '',
                    $index === 0 ? number_format($row['total_hours'], 2) : '',
                    $entry['punched_at'],
                    strtoupper($entry['type']),
                    $entry['meal_break_display'] ?? '-',
                ];
                if ($context['includeIp']) {
                    $csvRow[] = $entry['source_ip'] ?: '';
                }
                fputcsv($out, $csvRow);
            }
        }
        fclose($out);
        exit;
    }

    if ($format === 'pdf') {
        $templatePath = __DIR__ . '/views/reports/pdf.php';
        extract($context, EXTR_SKIP);
        ob_start();
        require $templatePath;
        $html = ob_get_clean();

        $htmlFile = sys_get_temp_dir() . '/report-html-' . bin2hex(random_bytes(6)) . '.html';
        $pdfFile = sys_get_temp_dir() . '/report-pdf-' . bin2hex(random_bytes(6)) . '.pdf';
        file_put_contents($htmlFile, $html);

        $command = sprintf(
            'wkhtmltopdf --enable-local-file-access --quiet %s %s 2>&1',
            escapeshellarg($htmlFile),
            escapeshellarg($pdfFile)
        );
        exec($command, $output, $exitCode);
        @unlink($htmlFile);

        if ($exitCode !== 0 || !is_file($pdfFile) || filesize($pdfFile) === 0) {
            @unlink($pdfFile);
            flash('error', 'Unable to generate PDF report on the server.');
            redirect_to('/index.php?page=reports');
        }

        header('Content-Type: application/pdf');
        header('Content-Disposition: attachment; filename="payroll-report-' . $periodSlug . '-' . $teamSlug . '.pdf"');
        header('Content-Length: ' . filesize($pdfFile));
        readfile($pdfFile);
        @unlink($pdfFile);
        exit;
    }

    flash('error', 'Unsupported report export format.');
    redirect_to('/index.php?page=reports');
}

if ($action === 'add-punch' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $actor = $auth->requireRole(['admin', 'manager']);
    $warning = $punchService->createPunch(
        $actor,
        (int) $_POST['user_id'],
        (string) $_POST['type'],
        date('Y-m-d H:i:s', strtotime((string) $_POST['punched_at'])),
        trim((string) $_POST['note']),
        isset($_POST['override']),
        true,
        request_ip(),
        (int) $_POST['team_id']
    );
    if ($warning) {
        flash('error', $warning);
    } else {
        flash('success', 'Manual punch added.');
    }
    redirect_to($buildPunchesRedirect($_POST));
}

if ($action === 'delete-punch' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $actor = $auth->requireRole(['admin', 'manager']);
    $punchService->deletePunch($actor, (int) $_POST['punch_id'], trim((string) $_POST['note']));
    flash('success', 'Punch deleted.');
    redirect_to($buildPunchesRedirect($_POST));
}

if ($action === 'toggle-meal-break' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $actor = $auth->requireRole(['admin', 'manager']);
    $message = $punchService->toggleMealBreakOverride($actor, (int) $_POST['punch_id'], isset($_POST['waive']) && $_POST['waive'] === '1');
    if (str_contains($message, 'can only') || str_contains($message, 'does not') || str_contains($message, 'qualify')) {
        flash('error', $message);
    } else {
        flash('success', $message);
    }
    redirect_to($buildPunchesRedirect($_POST));
}

if ($action === 'review-request' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $actor = $auth->requireRole(['admin', 'manager']);
    $punchService->reviewRequest($actor, (int) $_POST['request_id'], (string) $_POST['decision'], trim((string) $_POST['review_note']));
    flash('success', 'Request reviewed.');
    redirect_to('/index.php?page=requests');
}

$page = $_GET['page'] ?? null;

if (!$authUser && !in_array($page, ['forgot-password', 'reset-password'], true)) {
    if (!$loginAllowedForIp) {
        View::render('auth/ip_restricted', [
            'title' => 'Access restricted',
            'authUser' => null,
            'requestIp' => $requestIp,
        ]);
        return;
    }

    View::render('auth/login', [
        'title' => 'Sign in',
        'users' => $userService->allActive(),
        'requestIp' => $requestIp,
    ]);
    return;
}

if ($page === 'forgot-password') {
    if (!$loginAllowedForIp) {
        View::render('auth/ip_restricted', [
            'title' => 'Access restricted',
            'authUser' => null,
            'requestIp' => $requestIp,
        ]);
        return;
    }

    View::render('auth/forgot_password', [
        'title' => 'Forgot password',
        'users' => $userService->allActive(),
        'authUser' => $authUser,
    ]);
    return;
}

if ($page === 'reset-password') {
    if (!$loginAllowedForIp) {
        View::render('auth/ip_restricted', [
            'title' => 'Access restricted',
            'authUser' => null,
            'requestIp' => $requestIp,
        ]);
        return;
    }

    View::render('auth/reset_password', [
        'title' => 'Reset password',
        'users' => $userService->allActive(),
        'authUser' => $authUser,
    ]);
    return;
}

$authUser = $auth->requireLogin();
$period = $payPeriods->currentPeriod();

if ($page === 'pay-periods') {
    $auth->requireRole(['user']);
    $previousPeriods = [];
    $seen = [];
    foreach ($punchService->punchDatesForUser((int) $authUser['id'], $period['start']->format('Y-m-d H:i:s')) as $punchedAt) {
        $resolvedPeriod = $payPeriods->periodFor(new DateTimeImmutable($punchedAt));
        $key = $resolvedPeriod['start']->format('Y-m-d H:i:s');
        if (isset($seen[$key])) {
            continue;
        }
        $seen[$key] = true;
        $previousPeriods[] = $resolvedPeriod;
    }

    usort($previousPeriods, static function (array $left, array $right): int {
        return $right['start'] <=> $left['start'];
    });

    $selectedPeriod = null;
    if ($previousPeriods) {
        $requestedStart = $_GET['period_start'] ?? $previousPeriods[0]['start']->format('Y-m-d H:i:s');
        foreach ($previousPeriods as $candidate) {
            if ($candidate['start']->format('Y-m-d H:i:s') === $requestedStart) {
                $selectedPeriod = $candidate;
                break;
            }
        }
        $selectedPeriod ??= $previousPeriods[0];
    }

    $periodPunches = $selectedPeriod
        ? $punchService->historyForUser(
            (int) $authUser['id'],
            $selectedPeriod['start']->format('Y-m-d H:i:s'),
            $selectedPeriod['end']->format('Y-m-d H:i:s')
        )
        : [];
    $periodSummary = $punchService->payPeriodRows($periodPunches, (int) $authUser['id']);

    View::render('pay_periods/index', [
        'title' => 'Previous Pay Periods',
        'authUser' => $authUser,
        'previousPeriods' => $previousPeriods,
        'selectedPeriod' => $selectedPeriod,
        'payPeriodRows' => $periodSummary['rows'],
        'payPeriodTotalHours' => $periodSummary['total_hours'],
    ]);
    return;
}

if ($page === 'account') {
    View::render('account/index', [
        'title' => 'My Account',
        'authUser' => $authUser,
    ]);
    return;
}

if ($page === 'users') {
    $users = $userService->manageableUsers($authUser);
    $editingUser = isset($_GET['user_id']) ? $userService->find((int) $_GET['user_id']) : null;
    $teamIds = [];
    if ($editingUser) {
        $stmt = $db->prepare('SELECT team_id FROM team_users WHERE user_id = :user_id');
        $stmt->execute(['user_id' => $editingUser['id']]);
        $teamIds = array_map('intval', array_column($stmt->fetchAll(), 'team_id'));
    }

    View::render('users/index', [
        'title' => 'Users',
        'authUser' => $authUser,
        'users' => $users,
        'teams' => $userService->teamsForActor($authUser),
        'editingUser' => $editingUser,
        'editingTeamIds' => $teamIds,
        'allowManagerDelete' => $settingsService->get('allow_manager_user_delete', '0') === '1',
    ]);
    return;
}

if ($page === 'teams') {
    $auth->requireRole(['admin']);
    $teams = $db->query(
        'SELECT t.*, GROUP_CONCAT(u.full_name ORDER BY u.full_name SEPARATOR ", ") AS managers
         FROM teams t
         LEFT JOIN team_managers tm ON tm.team_id = t.id
         LEFT JOIN users u ON u.id = tm.user_id
         GROUP BY t.id
         ORDER BY t.name'
    )->fetchAll();
    $managers = $db->query("SELECT id, full_name, role FROM users WHERE role IN ('admin', 'manager') ORDER BY full_name")->fetchAll();
    $editingTeam = null;
    $editingTeamManagerIds = [];
    if (isset($_GET['team_id'])) {
        $stmt = $db->prepare('SELECT * FROM teams WHERE id = :id');
        $stmt->execute(['id' => (int) $_GET['team_id']]);
        $editingTeam = $stmt->fetch() ?: null;
        if ($editingTeam) {
            $stmt = $db->prepare('SELECT user_id FROM team_managers WHERE team_id = :id');
            $stmt->execute(['id' => (int) $editingTeam['id']]);
            $editingTeamManagerIds = array_map('intval', array_column($stmt->fetchAll(), 'user_id'));
        }
    }
    View::render('teams/index', [
        'title' => 'Teams',
        'authUser' => $authUser,
        'teams' => $teams,
        'managers' => $managers,
        'editingTeam' => $editingTeam,
        'editingTeamManagerIds' => $editingTeamManagerIds,
    ]);
    return;
}

if ($page === 'settings') {
    $auth->requireRole(['admin']);
    $settings = $settingsService->all();
    $settings['app_timezone'] = $settings['app_timezone'] ?? $config['app']['timezone'];
    $settings['allow_manager_user_delete'] = $settings['allow_manager_user_delete'] ?? '0';
    $settings['app_header_color'] = $settings['app_header_color'] ?? '#252328';
    $settings['app_background_color'] = $settings['app_background_color'] ?? '#eef2eb';
    $settings['app_button_color'] = $settings['app_button_color'] ?? '#252328';
    $settings['app_button_text_color'] = $settings['app_button_text_color'] ?? '#ffffff';
    $settings['app_clock_card_color'] = $settings['app_clock_card_color'] ?? '#355f34';
    $settings['allow_all_public_ips'] = $settings['allow_all_public_ips'] ?? '0';
    $settings['login_allowed_public_ips'] = $settings['login_allowed_public_ips'] ?? '';
    $settings['login_blocked_public_ips'] = $settings['login_blocked_public_ips'] ?? '';
    $settings['pay_period_cadence'] = ($settings['pay_period_cadence'] ?? 'biweekly') === 'monthly_day' ? 'monthly' : ($settings['pay_period_cadence'] ?? 'biweekly');
    $settings['app_header_logo'] = $settings['app_header_logo'] ?? $branding['header_logo'];
    $settings['app_login_logo'] = $settings['app_login_logo'] ?? $branding['login_logo'];
    $settings['app_favicon'] = $settings['app_favicon'] ?? $branding['favicon'];
    View::render('settings/index', [
        'title' => 'Settings',
        'authUser' => $authUser,
        'settings' => $settings,
        'timezoneOptions' => DateTimeZone::listIdentifiers(),
        'theme' => $theme,
    ]);
    return;
}

if ($page === 'reports') {
    $auth->requireRole(['admin', 'manager']);
    $reportContext = $buildReportContext($authUser, $_GET);
    View::render('reports/index', [
        'title' => 'Reports',
        'authUser' => $authUser,
        'teams' => $reportContext['teams'],
        'periodOptions' => $reportContext['periodOptions'],
        'selectedPeriod' => $reportContext['selectedPeriod'],
        'selectedTeamId' => $reportContext['selectedTeamId'],
        'includeDetails' => $reportContext['includeDetails'],
        'includeIp' => $reportContext['includeIp'],
        'report' => $reportContext['report'],
    ]);
    return;
}

if ($page === 'punches') {
    $auth->requireRole(['admin', 'manager']);
    $users = $userService->manageableUsers($authUser);
    $selectedUser = null;
    $selectedUserTeams = [];
    $punches = [];
    $punchMealBreaks = [];
    $editPunch = null;
    $startInput = $_GET['start'] ?? $period['start']->format('Y-m-d\TH:i');
    $endInput = $_GET['end'] ?? $period['end']->format('Y-m-d\TH:i');

    if (isset($_GET['user_id']) && $_GET['user_id'] !== '') {
        $selectedUserId = (int) $_GET['user_id'];
        if (!$userService->canManageUser($authUser, $selectedUserId) && $authUser['role'] !== 'admin') {
            abort(403, 'Forbidden');
        }

        $selectedUser = $userService->find($selectedUserId);
        if (!$selectedUser) {
            abort(404, 'User not found');
        }
        $selectedUserTeams = $userService->userTeams($selectedUserId);

        $punches = $punchService->historyForUserByActor(
            $authUser,
            $selectedUserId,
            date('Y-m-d H:i:s', strtotime((string) $startInput)),
            date('Y-m-d H:i:s', strtotime((string) $endInput))
        );
        $pairRows = $punchService->payPeriodRows($punches, $selectedUserId);
        foreach ($pairRows['rows'] as $row) {
            if (!empty($row['out_punch']['id'])) {
                $punchMealBreaks[(int) $row['out_punch']['id']] = [
                    'eligible' => (bool) $row['meal_break_eligible'],
                    'applied' => (bool) $row['meal_break_applied'],
                    'waived' => (bool) $row['meal_break_waived'],
                    'display' => $row['meal_break_management_display'],
                ];
            }
        }

        if (isset($_GET['edit_punch'])) {
            $editPunch = $punchService->findPunch((int) $_GET['edit_punch']);
            if (!$editPunch || (int) $editPunch['user_id'] !== $selectedUserId) {
                abort(404, 'Punch not found');
            }
        }
    }

    View::render('punches/index', [
        'title' => 'Punch Management',
        'authUser' => $authUser,
        'users' => $users,
        'selectedUser' => $selectedUser,
        'selectedUserTeams' => $selectedUserTeams,
        'punches' => $punches,
        'punchMealBreaks' => $punchMealBreaks,
        'editPunch' => $editPunch,
        'startInput' => $startInput,
        'endInput' => $endInput,
    ]);
    return;
}

if ($page === 'requests') {
    $auth->requireRole(['admin', 'manager']);
    View::render('requests/index', [
        'title' => 'Missed punch requests',
        'authUser' => $authUser,
        'requests' => $punchService->requestQueue($authUser),
    ]);
    return;
}

$targetUserId = $authUser['role'] === 'user'
    ? (int) $authUser['id']
    : (isset($_GET['user_id']) ? (int) $_GET['user_id'] : (int) $authUser['id']);
$historyUserId = $authUser['role'] === 'user' ? (int) $authUser['id'] : $targetUserId;
$punches = $punchService->historyForUser(
    $historyUserId,
    $period['start']->format('Y-m-d H:i:s'),
    $period['end']->format('Y-m-d H:i:s')
);
$payPeriodSummary = $authUser['role'] === 'user'
    ? $punchService->payPeriodRows($punches, (int) $authUser['id'])
    : ['rows' => [], 'total_hours' => 0.0];

    View::render('dashboard/index', [
        'title' => 'Dashboard',
        'authUser' => $authUser,
        'userTeams' => $authUser['role'] === 'user' ? $userService->userTeams((int) $authUser['id']) : [],
        'period' => $period,
        'latestPunch' => $punchService->latestPunch((int) $authUser['id']),
        'punches' => $punches,
        'payPeriodRows' => $payPeriodSummary['rows'],
        'payPeriodTotalHours' => $payPeriodSummary['total_hours'],
        'currentlyPunchedIn' => in_array($authUser['role'], ['admin', 'manager'], true)
            ? $punchService->currentlyPunchedInUsers($authUser)
            : [],
        'theme' => $theme,
    ]);
