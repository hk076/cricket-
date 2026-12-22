<?php
/**
 * Admin — Entry Fees, Expense Ledger & Sponsor Logo Rotation Slots
 * @var array<string, float> $totals
 * @var array<int, array<string, mixed>> $entries
 * @var array<int, array<string, mixed>> $sponsors
 * @var array<int, array<string, mixed>> $tournaments
 */
$csrf = \App\Core\Session::csrfToken();
?>
<div class="mb-4">
    <div class="small text-uppercase fw-semibold hk-brand-accent mb-1">Finance &amp; Monetization</div>
    <h1 class="h4 fw-bold mb-1" style="color: var(--hk-primary);">Entry Fees, Expenses &amp; Sponsors</h1>
    <p class="small text-muted mb-0">Track tournament entry fees, expenses, net balance, and manage rotating sponsor slots for OBS overlays.</p>
</div>

<section class="row g-3 mb-4">
    <div class="col-6 col-xl-3"><div class="hk-stat-card hk-stat-card-accent"><div class="hk-stat-label">Collected Income</div><div class="hk-stat-value text-success">&#8377;<?= number_format((float) ($totals['income_paid'] ?? 0), 0) ?></div></div></div>
    <div class="col-6 col-xl-3"><div class="hk-stat-card"><div class="hk-stat-label">Pending Fees</div><div class="hk-stat-value text-warning">&#8377;<?= number_format((float) ($totals['income_pending'] ?? 0), 0) ?></div></div></div>
    <div class="col-6 col-xl-3"><div class="hk-stat-card hk-stat-card-live"><div class="hk-stat-label">Expenses</div><div class="hk-stat-value text-danger">&#8377;<?= number_format((float) ($totals['expense_total'] ?? 0), 0) ?></div></div></div>
    <div class="col-6 col-xl-3"><div class="hk-stat-card"><div class="hk-stat-label">Net Balance</div><div class="hk-stat-value">&#8377;<?= number_format((float) ($totals['balance'] ?? 0), 0) ?></div></div></div>
</section>

<div class="row g-4 mb-4">
    <!-- Add Ledger Entry -->
    <div class="col-12 col-lg-5">
        <section class="hk-card p-4 mb-4">
            <h2 class="h6 fw-bold mb-3" style="color: var(--hk-primary);">Add Fee / Expense Entry</h2>
            <form method="post" action="/finances/entries" class="d-flex flex-column gap-2">
                <input type="hidden" name="_csrf_token" value="<?= e($csrf) ?>">
                <div class="row g-2">
                    <div class="col-6">
                        <select name="entry_type" class="form-select form-select-sm">
                            <option value="income">Income (+)</option>
                            <option value="expense">Expense (-)</option>
                        </select>
                    </div>
                    <div class="col-6">
                        <select name="payment_status" class="form-select form-select-sm">
                            <option value="paid">Paid</option>
                            <option value="pending">Pending</option>
                        </select>
                    </div>
                </div>
                <input type="text" name="title" class="form-control form-control-sm" placeholder="e.g. Runija Royals Entry Fee / Balls" required>
                <div class="row g-2">
                    <div class="col-6"><input type="number" step="0.01" name="amount" class="form-control form-control-sm" placeholder="Amount (₹)" required min="1"></div>
                    <div class="col-6"><input type="date" name="entry_date" class="form-control form-control-sm" value="<?= e(gmdate('Y-m-d')) ?>"></div>
                </div>
                <select name="tournament_uuid" class="form-select form-select-sm">
                    <option value="">General Organization</option>
                    <?php foreach ($tournaments as $t): ?>
                        <option value="<?= e((string) $t['uuid']) ?>"><?= e((string) $t['name']) ?></option>
                    <?php endforeach; ?>
                </select>
                <button type="submit" class="btn hk-btn-primary btn-sm mt-1">Save Entry</button>
            </form>
        </section>

        <!-- Sponsors Manager -->
        <section class="hk-card p-4">
            <h2 class="h6 fw-bold mb-3" style="color: var(--hk-primary);">Add Sponsor Slot (OBS Rotation)</h2>
            <form method="post" action="/finances/sponsors" class="d-flex flex-column gap-2">
                <input type="hidden" name="_csrf_token" value="<?= e($csrf) ?>">
                <input type="text" name="name" class="form-control form-control-sm" placeholder="Sponsor Name (e.g. HK Computers)" required>
                <input type="text" name="tagline" class="form-control form-control-sm" placeholder="Tagline / Offer">
                <div class="row g-2">
                    <div class="col-7">
                        <select name="tier" class="form-select form-select-sm">
                            <option value="title">Title Sponsor</option>
                            <option value="gold">Gold Sponsor</option>
                            <option value="silver">Silver Sponsor</option>
                            <option value="partner" selected>Partner</option>
                        </select>
                    </div>
                    <div class="col-5"><input type="color" name="logo_color" class="form-control form-control-sm form-control-color w-100" value="#0B1F4D"></div>
                </div>
                <button type="submit" class="btn hk-btn-accent btn-sm mt-1">Add Sponsor</button>
            </form>
        </section>
    </div>

    <div class="col-12 col-lg-7 d-flex flex-column gap-4">
        <section class="hk-card overflow-hidden">
            <div class="px-4 py-3 border-bottom" style="background:#f8fafd;"><h2 class="h6 fw-bold mb-0">Recent Ledger Entries</h2></div>
            <?php if ($entries === []): ?>
                <div class="p-4 text-center small text-muted">No financial entries recorded yet.</div>
            <?php else: ?>
                <div class="table-responsive">
                    <table class="table table-sm hk-table mb-0 small">
                        <thead><tr><th>Date</th><th>Description</th><th>Status</th><th class="text-end">Amount</th></tr></thead>
                        <tbody>
                            <?php foreach ($entries as $en): ?>
                                <tr>
                                    <td class="hk-mono text-muted"><?= e((string) $en['entry_date']) ?></td>
                                    <td><div class="fw-semibold"><?= e((string) $en['title']) ?></div><div class="text-muted"><?= e((string) ($en['tournament_name'] ?? 'General')) ?></div></td>
                                    <td><span class="badge <?= (string) $en['payment_status'] === 'paid' ? 'bg-success-subtle text-success' : 'bg-warning-subtle text-warning-emphasis' ?>"><?= e(ucfirst((string) $en['payment_status'])) ?></span></td>
                                    <td class="text-end fw-bold <?= (string) $en['entry_type'] === 'expense' ? 'text-danger' : 'text-success' ?>">
                                        <?= (string) $en['entry_type'] === 'expense' ? '-' : '+' ?>&#8377;<?= number_format((float) $en['amount'], 2) ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </section>

        <section class="hk-card overflow-hidden">
            <div class="px-4 py-3 border-bottom" style="background:#f8fafd;"><h2 class="h6 fw-bold mb-0">Active Sponsors (<?= count($sponsors) ?>)</h2></div>
            <?php if ($sponsors === []): ?>
                <div class="p-4 text-center small text-muted">No sponsors added yet.</div>
            <?php else: ?>
                <div class="list-group list-group-flush">
                    <?php foreach ($sponsors as $sp): ?>
                        <div class="list-group-item">
                            <div class="d-flex justify-content-between align-items-center gap-2">
                                <div class="d-flex align-items-center gap-2">
                                    <?php if (!empty($sp['logo_path'])): ?>
                                        <img src="<?= e((string) $sp['logo_path']) ?>" alt="<?= e((string) $sp['name']) ?>" style="width:42px;height:42px;object-fit:contain;border-radius:8px;border:1px solid #e2e8f0;background:#fff;padding:2px;">
                                    <?php endif; ?>
                                    <span class="badge" style="background:<?= e((string) $sp['logo_color']) ?>;"><?= e(strtoupper((string) $sp['tier'])) ?></span>
                                    <div>
                                        <div class="fw-bold small"><?= e((string) $sp['name']) ?></div>
                                        <?php if (!empty($sp['tagline'])): ?><div class="text-muted" style="font-size:0.72rem;"><?= e((string) $sp['tagline']) ?></div><?php endif; ?>
                                        <?php
                                        $imp = (int) ($sp['impressions_count'] ?? 0);
                                        $clk = (int) ($sp['clicks_count'] ?? 0);
                                        $ctr = \App\Services\Phase15Helper::calculateCtr($imp, $clk);
                                        ?>
                                        <div class="mt-1 d-flex gap-2" style="font-size:0.7rem;">
                                            <span class="badge bg-light text-dark border">Views: <?= $imp ?></span>
                                            <span class="badge bg-light text-dark border">Clicks: <?= $clk ?></span>
                                            <span class="badge bg-success-subtle text-success">CTR: <?= number_format($ctr, 1) ?>%</span>
                                        </div>
                                    </div>
                                </div>
                                <form method="post" action="/finances/sponsors/<?= e((string) $sp['uuid']) ?>/delete" class="m-0">
                                    <input type="hidden" name="_csrf_token" value="<?= e($csrf) ?>">
                                    <button type="submit" class="btn btn-outline-danger btn-sm py-0 px-2">Remove</button>
                                </form>
                            </div>
                            <form method="post" action="/finances/sponsors/<?= e((string) $sp['uuid']) ?>/logo" enctype="multipart/form-data" class="d-flex align-items-center gap-2 mt-2">
                                <input type="hidden" name="_csrf_token" value="<?= e($csrf) ?>">
                                <input type="file" name="logo" accept="image/png,image/jpeg,image/webp" class="form-control form-control-sm" style="max-width:240px;" required>
                                <button type="submit" class="btn btn-outline-primary btn-sm py-0 px-2">Upload Logo</button>
                            </form>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </section>
    </div>
</div>
