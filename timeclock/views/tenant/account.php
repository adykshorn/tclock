<div class="row g-4">
    <div class="col-lg-6">
        <div class="card border-0 shadow-sm">
            <div class="card-body p-4">
                <h1 class="h3 mb-3">My Account</h1>
                <dl class="row mb-0">
                    <dt class="col-sm-4">Name</dt>
                    <dd class="col-sm-8"><?= e($tenantUser['full_name']) ?></dd>

                    <dt class="col-sm-4">Username</dt>
                    <dd class="col-sm-8"><code><?= e($tenantUser['username']) ?></code></dd>

                    <dt class="col-sm-4">Email</dt>
                    <dd class="col-sm-8"><?= e($tenantUser['email'] ?: 'None') ?></dd>

                    <dt class="col-sm-4">Role</dt>
                    <dd class="col-sm-8"><?= e(tenant_user_role_label((string) $tenantUser['role'])) ?></dd>

                    <dt class="col-sm-4">Status</dt>
                    <dd class="col-sm-8"><?= $tenantUser['is_active'] ? 'Active' : 'Inactive' ?></dd>

                    <dt class="col-sm-4">Last login</dt>
                    <dd class="col-sm-8"><?= e($tenantUser['last_login_at'] ?: 'Never') ?></dd>
                </dl>
            </div>
        </div>
    </div>
    <div class="col-lg-6">
        <div class="card border-0 shadow-sm">
            <div class="card-body p-4">
                <h2 class="h4 mb-3">Change Password</h2>
                <form method="post" action="/?action=change-tenant-password" class="row g-3">
                    <div class="col-12">
                        <label class="form-label">Current password</label>
                        <input type="password" name="current_password" class="form-control" required>
                    </div>
                    <div class="col-12">
                        <label class="form-label">New password</label>
                        <input type="password" name="new_password" class="form-control" required minlength="8">
                    </div>
                    <div class="col-12">
                        <label class="form-label">Confirm new password</label>
                        <input type="password" name="confirm_password" class="form-control" required minlength="8">
                    </div>
                    <div class="col-12">
                        <button class="btn btn-dark">Update password</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>
