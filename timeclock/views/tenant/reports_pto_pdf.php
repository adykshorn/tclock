<?php
$teamLabel = $selectedTeamName ?: 'All available teams';
$userLabel = $selectedUserName ?: 'Entire organization';
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>Paid Time Off Balance Report</title>
    <style>
        body { font-family: Arial, sans-serif; color: #222; font-size: 12px; line-height: 1.4; margin: 12px; }
        h1 { margin: 0 0 6px; font-size: 24px; }
        .meta { margin-bottom: 18px; color: #555; font-size: 12px; }
        table { width: 100%; border-collapse: collapse; margin-bottom: 18px; font-size: 11px; table-layout: fixed; }
        th, td { border: 1px solid #ccc; padding: 6px; vertical-align: top; word-wrap: break-word; }
        th { background: #f1f1f1; text-align: left; }
        .text-right { text-align: right; }
        .detail-table th, .detail-table td { font-size: 10px; padding: 5px; }
        .section-title { margin: 18px 0 8px; font-size: 15px; }
    </style>
</head>
<body>
    <h1>Paid Time Off Balance Report</h1>
    <div class="meta">
        Calendar year: <?= (int) $calendarYear ?><br>
        Team: <?= e($teamLabel) ?><br>
        User: <?= e($userLabel) ?><br>
        Generated: <?= e(format_datetime_object(new DateTimeImmutable('now'))) ?>
    </div>

    <table>
        <thead>
        <tr>
            <th>Employee</th>
            <th>Teams</th>
            <?php foreach ($ptoCategories as $category): ?>
                <th class="text-right"><?= e($category['label']) ?> Alloc.</th>
                <th class="text-right"><?= e($category['label']) ?> Used</th>
                <th class="text-right"><?= e($category['label']) ?> Rem.</th>
            <?php endforeach; ?>
            <th class="text-right">Allocated</th>
            <th class="text-right">Used</th>
            <th class="text-right">Remaining</th>
        </tr>
        </thead>
        <tbody>
        <?php foreach ($report as $row): ?>
            <tr>
                <td><?= e($row['full_name']) ?></td>
                <td><?= e($row['team_names']) ?></td>
                <?php foreach ($ptoCategories as $category): ?>
                    <?php $categoryRow = $row['categories'][$category['key']] ?? null; ?>
                    <td class="text-right"><?= number_format((float) ($categoryRow['allocated_hours'] ?? 0), 2) ?></td>
                    <td class="text-right"><?= number_format((float) ($categoryRow['total_used_hours'] ?? 0), 2) ?></td>
                    <td class="text-right"><?= number_format((float) ($categoryRow['remaining_hours'] ?? 0), 2) ?></td>
                <?php endforeach; ?>
                <td class="text-right"><?= number_format((float) $row['total_allocated_hours'], 2) ?></td>
                <td class="text-right"><?= number_format((float) $row['total_used_hours'], 2) ?></td>
                <td class="text-right"><?= number_format((float) $row['total_remaining_hours'], 2) ?></td>
            </tr>
        <?php endforeach; ?>
        <?php if (!$report): ?>
            <tr><td colspan="<?= 5 + (count($ptoCategories) * 3) ?>">No paid time off balances found for this selection.</td></tr>
        <?php endif; ?>
        </tbody>
    </table>

    <?php foreach ($report as $row): ?>
        <?php if (!$row['entries']) { continue; } ?>
        <div class="section-title"><?= e($row['full_name']) ?> activity</div>
        <table class="detail-table">
            <thead>
            <tr>
                <th>Date</th>
                <th>Category</th>
                <th class="text-right">Hours</th>
                <th>Team</th>
                <th>Note</th>
            </tr>
            </thead>
            <tbody>
            <?php foreach ($row['entries'] as $entry): ?>
                <tr>
                    <td><?= e(format_datetime($entry['pto_date'], 'M j, Y')) ?></td>
                    <td><?= e(paid_time_off_category_label((string) $entry['category_key'])) ?></td>
                    <td class="text-right"><?= number_format((float) $entry['hours'], 2) ?></td>
                    <td><?= e($entry['team_name']) ?></td>
                    <td><?= e(trim((string) ($entry['note'] ?? '')) !== '' ? (string) $entry['note'] : '-') ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    <?php endforeach; ?>
</body>
</html>
