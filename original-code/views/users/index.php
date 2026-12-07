<div class="d-flex justify-content-between align-items-center mb-4">
    <div>
        <h1 class="h3 mb-1">Users</h1>
        <div class="text-muted">Managers can only create and edit standard users on their teams.</div>
    </div>
</div>

<div class="row g-4">
    <div class="col-lg-5">
        <div class="card border-0 shadow-sm">
            <div class="card-body p-4">
                <h2 class="h5 mb-3"><?= $editingUser ? 'Edit user' : 'Add user' ?></h2>
                <form method="post" action="/index.php?action=save-user">
                    <input type="hidden" name="user_id" value="<?= (int) ($editingUser['id'] ?? 0) ?>">
                    <div class="mb-3">
                        <label class="form-label">Full name</label>
                        <input type="text" name="full_name" class="form-control" required value="<?= e($editingUser['full_name'] ?? '') ?>">
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Email</label>
                        <input type="email" name="email" class="form-control" required value="<?= e($editingUser['email'] ?? '') ?>">
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Role</label>
                        <select name="role" class="form-select" data-user-role-select <?= $authUser['role'] === 'manager' ? 'disabled' : '' ?>>
                            <?php if ($authUser['role'] === 'admin'): ?>
                                <option value="user" <?= ($editingUser['role'] ?? '') === 'user' ? 'selected' : '' ?>>Standard User</option>
                                <option value="manager" <?= ($editingUser['role'] ?? '') === 'manager' ? 'selected' : '' ?>>Manager</option>
                                <option value="admin" <?= ($editingUser['role'] ?? '') === 'admin' ? 'selected' : '' ?>>Administrator</option>
                            <?php else: ?>
                                <option value="user" selected>Standard User</option>
                            <?php endif; ?>
                        </select>
                        <?php if ($authUser['role'] === 'manager'): ?><input type="hidden" name="role" value="user"><?php endif; ?>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Teams</label>
                        <select name="team_ids[]" class="form-select" data-searchable data-team-select multiple <?= ($authUser['role'] === 'manager' || ($editingUser['role'] ?? 'user') !== 'admin') ? 'required' : '' ?>>
                            <?php foreach ($teams as $team): ?>
                                <option value="<?= (int) $team['id'] ?>" <?= in_array((int) $team['id'], $editingTeamIds, true) ? 'selected' : '' ?>><?= e($team['name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                        <div class="form-text" data-team-help>
                            <?= $authUser['role'] === 'manager' || ($editingUser['role'] ?? 'user') !== 'admin'
                                ? 'At least one team is required for managers and standard users.'
                                : 'Optional for administrators. Required for managers and standard users.' ?>
                        </div>
                    </div>
                    <?php if (!$editingUser): ?>
                        <div class="mb-3">
                            <label class="form-label">Initial password</label>
                            <input type="text" name="password" class="form-control" placeholder="Manager/admin can set this">
                        </div>
                    <?php endif; ?>
                    <div class="form-check mb-3">
                        <input type="checkbox" name="is_active" class="form-check-input" id="is-active" <?= !isset($editingUser['is_active']) || $editingUser['is_active'] ? 'checked' : '' ?>>
                        <label for="is-active" class="form-check-label">Active</label>
                    </div>
                    <button class="btn btn-dark">Save user</button>
                </form>

                <?php if ($editingUser): ?>
                    <hr>
                    <h2 class="h6">Reset password</h2>
                    <form method="post" action="/index.php?action=admin-reset-password">
                        <input type="hidden" name="user_id" value="<?= (int) $editingUser['id'] ?>">
                        <div class="input-group">
                            <input type="text" name="password" class="form-control" placeholder="New password" required>
                            <button class="btn btn-outline-dark">Reset</button>
                        </div>
                    </form>

                    <hr>
                    <h2 class="h6"><?= $editingUser['is_active'] ? 'Set inactive' : 'Reactivate user' ?></h2>
                    <form method="post" action="/index.php?action=toggle-user-active" class="mb-3">
                        <input type="hidden" name="user_id" value="<?= (int) $editingUser['id'] ?>">
                        <input type="hidden" name="is_active" value="<?= $editingUser['is_active'] ? '0' : '1' ?>">
                        <button class="btn btn-outline-secondary"><?= $editingUser['is_active'] ? 'Mark inactive' : 'Mark active' ?></button>
                    </form>
                    <?php if ($authUser['role'] === 'admin' || $allowManagerDelete): ?>
                        <h2 class="h6 text-danger">Delete user</h2>
                        <form method="post" action="/index.php?action=delete-user" onsubmit="return confirm('Delete this user account? This cannot be undone.<?= $authUser['role'] === 'admin' ? ' Related timecard history and audit records for this user will also be removed.' : '' ?>');">
                            <input type="hidden" name="user_id" value="<?= (int) $editingUser['id'] ?>">
                            <button class="btn btn-outline-danger">Delete user</button>
                        </form>
                    <?php endif; ?>
                <?php endif; ?>
            </div>
        </div>
    </div>
    <div class="col-lg-7">
        <div class="card border-0 shadow-sm">
            <div class="card-body p-4">
                <div class="table-responsive">
                    <table class="table align-middle">
                        <thead>
                        <tr>
                            <th>Name</th>
                            <th>Role</th>
                            <th>Teams</th>
                            <th></th>
                        </tr>
                        </thead>
                        <tbody>
                        <?php foreach ($users as $row): ?>
                            <tr>
                                <td>
                                    <div><?= e($row['full_name']) ?></div>
                                    <div class="small text-muted"><?= e($row['email']) ?></div>
                                </td>
                                <td><?= e(ucfirst($row['role'])) ?></td>
                                <td>
                                    <div><?= e($row['teams'] ?: 'Unassigned') ?></div>
                                    <div class="small text-muted"><?= $row['is_active'] ? 'Active' : 'Inactive' ?></div>
                                </td>
                                <td class="text-end">
                                    <a class="btn btn-sm btn-outline-secondary" href="/index.php?page=punches&user_id=<?= (int) $row['id'] ?>">Punches</a>
                                    <a class="btn btn-sm btn-outline-dark" href="/index.php?page=users&user_id=<?= (int) $row['id'] ?>">Edit</a>
                                    <form method="post" action="/index.php?action=toggle-user-active" class="d-inline">
                                        <input type="hidden" name="user_id" value="<?= (int) $row['id'] ?>">
                                        <input type="hidden" name="is_active" value="<?= $row['is_active'] ? '0' : '1' ?>">
                                        <button class="btn btn-sm btn-outline-secondary"><?= $row['is_active'] ? 'Inactive' : 'Activate' ?></button>
                                    </form>
                                    <?php if ($authUser['role'] === 'admin' || $allowManagerDelete): ?>
                                        <form method="post" action="/index.php?action=delete-user" class="d-inline" onsubmit="return confirm('Delete this user account? This cannot be undone.<?= $authUser['role'] === 'admin' ? ' Related timecard history and audit records for this user will also be removed.' : '' ?>');">
                                            <input type="hidden" name="user_id" value="<?= (int) $row['id'] ?>">
                                            <button class="btn btn-sm btn-outline-danger">Delete</button>
                                        </form>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</div>
<script>
const roleSelect = document.querySelector('[data-user-role-select]');
const teamSelect = document.querySelector('[data-team-select]');
const teamHelp = document.querySelector('[data-team-help]');

if (teamSelect && teamHelp) {
    const syncTeamRequirement = () => {
        const selectedRole = roleSelect ? roleSelect.value : 'user';
        const teamRequired = selectedRole !== 'admin';
        teamSelect.required = teamRequired;
        teamHelp.textContent = teamRequired
            ? 'At least one team is required for managers and standard users.'
            : 'Optional for administrators. Required for managers and standard users.';
    };

    if (roleSelect) {
        roleSelect.addEventListener('change', syncTeamRequirement);
    }

    syncTeamRequirement();
}
</script>
