<div class="card border-0 shadow-sm">
    <div class="card-body p-4">
        <div class="d-flex justify-content-between align-items-center mb-4">
            <div>
                <h1 class="h3 mb-1">Payroll report</h1>
                <div class="text-muted">Export-ready totals for payroll review.</div>
            </div>
        </div>
        <form method="get" action="/index.php" class="row g-3 mb-4">
            <input type="hidden" name="page" value="reports">
            <div class="col-md-4">
                <label class="form-label">Pay period</label>
                <select name="period_start" class="form-select">
                    <?php foreach ($periodOptions as $periodOption): ?>
                        <?php $periodStart = $periodOption['start']->format('Y-m-d H:i:s'); ?>
                        <option value="<?= e($periodStart) ?>" <?= $selectedPeriod && $selectedPeriod['start']->format('Y-m-d H:i:s') === $periodStart ? 'selected' : '' ?>>
                            <?= e($periodOption['start']->format('M j, Y g:i A')) ?> to <?= e($periodOption['end']->format('M j, Y g:i A')) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-4">
                <label class="form-label">Team</label>
                <select name="team_id" class="form-select">
                    <option value="">All available teams</option>
                    <?php foreach ($teams as $team): ?>
                        <option value="<?= (int) $team['id'] ?>" <?= $selectedTeamId === (int) $team['id'] ? 'selected' : '' ?>><?= e($team['name']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-4">
                <label class="form-label d-block">Options</label>
                <div class="form-check">
                    <input type="hidden" name="include_details" value="0">
                    <input class="form-check-input" type="checkbox" name="include_details" value="1" id="include-details" <?= $includeDetails ? 'checked' : '' ?>>
                    <label class="form-check-label" for="include-details">Include individual punches</label>
                </div>
                <div class="form-check">
                    <input class="form-check-input" type="checkbox" name="include_ip" value="1" id="include-ip" <?= $includeIp ? 'checked' : '' ?>>
                    <label class="form-check-label" for="include-ip">Include punch IP addresses</label>
                </div>
            </div>
            <div class="col-12">
                <button class="btn btn-dark">Run report</button>
            </div>
        </form>
        <?php if ($selectedPeriod): ?>
            <div class="d-flex justify-content-between align-items-center mb-3 gap-3 flex-wrap">
                <div class="text-muted">
                    Showing punches from <?= e($selectedPeriod['start']->format('M j, Y g:i A')) ?> to <?= e($selectedPeriod['end']->format('M j, Y g:i A')) ?>
                </div>
                <div class="d-flex gap-2">
                    <a class="btn btn-outline-dark btn-sm" href="/index.php?action=export-report&amp;format=csv&amp;period_start=<?= urlencode($selectedPeriod['start']->format('Y-m-d H:i:s')) ?><?= $selectedTeamId ? '&amp;team_id=' . (int) $selectedTeamId : '' ?><?= $includeDetails ? '&amp;include_details=1' : '&amp;include_details=0' ?><?= $includeIp ? '&amp;include_ip=1' : '' ?>">Export CSV</a>
                    <a class="btn btn-dark btn-sm" href="/index.php?action=export-report&amp;format=pdf&amp;period_start=<?= urlencode($selectedPeriod['start']->format('Y-m-d H:i:s')) ?><?= $selectedTeamId ? '&amp;team_id=' . (int) $selectedTeamId : '' ?><?= $includeDetails ? '&amp;include_details=1' : '&amp;include_details=0' ?><?= $includeIp ? '&amp;include_ip=1' : '' ?>">Export PDF</a>
                </div>
            </div>
        <?php endif; ?>
        <div class="table-responsive">
            <table class="table align-middle">
                <thead>
                <tr>
                    <th>Employee</th>
                    <th>Team</th>
                    <th class="text-end">Regular Hours</th>
                    <th class="text-end">Overtime Hours</th>
                    <th class="text-end">Total Hours</th>
                </tr>
                </thead>
                <tbody>
                <?php foreach ($report as $row): ?>
                    <?php $reportRowId = 'report-user-' . (int) $row['user_id'] . '-team-' . (int) ($row['team_id'] ?? 0); ?>
                    <tr<?= $includeDetails ? ' data-bs-toggle="collapse" data-bs-target="#' . $reportRowId . '" aria-expanded="false" style="cursor: pointer;" data-report-toggle="#' . $reportRowId . '"' : '' ?>>
                        <td>
                            <?php if ($includeDetails): ?>
                                <i class="bi bi-caret-right-fill me-2 text-muted" data-report-caret></i>
                            <?php endif; ?>
                            <?= e($row['full_name']) ?>
                        </td>
                        <td><?= e($row['team_name']) ?></td>
                        <td class="text-end"><?= number_format($row['regular_hours'], 2) ?></td>
                        <td class="text-end"><?= number_format($row['overtime_hours'], 2) ?></td>
                        <td class="text-end"><?= number_format($row['total_hours'], 2) ?></td>
                    </tr>
                    <?php if ($includeDetails): ?>
                        <tr class="collapse" id="<?= e($reportRowId) ?>">
                            <td colspan="5" class="bg-light">
                                <div class="small fw-semibold text-muted mb-2">Punches in this pay period</div>
                                <div class="table-responsive">
                                    <table class="table table-sm mb-0">
                                        <thead>
                                        <tr>
                                            <th>Time</th>
                                            <th>Type</th>
                                            <th>Meal Break</th>
                                            <?php if ($includeIp): ?><th>Source IP</th><?php endif; ?>
                                        </tr>
                                        </thead>
                                        <tbody>
                                        <?php foreach ($row['entries'] as $entry): ?>
                                            <tr>
                                                <td><?= e(format_datetime($entry['punched_at'])) ?></td>
                                                <td><?= e(strtoupper($entry['type'])) ?></td>
                                                <td><?= e($entry['meal_break_display'] ?? '-') ?></td>
                                                <?php if ($includeIp): ?><td><?= e($entry['source_ip'] ?: '—') ?></td><?php endif; ?>
                                            </tr>
                                        <?php endforeach; ?>
                                        </tbody>
                                    </table>
                                </div>
                            </td>
                        </tr>
                    <?php endif; ?>
                <?php endforeach; ?>
                <?php if (!$report): ?>
                    <tr><td colspan="5" class="text-muted">No punches in this period.</td></tr>
                <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>
<?php if ($includeDetails): ?>
    <script>
    document.querySelectorAll('[data-report-toggle]').forEach((row) => {
        const target = document.querySelector(row.getAttribute('data-report-toggle'));
        const caret = row.querySelector('[data-report-caret]');
        if (!target || !caret) {
            return;
        }

        const syncCaret = (expanded) => {
            caret.classList.toggle('bi-caret-right-fill', !expanded);
            caret.classList.toggle('bi-caret-down-fill', expanded);
            row.setAttribute('aria-expanded', expanded ? 'true' : 'false');
        };

        target.addEventListener('show.bs.collapse', () => syncCaret(true));
        target.addEventListener('hide.bs.collapse', () => syncCaret(false));
        syncCaret(target.classList.contains('show'));
    });
    </script>
<?php endif; ?>
