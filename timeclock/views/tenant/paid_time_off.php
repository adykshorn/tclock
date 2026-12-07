<div class="d-flex justify-content-between align-items-center mb-4">
    <div>
        <h1 class="h3 mb-1">Paid Time Off</h1>
        <div class="text-muted">Review your balances and future requests.</div>
    </div>
    <a class="btn btn-outline-dark" href="/">Back to dashboard</a>
</div>

<div class="row g-4">
    <div class="col-lg-5">
        <div class="card border-0 shadow-sm h-100">
            <div class="card-body p-4">
                <div class="d-flex justify-content-between align-items-start mb-3">
                    <div>
                        <h2 class="h5 mb-1"><?= e((string) $ptoBalanceYear) ?> Balance</h2>
                        <div class="text-muted">Current balances across your enabled PTO categories.</div>
                    </div>
                    <?php if ($ptoBalanceSummary): ?>
                        <span class="badge text-bg-dark"><?= number_format((float) ($ptoBalanceSummary['total_remaining_hours'] ?? 0), 2) ?> hrs left</span>
                    <?php endif; ?>
                </div>

                <?php if (!$paidTimeOffCategories): ?>
                    <div class="text-muted">No paid time off categories are enabled right now.</div>
                <?php elseif (!$ptoBalanceSummary || empty($ptoBalanceSummary['categories'])): ?>
                    <div class="text-muted">Your paid time off balance is not available yet.</div>
                <?php else: ?>
                    <div class="list-group list-group-flush">
                        <?php foreach ($ptoBalanceSummary['categories'] as $category): ?>
                            <div class="list-group-item px-0">
                                <div class="d-flex justify-content-between align-items-start gap-3">
                                    <div>
                                        <div class="fw-semibold"><?= e((string) ($category['label'] ?? 'Paid Time Off')) ?></div>
                                        <div class="small text-muted">
                                            Allocated <?= number_format((float) ($category['allocated_hours'] ?? 0), 2) ?> hrs
                                            · Used <?= number_format((float) ($category['total_used_hours'] ?? 0), 2) ?> hrs
                                        </div>
                                    </div>
                                    <div class="text-end">
                                        <div class="fw-semibold"><?= number_format((float) ($category['remaining_hours'] ?? 0), 2) ?> hrs</div>
                                        <div class="small text-muted">Remaining</div>
                                    </div>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>

                    <div class="row g-3 mt-1">
                        <div class="col-sm-4">
                            <div class="border rounded-3 p-3 h-100">
                                <div class="small text-muted">Allocated</div>
                                <div class="h5 mb-0"><?= number_format((float) ($ptoBalanceSummary['total_allocated_hours'] ?? 0), 2) ?> hrs</div>
                            </div>
                        </div>
                        <div class="col-sm-4">
                            <div class="border rounded-3 p-3 h-100">
                                <div class="small text-muted">Used</div>
                                <div class="h5 mb-0"><?= number_format((float) ($ptoBalanceSummary['total_used_hours'] ?? 0), 2) ?> hrs</div>
                            </div>
                        </div>
                        <div class="col-sm-4">
                            <div class="border rounded-3 p-3 h-100">
                                <div class="small text-muted">Remaining</div>
                                <div class="h5 mb-0"><?= number_format((float) ($ptoBalanceSummary['total_remaining_hours'] ?? 0), 2) ?> hrs</div>
                            </div>
                        </div>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <div class="col-lg-7">
        <div class="card border-0 shadow-sm h-100">
            <div class="card-body p-4">
                <div class="d-flex justify-content-between align-items-start gap-3 mb-3">
                    <div>
                        <h2 class="h5 mb-1">Upcoming Requests</h2>
                        <div class="text-muted">Future paid time off you have already requested.</div>
                    </div>
                    <a class="btn btn-outline-dark btn-sm" href="/">Go to dashboard</a>
                </div>

                <?php if (!$upcomingPaidTimeOffRequests): ?>
                    <div class="text-muted">No future paid time off requests found.</div>
                <?php else: ?>
                    <div class="table-responsive">
                        <table class="table align-middle">
                            <thead>
                            <tr>
                                <th>Category</th>
                                <th>Dates</th>
                                <th>Status</th>
                                <th class="text-end">Action</th>
                            </tr>
                            </thead>
                            <tbody>
                            <?php foreach ($upcomingPaidTimeOffRequests as $request): ?>
                                <?php
                                $startDate = new DateTimeImmutable((string) $request['start_date']);
                                $endDate = new DateTimeImmutable((string) $request['end_date']);
                                $daysRequested = max(1, $startDate->diff($endDate)->days + 1);
                                $totalHours = $daysRequested * (float) ($request['hours_per_day'] ?? 0);
                                ?>
                                <tr>
                                    <td>
                                        <div><?= e(paid_time_off_category_label((string) $request['category_key'])) ?></div>
                                        <div class="small text-muted"><?= number_format($totalHours, 2) ?> hrs requested</div>
                                    </td>
                                    <td>
                                        <div><?= e($startDate->format('M j, Y')) ?></div>
                                        <div class="small text-muted">
                                            <?= e($endDate->format('M j, Y')) ?>
                                            <?php if (!empty($request['team_name'])): ?>
                                                · <?= e((string) $request['team_name']) ?>
                                            <?php endif; ?>
                                        </div>
                                    </td>
                                    <td>
                                        <span class="badge text-bg-<?= badge_class((string) $request['status']) ?>">
                                            <?= e(ucfirst((string) $request['status'])) ?>
                                        </span>
                                    </td>
                                    <td class="text-end">
                                        <form method="post" action="/?action=cancel-paid-time-off" class="d-inline">
                                            <input type="hidden" name="request_id" value="<?= (int) $request['id'] ?>">
                                            <button class="btn btn-outline-danger btn-sm" type="submit">Cancel</button>
                                        </form>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>
