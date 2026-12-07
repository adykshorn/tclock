<?php
$teamLabel = $selectedTeamName ?: 'All available teams';
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>Payroll Report</title>
    <style>
        body { font-family: Arial, sans-serif; color: #222; font-size: 12px; margin: 24px; }
        h1 { margin: 0 0 6px; font-size: 24px; }
        .meta { margin-bottom: 20px; color: #555; }
        table { width: 100%; border-collapse: collapse; margin-bottom: 18px; }
        th, td { border: 1px solid #ccc; padding: 8px; vertical-align: top; }
        th { background: #f1f1f1; text-align: left; }
        .text-right { text-align: right; }
        .detail-table th, .detail-table td { font-size: 11px; padding: 6px; }
        .section-title { margin: 18px 0 8px; font-size: 15px; }
    </style>
</head>
<body>
    <h1>Payroll Report</h1>
    <div class="meta">
        Pay period: <?= e($selectedPeriod['start']->format('M j, Y g:i A')) ?> to <?= e($selectedPeriod['end']->format('M j, Y g:i A')) ?><br>
        Team: <?= e($teamLabel) ?><br>
        Detail rows: <?= $includeDetails ? 'Included' : 'Totals only' ?><br>
        IP addresses: <?= $includeIp ? 'Included' : 'Hidden' ?><br>
        Generated: <?= e((new DateTimeImmutable('now'))->format('M j, Y g:i A')) ?>
    </div>

    <table>
        <thead>
        <tr>
            <th>Employee</th>
            <th>Team</th>
            <th class="text-right">Regular Hours</th>
            <th class="text-right">Overtime Hours</th>
            <th class="text-right">Total Hours</th>
        </tr>
        </thead>
        <tbody>
        <?php foreach ($report as $row): ?>
            <tr>
                <td><?= e($row['full_name']) ?></td>
                <td><?= e($row['team_name']) ?></td>
                <td class="text-right"><?= number_format($row['regular_hours'], 2) ?></td>
                <td class="text-right"><?= number_format($row['overtime_hours'], 2) ?></td>
                <td class="text-right"><?= number_format($row['total_hours'], 2) ?></td>
            </tr>
        <?php endforeach; ?>
        <?php if (!$report): ?>
            <tr><td colspan="5">No punches in this period.</td></tr>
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
        <?php endforeach; ?>
    <?php endif; ?>
</body>
</html>
