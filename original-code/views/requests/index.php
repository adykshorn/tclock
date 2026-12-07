<div class="card border-0 shadow-sm">
    <div class="card-body p-4">
        <h1 class="h3 mb-3">Missed punch requests</h1>
        <div class="table-responsive">
            <table class="table align-middle">
                <thead>
                <tr>
                    <th>Employee</th>
                    <th>Team</th>
                    <th>Requested punch</th>
                    <th>Reason</th>
                    <th>Status</th>
                    <th></th>
                </tr>
                </thead>
                <tbody>
                <?php foreach ($requests as $request): ?>
                    <tr>
                        <td><?= e($request['full_name']) ?></td>
                        <td><?= e($request['team_name'] ?: 'Unassigned') ?></td>
                        <td><?= e(strtoupper($request['requested_type'])) ?> · <?= e(format_datetime($request['requested_at'])) ?></td>
                        <td><?= e($request['reason']) ?></td>
                        <td><span class="badge text-bg-<?= badge_class($request['status']) ?>"><?= e(ucfirst($request['status'])) ?></span></td>
                        <td class="text-end">
                            <?php if ($request['status'] === 'pending'): ?>
                                <form method="post" action="/index.php?action=review-request" class="d-flex gap-2">
                                    <input type="hidden" name="request_id" value="<?= (int) $request['id'] ?>">
                                    <input type="text" name="review_note" class="form-control form-control-sm" placeholder="Review note">
                                    <button class="btn btn-sm btn-success" name="decision" value="approved">Approve</button>
                                    <button class="btn btn-sm btn-outline-danger" name="decision" value="denied">Deny</button>
                                </form>
                            <?php else: ?>
                                <div class="small text-muted"><?= e($request['review_note']) ?></div>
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

