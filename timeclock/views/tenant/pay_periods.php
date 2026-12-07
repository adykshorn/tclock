<div class="d-flex justify-content-between align-items-center mb-4">
    <div>
        <h1 class="h3 mb-1">Previous Pay Periods</h1>
        <div class="text-muted">Review your punches for the current or completed pay periods.</div>
    </div>
    <a class="btn btn-outline-dark" href="/">Back to dashboard</a>
</div>

<div class="row g-4">
    <div class="col-lg-4">
        <div class="card border-0 shadow-sm">
            <div class="card-body p-4">
                <?php if (!$currentPeriodOption && !$completedPeriodOptions): ?>
                    <div class="text-muted">No pay periods with punches found.</div>
                <?php else: ?>
                    <?php if ($currentPeriodOption): ?>
                        <h2 class="h5 mb-3">Current pay period</h2>
                        <div class="list-group mb-4">
                            <a class="list-group-item list-group-item-action <?= $selectedPeriod && $selectedPeriod['start']->format('Y-m-d H:i:s') === $currentPeriodOption['start']->format('Y-m-d H:i:s') ? 'active' : '' ?>"
                               href="/?page=pay-periods&period_start=<?= urlencode($currentPeriodOption['start']->format('Y-m-d H:i:s')) ?>">
                                <?= e(format_datetime_object($currentPeriodOption['start'])) ?><br>
                                <small><?= e(format_datetime_object($currentPeriodOption['end'])) ?></small>
                            </a>
                        </div>
                    <?php endif; ?>

                    <h2 class="h5 mb-3">Completed periods</h2>
                    <?php if (!$completedPeriodOptions): ?>
                        <div class="text-muted">No completed pay periods with punches found.</div>
                    <?php else: ?>
                    <div class="list-group">
                        <?php foreach ($completedPeriodOptions as $periodOption): ?>
                            <a class="list-group-item list-group-item-action <?= $selectedPeriod && $selectedPeriod['start']->format('Y-m-d H:i:s') === $periodOption['start']->format('Y-m-d H:i:s') ? 'active' : '' ?>"
                               href="/?page=pay-periods&period_start=<?= urlencode($periodOption['start']->format('Y-m-d H:i:s')) ?>">
                                <?= e(format_datetime_object($periodOption['start'])) ?><br>
                                <small><?= e(format_datetime_object($periodOption['end'])) ?></small>
                            </a>
                        <?php endforeach; ?>
                    </div>
                    <?php endif; ?>
                <?php endif; ?>
            </div>
        </div>
    </div>
    <div class="col-lg-8">
        <div class="card border-0 shadow-sm">
            <div class="card-body p-4">
                <?php if (!$selectedPeriod): ?>
                    <div class="text-muted">Choose a pay period to review punches.</div>
                <?php else: ?>
                    <h2 class="h5 mb-3"><?= e($selectedPeriod['label']) ?> Period</h2>
                    <?php if (!empty($canSelfManagePunches) && !empty($selectedPeriodIsCurrent)): ?>
                        <?php $punchFormId = $editPunch ? 'edit-punch-form' : 'add-missing-punch-form'; ?>
                        <?php if (!$editPunch): ?>
                            <div class="mb-3">
                                <button class="btn btn-outline-dark" type="button" data-bs-toggle="collapse" data-bs-target="#<?= e($punchFormId) ?>" aria-expanded="false" aria-controls="<?= e($punchFormId) ?>">
                                    Add Punch
                                </button>
                            </div>
                        <?php endif; ?>
                        <div class="<?= $editPunch ? '' : 'collapse ' ?>" id="<?= e($punchFormId) ?>">
                            <div class="border rounded p-3 mb-4">
                            <h3 class="h6 mb-3"><?= $editPunch ? 'Edit punch' : 'Add missing punch' ?></h3>
                            <form method="post" action="/?action=<?= $editPunch ? 'self-managed-save-punch' : 'self-managed-add-punch' ?>">
                                <?php if ($editPunch): ?>
                                    <input type="hidden" name="punch_id" value="<?= (int) $editPunch['id'] ?>">
                                <?php endif; ?>
                                <div class="row g-3">
                                    <div class="col-sm-4">
                                        <label class="form-label">Type</label>
                                        <select name="type" class="form-select" required>
                                            <?php foreach (['in' => 'Punch In', 'out' => 'Punch Out'] as $typeValue => $typeLabel): ?>
                                                <option value="<?= e($typeValue) ?>" <?= ($editPunch['type'] ?? 'in') === $typeValue ? 'selected' : '' ?>>
                                                    <?= e($typeLabel) ?>
                                                </option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>
                                    <div class="col-sm-8">
                                        <label class="form-label">When</label>
                                        <input
                                            type="datetime-local"
                                            name="punched_at"
                                            class="form-control"
                                            value="<?= e($editPunch ? (new DateTimeImmutable((string) $editPunch['punched_at']))->format('Y-m-d\TH:i') : '') ?>"
                                            required
                                        >
                                    </div>
                                    <?php if (count($userTeams ?? []) === 1): ?>
                                        <input type="hidden" name="team_id" value="<?= (int) $userTeams[0]['id'] ?>">
                                    <?php elseif (count($userTeams ?? []) > 1): ?>
                                        <div class="col-12">
                                            <label class="form-label">Team</label>
                                            <select name="team_id" class="form-select" required>
                                                <option value="">Select team</option>
                                                <?php foreach ($userTeams as $team): ?>
                                                    <option value="<?= (int) $team['id'] ?>" <?= (int) ($editPunch['tenant_team_id'] ?? 0) === (int) $team['id'] ? 'selected' : '' ?>>
                                                        <?= e($team['name']) ?>
                                                    </option>
                                                <?php endforeach; ?>
                                            </select>
                                        </div>
                                    <?php else: ?>
                                        <div class="col-12">
                                            <div class="alert alert-warning mb-0">You are not assigned to a team yet.</div>
                                        </div>
                                    <?php endif; ?>
                                    <div class="col-12">
                                        <label class="form-label">Note</label>
                                        <textarea name="note" class="form-control" rows="2"><?= e($editPunch['note'] ?? '') ?></textarea>
                                    </div>
                                </div>
                                <div class="d-flex gap-2 mt-3">
                                    <button class="btn btn-dark" <?= empty($userTeams) ? 'disabled' : '' ?>><?= $editPunch ? 'Save punch' : 'Add punch' ?></button>
                                    <?php if ($editPunch): ?>
                                        <a class="btn btn-outline-dark" href="/?page=pay-periods&period_start=<?= urlencode($selectedPeriod['start']->format('Y-m-d H:i:s')) ?>">Cancel</a>
                                    <?php endif; ?>
                                </div>
                            </form>
                            </div>
                        </div>
                    <?php endif; ?>
                    <div class="table-responsive">
                        <table class="table align-middle">
                            <thead>
                            <tr>
                                <th>Time</th>
                                <th>Team</th>
                                <th>Type</th>
                                <?php if (!empty($canSelfManagePunches) && !empty($selectedPeriodIsCurrent)): ?>
                                    <th></th>
                                <?php endif; ?>
                            </tr>
                            </thead>
                            <tbody>
                            <?php foreach ($periodPunches as $punch): ?>
                                <tr>
                                    <td><?= e(format_datetime($punch['punched_at'])) ?></td>
                                    <td><?= e($punch['team_name'] ?: 'Unassigned') ?></td>
                                    <td><?= e(strtoupper($punch['type'])) ?></td>
                                    <?php if (!empty($canSelfManagePunches) && !empty($selectedPeriodIsCurrent)): ?>
                                        <td class="text-end">
                                            <a class="btn btn-sm btn-outline-dark" href="/?page=pay-periods&period_start=<?= urlencode($selectedPeriod['start']->format('Y-m-d H:i:s')) ?>&edit_punch=<?= (int) $punch['id'] ?>">Edit</a>
                                        </td>
                                    <?php endif; ?>
                                </tr>
                            <?php endforeach; ?>
                            <?php if (!$periodPunches): ?>
                                <tr><td colspan="<?= !empty($canSelfManagePunches) && !empty($selectedPeriodIsCurrent) ? 4 : 3 ?>" class="text-muted">No punches in this pay period.</td></tr>
                            <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>
