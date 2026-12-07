<div class="row g-4">
    <div class="col-lg-5">
        <div class="card border-0 shadow-sm h-100">
            <div class="card-body p-4">
                <div class="d-flex justify-content-between align-items-start mb-3">
                    <div>
                        <h1 class="h3 mb-1">Hello, <?= e($authUser['full_name']) ?></h1>
                        <div class="text-muted"><?= e(ucfirst($authUser['role'])) ?><?= $authUser['teams'] ? ' · ' . e($authUser['teams']) : '' ?></div>
                    </div>
                    <span class="badge text-bg-dark"><?= e($period['label']) ?> Pay Period</span>
                </div>

                <div class="clock-card rounded-4 p-4 mb-4">
                    <img src="<?= e(($branding ?? $GLOBALS['branding'])['header_logo']) ?>" alt="Illiana Christian High School" class="brand-mark-dark mb-3">
                    <div class="text-uppercase small text-white-50 mb-2">Current time</div>
                    <div class="current-time" data-current-time></div>
                    <div class="mt-2 small text-white-50">
                        <?= e($period['start']->format('M j, Y g:i A')) ?> to
                        <?= e($period['end']->format('M j, Y g:i A')) ?>
                    </div>
                </div>

                <?php if ($authUser['role'] === 'user'): ?>
                    <div class="mb-3">Latest status:
                        <strong><?= $latestPunch ? e(strtoupper($latestPunch['type'])) : 'No punches yet' ?></strong>
                    </div>
                    <?php if (!empty($_GET['force_type'])): ?>
                        <div class="alert alert-warning">
                            The last punch already matches this action. Continue anyway if you are correcting a missed punch.
                            <div class="d-flex gap-2 mt-3">
                                <form method="post" action="/index.php?action=force-punch">
                                    <input type="hidden" name="type" value="<?= e((string) $_GET['force_type']) ?>">
                                    <?php if (!empty($_GET['team_id'])): ?><input type="hidden" name="team_id" value="<?= (int) $_GET['team_id'] ?>"><?php endif; ?>
                                    <button class="btn btn-warning">Continue anyway</button>
                                </form>
                                <a class="btn btn-outline-dark" href="/index.php">Cancel</a>
                            </div>
                        </div>
                    <?php endif; ?>
                    <?php $showQuickSignOut = isset($_GET['show_signout']) && $_GET['show_signout'] === '1'; ?>
                    <div class="d-grid gap-2 d-md-flex">
                        <form method="post" action="/index.php?action=punch">
                            <input type="hidden" name="type" value="in">
                            <?php if (count($userTeams) === 1): ?>
                                <input type="hidden" name="team_id" value="<?= (int) $userTeams[0]['id'] ?>">
                            <?php endif; ?>
                            <button class="btn btn-success btn-lg">Punch In</button>
                            <?php if (count($userTeams) > 1): ?>
                                <div class="mt-3">
                                    <label class="form-label">Team</label>
                                    <select name="team_id" class="form-select" required>
                                        <?php foreach ($userTeams as $team): ?>
                                            <option value="<?= (int) $team['id'] ?>"><?= e($team['name']) ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                            <?php endif; ?>
                        </form>
                        <form method="post" action="/index.php?action=punch">
                            <input type="hidden" name="type" value="out">
                            <button class="btn btn-outline-dark btn-lg">Punch Out</button>
                        </form>
                        <?php if ($showQuickSignOut): ?>
                            <form method="get" action="/index.php" data-quick-signout>
                                <input type="hidden" name="action" value="logout">
                                <button class="btn btn-outline-secondary btn-lg">Sign Out</button>
                            </form>
                        <?php endif; ?>
                    </div>
                    <?php if ($showQuickSignOut): ?>
                        <script>
                            window.setTimeout(function () {
                                const quickSignOut = document.querySelector('[data-quick-signout]');
                                if (quickSignOut) {
                                    quickSignOut.remove();
                                }
                            }, 60000);
                        </script>
                    <?php endif; ?>
                    <hr>
                    <button
                        class="btn btn-outline-dark"
                        type="button"
                        data-bs-toggle="collapse"
                        data-bs-target="#missed-punch-request"
                        aria-expanded="false"
                        aria-controls="missed-punch-request"
                    >
                        Missed Punch Request
                    </button>
                    <div class="collapse mt-3" id="missed-punch-request">
                        <form method="post" action="/index.php?action=missed-punch">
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
                                <div class="col-12">
                                    <label class="form-label">Reason</label>
                                    <textarea name="reason" class="form-control" rows="3" required></textarea>
                                </div>
                            </div>
                            <button class="btn btn-dark mt-3">Submit request</button>
                        </form>
                    </div>
                <?php else: ?>
                    <p class="mb-0 text-muted">Use the navigation to manage users, reports, teams, and requests.</p>
                <?php endif; ?>
            </div>
        </div>
    </div>
    <div class="col-lg-7">
        <div class="card border-0 shadow-sm h-100">
            <div class="card-body p-4">
                <div class="d-flex justify-content-between align-items-center mb-3">
                    <h2 class="h4 mb-0"><?= $authUser['role'] === 'user' ? 'Current pay period punches' : 'Currently punched in users' ?></h2>
                    <?php if ($authUser['role'] === 'user'): ?>
                        <a href="/index.php?page=pay-periods" class="btn btn-sm btn-outline-dark">Previous pay periods</a>
                    <?php elseif (in_array($authUser['role'], ['admin', 'manager'], true)): ?>
                        <a href="/index.php?page=reports" class="btn btn-sm btn-outline-dark">View reports</a>
                    <?php endif; ?>
                </div>
                <?php if ($authUser['role'] === 'user'): ?>
                    <div class="table-responsive">
                        <table class="table align-middle">
                            <thead>
                            <tr>
                                <th>Team</th>
                                <th>Punch In</th>
                                <th>Punch Out</th>
                                <th>Meal Break</th>
                                <th class="text-end">Hours</th>
                            </tr>
                            </thead>
                            <tbody>
                            <?php foreach ($payPeriodRows as $row): ?>
                                <tr>
                                    <td><?= e($row['team_name'] ?: 'Unassigned') ?></td>
                                    <td>
                                        <?= $row['in_punch'] ? e(format_datetime($row['in_punch']['punched_at'])) : '-' ?>
                                    </td>
                                    <td>
                                        <?= $row['out_punch'] ? e(format_datetime($row['out_punch']['punched_at'])) : '-' ?>
                                    </td>
                                    <td><?= e($row['meal_break_display']) ?></td>
                                    <td class="text-end"><?= e($row['hours_display']) ?></td>
                                </tr>
                            <?php endforeach; ?>
                            <?php if (!$payPeriodRows): ?>
                                <tr><td colspan="5" class="text-muted">No punches in this pay period.</td></tr>
                            <?php endif; ?>
                            </tbody>
                            <?php if ($payPeriodRows): ?>
                                <tfoot>
                                <tr>
                                    <th colspan="4" class="text-end">Total</th>
                                    <th class="text-end"><?= number_format($payPeriodTotalHours, 2) ?></th>
                                </tr>
                                </tfoot>
                            <?php endif; ?>
                        </table>
                    </div>
                <?php else: ?>
                    <div class="table-responsive">
                        <table class="table align-middle">
                            <thead>
                            <tr>
                                <th>Employee</th>
                                <th>Team</th>
                                <th>Punched in at</th>
                                <th></th>
                            </tr>
                            </thead>
                            <tbody>
                            <?php foreach ($currentlyPunchedIn as $entry): ?>
                                <tr>
                                    <td>
                                        <div><?= e($entry['full_name']) ?></div>
                                        <div class="small text-muted"><?= e($entry['email']) ?></div>
                                    </td>
                                    <td><?= e($entry['team_name'] ?: 'Unassigned') ?></td>
                                    <td><?= e(format_datetime($entry['punched_at'])) ?></td>
                                    <td class="text-end">
                                        <a class="btn btn-sm btn-outline-dark" href="/index.php?page=punches&user_id=<?= (int) $entry['user_id'] ?>">Manage punches</a>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                            <?php if (!$currentlyPunchedIn): ?>
                                <tr><td colspan="4" class="text-muted">No users are currently punched in.</td></tr>
                            <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>
