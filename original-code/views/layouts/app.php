<?php
$title = $title ?? 'ICHS Timecard';
$authUser = $authUser ?? null;
$theme = $theme ?? ($GLOBALS['theme'] ?? [
    'header_color' => '#252328',
    'background_color' => '#eef2eb',
    'button_color' => '#252328',
    'button_text_color' => '#ffffff',
    'clock_card_color' => '#355f34',
]);
$branding = $branding ?? ($GLOBALS['branding'] ?? [
    'header_logo' => '/public/assets/img/logo_header.png',
    'login_logo' => '/public/assets/img/logo.png',
    'favicon' => '/public/assets/img/logo.png',
]);
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= e($title) ?></title>
    <link rel="icon" href="<?= e($branding['favicon']) ?>">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/tom-select@2.3.1/dist/css/tom-select.bootstrap5.min.css" rel="stylesheet">
    <link href="/public/assets/css/app.css" rel="stylesheet">
    <style>
        :root {
            --app-header-color: <?= e($theme['header_color']) ?>;
            --app-background-color: <?= e($theme['background_color']) ?>;
            --app-button-color: <?= e($theme['button_color']) ?>;
            --app-button-text-color: <?= e($theme['button_text_color']) ?>;
            --app-clock-card-color: <?= e($theme['clock_card_color']) ?>;
        }
    </style>
</head>
<body>
<nav class="navbar navbar-expand-lg navbar-dark app-nav shadow-sm">
    <div class="container">
        <?php if ($authUser): ?>
            <a class="navbar-brand d-flex align-items-center gap-3" href="/index.php">
                <img src="<?= e($branding['header_logo']) ?>" alt="Illiana Christian High School" class="brand-mark">
            </a>
            <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#navMenu">
                <span class="navbar-toggler-icon"></span>
            </button>
            <div class="collapse navbar-collapse" id="navMenu">
                <ul class="navbar-nav me-auto mb-2 mb-lg-0">
                    <li class="nav-item"><a class="nav-link" href="/index.php">Dashboard</a></li>
                    <?php if (in_array($authUser['role'], ['admin', 'manager'], true)): ?>
                        <li class="nav-item"><a class="nav-link" href="/index.php?page=users">Users</a></li>
                        <li class="nav-item"><a class="nav-link" href="/index.php?page=punches">Punches</a></li>
                        <li class="nav-item"><a class="nav-link" href="/index.php?page=reports">Reports</a></li>
                        <li class="nav-item"><a class="nav-link" href="/index.php?page=requests">Missed Punches</a></li>
                    <?php endif; ?>
                    <?php if ($authUser['role'] === 'admin'): ?>
                        <li class="nav-item"><a class="nav-link" href="/index.php?page=teams">Teams</a></li>
                        <li class="nav-item"><a class="nav-link" href="/index.php?page=settings">Settings</a></li>
                    <?php endif; ?>
                </ul>
                <a class="navbar-text text-white-50 me-3 text-decoration-none" href="/index.php?page=account"><?= e($authUser['full_name']) ?> (<?= e(ucfirst($authUser['role'])) ?>)</a>
                <a class="btn btn-outline-light btn-sm" href="/index.php?action=logout">Sign out</a>
            </div>
        <?php else: ?>
            <div class="w-100"></div>
        <?php endif; ?>
    </div>
</nav>

<main class="container py-4">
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
        Created by <a href="https://ajdtech.com" target="_blank" rel="noopener noreferrer">AJD Tech LLC</a>. &copy; 2026
    </div>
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
<script src="/public/assets/js/app.js"></script>
</body>
</html>
