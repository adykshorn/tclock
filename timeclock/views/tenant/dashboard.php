<div class="row g-4">
    <div class="col-lg-5">
        <div class="card border-0 shadow-sm h-100">
            <div class="card-body p-4">
                <div class="d-flex justify-content-between align-items-start mb-3">
                    <div>
                        <h1 class="h3 mb-1">Hello, <?= e($tenantUser['full_name']) ?></h1>
                        <?php if (($tenantUser['role'] ?? '') !== 'user'): ?>
                            <div class="text-muted"><?= e(tenant_user_role_label((string) $tenantUser['role'])) ?></div>
                        <?php endif; ?>
                    </div>
                </div>

                <div class="clock-card rounded-4 p-4 mb-4">
                    <img src="<?= e($branding['app_header_logo']) ?>" alt="Tenant header logo" class="brand-mark-dark mb-3">
                    <div class="text-uppercase small text-white-50 mb-2">Current time</div>
                    <div class="current-time" data-current-time></div>
                    <div class="mt-3 text-uppercase small text-white-50">Current Pay Period:</div>
                    <div class="mt-1 small text-white-50">
                        <?= e(format_datetime_object($period['start'])) ?> to
                        <?= e(format_datetime_object($period['end'])) ?>
                    </div>
                </div>

                <?php if (!empty($canSelfPunch)): ?>
                    <div class="mb-3">
                        Latest status:
                        <strong><?= $latestPunch ? e(strtoupper($latestPunch['type'])) : 'No punches yet' ?></strong>
                    </div>
                    <?php if (!empty($_GET['force_type'])): ?>
                        <div class="alert alert-warning mb-3">
                            You are already punched <?= e((string) $_GET['force_type']) ?>. Are you sure you want to continue?
                            <div class="d-flex gap-2 mt-3">
                                <form method="post" action="/?action=tenant-punch">
                                    <input type="hidden" name="type" value="<?= e((string) $_GET['force_type']) ?>">
                                    <input type="hidden" name="override" value="1">
                                    <?php if (!empty($_GET['force_team_id'])): ?>
                                        <input type="hidden" name="team_id" value="<?= (int) $_GET['force_team_id'] ?>">
                                    <?php endif; ?>
                                    <button class="btn btn-warning">Continue anyway</button>
                                </form>
                                <a class="btn btn-outline-dark" href="/">Cancel</a>
                            </div>
                        </div>
                    <?php endif; ?>
                    <div class="d-grid gap-3">
                        <form method="post" action="/?action=tenant-punch">
                            <input type="hidden" name="type" value="in">
                            <?php if (count($userTeams) === 1): ?>
                                <input type="hidden" name="team_id" value="<?= (int) $userTeams[0]['id'] ?>">
                            <?php endif; ?>
                            <?php if (count($userTeams) > 1): ?>
                                <div class="mb-3">
                                    <label class="form-label">Team</label>
                                    <select name="team_id" class="form-select" required>
                                        <?php foreach ($userTeams as $team): ?>
                                            <option value="<?= (int) $team['id'] ?>"><?= e($team['name']) ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                            <?php elseif (!$userTeams): ?>
                                <div class="alert alert-warning mb-3">You are not assigned to a team yet.</div>
                            <?php endif; ?>
                            <button class="btn btn-dark btn-lg" <?= !$userTeams ? 'disabled' : '' ?>>Punch In</button>
                        </form>

                        <form method="post" action="/?action=tenant-punch">
                            <input type="hidden" name="type" value="out">
                            <button class="btn btn-outline-dark btn-lg">Punch Out</button>
                        </form>
                    </div>
                    <hr>
                    <div class="d-flex flex-wrap gap-2">
                        <?php if (($tenantUser['role'] ?? '') !== 'self_managed'): ?>
                            <button class="btn btn-outline-dark" type="button" data-bs-toggle="collapse" data-bs-target="#missed-punch-request" aria-expanded="false" aria-controls="missed-punch-request">
                                Missed Punch Request
                            </button>
                        <?php endif; ?>
                        <?php if (tenant_user_is_employee_role((string) ($tenantUser['role'] ?? ''))): ?>
                            <button class="btn btn-outline-dark" type="button" data-bs-toggle="collapse" data-bs-target="#paid-time-off-request" aria-expanded="false" aria-controls="paid-time-off-request">
                                Paid Time Off Request
                            </button>
                        <?php endif; ?>
                    </div>
                    <?php if (($tenantUser['role'] ?? '') !== 'self_managed'): ?>
                        <div class="collapse mt-3" id="missed-punch-request">
                            <form method="post" action="/?action=submit-missed-punch">
                                <div class="row g-3">
                                    <div class="col-sm-4">
                                        <label class="form-label">Type</label>
                                        <select name="type" class="form-select">
                                            <option value="in">Punch In</option>
                                            <option value="out">Punch Out</option>
                                        </select>
                                    </div>
                                    <div class="col-sm-8">
                                        <label class="form-label">When</label>
                                        <input type="datetime-local" name="requested_at" class="form-control" required>
                                    </div>
                                    <?php if (count($userTeams) === 1): ?>
                                        <input type="hidden" name="team_id" value="<?= (int) $userTeams[0]['id'] ?>">
                                    <?php elseif (count($userTeams) > 1): ?>
                                        <div class="col-sm-12">
                                            <label class="form-label">Team</label>
                                            <select name="team_id" class="form-select" required>
                                                <option value="">Select team</option>
                                                <?php foreach ($userTeams as $team): ?>
                                                    <option value="<?= (int) $team['id'] ?>"><?= e($team['name']) ?></option>
                                                <?php endforeach; ?>
                                            </select>
                                        </div>
                                    <?php else: ?>
                                        <div class="col-12">
                                            <div class="alert alert-warning mb-0">You are not assigned to a team yet.</div>
                                        </div>
                                    <?php endif; ?>
                                    <div class="col-12">
                                        <label class="form-label">Reason</label>
                                        <textarea name="reason" class="form-control" rows="3"></textarea>
                                    </div>
                                </div>
                                <button class="btn btn-dark mt-3" <?= !$userTeams ? 'disabled' : '' ?>>Submit request</button>
                            </form>
                        </div>
                    <?php endif; ?>
                    <?php if (tenant_user_is_employee_role((string) ($tenantUser['role'] ?? ''))): ?>
                        <div class="collapse mt-3" id="paid-time-off-request">
                            <form method="post" action="/?action=submit-paid-time-off">
                                <div class="row g-3">
                                    <div class="col-sm-4">
                                        <label class="form-label">Category</label>
                                        <select name="category_key" class="form-select" required>
                                            <?php foreach ($paidTimeOffCategories as $category): ?>
                                                <option value="<?= e($category['key']) ?>"><?= e($category['label']) ?></option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>
                                    <div class="col-sm-4">
                                        <label class="form-label">Start date</label>
                                        <input type="date" name="start_date" class="form-control" required>
                                    </div>
                                    <div class="col-sm-4">
                                        <label class="form-label">End date</label>
                                        <input type="date" name="end_date" class="form-control" data-pto-request-end-input required>
                                    </div>
                                    <div class="col-12">
                                        <input type="hidden" name="partial_day" value="0">
                                        <div class="form-check">
                                            <input type="checkbox" name="partial_day" value="1" class="form-check-input" id="pto-request-partial-day" data-pto-request-partial-toggle>
                                            <label class="form-check-label" for="pto-request-partial-day">Partial day off</label>
                                        </div>
                                    </div>
                                    <div class="col-sm-4" data-pto-request-partial-hours-field hidden>
                                        <label class="form-label">Hours for partial day</label>
                                        <input type="number" min="0.01" step="0.01" name="partial_day_hours" class="form-control" data-pto-request-partial-hours-input disabled>
                                        <div class="form-text">Required when partial day off is checked.</div>
                                    </div>
                                    <div class="col-12">
                                        <label class="form-label">Reason</label>
                                        <textarea name="reason" class="form-control" rows="3"></textarea>
                                    </div>
                                </div>
                                <button class="btn btn-dark mt-3" <?= !$paidTimeOffCategories ? 'disabled' : '' ?>>Submit request</button>
                            </form>
                        </div>
                    <?php endif; ?>
                <?php else: ?>
                    <p class="mb-0 text-muted">Use the navigation to manage users, teams, punches, reports, requests, and settings.</p>
                <?php endif; ?>
            </div>
        </div>
    </div>
    <div class="col-lg-7 d-flex flex-column gap-4">
        <?php if (!empty($canSelfPunch)): ?>
            <div class="card border-0 shadow-sm">
                <div class="card-body p-4">
                    <h2 class="h4 mb-3">Recent Activity</h2>
                    <div class="table-responsive">
                        <table class="table align-middle">
                            <thead>
                            <tr>
                                <th>When</th>
                                <th>Team</th>
                                <th>Type</th>
                                <th>Status</th>
                            </tr>
                            </thead>
                            <tbody>
                            <?php foreach ($recentActivity as $entry): ?>
                                <tr>
                                    <td><?= e($entry['display_at'] ?? format_datetime($entry['occurred_at'])) ?></td>
                                    <td><?= e($entry['team_name']) ?></td>
                                    <td><?= e($entry['label'] ?? strtoupper((string) $entry['type'])) ?></td>
                                    <td>
                                        <span class="badge text-bg-<?= badge_class((string) $entry['status']) ?>">
                                            <?= e(ucfirst($entry['status'])) ?>
                                        </span>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                            <?php if (!$recentActivity): ?>
                                <tr><td colspan="4" class="text-muted">No recent activity yet.</td></tr>
                            <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        <?php endif; ?>

        <?php if (!tenant_user_is_employee_role((string) ($tenantUser['role'] ?? ''))): ?>
            <div class="card border-0 shadow-sm <?= empty($canSelfPunch) ? 'h-100' : '' ?>">
                <div class="card-body p-4">
                    <h2 class="h4 mb-3">Currently Punched In Users</h2>
                    <div class="table-responsive">
                        <table class="table align-middle">
                            <thead>
                            <tr>
                                <th>Employee</th>
                                <th>Team</th>
                                <th>Punched in at</th>
                            </tr>
                            </thead>
                            <tbody>
                            <?php foreach ($currentlyPunchedIn as $entry): ?>
                                <tr>
                                    <td>
                                        <div><?= e($entry['full_name']) ?></div>
                                        <div class="small text-muted"><code><?= e($entry['username']) ?></code></div>
                                    </td>
                                    <td><?= e($entry['team_name']) ?></td>
                                    <td><?= e(format_datetime($entry['punched_at'])) ?></td>
                                </tr>
                            <?php endforeach; ?>
                            <?php if (!$currentlyPunchedIn): ?>
                                <tr><td colspan="3" class="text-muted">No users are currently punched in.</td></tr>
                            <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        <?php endif; ?>
    </div>
</div>
