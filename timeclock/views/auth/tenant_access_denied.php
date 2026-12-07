<div class="row justify-content-center">
    <div class="col-lg-6">
        <div class="brand-shell rounded-4 p-4 p-md-5">
            <div class="mb-4 text-center">
                <img src="<?= e($branding['app_login_logo']) ?>" alt="Tenant login logo" class="login-brand-mark">
            </div>
            <h1 class="h3 mb-3 text-center">Access Restricted</h1>
            <?php if (($accessDeniedReason ?? 'restricted') === 'blocked'): ?>
                <p class="text-muted mb-3 text-center">
                    Access from this public IP address is explicitly blocked for <?= e($tenant['name']) ?>.
                </p>
            <?php else: ?>
                <p class="text-muted mb-3 text-center">
                    This tenant is only available from approved public IP addresses.
                </p>
            <?php endif; ?>

            <?php if (!empty($showAdminBypassLogin)): ?>
                <div class="border rounded-4 p-4 mt-4">
                    <h2 class="h5 mb-2">Administrator sign in</h2>
                    <p class="small text-muted mb-3">
                        If your administrator account has IP bypass enabled, sign in here with your username and password.
                    </p>
                    <form method="post" action="/?action=tenant-admin-ip-bypass-login">
                        <input type="hidden" name="redirect_to" value="<?= e($redirectTo ?? '/') ?>">
                        <div class="mb-3">
                            <label class="form-label">Username</label>
                            <input type="text" name="username" class="form-control" required>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Password</label>
                            <input type="password" name="password" class="form-control" required>
                        </div>
                        <button class="btn btn-dark w-100">Administrator sign in</button>
                    </form>
                    <div class="form-text mt-2">
                        Explicitly blocked public IPs are still denied even for bypass-enabled administrators.
                    </div>
                </div>
            <?php else: ?>
                <p class="small text-muted mb-0 text-center">
                    If you believe you should have access, please contact your organization administrator for <?= e($tenant['name']) ?>.
                </p>
            <?php endif; ?>
        </div>
    </div>
</div>
