<div class="d-flex justify-content-between align-items-center mb-4">
    <div>
        <h1 class="h3 mb-1">Previous Pay Periods</h1>
        <div class="text-muted">Select a completed pay period to review your punches.</div>
    </div>
    <a class="btn btn-outline-dark" href="/index.php">Back to dashboard</a>
</div>

<div class="row g-4">
    <div class="col-lg-4">
        <div class="card border-0 shadow-sm">
            <div class="card-body p-4">
                <h2 class="h5 mb-3">Completed periods</h2>
                <?php if (!$previousPeriods): ?>
                    <div class="text-muted">No previous pay periods with punches found.</div>
                <?php else: ?>
                    <div class="list-group">
                        <?php foreach ($previousPeriods as $listedPeriod): ?>
                            <a
                                class="list-group-item list-group-item-action <?= $selectedPeriod && $selectedPeriod['start']->format('Y-m-d H:i:s') === $listedPeriod['start']->format('Y-m-d H:i:s') ? 'active' : '' ?>"
                                href="/index.php?page=pay-periods&period_start=<?= urlencode($listedPeriod['start']->format('Y-m-d H:i:s')) ?>"
                            >
                                <?= e($listedPeriod['start']->format('M j, Y g:i A')) ?>
                                <br>
                                <small><?= e($listedPeriod['end']->format('M j, Y g:i A')) ?></small>
                            </a>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <div class="col-lg-8">
        <div class="card border-0 shadow-sm">
            <div class="card-body p-4">
                <?php if (!$selectedPeriod): ?>
                    <div class="text-muted">Choose a pay period to see the punches from that period.</div>
                <?php else: ?>
                    <div class="d-flex justify-content-between align-items-start mb-3">
                        <div>
                            <h2 class="h4 mb-1"><?= e($selectedPeriod['label']) ?> Pay Period</h2>
                            <div class="text-muted">
                                <?= e($selectedPeriod['start']->format('M j, Y g:i A')) ?> to
                                <?= e($selectedPeriod['end']->format('M j, Y g:i A')) ?>
                            </div>
                        </div>
                    </div>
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
                                    <td><?= $row['in_punch'] ? e(format_datetime($row['in_punch']['punched_at'])) : '-' ?></td>
                                    <td><?= $row['out_punch'] ? e(format_datetime($row['out_punch']['punched_at'])) : '-' ?></td>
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
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>
