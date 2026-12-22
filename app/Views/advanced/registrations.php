<?php
/**
 * Admin — Team Self-Registration Links, QR Codes & Approval Queue
 * @var array<int, array<string, mixed>> $links
 * @var array<int, array<string, mixed>> $submissions
 * @var array<int, array<string, mixed>> $tournaments
 */
$csrf = \App\Core\Session::csrfToken();
?>
<div class="d-flex flex-column flex-md-row align-items-md-center justify-content-between gap-2 mb-4">
    <div>
        <div class="small text-uppercase fw-semibold hk-brand-accent mb-1">Organizer Automation</div>
        <h1 class="h4 fw-bold mb-1" style="color: var(--hk-primary);">Team Self-Registration &amp; QR Codes</h1>
        <p class="small text-muted mb-0">Share a link or QR code on WhatsApp — captains submit squads themselves, and you approve in 1 click.</p>
    </div>
</div>

<div class="row g-4 mb-4">
    <div class="col-12 col-lg-5">
        <section class="hk-card p-4 h-100">
            <h2 class="h6 fw-bold mb-3" style="color: var(--hk-primary);">Create Registration Link</h2>
            <?php if ($tournaments === []): ?>
                <div class="small text-muted">Create a tournament first.</div>
            <?php else: ?>
                <form method="post" action="/registrations/links" class="d-flex flex-column gap-3">
                    <input type="hidden" name="_csrf_token" value="<?= e($csrf) ?>">
                    <div>
                        <label class="form-label small fw-semibold" for="rlTourn">Tournament</label>
                        <select id="rlTourn" name="tournament_uuid" class="form-select form-select-sm" required>
                            <?php foreach ($tournaments as $t): ?>
                                <option value="<?= e((string) $t['uuid']) ?>"><?= e((string) $t['name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div>
                        <label class="form-label small fw-semibold" for="rlTitle">Form Heading</label>
                        <input type="text" id="rlTitle" name="title" class="form-control form-control-sm" value="Open Team Entry 2026" maxlength="150">
                    </div>
                    <div class="row g-2">
                        <div class="col-6">
                            <label class="form-label small fw-semibold" for="rlMax">Max Teams</label>
                            <input type="number" id="rlMax" name="max_submissions" class="form-control form-control-sm" value="32" min="2" max="256">
                        </div>
                        <div class="col-6">
                            <label class="form-label small fw-semibold" for="rlFee">Entry Fee (&#8377;)</label>
                            <input type="number" step="0.01" id="rlFee" name="entry_fee_amount" class="form-control form-control-sm" value="0">
                        </div>
                    </div>
                    <div>
                        <label class="form-label small fw-semibold" for="rlUpi">Payment UPI ID (optional)</label>
                        <input type="text" id="rlUpi" name="payment_upi" class="form-control form-control-sm" placeholder="club@upi">
                    </div>
                    <button type="submit" class="btn hk-btn-accent btn-sm py-2">Generate Link &amp; QR</button>
                </form>
            <?php endif; ?>
        </section>
    </div>

    <div class="col-12 col-lg-7">
        <section class="hk-card p-4 h-100">
            <h2 class="h6 fw-bold mb-3" style="color: var(--hk-primary);">Active Shareable Links (<?= count($links) ?>)</h2>
            <?php if ($links === []): ?>
                <div class="small text-muted">No links generated yet.</div>
            <?php else: ?>
                <div class="d-flex flex-column gap-3">
                    <?php foreach ($links as $lnk): ?>
                        <?php $inpId = 'regUrl_' . (int) $lnk['id']; ?>
                        <div class="border rounded-3 p-3 d-flex flex-column flex-sm-row align-items-sm-center gap-3">
                            <div class="flex-shrink-0"><?= $lnk['qr_svg'] ?></div>
                            <div class="flex-grow-1 min-w-0">
                                <div class="fw-bold small" style="color: var(--hk-primary);"><?= e((string) $lnk['tournament_name']) ?> &mdash; <?= e((string) $lnk['title']) ?></div>
                                <div class="text-muted small mb-2">
                                    <?= (int) $lnk['submissions_count'] ?> / <?= (int) $lnk['max_submissions'] ?> submitted
                                    <?php if ((float) $lnk['entry_fee_amount'] > 0): ?> &middot; &#8377;<?= number_format((float) $lnk['entry_fee_amount'], 0) ?><?php endif; ?>
                                </div>
                                <div class="input-group input-group-sm">
                                    <input type="text" id="<?= e($inpId) ?>" class="form-control hk-mono" readonly value="<?= e((string) $lnk['public_url']) ?>">
                                    <button type="button" class="btn hk-btn-primary" data-copy-text-target="<?= e($inpId) ?>">Copy</button>
                                    <a href="<?= e('/register-team/' . rawurlencode((string) $lnk['public_code'])) ?>" target="_blank" rel="noopener" class="btn btn-outline-secondary">Open</a>
                                </div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </section>
    </div>
</div>

<section class="hk-card overflow-hidden">
    <div class="px-4 py-3 border-bottom" style="background:#f8fafd;">
        <h2 class="h6 fw-bold mb-0" style="color: var(--hk-primary);">Team Registration Submissions (<?= count($submissions) ?>)</h2>
    </div>
    <?php if ($submissions === []): ?>
        <div class="p-4 text-center small text-muted">No team registrations received yet.</div>
    <?php else: ?>
        <div class="table-responsive">
            <table class="table table-sm hk-table mb-0 align-middle small">
                <thead>
                    <tr>
                        <th>Team &amp; Tournament</th>
                        <th>Captain</th>
                        <th>Payment</th>
                        <th>Status</th>
                        <th class="text-end">Review</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($submissions as $s): ?>
                        <tr>
                            <td>
                                <div class="d-flex align-items-center gap-2">
                                    <?php if (!empty($s['team_logo_path'])): ?>
                                        <img src="<?= e((string) $s['team_logo_path']) ?>" alt="" class="rounded-circle border flex-shrink-0" style="width:36px;height:36px;object-fit:cover;">
                                    <?php endif; ?>
                                    <div>
                                        <div class="fw-bold"><?= e((string) $s['team_name']) ?> (<?= e((string) $s['short_name']) ?>)</div>
                                        <div class="text-muted"><?= e((string) $s['tournament_name']) ?><?= !empty($s['city']) ? ' · ' . e((string) $s['city']) : '' ?></div>
                                    </div>
                                </div>
                                <?php
                                $pPhotos = json_decode((string) ($s['player_photos_json'] ?? '[]'), true);
                                if (is_array($pPhotos) && $pPhotos !== []):
                                ?>
                                    <div class="d-flex flex-wrap gap-1 mt-1">
                                        <?php foreach ($pPhotos as $pp): if (!is_array($pp)) continue; ?>
                                            <span class="badge bg-light text-dark border d-inline-flex align-items-center gap-1" style="font-size:0.65rem;">
                                                <?php if (!empty($pp['photo'])): ?><img src="<?= e((string) $pp['photo']) ?>" alt="" class="rounded-circle" style="width:16px;height:16px;object-fit:cover;"><?php endif; ?>
                                                <?= e((string) ($pp['name'] ?? '')) ?>
                                            </span>
                                        <?php endforeach; ?>
                                    </div>
                                <?php endif; ?>
                            </td>
                            <td>
                                <div><?= e((string) $s['captain_name']) ?></div>
                                <div class="text-muted hk-mono"><?= e((string) $s['captain_phone']) ?></div>
                            </td>
                            <td>
                                <span class="badge <?= (string) $s['payment_status'] === 'paid' ? 'bg-success-subtle text-success' : 'bg-warning-subtle text-warning-emphasis' ?>">
                                    <?= e(ucfirst((string) $s['payment_status'])) ?>
                                </span>
                                <?php if (!empty($s['payment_ref'])): ?><div class="text-muted hk-mono" style="font-size:0.7rem;"><?= e((string) $s['payment_ref']) ?></div><?php endif; ?>
                            </td>
                            <td><span class="hk-status-pill <?= (string) $s['status'] === 'approved' ? 'hk-status-completed' : ((string) $s['status'] === 'rejected' ? 'hk-status-live' : 'hk-status-upcoming') ?>"><?= e(ucfirst((string) $s['status'])) ?></span></td>
                            <td class="text-end text-nowrap">
                                <?php if ((string) $s['status'] === 'pending'): ?>
                                    <form method="post" action="/registrations/<?= e((string) $s['uuid']) ?>/review" class="d-inline">
                                        <input type="hidden" name="_csrf_token" value="<?= e($csrf) ?>">
                                        <input type="hidden" name="decision" value="approved">
                                        <button type="submit" class="btn btn-success btn-sm py-0 px-2">Approve</button>
                                    </form>
                                    <form method="post" action="/registrations/<?= e((string) $s['uuid']) ?>/review" class="d-inline">
                                        <input type="hidden" name="_csrf_token" value="<?= e($csrf) ?>">
                                        <input type="hidden" name="decision" value="rejected">
                                        <button type="submit" class="btn btn-outline-danger btn-sm py-0 px-2">Reject</button>
                                    </form>
                                <?php else: ?>
                                    <span class="text-muted">Done</span>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>
