<?php
$teamLabel = $selectedTeamName ?: 'All available teams';
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>Payroll Report</title>
    <style>
        body { font-family: Arial, sans-serif; color: #222; font-size: 14px; line-height: 1.4; margin: 12px; }
        h1 { margin: 0 0 6px; font-size: 28px; }
        .meta { margin-bottom: 20px; color: #555; font-size: 13px; }
        table { width: 100%; border-collapse: collapse; margin-bottom: 18px; font-size: 13px; table-layout: fixed; }
        th, td { border: 1px solid #ccc; padding: 8px; vertical-align: top; word-wrap: break-word; }
        th { background: #f1f1f1; text-align: left; }
        .text-right { text-align: right; }
        .detail-table th, .detail-table td { font-size: 12px; padding: 8px; }
        .section-title { margin: 18px 0 8px; font-size: 17px; }
    </style>
</head>
<body>
    <h1>Payroll Report</h1>
    <div class="meta">
        Pay period: <?= e(format_datetime_object($selectedPeriod['start'])) ?> to <?= e(format_datetime_object($selectedPeriod['end'])) ?><br>
        Team: <?= e($teamLabel) ?><br>
        Detail rows: <?= $includeDetails ? 'Included' : 'Totals only' ?><br>
        IP addresses: <?= $includeIp ? 'Included' : 'Hidden' ?><br>
        Generated: <?= e(format_datetime_object(new DateTimeImmutable('now'))) ?>
    </div>

    <table>
        <thead>
        <tr>
            <th>Employee</th>
            <th>Team</th>
            <th class="text-right">Regular</th>
            <?php foreach ($ptoCategories as $category): ?>
                <th class="text-right"><?= e($category['label']) ?></th>
            <?php endforeach; ?>
            <th class="text-right">PTO Total</th>
            <th class="text-right">Total Payable</th>
            <th class="text-right">OT</th>
        </tr>
        </thead>
        <tbody>
        <?php foreach ($report as $row): ?>
            <tr>
                <td><?= e($row['full_name']) ?></td>
                <td><?= e($row['team_name']) ?></td>
                <td class="text-right"><?= number_format($row['regular_hours'], 2) ?></td>
                <?php foreach ($ptoCategories as $category): ?>
                    <td class="text-right"><?= number_format((float) ($row['paid_time_off_hours'][$category['key']] ?? 0), 2) ?></td>
                <?php endforeach; ?>
                <td class="text-right"><?= number_format((float) ($row['paid_time_off_total_hours'] ?? 0), 2) ?></td>
                <td class="text-right"><?= number_format((float) ($row['total_payable_hours'] ?? 0), 2) ?></td>
                <td class="text-right"><?= number_format($row['overtime_hours'], 2) ?></td>
            </tr>
        <?php endforeach; ?>
        <?php if (!$report): ?>
            <tr><td colspan="<?= 6 + count($ptoCategories) ?>">No punches in this period.</td></tr>
        <?php endif; ?>
        </tbody>
    </table>

    <?php if ($includeDetails): ?>
        <?php foreach ($report as $row): ?>
            <div class="section-title"><?= e($row['full_name']) ?> punches</div>
            <table class="detail-table">
                <thead>
                <tr>
                    <th>Time</th>
                    <th>Type</th>
                    <th class="text-right">Shift Hours</th>
                    <th>Meal Break</th>
                    <?php if ($includeIp): ?><th>Source IP</th><?php endif; ?>
                </tr>
                </thead>
                <tbody>
                <?php foreach ($row['entries'] as $entry): ?>
                    <tr>
                        <td><?= e(format_datetime($entry['punched_at'])) ?></td>
                        <td><?= e(strtoupper($entry['type'])) ?></td>
                        <td class="text-right"><?= $entry['shift_hours'] !== null ? number_format((float) $entry['shift_hours'], 2) : '—' ?></td>
                        <td><?= e($entry['meal_break_display'] ?? '-') ?></td>
                        <?php if ($includeIp): ?><td><?= e($entry['source_ip'] ?: '—') ?></td><?php endif; ?>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        <?php endforeach; ?>
    <?php endif; ?>
</body>
</html>
