<?php
$editingTeam = $editingTeam ?? null;
$editingTeamManagerIds = $editingTeamManagerIds ?? [];
?>
<div class="row g-4">
    <div class="col-lg-4">
        <div class="card border-0 shadow-sm">
            <div class="card-body p-4">
                <h1 class="h4 mb-3"><?= $editingTeam ? 'Edit team' : 'Add team' ?></h1>
                <form method="post" action="/?action=save-tenant-team">
                    <input type="hidden" name="team_id" value="<?= (int) ($editingTeam['id'] ?? 0) ?>">
                    <div class="mb-3">
                        <label class="form-label">Team name</label>
                        <input type="text" name="name" class="form-control" value="<?= e($editingTeam['name'] ?? '') ?>" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Description</label>
                        <textarea name="description" class="form-control" rows="3"><?= e($editingTeam['description'] ?? '') ?></textarea>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Hours rounding</label>
                        <select name="hours_rounding" class="form-select">
                            <option value="none" <?= ($editingTeam['hours_rounding'] ?? 'none') === 'none' ? 'selected' : '' ?>>No rounding</option>
                            <option value="tenth" <?= ($editingTeam['hours_rounding'] ?? 'none') === 'tenth' ? 'selected' : '' ?>>Tenths of an hour</option>
                            <option value="quarter" <?= ($editingTeam['hours_rounding'] ?? 'none') === 'quarter' ? 'selected' : '' ?>>Quarter hours</option>
                            <option value="half" <?= ($editingTeam['hours_rounding'] ?? 'none') === 'half' ? 'selected' : '' ?>>Half hours</option>
                        </select>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Overtime rule</label>
                        <select name="overtime_mode" class="form-select">
                            <option value="weekly" <?= ($editingTeam['overtime_mode'] ?? 'weekly') === 'weekly' ? 'selected' : '' ?>>Over weekly hours</option>
                            <option value="daily" <?= ($editingTeam['overtime_mode'] ?? 'weekly') === 'daily' ? 'selected' : '' ?>>Over daily hours</option>
                        </select>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Overtime starts after this many hours</label>
                        <input type="number" step="0.25" min="0" name="overtime_threshold_hours" class="form-control" value="<?= e(isset($editingTeam['overtime_threshold_hours']) ? number_format((float) $editingTeam['overtime_threshold_hours'], 2, '.', '') : '40.00') ?>" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Automatic meal break deduction (hours)</label>
                        <input type="number" step="0.25" min="0" name="meal_break_deduct_hours" class="form-control" value="<?= e(isset($editingTeam['meal_break_deduct_hours']) ? number_format((float) $editingTeam['meal_break_deduct_hours'], 2, '.', '') : '0.50') ?>">
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Apply meal break when shift is longer than (hours)</label>
                        <input type="number" step="0.25" min="0" name="meal_break_trigger_hours" class="form-control" value="<?= e(isset($editingTeam['meal_break_trigger_hours']) ? number_format((float) $editingTeam['meal_break_trigger_hours'], 2, '.', '') : '5.00') ?>">
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Team managers</label>
                        <select name="manager_ids[]" class="form-select" data-searchable multiple>
                            <?php foreach ($managers as $manager): ?>
                                <option value="<?= (int) $manager['id'] ?>" <?= in_array((int) $manager['id'], $editingTeamManagerIds, true) ? 'selected' : '' ?>>
                                    <?= e($manager['full_name']) ?> (<?= e(tenant_user_role_label((string) $manager['role'])) ?>)
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="d-flex gap-2">
                        <button class="btn btn-dark"><?= $editingTeam ? 'Update team' : 'Save team' ?></button>
                        <?php if ($editingTeam): ?>
                            <a class="btn btn-outline-secondary" href="/?page=teams">Cancel</a>
                        <?php endif; ?>
                    </div>
                </form>

                <?php if ($editingTeam): ?>
                    <hr>
                    <h2 class="h6 text-danger">Delete team</h2>
                    <form method="post" action="/?action=delete-tenant-team" onsubmit="return confirm('Delete this team? This cannot be undone for teams without timecard history.');">
                        <input type="hidden" name="team_id" value="<?= (int) $editingTeam['id'] ?>">
                        <button class="btn btn-outline-danger">Delete team</button>
                    </form>
                <?php endif; ?>
            </div>
        </div>
    </div>
    <div class="col-lg-8">
        <div class="card border-0 shadow-sm">
            <div class="card-body p-4">
                <div class="table-responsive">
                    <table class="table align-middle">
                        <thead>
                        <tr>
                            <th>Team</th>
                            <th>Description</th>
                            <th>Overtime</th>
                            <th>Managers</th>
                            <th></th>
                        </tr>
                        </thead>
                        <tbody>
                        <?php foreach ($teams as $team): ?>
                            <tr>
                                <td><?= e($team['name']) ?></td>
                                <td><?= e($team['description']) ?></td>
                                <td><?= e($team['overtime_mode'] === 'daily' ? 'Daily' : 'Weekly') ?> over <?= number_format((float) $team['overtime_threshold_hours'], 2) ?> hrs</td>
                                <td><?= e($team['managers'] ?: 'None assigned') ?></td>
                                <td class="text-end">
                                    <a class="btn btn-outline-dark btn-sm" href="/?page=teams&team_id=<?= (int) $team['id'] ?>">Edit</a>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        <?php if (!$teams): ?>
                            <tr><td colspan="5" class="text-muted">No teams created yet.</td></tr>
                        <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</div>
