<div class="row g-4">
    <div class="col-lg-4">
        <div class="card border-0 shadow-sm">
            <div class="card-body p-4">
                <h2 class="h5 mb-3">Load punch history</h2>
                <form method="get" action="/" class="row g-3">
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
                    <div class="col-12"><button class="btn btn-dark">Load punches</button></div>
                </form>

                <hr>
                <h2 class="h5 mb-3">Add manual punch</h2>
                <form method="post" action="/?action=add-manual-punch" class="row g-3">
                    <div class="col-12">
                        <label class="form-label">Employee</label>
                        <select name="user_id" class="form-select" data-searchable data-manual-punch-user required>
                            <option value="">Select user</option>
                            <?php foreach ($users as $row): ?>
                                <option value="<?= (int) $row['id'] ?>" <?= $selectedUser && (int) $selectedUser['id'] === (int) $row['id'] ? 'selected' : '' ?>><?= e($row['full_name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-4" data-manual-punch-team-field hidden>
                        <label class="form-label">Team</label>
                        <select name="team_id" class="form-select" data-manual-punch-team-select>
                        </select>
                    </div>
                    <input type="hidden" name="team_id" value="" data-manual-punch-team-hidden>
                    <div class="col-md-4" data-manual-punch-team-summary hidden>
                        <label class="form-label">Team</label>
                        <div class="form-control bg-light" data-manual-punch-team-name></div>
                    </div>
                    <div class="col-12 text-danger small" data-manual-punch-team-warning hidden>
                        The selected employee is not assigned to any available team.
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
                        <input type="datetime-local" name="punched_at" class="form-control" value="<?= e($manualPunchInput ?? '') ?>" required>
                    </div>
                    <div class="col-12">
                        <label class="form-label">Audit note</label>
                        <textarea name="note" class="form-control" rows="2" placeholder="Why this punch was added"></textarea>
                    </div>
                    <div class="col-12"><button class="btn btn-dark">Add punch</button></div>
                </form>

                <hr>
                <h2 class="h5 mb-3">Add paid time off</h2>
                <form method="post" action="/?action=add-manual-paid-time-off" class="row g-3">
                    <div class="col-12">
                        <label class="form-label">Employee</label>
                        <select name="user_id" class="form-select" data-searchable data-manual-pto-user required>
                            <option value="">Select user</option>
                            <?php foreach ($users as $row): ?>
                                <option value="<?= (int) $row['id'] ?>" <?= $selectedUser && (int) $selectedUser['id'] === (int) $row['id'] ? 'selected' : '' ?>><?= e($row['full_name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-6" data-manual-pto-team-field hidden>
                        <label class="form-label">Team</label>
                        <select name="team_id" class="form-select" data-manual-pto-team-select></select>
                    </div>
                    <input type="hidden" name="team_id" value="" data-manual-pto-team-hidden>
                    <div class="col-md-6" data-manual-pto-team-summary hidden>
                        <label class="form-label">Team</label>
                        <div class="form-control bg-light" data-manual-pto-team-name></div>
                    </div>
                    <div class="col-12 text-danger small" data-manual-pto-team-warning hidden>
                        The selected employee is not assigned to any available team.
                    </div>
                    <div class="col-md-6">
                        <label class="form-label">Category</label>
                        <select name="category_key" class="form-select" required>
                            <?php foreach ($paidTimeOffCategories as $category): ?>
                                <option value="<?= e($category['key']) ?>"><?= e($category['label']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label">Start date</label>
                        <input type="date" name="start_date" class="form-control" value="<?= e($manualPtoStartInput) ?>" required>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label">End date</label>
                        <input type="date" name="end_date" class="form-control" value="<?= e($manualPtoEndInput) ?>" data-manual-pto-end-input required>
                    </div>
                    <div class="col-12">
                        <input type="hidden" name="partial_day" value="0">
                        <div class="form-check">
                            <input type="checkbox" name="partial_day" value="1" class="form-check-input" id="manual-pto-partial-day" data-manual-pto-partial-toggle>
                            <label class="form-check-label" for="manual-pto-partial-day">Partial day off</label>
                        </div>
                    </div>
                    <div class="col-md-6" data-manual-pto-partial-hours-field hidden>
                        <label class="form-label">Hours for partial day</label>
                        <input type="number" min="0.01" step="0.01" name="partial_day_hours" class="form-control" data-manual-pto-partial-hours-input disabled>
                        <div class="form-text">Use this for a single-day PTO entry with custom hours.</div>
                    </div>
                    <div class="col-12">
                        <label class="form-label">Audit note</label>
                        <textarea name="note" class="form-control" rows="2" placeholder="Why this PTO was added"></textarea>
                    </div>
                    <div class="col-12"><button class="btn btn-dark" <?= !$paidTimeOffCategories ? 'disabled' : '' ?>>Add paid time off</button></div>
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
                            <div class="text-muted">
                                <?php if (!empty($selectedUser['email'])): ?>
                                    <?= e($selectedUser['email']) ?>
                                <?php else: ?>
                                    <code><?= e($selectedUser['username']) ?></code>
                                <?php endif; ?>
                            </div>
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
                                                <form method="post" action="/?action=toggle-tenant-meal-break" class="mt-2">
                                                    <input type="hidden" name="punch_id" value="<?= (int) $punch['id'] ?>">
                                                    <input type="hidden" name="waive" value="<?= $mealBreak['applied'] ? '1' : '0' ?>">
                                                    <input type="hidden" name="user_id" value="<?= (int) $selectedUser['id'] ?>">
                                                    <input type="hidden" name="start" value="<?= e($startInput) ?>">
                                                    <input type="hidden" name="end" value="<?= e($endInput) ?>">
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
                                        <a class="btn btn-sm btn-outline-dark" href="/?page=punches&user_id=<?= (int) $selectedUser['id'] ?>&start=<?= urlencode($startInput) ?>&end=<?= urlencode($endInput) ?>&edit_punch=<?= (int) $punch['id'] ?>">Edit</a>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                            <?php if (!$punches): ?>
                                <tr><td colspan="7" class="text-muted">No punches found for this period.</td></tr>
                            <?php endif; ?>
                            </tbody>
                        </table>
                    </div>

                    <hr>
                    <h2 class="h5 mb-3">Paid time off in this range</h2>
                    <div class="table-responsive">
                        <table class="table align-middle">
                            <thead>
                            <tr>
                                <th>Date</th>
                                <th>Team</th>
                                <th>Category</th>
                                <th class="text-end">Hours</th>
                                <th>Note</th>
                                <th>Audit</th>
                                <th></th>
                            </tr>
                            </thead>
                            <tbody>
                            <?php foreach ($paidTimeOffEntries as $entry): ?>
                                <tr>
                                    <td><?= e(format_datetime((string) $entry['pto_date'], 'M j, Y')) ?></td>
                                    <td><?= e($entry['team_name'] ?: 'Unassigned') ?></td>
                                    <td><?= e(paid_time_off_category_label((string) $entry['category_key'])) ?></td>
                                    <td class="text-end"><?= number_format((float) $entry['hours'], 2) ?></td>
                                    <td><?= e($entry['note']) ?></td>
                                    <td class="small"><?= e($entry['audit_note']) ?></td>
                                    <td class="text-end">
                                        <a class="btn btn-sm btn-outline-dark" href="/?page=punches&user_id=<?= (int) $selectedUser['id'] ?>&start=<?= urlencode($startInput) ?>&end=<?= urlencode($endInput) ?>&edit_pto=<?= (int) $entry['id'] ?>">Edit</a>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                            <?php if (!$paidTimeOffEntries): ?>
                                <tr><td colspan="7" class="text-muted">No paid time off entries found for this period.</td></tr>
                            <?php endif; ?>
                            </tbody>
                        </table>
                    </div>

                    <?php if ($editPaidTimeOffEntry): ?>
                        <hr>
                        <h2 class="h5 mb-3">Edit paid time off</h2>
                        <form method="post" action="/?action=save-tenant-paid-time-off-entry" class="row g-3">
                            <input type="hidden" name="entry_id" value="<?= (int) $editPaidTimeOffEntry['id'] ?>">
                            <input type="hidden" name="user_id" value="<?= (int) $selectedUser['id'] ?>">
                            <input type="hidden" name="start" value="<?= e($startInput) ?>">
                            <input type="hidden" name="end" value="<?= e($endInput) ?>">
                            <div class="col-md-4">
                                <label class="form-label">Date</label>
                                <div class="form-control bg-light"><?= e(format_datetime((string) $editPaidTimeOffEntry['pto_date'], 'M j, Y')) ?></div>
                            </div>
                            <div class="col-md-4">
                                <label class="form-label">Category</label>
                                <div class="form-control bg-light"><?= e(paid_time_off_category_label((string) $editPaidTimeOffEntry['category_key'])) ?></div>
                            </div>
                            <div class="col-md-4">
                                <label class="form-label">Hours</label>
                                <input type="number" min="0.01" step="0.01" name="hours" class="form-control" value="<?= e(number_format((float) $editPaidTimeOffEntry['hours'], 2, '.', '')) ?>" required>
                            </div>
                            <div class="col-12">
                                <label class="form-label">Audit note</label>
                                <textarea name="note" class="form-control" rows="2"><?= e($editPaidTimeOffEntry['note']) ?></textarea>
                            </div>
                            <div class="col-12">
                                <button class="btn btn-dark">Save PTO changes</button>
                            </div>
                        </form>
                        <form method="post" action="/?action=delete-tenant-paid-time-off-entry" class="mt-3">
                            <input type="hidden" name="entry_id" value="<?= (int) $editPaidTimeOffEntry['id'] ?>">
                            <input type="hidden" name="user_id" value="<?= (int) $selectedUser['id'] ?>">
                            <input type="hidden" name="start" value="<?= e($startInput) ?>">
                            <input type="hidden" name="end" value="<?= e($endInput) ?>">
                            <div class="input-group">
                                <input type="text" name="note" class="form-control" placeholder="Reason for deletion" required>
                                <button class="btn btn-outline-danger">Delete PTO entry</button>
                            </div>
                        </form>
                    <?php endif; ?>

                    <?php if ($editPunch): ?>
                        <hr>
                        <h2 class="h5 mb-3">Edit punch</h2>
                        <form method="post" action="/?action=save-tenant-punch" class="row g-3">
                            <input type="hidden" name="punch_id" value="<?= (int) $editPunch['id'] ?>">
                            <input type="hidden" name="user_id" value="<?= (int) $selectedUser['id'] ?>">
                            <input type="hidden" name="start" value="<?= e($startInput) ?>">
                            <input type="hidden" name="end" value="<?= e($endInput) ?>">
                            <div class="col-md-4">
                                <label class="form-label">Team</label>
                                <select name="team_id" class="form-select" required>
                                    <?php foreach ($selectedUserTeams as $team): ?>
                                        <option value="<?= (int) $team['id'] ?>" <?= (int) ($editPunch['tenant_team_id'] ?? 0) === (int) $team['id'] ? 'selected' : '' ?>><?= e($team['name']) ?></option>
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
                                <textarea name="note" class="form-control" rows="2"><?= e($editPunch['note']) ?></textarea>
                            </div>
                            <div class="col-12">
                                <button class="btn btn-dark">Save changes</button>
                            </div>
                        </form>
                        <form method="post" action="/?action=delete-tenant-punch" class="mt-3">
                            <input type="hidden" name="punch_id" value="<?= (int) $editPunch['id'] ?>">
                            <input type="hidden" name="user_id" value="<?= (int) $selectedUser['id'] ?>">
                            <input type="hidden" name="start" value="<?= e($startInput) ?>">
                            <input type="hidden" name="end" value="<?= e($endInput) ?>">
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
<script>
const manualPunchUserTeams = <?= json_encode($manualPunchUserTeams ?? [], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;

const setupManualTeamSelector = ({
    userSelector,
    teamField,
    teamSelect,
    teamHidden,
    teamSummary,
    teamName,
    warning,
    submitButton
}) => {
    if (!userSelector || !teamField || !teamSelect || !teamHidden || !teamSummary || !teamName || !warning || !submitButton) {
        return;
    }

    const syncTeams = () => {
        const selectedUserId = userSelector.value;
        const teams = manualPunchUserTeams[selectedUserId] || [];

        teamField.hidden = true;
        teamSummary.hidden = true;
        warning.hidden = true;
        teamSelect.required = false;
        teamSelect.disabled = true;
        teamSelect.innerHTML = '';
        teamHidden.value = '';
        teamHidden.disabled = true;
        submitButton.disabled = false;

        if (!selectedUserId) {
            return;
        }

        if (teams.length === 0) {
            warning.hidden = false;
            submitButton.disabled = true;
            return;
        }

        if (teams.length === 1) {
            teamSummary.hidden = false;
            teamName.textContent = teams[0].name;
            teamHidden.value = String(teams[0].id);
            teamHidden.disabled = false;
            return;
        }

        teamField.hidden = false;
        teamSelect.required = true;
        teamSelect.disabled = false;

        teams.forEach((team) => {
            const option = document.createElement('option');
            option.value = String(team.id);
            option.textContent = team.name;
            teamSelect.appendChild(option);
        });
    };

    userSelector.addEventListener('change', syncTeams);
    syncTeams();
};

setupManualTeamSelector({
    userSelector: document.querySelector('[data-manual-punch-user]'),
    teamField: document.querySelector('[data-manual-punch-team-field]'),
    teamSelect: document.querySelector('[data-manual-punch-team-select]'),
    teamHidden: document.querySelector('[data-manual-punch-team-hidden]'),
    teamSummary: document.querySelector('[data-manual-punch-team-summary]'),
    teamName: document.querySelector('[data-manual-punch-team-name]'),
    warning: document.querySelector('[data-manual-punch-team-warning]'),
    submitButton: document.querySelector('form[action="/?action=add-manual-punch"] button[type="submit"], form[action="/?action=add-manual-punch"] button')
});

setupManualTeamSelector({
    userSelector: document.querySelector('[data-manual-pto-user]'),
    teamField: document.querySelector('[data-manual-pto-team-field]'),
    teamSelect: document.querySelector('[data-manual-pto-team-select]'),
    teamHidden: document.querySelector('[data-manual-pto-team-hidden]'),
    teamSummary: document.querySelector('[data-manual-pto-team-summary]'),
    teamName: document.querySelector('[data-manual-pto-team-name]'),
    warning: document.querySelector('[data-manual-pto-team-warning]'),
    submitButton: document.querySelector('form[action="/?action=add-manual-paid-time-off"] button[type="submit"], form[action="/?action=add-manual-paid-time-off"] button')
});

const setupManualPtoPartialDay = ({
    toggle,
    startInput,
    endInput,
    hoursField,
    hoursInput
}) => {
    if (!toggle || !startInput || !endInput || !hoursField || !hoursInput) {
        return;
    }

    const syncPartialDay = () => {
        if (toggle.checked) {
            if (!endInput.dataset.fullDayValue) {
                endInput.dataset.fullDayValue = endInput.value;
            }

            endInput.value = startInput.value;
            endInput.disabled = true;
            endInput.classList.add('bg-light');
            hoursField.hidden = false;
            hoursInput.disabled = false;
            hoursInput.required = true;
            return;
        }

        endInput.disabled = false;
        endInput.classList.remove('bg-light');
        if (endInput.dataset.fullDayValue) {
            endInput.value = endInput.dataset.fullDayValue;
        }
        hoursField.hidden = true;
        hoursInput.disabled = true;
        hoursInput.required = false;
    };

    startInput.addEventListener('change', () => {
        if (toggle.checked) {
            endInput.value = startInput.value;
        }
    });

    endInput.addEventListener('change', () => {
        if (!toggle.checked) {
            endInput.dataset.fullDayValue = endInput.value;
        }
    });

    toggle.addEventListener('change', syncPartialDay);
    syncPartialDay();
};

setupManualPtoPartialDay({
    toggle: document.querySelector('[data-manual-pto-partial-toggle]'),
    startInput: document.querySelector('form[action="/?action=add-manual-paid-time-off"] input[name="start_date"]'),
    endInput: document.querySelector('[data-manual-pto-end-input]'),
    hoursField: document.querySelector('[data-manual-pto-partial-hours-field]'),
    hoursInput: document.querySelector('[data-manual-pto-partial-hours-input]')
});
</script>
