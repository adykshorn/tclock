<div class="row justify-content-center">
    <div class="col-lg-7">
        <div class="brand-shell rounded-4 p-4 p-md-5">
            <div class="d-flex align-items-center gap-3 mb-4">
                <img src="<?= e(($branding ?? $GLOBALS['branding'])['login_logo']) ?>" alt="Illiana Christian High School" class="brand-mark">
            </div>

            <div class="row g-4 align-items-center">
                <div class="col-md-6">
                    <h1 class="h3 mb-3">Sign in</h1>
                    <form method="post" action="/index.php?action=login">
                        <div class="mb-3">
                            <label class="form-label">Employee</label>
                            <select name="user_id" class="form-select" data-searchable required>
                                <option value="">Select your name</option>
                                <?php foreach ($users as $loginUser): ?>
                                    <option value="<?= (int) $loginUser['id'] ?>"><?= e($loginUser['full_name']) ?><?= $loginUser['role'] === 'user' ? '' : ' (' . e(ucfirst($loginUser['role'])) . ')' ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Password</label>
                            <input type="password" name="password" class="form-control" required>
                        </div>
                        <button class="btn btn-dark w-100">Sign in</button>
                    </form>
                    <div class="mt-3">
                        <a href="/index.php?page=forgot-password">Reset password</a>
                    </div>
                </div>
                <div class="col-md-6">
                    <div class="clock-card rounded-4 p-4">
                        <img src="<?= e(($branding ?? $GLOBALS['branding'])['header_logo']) ?>" alt="Illiana Christian High School" class="brand-mark-dark mb-3">
                        <div class="text-uppercase small text-white-50 mb-2">Current server time</div>
                        <div class="current-time" data-current-time></div>
                        <div class="mt-3"><?= e((new DateTimeImmutable('now'))->format('l, F j, Y')) ?></div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>
