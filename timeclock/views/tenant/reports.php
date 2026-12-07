<?php
$payrollSortBy = $payrollSortBy ?? 'employee';
$payrollSortDirection = $payrollSortDirection ?? 'asc';
$ptoSortBy = $ptoSortBy ?? 'employee';
$ptoSortDirection = $ptoSortDirection ?? 'asc';
$payrollBaseQuery = [
    'page' => 'reports',
    'period_start' => $selectedPeriod ? $selectedPeriod['start']->format('Y-m-d H:i:s') : '',
    'include_details' => $includeDetails ? '1' : '0',
    'pto_sort' => $ptoSortBy,
    'pto_direction' => $ptoSortDirection,
];
if ($selectedTeamId) {
    $payrollBaseQuery['team_id'] = (string) (int) $selectedTeamId;
}
if ($includeIp) {
    $payrollBaseQuery['include_ip'] = '1';
}
if (isset($ptoReportYear)) {
    $payrollBaseQuery['pto_year'] = (string) (int) $ptoReportYear;
}
if ($ptoSelectedUserId !== null) {
    $payrollBaseQuery['pto_user_id'] = (string) (int) $ptoSelectedUserId;
}
$payrollSortUrl = static function (string $field) use ($payrollBaseQuery, $payrollSortBy, $payrollSortDirection): string {
    $query = $payrollBaseQuery;
    $query['sort'] = $field;
    $query['direction'] = $payrollSortBy === $field && $payrollSortDirection === 'asc' ? 'desc' : 'asc';
    return '/?' . http_build_query($query, '', '&', PHP_QUERY_RFC3986);
};
$payrollSortIndicator = static function (string $field) use ($payrollSortBy, $payrollSortDirection): string {
    if ($payrollSortBy !== $field) {
        return '';
    }

    return $payrollSortDirection === 'asc'
        ? ' <i class="bi bi-caret-up-fill small" aria-label="sorted ascending"></i>'
        : ' <i class="bi bi-caret-down-fill small" aria-label="sorted descending"></i>';
};
$payrollSortLink = static function (string $field, string $label, string $class = '') use ($payrollSortUrl, $payrollSortIndicator): string {
    $classAttribute = trim('text-reset text-decoration-none ' . $class);
    return '<a class="' . e($classAttribute) . '" href="' . e($payrollSortUrl($field)) . '">' . e($label) . $payrollSortIndicator($field) . '</a>';
};
$payrollExportUrl = static function (string $format) use ($payrollBaseQuery, $payrollSortBy, $payrollSortDirection): string {
    $query = $payrollBaseQuery;
    unset($query['page'], $query['pto_year'], $query['pto_user_id'], $query['pto_sort'], $query['pto_direction']);
    $query['action'] = 'export-tenant-report';
    $query['format'] = $format;
    $query['sort'] = $payrollSortBy;
    $query['direction'] = $payrollSortDirection;
    return '/?' . http_build_query($query, '', '&', PHP_QUERY_RFC3986);
};
$ptoBaseQuery = [
    'page' => 'reports',
    'period_start' => $selectedPeriod ? $selectedPeriod['start']->format('Y-m-d H:i:s') : '',
    'include_details' => $includeDetails ? '1' : '0',
    'pto_year' => (string) (int) $ptoReportYear,
    'sort' => $payrollSortBy,
    'direction' => $payrollSortDirection,
];
if ($selectedTeamId) {
    $ptoBaseQuery['team_id'] = (string) (int) $selectedTeamId;
}
if ($includeIp) {
    $ptoBaseQuery['include_ip'] = '1';
}
if ($ptoSelectedUserId !== null) {
    $ptoBaseQuery['pto_user_id'] = (string) (int) $ptoSelectedUserId;
}
$ptoSortUrl = static function (string $field) use ($ptoBaseQuery, $ptoSortBy, $ptoSortDirection): string {
    $query = $ptoBaseQuery;
    $query['pto_sort'] = $field;
    $query['pto_direction'] = $ptoSortBy === $field && $ptoSortDirection === 'asc' ? 'desc' : 'asc';
    return '/?' . http_build_query($query, '', '&', PHP_QUERY_RFC3986);
};
$ptoSortIndicator = static function (string $field) use ($ptoSortBy, $ptoSortDirection): string {
    if ($ptoSortBy !== $field) {
        return '';
    }

    return $ptoSortDirection === 'asc'
        ? ' <i class="bi bi-caret-up-fill small" aria-label="sorted ascending"></i>'
        : ' <i class="bi bi-caret-down-fill small" aria-label="sorted descending"></i>';
};
$ptoSortLink = static function (string $field, string $label, string $class = '') use ($ptoSortUrl, $ptoSortIndicator): string {
    $classAttribute = trim('text-reset text-decoration-none ' . $class);
    return '<a class="' . e($classAttribute) . '" href="' . e($ptoSortUrl($field)) . '">' . e($label) . $ptoSortIndicator($field) . '</a>';
};
$ptoExportUrl = static function (string $format) use ($ptoBaseQuery, $ptoSortBy, $ptoSortDirection): string {
    $query = $ptoBaseQuery;
    unset($query['page'], $query['period_start'], $query['include_details'], $query['include_ip'], $query['sort'], $query['direction']);
    $query['action'] = 'export-tenant-pto-balance-report';
    $query['format'] = $format;
    $query['pto_sort'] = $ptoSortBy;
    $query['pto_direction'] = $ptoSortDirection;
    return '/?' . http_build_query($query, '', '&', PHP_QUERY_RFC3986);
};
?>
<div class="card border-0 shadow-sm">
    <div class="card-body p-4">
        <div class="d-flex justify-content-between align-items-center mb-4">
            <div>
                <h1 class="h3 mb-1">Payroll report</h1>
                <div class="text-muted">Export-ready totals for payroll review.</div>
            </div>
        </div>
        <form method="get" action="/" class="row g-3 mb-4">
            <input type="hidden" name="page" value="reports">
            <input type="hidden" name="sort" value="<?= e($payrollSortBy) ?>">
            <input type="hidden" name="direction" value="<?= e($payrollSortDirection) ?>">
            <input type="hidden" name="pto_sort" value="<?= e($ptoSortBy) ?>">
            <input type="hidden" name="pto_direction" value="<?= e($ptoSortDirection) ?>">
            <div class="col-md-4">
                <label class="form-label">Pay period</label>
                <select name="period_start" class="form-select">
                    <?php foreach ($periodOptions as $periodOption): ?>
                        <?php $periodStartValue = $periodOption['start']->format('Y-m-d H:i:s'); ?>
                        <option value="<?= e($periodStartValue) ?>" <?= $selectedPeriod && $selectedPeriod['start']->format('Y-m-d H:i:s') === $periodStartValue ? 'selected' : '' ?>>
                            <?= e(format_datetime_object($periodOption['start'])) ?> to <?= e(format_datetime_object($periodOption['end'])) ?>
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
                    Showing punches from <?= e(format_datetime_object($selectedPeriod['start'])) ?> to <?= e(format_datetime_object($selectedPeriod['end'])) ?>
                </div>
                <div class="d-flex gap-2">
                    <a class="btn btn-outline-dark btn-sm" href="<?= e($payrollExportUrl('csv')) ?>">Export CSV</a>
                    <a class="btn btn-dark btn-sm" href="<?= e($payrollExportUrl('pdf')) ?>">Export PDF</a>
                </div>
            </div>
        <?php endif; ?>
        <div class="table-responsive">
            <table class="table align-middle">
                <thead>
                <tr>
                    <th>
                        <?= $payrollSortLink('employee', 'Employee') ?>
                        <div class="small fw-normal"><?= $payrollSortLink('employee_last', 'Last name', 'text-muted') ?></div>
                    </th>
                    <th><?= $payrollSortLink('team', 'Team') ?></th>
                    <th class="text-end"><?= $payrollSortLink('regular_hours', 'Regular') ?></th>
                    <?php foreach ($ptoCategories as $category): ?>
                        <th class="text-end"><?= $payrollSortLink('pto:' . (string) $category['key'], (string) $category['label']) ?></th>
                    <?php endforeach; ?>
                    <th class="text-end"><?= $payrollSortLink('pto_total', 'PTO Total') ?></th>
                    <th class="text-end"><?= $payrollSortLink('total_payable_hours', 'Total Payable') ?></th>
                    <th class="text-end"><?= $payrollSortLink('overtime_hours', 'OT') ?></th>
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
                        <?php foreach ($ptoCategories as $category): ?>
                            <td class="text-end"><?= number_format((float) ($row['paid_time_off_hours'][$category['key']] ?? 0), 2) ?></td>
                        <?php endforeach; ?>
                        <td class="text-end"><?= number_format((float) ($row['paid_time_off_total_hours'] ?? 0), 2) ?></td>
                        <td class="text-end"><?= number_format((float) ($row['total_payable_hours'] ?? 0), 2) ?></td>
                        <td class="text-end"><?= number_format($row['overtime_hours'], 2) ?></td>
                    </tr>
                    <?php if ($includeDetails): ?>
                        <tr class="collapse" id="<?= e($reportRowId) ?>">
                            <td colspan="<?= 6 + count($ptoCategories) ?>" class="bg-light">
                                <div class="small fw-semibold text-muted mb-2">Punches in this pay period</div>
                                <div class="table-responsive">
                                    <table class="table table-sm mb-0">
                                        <thead>
                                        <tr>
                                            <th>Time</th>
                                            <th>Type</th>
                                            <th class="text-end">Shift Hours</th>
                                            <th>Meal Break</th>
                                            <?php if ($includeIp): ?><th>Source IP</th><?php endif; ?>
                                        </tr>
                                        </thead>
                                        <tbody>
                                        <?php foreach ($row['entries'] as $entry): ?>
                                            <tr>
                                                <td><?= e(format_datetime($entry['punched_at'])) ?></td>
                                                <td><?= e(strtoupper($entry['type'])) ?></td>
                                                <td class="text-end"><?= $entry['shift_hours'] !== null ? number_format((float) $entry['shift_hours'], 2) : '—' ?></td>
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
                    <tr><td colspan="<?= 6 + count($ptoCategories) ?>" class="text-muted">No punches in this period.</td></tr>
                <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>
<div class="card border-0 shadow-sm mt-4">
    <div class="card-body p-4">
        <div class="d-flex justify-content-between align-items-center mb-4 flex-wrap gap-2">
            <div>
                <h2 class="h3 mb-1">Paid Time Off Balances</h2>
                <div class="text-muted">Annual balances and usage for users, teams, or the full organization.</div>
            </div>
            <div class="d-flex gap-2">
                <a class="btn btn-outline-dark btn-sm" href="<?= e($ptoExportUrl('csv')) ?>">Export CSV</a>
                <a class="btn btn-dark btn-sm" href="<?= e($ptoExportUrl('pdf')) ?>">Export PDF</a>
            </div>
        </div>
        <form method="get" action="/" class="row g-3 mb-4">
            <input type="hidden" name="page" value="reports">
            <input type="hidden" name="period_start" value="<?= e($selectedPeriod['start']->format('Y-m-d H:i:s')) ?>">
            <input type="hidden" name="include_details" value="<?= $includeDetails ? '1' : '0' ?>">
            <input type="hidden" name="sort" value="<?= e($payrollSortBy) ?>">
            <input type="hidden" name="direction" value="<?= e($payrollSortDirection) ?>">
            <input type="hidden" name="pto_sort" value="<?= e($ptoSortBy) ?>">
            <input type="hidden" name="pto_direction" value="<?= e($ptoSortDirection) ?>">
            <?php if ($includeIp): ?><input type="hidden" name="include_ip" value="1"><?php endif; ?>
            <div class="col-md-4">
                <label class="form-label">Calendar year</label>
                <input type="number" min="2000" max="2100" name="pto_year" class="form-control" value="<?= (int) $ptoReportYear ?>">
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
                <label class="form-label">User</label>
                <select name="pto_user_id" class="form-select" data-searchable>
                    <option value="">Entire organization</option>
                    <?php foreach ($reportUsers as $user): ?>
                        <option value="<?= (int) $user['id'] ?>" <?= $ptoSelectedUserId === (int) $user['id'] ? 'selected' : '' ?>><?= e($user['full_name']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-12">
                <button class="btn btn-dark">Run PTO report</button>
            </div>
        </form>
        <div class="table-responsive">
            <table class="table align-middle">
                <thead>
                <tr>
                    <th>
                        <?= $ptoSortLink('employee', 'Employee') ?>
                        <div class="small fw-normal"><?= $ptoSortLink('employee_last', 'Last name', 'text-muted') ?></div>
                    </th>
                    <th><?= $ptoSortLink('teams', 'Teams') ?></th>
                    <?php foreach ($ptoCategories as $category): ?>
                        <th class="text-end"><?= $ptoSortLink('pto_allocated:' . (string) $category['key'], (string) $category['label'] . ' Alloc.') ?></th>
                        <th class="text-end"><?= $ptoSortLink('pto_used:' . (string) $category['key'], (string) $category['label'] . ' Used') ?></th>
                        <th class="text-end"><?= $ptoSortLink('pto_remaining:' . (string) $category['key'], (string) $category['label'] . ' Rem.') ?></th>
                    <?php endforeach; ?>
                    <th class="text-end"><?= $ptoSortLink('total_allocated', 'Allocated') ?></th>
                    <th class="text-end"><?= $ptoSortLink('total_used', 'Used') ?></th>
                    <th class="text-end"><?= $ptoSortLink('total_remaining', 'Remaining') ?></th>
                </tr>
                </thead>
                <tbody>
                <?php foreach ($ptoBalanceReport as $row): ?>
                    <?php $ptoRowId = 'pto-balance-user-' . (int) $row['user_id']; ?>
                    <tr<?= $row['entries'] ? ' data-bs-toggle="collapse" data-bs-target="#' . $ptoRowId . '" aria-expanded="false" style="cursor: pointer;" data-report-toggle="#' . $ptoRowId . '"' : '' ?>>
                        <td>
                            <?php if ($row['entries']): ?>
                                <i class="bi bi-caret-right-fill me-2 text-muted" data-report-caret></i>
                            <?php endif; ?>
                            <?= e($row['full_name']) ?>
                        </td>
                        <td><?= e($row['team_names']) ?></td>
                        <?php foreach ($ptoCategories as $category): ?>
                            <?php $categoryRow = $row['categories'][$category['key']] ?? null; ?>
                            <td class="text-end"><?= number_format((float) ($categoryRow['allocated_hours'] ?? 0), 2) ?></td>
                            <td class="text-end"><?= number_format((float) ($categoryRow['total_used_hours'] ?? 0), 2) ?></td>
                            <td class="text-end"><?= number_format((float) ($categoryRow['remaining_hours'] ?? 0), 2) ?></td>
                        <?php endforeach; ?>
                        <td class="text-end"><?= number_format((float) $row['total_allocated_hours'], 2) ?></td>
                        <td class="text-end"><?= number_format((float) $row['total_used_hours'], 2) ?></td>
                        <td class="text-end"><?= number_format((float) $row['total_remaining_hours'], 2) ?></td>
                    </tr>
                    <?php if ($row['entries']): ?>
                        <tr class="collapse" id="<?= e($ptoRowId) ?>">
                            <td colspan="<?= 5 + (count($ptoCategories) * 3) ?>" class="bg-light">
                                <div class="small fw-semibold text-muted mb-2">Paid time off activity in this calendar year</div>
                                <div class="table-responsive">
                                    <table class="table table-sm mb-0">
                                        <thead>
                                        <tr>
                                            <th>Date</th>
                                            <th>Category</th>
                                            <th class="text-end">Hours</th>
                                            <th>Team</th>
                                            <th>Note</th>
                                        </tr>
                                        </thead>
                                        <tbody>
                                        <?php foreach ($row['entries'] as $entry): ?>
                                            <tr>
                                                <td><?= e(format_datetime($entry['pto_date'], 'M j, Y')) ?></td>
                                                <td><?= e(paid_time_off_category_label((string) $entry['category_key'])) ?></td>
                                                <td class="text-end"><?= number_format((float) $entry['hours'], 2) ?></td>
                                                <td><?= e($entry['team_name']) ?></td>
                                                <td><?= e(trim((string) $entry['note']) !== '' ? (string) $entry['note'] : '—') ?></td>
                                            </tr>
                                        <?php endforeach; ?>
                                        </tbody>
                                    </table>
                                </div>
                            </td>
                        </tr>
                    <?php endif; ?>
                <?php endforeach; ?>
                <?php if (!$ptoBalanceReport): ?>
                    <tr><td colspan="<?= 5 + (count($ptoCategories) * 3) ?>" class="text-muted">No paid time off balances found for this selection.</td></tr>
                <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>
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
