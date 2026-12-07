<div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">
    <div>
        <div class="text-uppercase small text-muted mb-1">Tenant Detail</div>
        <h1 class="h3 mb-1"><?= e($tenant['name']) ?></h1>
        <p class="text-muted mb-0">
            <code><?= e($tenant['slug']) ?></code>
            /
            <code><?= e($tenant['primary_domain'] ?? '—') ?></code>
        </p>
    </div>
    <div class="d-flex gap-2">
        <a class="btn btn-outline-dark" href="/admin">Back to Tenants</a>
        <?php if ($tenant['status'] === 'active'): ?>
            <form method="post" action="/?action=set-tenant-status">
                <input type="hidden" name="tenant_id" value="<?= (int) $tenant['id'] ?>">
                <input type="hidden" name="status" value="suspended">
                <button class="btn btn-outline-dark">Suspend</button>
            </form>
        <?php else: ?>
            <form method="post" action="/?action=set-tenant-status">
                <input type="hidden" name="tenant_id" value="<?= (int) $tenant['id'] ?>">
                <input type="hidden" name="status" value="active">
                <button class="btn btn-dark">Reactivate</button>
            </form>
        <?php endif; ?>
    </div>
</div>

<div class="row g-4">
    <div class="col-lg-7">
        <div class="card border-0 shadow-sm">
            <div class="card-body p-4">
                <h2 class="h5 mb-3">Edit Tenant</h2>
                <form method="post" action="/?action=update-tenant">
                    <input type="hidden" name="tenant_id" value="<?= (int) $tenant['id'] ?>">
                    <div class="mb-3">
                        <label class="form-label">Tenant name</label>
                        <input type="text" name="name" class="form-control" value="<?= e($tenant['name']) ?>" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Slug</label>
                        <input type="text" class="form-control" value="<?= e($tenant['slug']) ?>" disabled>
                        <div class="form-text">Slug is read-only for now so host references stay predictable.</div>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Primary domain</label>
                        <input type="text" name="primary_domain" class="form-control" value="<?= e($tenant['primary_domain'] ?? '') ?>" required>
                    </div>
                    <div class="mb-4">
                        <label class="form-label">Timezone</label>
                        <input type="text" name="timezone" class="form-control" value="<?= e($tenant['timezone']) ?>" required>
                    </div>
                    <button class="btn btn-dark">Save Changes</button>
                </form>
            </div>
        </div>
    </div>
    <div class="col-lg-5">
        <div class="card border-0 shadow-sm mb-4">
            <div class="card-body p-4">
                <h2 class="h5 mb-3">Tenant Snapshot</h2>
                <dl class="row mb-0">
                    <dt class="col-5">Status</dt>
                    <dd class="col-7"><span class="badge <?= $tenant['status'] === 'active' ? 'text-bg-success' : 'text-bg-warning' ?>"><?= e($tenant['status']) ?></span></dd>
                    <dt class="col-5">Users</dt>
                    <dd class="col-7"><?= (int) $tenant['users_count'] ?></dd>
                    <dt class="col-5">Teams</dt>
                    <dd class="col-7"><?= (int) $tenant['teams_count'] ?></dd>
                    <dt class="col-5">Punches</dt>
                    <dd class="col-7"><?= (int) $tenant['punches_count'] ?></dd>
                    <dt class="col-5">Requests</dt>
                    <dd class="col-7"><?= (int) $tenant['requests_count'] ?></dd>
                    <dt class="col-5">Audit Logs</dt>
                    <dd class="col-7"><?= (int) $tenant['audit_logs_count'] ?></dd>
                    <dt class="col-5">Created</dt>
                    <dd class="col-7"><?= e($tenant['created_at']) ?></dd>
                </dl>
            </div>
        </div>

        <div class="card border-0 shadow-sm mb-4">
            <div class="card-body p-4">
                <h2 class="h5 mb-3">Access Control</h2>
                <form method="post" action="/?action=save-tenant-admin-access">
                    <input type="hidden" name="tenant_id" value="<?= (int) $tenant['id'] ?>">
                    <div class="form-check mb-3">
                        <input type="checkbox" name="allow_all_public_ips" class="form-check-input" id="tenant-allow-all-public-ips" <?= ($tenantSettings['allow_all_public_ips'] ?? '1') === '1' ? 'checked' : '' ?>>
                        <label for="tenant-allow-all-public-ips" class="form-check-label">Allow all public IPs</label>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Allowed public IPs</label>
                        <textarea name="login_allowed_public_ips" class="form-control" rows="4" placeholder="203.0.113.25&#10;198.51.100.0/24"><?= e($tenantSettings['login_allowed_public_ips'] ?? '') ?></textarea>
                        <div class="form-text">Enter one public IP or CIDR range per line. Hidden platform-wide IPs are applied separately and are not shown here.</div>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Blocked public IPs</label>
                        <textarea name="login_blocked_public_ips" class="form-control" rows="4" placeholder="198.51.100.18&#10;203.0.113.0/28"><?= e($tenantSettings['login_blocked_public_ips'] ?? '') ?></textarea>
                    </div>
                    <button class="btn btn-dark">Save Access Settings</button>
                </form>
            </div>
        </div>

        <div class="card border-0 shadow-sm mb-4">
            <div class="card-body p-4">
                <h2 class="h5 mb-3">Tenant Users</h2>
                <?php if (empty($tenantUsers)): ?>
                    <p class="text-muted mb-0">No users found for this tenant yet.</p>
                <?php else: ?>
                    <div class="d-flex flex-column gap-3">
                        <?php foreach ($tenantUsers as $tenantUser): ?>
                            <div class="border rounded-3 p-3">
                                <div class="d-flex flex-wrap justify-content-between gap-2 mb-3">
                                    <div>
                                        <div class="fw-semibold"><?= e($tenantUser['full_name']) ?></div>
                                        <div class="small text-muted">
                                            <?= e($tenantUser['username']) ?>
                                            /
                                            <?= e(tenant_user_role_label((string) $tenantUser['role'])) ?>
                                            /
                                            <?= (int) $tenantUser['is_active'] === 1 ? 'Active' : 'Inactive' ?>
                                        </div>
                                    </div>
                                    <div class="small text-muted text-end">
                                        Last login<br>
                                        <?= e(format_datetime($tenantUser['last_login_at'])) ?>
                                    </div>
                                </div>
                                <form method="post" action="/?action=admin-reset-tenant-user-password" class="row g-2 align-items-end">
                                    <input type="hidden" name="tenant_id" value="<?= (int) $tenant['id'] ?>">
                                    <input type="hidden" name="user_id" value="<?= (int) $tenantUser['id'] ?>">
                                    <div class="col-sm-8">
                                        <label class="form-label">Reset password</label>
                                        <input type="password" name="new_password" class="form-control" minlength="8" placeholder="Enter a new password" required>
                                    </div>
                                    <div class="col-sm-4">
                                        <button class="btn btn-dark w-100">Reset Password</button>
                                    </div>
                                </form>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>
        </div>

        <div class="card border-0 shadow-sm border-danger-subtle">
            <div class="card-body p-4">
                <h2 class="h5 mb-3 text-danger">Delete Tenant</h2>
                <p class="text-muted small">
                    Deletion is only allowed when the tenant has no punches, requests, or audit history. This is intended for empty or test tenants.
                </p>
                <form method="post" action="/?action=delete-tenant">
                    <input type="hidden" name="tenant_id" value="<?= (int) $tenant['id'] ?>">
                    <div class="mb-3">
                        <label class="form-label">Type the tenant slug to confirm</label>
                        <input type="text" name="confirmation_slug" class="form-control" placeholder="<?= e($tenant['slug']) ?>" required>
                    </div>
                    <button class="btn btn-outline-danger">Delete Tenant</button>
                </form>
            </div>
        </div>
    </div>
</div>
