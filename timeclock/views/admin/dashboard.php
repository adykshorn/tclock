<?php $currentPage = $page ?? 'dashboard'; ?>
<div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">
    <div class="d-flex gap-2">
        <a class="btn <?= $currentPage === 'dashboard' ? 'btn-dark' : 'btn-outline-dark' ?>" href="/admin">Tenants</a>
        <a class="btn <?= $currentPage === 'account' ? 'btn-dark' : 'btn-outline-dark' ?>" href="/admin?page=account">My Account</a>
    </div>
</div>

<?php if ($currentPage === 'account'): ?>
    <div class="row g-4 justify-content-center">
        <div class="col-lg-6">
            <div class="card border-0 shadow-sm">
                <div class="card-body p-4">
                    <h2 class="h5 mb-3">Change Password</h2>
                    <form method="post" action="/?action=admin-change-password">
                        <div class="mb-3">
                            <label class="form-label">Current password</label>
                            <input type="password" name="current_password" class="form-control" required>
                        </div>
                        <div class="mb-4">
                            <label class="form-label">New password</label>
                            <input type="password" name="new_password" class="form-control" minlength="8" required>
                        </div>
                        <button class="btn btn-dark">Update password</button>
                    </form>
                </div>
            </div>
        </div>
        <div class="col-lg-6">
            <div class="card border-0 shadow-sm">
                <div class="card-body p-4">
                    <h2 class="h5 mb-3">Platform Access Override</h2>
                    <p class="text-muted">These public IPs are allowed across all tenants and are not shown in tenant settings.</p>
                    <form method="post" action="/?action=save-platform-access">
                        <div class="mb-3">
                            <label class="form-label">Hidden global allowed public IPs</label>
                            <textarea name="global_allowed_public_ips" class="form-control" rows="6" placeholder="203.0.113.25&#10;198.51.100.0/24"><?= e($platformSettings['global_allowed_public_ips'] ?? '') ?></textarea>
                            <div class="form-text">Enter one public IP or CIDR range per line. These entries are merged with each tenant's own allow list.</div>
                        </div>
                        <button class="btn btn-dark">Save platform access</button>
                    </form>
                </div>
            </div>
        </div>
    </div>
<?php else: ?>
    <div class="row g-4">
        <div class="col-lg-5">
            <div class="card border-0 shadow-sm">
                <div class="card-body p-4">
                    <h2 class="h5 mb-3">Create Tenant</h2>
                    <form method="post" action="/?action=create-tenant">
                        <div class="mb-3">
                            <label class="form-label">Tenant name</label>
                            <input type="text" name="name" class="form-control" required>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Slug</label>
                            <input type="text" name="slug" class="form-control" placeholder="company" required>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Primary domain</label>
                            <input type="text" name="primary_domain" class="form-control" placeholder="company.tclock.us" required>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Timezone</label>
                            <input type="text" name="timezone" class="form-control" value="America/Chicago" required>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">First admin name</label>
                            <input type="text" name="admin_name" class="form-control" placeholder="John Doe" required>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">First admin username</label>
                            <input type="text" name="admin_username" class="form-control" required>
                        </div>
                        <div class="mb-4">
                            <label class="form-label">First admin password</label>
                            <input type="password" name="admin_password" class="form-control" required>
                        </div>
                        <button class="btn btn-dark w-100">Create tenant</button>
                    </form>
                </div>
            </div>
        </div>
        <div class="col-lg-7">
            <div class="card border-0 shadow-sm">
                <div class="card-body p-4">
                    <h2 class="h5 mb-3">Tenants</h2>
                    <?php if (!$tenants): ?>
                        <p class="text-muted mb-0">No tenants created yet.</p>
                    <?php else: ?>
                        <div class="table-responsive">
                            <table class="table align-middle mb-0">
                                <thead>
                                <tr>
                                    <th>Name</th>
                                    <th>Slug</th>
                                    <th>Primary domain</th>
                                    <th>Status</th>
                                    <th>Users</th>
                                    <th>Punches</th>
                                    <th></th>
                                </tr>
                                </thead>
                                <tbody>
                                <?php foreach ($tenants as $tenantRow): ?>
                                    <tr>
                                        <td><?= e($tenantRow['name']) ?></td>
                                        <td><code><?= e($tenantRow['slug']) ?></code></td>
                                        <td>
                                            <?php if (!empty($tenantRow['primary_domain'])): ?>
                                                <a href="https://<?= e($tenantRow['primary_domain']) ?>" target="_blank" rel="noopener noreferrer"><code><?= e($tenantRow['primary_domain']) ?></code></a>
                                            <?php else: ?>
                                                <code>—</code>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <span class="badge <?= $tenantRow['status'] === 'active' ? 'text-bg-success' : 'text-bg-warning' ?>">
                                                <?= e($tenantRow['status']) ?>
                                            </span>
                                        </td>
                                        <td><?= (int) $tenantRow['users_count'] ?></td>
                                        <td><?= (int) $tenantRow['punches_count'] ?></td>
                                        <td class="text-end">
                                            <a class="btn btn-sm btn-outline-dark" href="/admin?page=tenant&id=<?= (int) $tenantRow['id'] ?>">Manage</a>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
<?php endif; ?>
