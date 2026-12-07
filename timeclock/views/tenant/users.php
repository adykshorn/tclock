<div class="row g-4">
    <div class="col-lg-5">
        <div class="card border-0 shadow-sm">
            <div class="card-body p-4">
                <?php $isManager = ($tenantUser['role'] ?? '') === 'manager'; ?>
                <?php $selfPunchChecked = $editingUser ? ((($editingUser['role'] ?? '') === 'user') || !empty($editingUser['can_self_punch'])) : false; ?>
                <?php $ipBypassChecked = $editingUser && !empty($editingUser['can_bypass_ip_restriction']); ?>
                <?php $tenantPtoHoursPerDay = (string) ($paidTimeOffSettings['hours_per_day'] ?? '8.00'); ?>
                <?php $userPtoHoursPerDay = (string) ($editingUser['paid_time_off_hours_per_day'] ?? ''); ?>
                <?php $changeUserDefaultsChecked = (float) $userPtoHoursPerDay > 0; ?>
                <h2 class="h5 mb-3"><?= $editingUser ? 'Edit user' : 'Add user' ?></h2>
                <form method="post" action="/?action=save-tenant-user">
                    <input type="hidden" name="user_id" value="<?= (int) ($editingUser['id'] ?? 0) ?>">
                    <input type="hidden" name="paid_time_off_calendar_year" value="<?= (int) $ptoCalendarYear ?>">
                    <div class="mb-3">
                        <label class="form-label">Full name</label>
                        <input type="text" name="full_name" class="form-control" required value="<?= e($editingUser['full_name'] ?? '') ?>">
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Username</label>
                        <input type="text" name="username" class="form-control" required value="<?= e($editingUser['username'] ?? '') ?>">
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Email</label>
                        <input type="email" name="email" class="form-control" value="<?= e($editingUser['email'] ?? '') ?>">
                        <div class="form-text">Optional.</div>
                    </div>
                    <?php if ($isManager): ?>
                        <input type="hidden" name="role" value="user">
                        <div class="mb-3">
                            <label class="form-label">Role</label>
                            <input type="text" class="form-control" value="Standard User" disabled>
                            <div class="form-text">Managers can create standard users and edit employee users on their teams.</div>
                        </div>
                    <?php else: ?>
                        <div class="mb-3">
                            <label class="form-label">Role</label>
                            <select name="role" class="form-select" data-user-role-select>
                                <?php foreach (['user' => 'Standard User', 'self_managed' => 'Self Managed', 'manager' => 'Manager', 'admin' => 'Administrator'] as $roleValue => $roleLabel): ?>
                                    <option value="<?= e($roleValue) ?>" <?= ($editingUser['role'] ?? 'user') === $roleValue ? 'selected' : '' ?>>
                                        <?= e($roleLabel) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    <?php endif; ?>
                    <div class="mb-3">
                        <label class="form-label">Teams</label>
                        <select name="team_ids[]" class="form-select" data-searchable data-team-select multiple <?= ($editingUser['role'] ?? 'user') !== 'admin' ? 'required' : '' ?>>
                            <?php foreach ($teams as $team): ?>
                                <option value="<?= (int) $team['id'] ?>" <?= in_array((int) $team['id'], $editingUserTeamIds ?? [], true) ? 'selected' : '' ?>>
                                    <?= e($team['name']) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                        <div class="form-text" data-team-help>
                            <?= ($editingUser['role'] ?? 'user') !== 'admin'
                                ? 'At least one team is required for managers and employee users.'
                                : 'Optional for administrators. Required for managers and employee users.' ?>
                        </div>
                    </div>
                    <?php if (!$isManager): ?>
                        <div class="mb-3" data-self-punch-field <?= in_array(($editingUser['role'] ?? 'user'), ['admin', 'manager'], true) ? '' : 'hidden' ?>>
                            <div class="form-check">
                                <input
                                    type="checkbox"
                                    name="can_self_punch"
                                    class="form-check-input"
                                    id="can-self-punch"
                                    data-self-punch-checkbox
                                    <?= $selfPunchChecked ? 'checked' : '' ?>
                                >
                                <label for="can-self-punch" class="form-check-label">Allow this manager or administrator to punch in and out</label>
                            </div>
                            <div class="form-text">
                                When enabled, this manager or administrator can track their own time from the dashboard and pay period pages.
                            </div>
                        </div>
                        <div class="mb-3" data-ip-bypass-field <?= ($editingUser['role'] ?? 'user') === 'admin' ? '' : 'hidden' ?>>
                            <div class="form-check">
                                <input
                                    type="checkbox"
                                    name="can_bypass_ip_restriction"
                                    class="form-check-input"
                                    id="can-bypass-ip-restriction"
                                    data-ip-bypass-checkbox
                                    <?= $ipBypassChecked ? 'checked' : '' ?>
                                >
                                <label for="can-bypass-ip-restriction" class="form-check-label">Allow this administrator to bypass the public IP allow-list</label>
                            </div>
                            <div class="form-text">
                                This only bypasses the allowed public IP requirement. Explicitly blocked public IPs are still denied.
                            </div>
                        </div>
                    <?php endif; ?>
                    <?php if (!$editingUser): ?>
                        <div class="mb-3">
                            <label class="form-label">Initial password</label>
                            <input type="text" name="password" class="form-control" required minlength="8">
                        </div>
                    <?php endif; ?>
                    <div class="form-check mb-3">
                        <input type="checkbox" name="is_active" class="form-check-input" id="is-active" <?= !isset($editingUser['is_active']) || $editingUser['is_active'] ? 'checked' : '' ?>>
                        <label for="is-active" class="form-check-label">Active</label>
                    </div>
                    <hr>
                    <div class="mb-3">
                        <div class="form-check">
                            <input
                                type="checkbox"
                                name="change_user_defaults"
                                value="1"
                                class="form-check-input"
                                id="change-user-defaults"
                                data-user-defaults-toggle
                                <?= $changeUserDefaultsChecked ? 'checked' : '' ?>
                            >
                            <label for="change-user-defaults" class="form-check-label">Change User Defaults</label>
                        </div>
                        <div class="form-text">
                            Use this when the employee's normal PTO day is different from the tenant default of <?= e($tenantPtoHoursPerDay) ?> hours.
                        </div>
                    </div>
                    <div class="mb-3" data-user-defaults-field <?= $changeUserDefaultsChecked ? '' : 'hidden' ?>>
                        <label class="form-label">Default paid hours per day</label>
                        <input
                            type="number"
                            step="0.01"
                            min="0.01"
                            name="paid_time_off_hours_per_day"
                            class="form-control"
                            value="<?= e($changeUserDefaultsChecked ? $userPtoHoursPerDay : $tenantPtoHoursPerDay) ?>"
                            data-user-defaults-hours
                            <?= $changeUserDefaultsChecked ? '' : 'disabled' ?>
                        >
                        <div class="form-text">Full-day PTO requests for this user will use this number of hours.</div>
                    </div>
                    <hr>
                    <h2 class="h6">Paid Time Off for <?= (int) $ptoCalendarYear ?></h2>
                    <div class="small text-muted mb-3">Set yearly PTO hours and any already-used hours that should count against this year.</div>
                    <?php foreach ($paidTimeOffCategories as $categoryKey => $category): ?>
                        <?php if (!$category['enabled']): continue; endif; ?>
                        <?php $userPto = $editingUserPaidTimeOff[$categoryKey] ?? null; ?>
                        <div class="row g-2 mb-3">
                            <div class="col-12">
                                <label class="form-label mb-1"><?= e($category['label']) ?></label>
                            </div>
                            <div class="col-sm-6">
                                <input
                                    type="number"
                                    step="0.25"
                                    min="0"
                                    name="paid_time_off_yearly_hours[<?= e($categoryKey) ?>]"
                                    class="form-control"
                                    placeholder="Yearly hours"
                                    value="<?= e((string) ($userPto['yearly_hours'] ?? $category['default_yearly_hours'])) ?>"
                                >
                                <div class="form-text">Yearly allocation</div>
                            </div>
                            <div class="col-sm-6">
                                <input
                                    type="number"
                                    step="0.25"
                                    min="0"
                                    name="paid_time_off_used_hours[<?= e($categoryKey) ?>]"
                                    class="form-control"
                                    placeholder="Used hours"
                                    value="<?= e((string) ($userPto['total_used_hours'] ?? '0.00')) ?>"
                                >
                                <div class="form-text">Already allocated this year</div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                    <div class="d-flex gap-2">
                        <button class="btn btn-dark">Save user</button>
                        <?php if ($editingUser): ?>
                            <a class="btn btn-outline-dark" href="/?page=users">Clear</a>
                        <?php endif; ?>
                    </div>
                </form>

                <?php if ($editingUser): ?>
                    <hr>
                    <h2 class="h6">Reset password</h2>
                    <form method="post" action="/?action=reset-tenant-user-password">
                        <input type="hidden" name="user_id" value="<?= (int) $editingUser['id'] ?>">
                        <div class="input-group">
                            <input type="text" name="password" class="form-control" placeholder="New password" minlength="8" required>
                            <button class="btn btn-outline-dark">Reset</button>
                        </div>
                    </form>

                    <hr>
                    <h2 class="h6"><?= $editingUser['is_active'] ? 'Set inactive' : 'Reactivate user' ?></h2>
                    <form method="post" action="/?action=toggle-tenant-user-active" class="mb-3">
                        <input type="hidden" name="user_id" value="<?= (int) $editingUser['id'] ?>">
                        <input type="hidden" name="is_active" value="<?= $editingUser['is_active'] ? '0' : '1' ?>">
                        <button class="btn btn-outline-secondary"><?= $editingUser['is_active'] ? 'Mark inactive' : 'Mark active' ?></button>
                    </form>

                    <h2 class="h6 text-danger">Delete user</h2>
                    <div class="small text-danger mb-2">This permanently deletes the user and all of their punch, request, and audit history. This cannot be reversed.</div>
                    <form method="post" action="/?action=delete-tenant-user" onsubmit="return confirm('Delete this user and all of their historical records? This cannot be reversed.');">
                        <input type="hidden" name="user_id" value="<?= (int) $editingUser['id'] ?>">
                        <input type="hidden" name="purge_history" value="1">
                        <button class="btn btn-outline-danger">Delete user and history</button>
                    </form>
                <?php endif; ?>
            </div>
        </div>
    </div>
    <div class="col-lg-7">
        <div class="card border-0 shadow-sm">
            <div class="card-body p-4">
                <h1 class="h4 mb-3">Users</h1>
                <div class="table-responsive">
                    <table class="table align-middle">
                        <thead>
                        <tr>
                            <th>Name</th>
                            <th>Role</th>
                            <th>Teams</th>
                            <th class="user-actions-column"></th>
                        </tr>
                        </thead>
                        <tbody>
                        <?php foreach ($users as $row): ?>
                            <tr>
                                <td>
                                    <div><?= e($row['full_name']) ?></div>
                                    <div class="small text-muted">
                                        <code><?= e($row['username']) ?></code>
                                        <?php if (!empty($row['email'])): ?>
                                            / <?= e($row['email']) ?>
                                        <?php endif; ?>
                                    </div>
                                </td>
                                <td><?= e(tenant_user_role_label((string) $row['role'])) ?></td>
                                <td>
                                    <?= e($row['teams'] ?: '—') ?>
                                </td>
                                <td class="text-end user-actions-column">
                                    <a class="btn btn-sm btn-outline-dark" href="/?page=users&user_id=<?= (int) $row['id'] ?>">Edit</a>
                                    <form method="post" action="/?action=toggle-tenant-user-active" class="d-inline">
                                        <input type="hidden" name="user_id" value="<?= (int) $row['id'] ?>">
                                        <input type="hidden" name="is_active" value="<?= $row['is_active'] ? '0' : '1' ?>">
                                        <button class="btn btn-sm btn-outline-secondary"><?= $row['is_active'] ? 'Inactivate' : 'Activate' ?></button>
                                    </form>
                                    <form method="post" action="/?action=delete-tenant-user" class="d-inline" onsubmit="return confirm('Delete this user and all of their historical records? This cannot be reversed.');">
                                        <input type="hidden" name="user_id" value="<?= (int) $row['id'] ?>">
                                        <input type="hidden" name="purge_history" value="1">
                                        <button class="btn btn-sm btn-outline-danger">Delete</button>
                                    </form>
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
const selfPunchField = document.querySelector('[data-self-punch-field]');
const selfPunchCheckbox = document.querySelector('[data-self-punch-checkbox]');
const ipBypassField = document.querySelector('[data-ip-bypass-field]');
const ipBypassCheckbox = document.querySelector('[data-ip-bypass-checkbox]');
const userDefaultsToggle = document.querySelector('[data-user-defaults-toggle]');
const userDefaultsField = document.querySelector('[data-user-defaults-field]');
const userDefaultsHours = document.querySelector('[data-user-defaults-hours]');

if (teamSelect && teamHelp) {
    const syncTeamRequirement = () => {
        const selectedRole = roleSelect ? roleSelect.value : 'user';
        const teamRequired = selectedRole !== 'admin';
        teamSelect.required = teamRequired;
        teamHelp.textContent = teamRequired
            ? 'At least one team is required for managers and employee users.'
            : 'Optional for administrators. Required for managers and employee users.';

        if (selfPunchField && selfPunchCheckbox) {
            const allowSelfPunch = selectedRole === 'admin' || selectedRole === 'manager';
            selfPunchField.hidden = !allowSelfPunch;
            selfPunchCheckbox.disabled = !allowSelfPunch;
        }

        if (ipBypassField && ipBypassCheckbox) {
            const allowIpBypass = selectedRole === 'admin';
            ipBypassField.hidden = !allowIpBypass;
            ipBypassCheckbox.disabled = !allowIpBypass;
        }
    };

    if (roleSelect) {
        roleSelect.addEventListener('change', syncTeamRequirement);
    }

    syncTeamRequirement();
}

if (userDefaultsToggle && userDefaultsField && userDefaultsHours) {
    const syncUserDefaults = () => {
        userDefaultsField.hidden = !userDefaultsToggle.checked;
        userDefaultsHours.disabled = !userDefaultsToggle.checked;
        userDefaultsHours.required = userDefaultsToggle.checked;
    };

    userDefaultsToggle.addEventListener('change', syncUserDefaults);
    syncUserDefaults();
}
</script>
