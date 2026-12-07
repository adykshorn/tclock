<?php
$title = $title ?? 'TimeClock';
$branding = $branding ?? timeclock_branding();
$path = current_url_path();
$isAdminArea = str_starts_with($path, '/admin');
$isTenantView = isset($tenant);
$tenantUserCanSelfPunch = isset($tenantUser)
    && ((($tenantUser['role'] ?? '') === 'user') || !empty($tenantUser['can_self_punch']));
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= e($title) ?></title>
    <link rel="icon" href="<?= e($branding['app_favicon']) ?>">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/tom-select@2.3.1/dist/css/tom-select.bootstrap5.min.css" rel="stylesheet">
    <link href="/timeclock/public/assets/css/app.css?v=20260822-user-actions-nowrap" rel="stylesheet">
    <style>
        :root {
            --app-header-color: <?= e($branding['app_header_color']) ?>;
            --app-background-color: <?= e($branding['app_background_color']) ?>;
            --app-button-color: <?= e($branding['app_button_color']) ?>;
            --app-button-text-color: <?= e($branding['app_button_text_color']) ?>;
            --app-clock-card-color: <?= e($branding['app_clock_card_color']) ?>;
        }
    </style>
</head>
<body data-time-format="<?= e(normalize_time_format_preference($branding['time_format'] ?? ($settings['time_format'] ?? '12'))) ?>">
<nav class="navbar navbar-expand-lg navbar-dark app-nav shadow-sm">
    <div class="container">
        <a class="navbar-brand d-flex align-items-center gap-3" href="<?= $isTenantView ? '/' : '/'; ?>">
            <img src="<?= e($branding['app_header_logo']) ?>" alt="TimeClock" class="header-brand-mark">
        </a>
        <?php if ($isAdminArea && isset($admin)): ?>
            <div class="d-flex align-items-center gap-3">
                <a class="text-white text-decoration-none" href="/admin"><?= e($admin['username']) ?></a>
                <a class="btn btn-outline-light btn-sm" href="/?action=admin-logout">Sign out</a>
            </div>
        <?php elseif ($isTenantView && isset($tenantUser)): ?>
            <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#tenantNav" aria-controls="tenantNav" aria-expanded="false" aria-label="Toggle navigation">
                <span class="navbar-toggler-icon"></span>
            </button>
            <div class="collapse navbar-collapse" id="tenantNav">
                <ul class="navbar-nav me-auto mb-2 mb-lg-0">
                    <li class="nav-item"><a class="nav-link" href="/">Dashboard</a></li>
                    <?php if (($tenantUser['role'] ?? '') === 'admin'): ?>
                        <li class="nav-item"><a class="nav-link" href="/?page=users">Users</a></li>
                        <li class="nav-item"><a class="nav-link" href="/?page=teams">Teams</a></li>
                        <li class="nav-item"><a class="nav-link" href="/?page=punches">Punches</a></li>
                        <li class="nav-item"><a class="nav-link" href="/?page=reports">Reports</a></li>
                        <li class="nav-item"><a class="nav-link" href="/?page=requests">Requests</a></li>
                        <li class="nav-item"><a class="nav-link" href="/?page=settings">Settings</a></li>
                        <?php if ($tenantUserCanSelfPunch): ?>
                            <li class="nav-item"><a class="nav-link" href="/?page=pay-periods">Pay Periods</a></li>
                        <?php endif; ?>
                    <?php elseif (($tenantUser['role'] ?? '') === 'manager'): ?>
                        <li class="nav-item"><a class="nav-link" href="/?page=users">Users</a></li>
                        <li class="nav-item"><a class="nav-link" href="/?page=punches">Punches</a></li>
                        <li class="nav-item"><a class="nav-link" href="/?page=reports">Reports</a></li>
                        <li class="nav-item"><a class="nav-link" href="/?page=requests">Requests</a></li>
                        <?php if ($tenantUserCanSelfPunch): ?>
                            <li class="nav-item"><a class="nav-link" href="/?page=pay-periods">Pay Periods</a></li>
                        <?php endif; ?>
                    <?php elseif ($tenantUserCanSelfPunch): ?>
                        <li class="nav-item"><a class="nav-link" href="/?page=pay-periods">Pay Periods</a></li>
                        <?php if (tenant_user_is_employee_role((string) ($tenantUser['role'] ?? ''))): ?>
                            <li class="nav-item"><a class="nav-link" href="/?page=paid-time-off">Paid Time Off</a></li>
                        <?php endif; ?>
                    <?php endif; ?>
                </ul>
                <div class="d-flex align-items-center gap-3">
                    <a class="navbar-text app-user-link text-decoration-none" href="/?page=account"><?= e($tenantUser['full_name']) ?></a>
                    <a class="btn btn-outline-light btn-sm" href="/?action=tenant-logout">Sign out</a>
                </div>
            </div>
        <?php endif; ?>
    </div>
</nav>

<main class="container py-5">
    <?php if ($message = flash('success')): ?>
        <div class="alert alert-success"><?= e($message) ?></div>
    <?php endif; ?>
    <?php if ($message = flash('error')): ?>
        <div class="alert alert-danger"><?= e($message) ?></div>
    <?php endif; ?>

    <?php require $templatePath; ?>
</main>

<footer class="container pb-4">
    <div class="small text-muted text-center">
        <a href="https://tclock.us" target="_blank" rel="noopener noreferrer">TimeClock</a>
        is a product of
        <a href="https://ajdtech.com" target="_blank" rel="noopener noreferrer">AJD Tech LLC</a>.
        &copy; 2026
    </div>
    <?php if (!$isTenantView && !$isAdminArea): ?>
        <div class="small text-center mt-2">
            <a href="/admin/login">Super Admin</a>
        </div>
    <?php endif; ?>
</footer>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/tom-select@2.3.1/dist/js/tom-select.complete.min.js"></script>
<script>
document.querySelectorAll('select[data-searchable]').forEach((element) => {
    new TomSelect(element, {
        create: false,
        maxOptions: null,
        sortField: { field: 'text', direction: 'asc' },
    });
});
</script>
<script src="/timeclock/public/assets/js/app.js?v=20260427-pto-partial-hours-toggle"></script>
</body>
</html>
