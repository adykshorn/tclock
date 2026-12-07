<div class="d-flex justify-content-between align-items-center mb-4">
    <div>
        <h1 class="h3 mb-1">Punch Management</h1>
        <div class="text-muted">Administrators and managers can review a user's punches and make corrections here.</div>
    </div>
</div>

<div class="row g-4">
    <div class="col-lg-4">
        <div class="card border-0 shadow-sm">
            <div class="card-body p-4">
                <h2 class="h5 mb-3">Load punch history</h2>
                <form method="get" action="/index.php" class="row g-3">
                    <input type="hidden" name="page" value="punches">
                    <div class="col-12">
                        <label class="form-label">Employee</label>
                        <select name="user_id" class="form-select" data-searchable required>
                            <option value="">Select user</option>
                            <?php foreach ($users as $row): ?>
                                <option value="<?= (int) $row['id'] ?>" <?= $selectedUser && (int) $selectedUser['id'] === (int) $row['id'] ? 'selected' : '' ?>><?= e($row['full_name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label">Start</label>
                        <input type="datetime-local" name="start" class="form-control" value="<?= e($startInput) ?>" required>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label">End</label>
                        <input type="datetime-local" name="end" class="form-control" value="<?= e($endInput) ?>" required>
                    </div>
                    <div class="col-12">
                        <button class="btn btn-dark">Load punches</button>
                    </div>
                </form>

                <hr>
                <h2 class="h5 mb-3">Add manual punch</h2>
                <form method="post" action="/index.php?action=add-punch" class="row g-3">
                    <input type="hidden" name="return_page" value="punches">
                    <input type="hidden" name="return_user_id" value="<?= (int) ($selectedUser['id'] ?? 0) ?>">
                    <input type="hidden" name="return_start" value="<?= e($startInput) ?>">
                    <input type="hidden" name="return_end" value="<?= e($endInput) ?>">
                    <div class="col-12">
                        <label class="form-label">Employee</label>
                        <select name="user_id" class="form-select" data-searchable required>
                            <option value="">Select user</option>
                            <?php foreach ($users as $row): ?>
                                <option value="<?= (int) $row['id'] ?>" <?= $selectedUser && (int) $selectedUser['id'] === (int) $row['id'] ? 'selected' : '' ?>><?= e($row['full_name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label">Team</label>
                        <select name="team_id" class="form-select" required>
                            <?php foreach ($selectedUserTeams as $team): ?>
                                <option value="<?= (int) $team['id'] ?>"><?= e($team['name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label">Type</label>
                        <select name="type" class="form-select">
                            <option value="in">Punch In</option>
                            <option value="out">Punch Out</option>
                        </select>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label">Time</label>
                        <input type="datetime-local" name="punched_at" class="form-control" value="<?= e($selectedUser ? $endInput : '') ?>" required>
                    </div>
                    <div class="col-12">
                        <label class="form-label">Audit note</label>
                        <textarea name="note" class="form-control" rows="2" placeholder="Why this punch was added" required></textarea>
                    </div>
                    <div class="col-12 form-check">
                        <input type="checkbox" name="override" class="form-check-input" id="override-punch-management">
                        <label for="override-punch-management" class="form-check-label">Allow if user is already in the same state</label>
                    </div>
                    <div class="col-12">
                        <button class="btn btn-dark">Add punch</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
    <div class="col-lg-8">
        <div class="card border-0 shadow-sm">
            <div class="card-body p-4">
                <?php if (!$selectedUser): ?>
                    <div class="text-muted">Choose a user and date range to review punches.</div>
                <?php else: ?>
                    <div class="d-flex justify-content-between align-items-start mb-3">
                        <div>
                            <h2 class="h4 mb-1"><?= e($selectedUser['full_name']) ?></h2>
                            <div class="text-muted"><?= e($selectedUser['email']) ?><?= $selectedUser['teams'] ? ' · ' . e($selectedUser['teams']) : '' ?></div>
                        </div>
                        <span class="badge text-bg-dark"><?= count($punches) ?> punches</span>
                    </div>
                    <div class="table-responsive">
                        <table class="table align-middle">
                            <thead>
                            <tr>
                                <th>Time</th>
                                <th>Team</th>
                                <th>Type</th>
                                <th class="text-center">Meal Break</th>
                                <th>Note</th>
                                <th>Audit</th>
                                <th></th>
                            </tr>
                            </thead>
                            <tbody>
                            <?php foreach ($punches as $punch): ?>
                                <?php $mealBreak = $punchMealBreaks[(int) $punch['id']] ?? null; ?>
                                <tr class="<?= $punch['is_deleted'] ? 'deleted-row' : '' ?>">
                                    <td><?= e(format_datetime($punch['punched_at'])) ?></td>
                                    <td><?= e($punch['team_name'] ?: 'Unassigned') ?></td>
                                    <td><span class="badge text-bg-<?= $punch['type'] === 'in' ? 'success' : 'secondary' ?>"><?= e(strtoupper($punch['type'])) ?></span></td>
                                    <td class="text-center">
                                        <?php if ($punch['type'] === 'out' && $mealBreak): ?>
                                            <div><?= e($mealBreak['display']) ?></div>
                                            <?php if ($mealBreak['eligible']): ?>
                                                <form method="post" action="/index.php?action=toggle-meal-break" class="mt-2">
                                                    <input type="hidden" name="punch_id" value="<?= (int) $punch['id'] ?>">
                                                    <input type="hidden" name="waive" value="<?= $mealBreak['applied'] ? '1' : '0' ?>">
                                                    <input type="hidden" name="return_page" value="punches">
                                                    <input type="hidden" name="return_user_id" value="<?= (int) $selectedUser['id'] ?>">
                                                    <input type="hidden" name="return_start" value="<?= e($startInput) ?>">
                                                    <input type="hidden" name="return_end" value="<?= e($endInput) ?>">
                                                    <button class="btn btn-sm btn-outline-dark"><?= $mealBreak['applied'] ? 'Remove' : 'Apply' ?></button>
                                                </form>
                                            <?php endif; ?>
                                        <?php else: ?>
                                            -
                                        <?php endif; ?>
                                    </td>
                                    <td><?= e($punch['note']) ?></td>
                                    <td class="small"><?= e($punch['audit_note']) ?></td>
                                    <td class="text-end">
                                        <a class="btn btn-sm btn-outline-dark" href="/index.php?page=punches&user_id=<?= (int) $selectedUser['id'] ?>&start=<?= urlencode($startInput) ?>&end=<?= urlencode($endInput) ?>&edit_punch=<?= (int) $punch['id'] ?>">Edit</a>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                            <?php if (!$punches): ?>
                                <tr><td colspan="7" class="text-muted">No punches found for this period.</td></tr>
                            <?php endif; ?>
                            </tbody>
                        </table>
                    </div>

                    <?php if ($editPunch): ?>
                        <hr>
                        <h2 class="h5 mb-3">Edit punch</h2>
                        <form method="post" action="/index.php?action=save-punch" class="row g-3">
                            <input type="hidden" name="punch_id" value="<?= (int) $editPunch['id'] ?>">
                            <input type="hidden" name="return_page" value="punches">
                            <input type="hidden" name="return_user_id" value="<?= (int) $selectedUser['id'] ?>">
                            <input type="hidden" name="return_start" value="<?= e($startInput) ?>">
                            <input type="hidden" name="return_end" value="<?= e($endInput) ?>">
                            <div class="col-md-4">
                                <label class="form-label">Team</label>
                                <select name="team_id" class="form-select" required>
                                    <?php foreach ($selectedUserTeams as $team): ?>
                                        <option value="<?= (int) $team['id'] ?>" <?= (int) ($editPunch['team_id'] ?? 0) === (int) $team['id'] ? 'selected' : '' ?>><?= e($team['name']) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="col-md-4">
                                <label class="form-label">Type</label>
                                <select name="type" class="form-select">
                                    <option value="in" <?= $editPunch['type'] === 'in' ? 'selected' : '' ?>>Punch In</option>
                                    <option value="out" <?= $editPunch['type'] === 'out' ? 'selected' : '' ?>>Punch Out</option>
                                </select>
                            </div>
                            <div class="col-md-4">
                                <label class="form-label">Time</label>
                                <input type="datetime-local" name="punched_at" class="form-control" value="<?= e((new DateTimeImmutable($editPunch['punched_at']))->format('Y-m-d\TH:i')) ?>" required>
                            </div>
                            <div class="col-12">
                                <label class="form-label">Audit note</label>
                                <textarea name="note" class="form-control" rows="2" required><?= e($editPunch['note']) ?></textarea>
                            </div>
                            <div class="col-12">
                                <button class="btn btn-dark">Save changes</button>
                            </div>
                        </form>
                        <form method="post" action="/index.php?action=delete-punch" class="mt-3">
                            <input type="hidden" name="punch_id" value="<?= (int) $editPunch['id'] ?>">
                            <input type="hidden" name="return_page" value="punches">
                            <input type="hidden" name="return_user_id" value="<?= (int) $selectedUser['id'] ?>">
                            <input type="hidden" name="return_start" value="<?= e($startInput) ?>">
                            <input type="hidden" name="return_end" value="<?= e($endInput) ?>">
                            <div class="input-group">
                                <input type="text" name="note" class="form-control" placeholder="Reason for deletion" required>
                                <button class="btn btn-outline-danger">Delete punch</button>
                            </div>
                        </form>
                    <?php endif; ?>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>
