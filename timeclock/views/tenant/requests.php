<div class="card border-0 shadow-sm">
    <div class="card-body p-4">
        <h1 class="h3 mb-3">Requests</h1>
        <div class="table-responsive">
            <table class="table align-middle">
                <thead>
                <tr>
                    <th>Type</th>
                    <th>Employee</th>
                    <th>Details</th>
                    <th>Reason / Note</th>
                    <th>Status</th>
                    <th></th>
                </tr>
                </thead>
                <tbody>
                <?php foreach ($requests as $request): ?>
                    <?php $requestStatus = (string) ($request['status'] ?? 'pending'); ?>
                    <?php $reviewNote = (string) ($request['review_note'] ?? ''); ?>
                    <?php
                    $requestHours = 0.0;
                    if (($request['request_kind'] ?? '') === 'paid_time_off') {
                        $startDate = new DateTimeImmutable((string) $request['start_date']);
                        $endDate = new DateTimeImmutable((string) $request['end_date']);
                        $requestHours = max(1, $startDate->diff($endDate)->days + 1) * (float) ($request['hours_per_day'] ?? 0);
                    }
                    ?>
                    <tr>
                        <td><?= e($request['request_kind'] === 'paid_time_off' ? 'Paid Time Off' : 'Missed Punch') ?></td>
                        <td><?= e($request['full_name']) ?></td>
                        <td>
                            <?php if ($request['request_kind'] === 'paid_time_off'): ?>
                                <?= e(paid_time_off_category_label((string) $request['category_key'])) ?>
                                ·
                                <?= e(format_datetime((string) $request['start_date'], 'M j, Y')) ?>
                                <?php if ((string) $request['end_date'] !== (string) $request['start_date']): ?>
                                    to <?= e(format_datetime((string) $request['end_date'], 'M j, Y')) ?>
                                <?php endif; ?>
                                · <?= number_format($requestHours, 2) ?> hrs
                                <?php if (trim((string) ($request['team_name'] ?? '')) !== ''): ?>
                                    · <?= e((string) $request['team_name']) ?>
                                <?php endif; ?>
                            <?php else: ?>
                                <?= e(strtoupper((string) $request['requested_type'])) ?> · <?= e(format_datetime((string) $request['requested_at'])) ?>
                                <?php if (trim((string) ($request['team_name'] ?? '')) !== ''): ?>
                                    · <?= e((string) $request['team_name']) ?>
                                <?php endif; ?>
                            <?php endif; ?>
                        </td>
                        <td><?= e(trim((string) ($request['reason'] ?? '')) !== '' ? $request['reason'] : 'None given') ?></td>
                        <td><span class="badge text-bg-<?= badge_class($requestStatus) ?>"><?= e(ucfirst($requestStatus)) ?></span></td>
                        <td class="text-end">
                            <?php if ($request['request_kind'] === 'missed_punch' && in_array($requestStatus, ['pending', 'approved'], true)): ?>
                                <form method="post" action="/?action=review-missed-punch" class="d-flex flex-column gap-2 align-items-stretch">
                                    <input type="hidden" name="request_id" value="<?= (int) $request['id'] ?>">
                                    <input
                                        type="datetime-local"
                                        name="requested_at"
                                        class="form-control form-control-sm"
                                        value="<?= e((new DateTimeImmutable((string) $request['requested_at']))->format('Y-m-d\TH:i')) ?>"
                                    >
                                    <input
                                        type="text"
                                        name="review_note"
                                        class="form-control form-control-sm"
                                        placeholder="Review note"
                                        value="<?= e($reviewNote) ?>"
                                    >
                                    <div class="d-flex gap-2 justify-content-end">
                                        <button class="btn btn-sm btn-success" name="decision" value="approved">
                                            <?= $requestStatus === 'approved' ? 'Save Edit' : 'Approve' ?>
                                        </button>
                                        <button class="btn btn-sm btn-outline-danger" name="decision" value="denied">Deny</button>
                                    </div>
                                </form>
                            <?php elseif ($request['request_kind'] === 'paid_time_off' && $requestStatus === 'pending'): ?>
                                <form method="post" action="/?action=review-paid-time-off" class="d-flex gap-2">
                                    <input type="hidden" name="request_id" value="<?= (int) $request['id'] ?>">
                                    <input
                                        type="text"
                                        name="review_note"
                                        class="form-control form-control-sm"
                                        placeholder="Review note"
                                        value="<?= e($reviewNote) ?>"
                                    >
                                    <button class="btn btn-sm btn-success" name="decision" value="approved">Approve</button>
                                    <button class="btn btn-sm btn-outline-danger" name="decision" value="denied">Deny</button>
                                </form>
                            <?php elseif ($request['request_kind'] === 'paid_time_off' && $requestStatus === 'approved'): ?>
                                <form method="post" action="/?action=review-paid-time-off" class="d-flex gap-2">
                                    <input type="hidden" name="request_id" value="<?= (int) $request['id'] ?>">
                                    <input
                                        type="text"
                                        name="review_note"
                                        class="form-control form-control-sm"
                                        placeholder="Review note"
                                        value="<?= e($reviewNote) ?>"
                                    >
                                    <button class="btn btn-sm btn-outline-danger" name="decision" value="denied">Deny</button>
                                </form>
                            <?php else: ?>
                                <div class="small text-muted"><?= e(trim($reviewNote) !== '' ? $reviewNote : '—') ?></div>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                <?php if (!$requests): ?>
                    <tr><td colspan="6" class="text-muted">No requests found.</td></tr>
                <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>
