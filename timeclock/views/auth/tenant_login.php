<?php $hasCustomLoginLogo = ($branding['app_login_logo'] ?? '') !== '/timeclock/public/assets/img/logo-lightbg.png'; ?>
<?php $loginMode = $loginMode ?? 'username'; ?>
<div class="row justify-content-center">
    <div class="col-lg-7">
        <div class="brand-shell rounded-4 p-4 p-md-5">
            <div class="row g-4 align-items-center">
                <div class="col-md-6">
                    <div class="mb-4">
                        <img src="<?= e($branding['app_login_logo']) ?>" alt="Tenant login logo" class="login-brand-mark">
                    </div>
                    <?php if (!$hasCustomLoginLogo): ?>
                        <h1 class="h3 mb-2"><?= e($tenant['name']) ?></h1>
                    <?php endif; ?>
                    <p class="text-muted mb-4">
                        <?= $loginMode === 'full_name_select' ? 'Select your name and enter your password.' : 'Sign in with your company username.' ?>
                    </p>
                    <form method="post" action="/?action=tenant-login">
                        <input type="hidden" name="redirect_to" value="<?= e($redirectTo ?? '/') ?>">
                        <?php if ($loginMode === 'full_name_select'): ?>
                            <div class="mb-3">
                                <label class="form-label">User</label>
                                <select name="tenant_user_id" class="form-select" required>
                                    <option value="">Select your name</option>
                                    <?php foreach ($loginUsers as $loginUser): ?>
                                        <option value="<?= (int) $loginUser['id'] ?>"><?= e($loginUser['login_label']) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                        <?php else: ?>
                            <div class="mb-3">
                                <label class="form-label">Username</label>
                                <input type="text" name="username" class="form-control" required>
                            </div>
                        <?php endif; ?>
                        <div class="mb-4">
                            <label class="form-label">Password</label>
                            <input type="password" name="password" class="form-control" required>
                        </div>
                        <button class="btn btn-dark w-100">Sign in</button>
                    </form>
                </div>
                <div class="col-md-6">
                    <div class="clock-card rounded-4 p-4">
                        <div class="text-uppercase small text-white-50 mb-2">Current server time</div>
                        <div class="current-time login-current-time" data-current-time></div>
                        <div class="mt-2 text-white-50" data-current-date></div>
                        <div class="mt-3 small text-white-50"><?= e($tenant['domain']) ?></div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>
