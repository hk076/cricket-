<?php
/**
 * Public Team Self-Registration Form (Accessed via Shareable Link / QR Code)
 * @var array<string, mixed> $link
 */
$csrf = \App\Core\Session::csrfToken();
$remaining = max(0, (int) $link['max_submissions'] - (int) $link['submissions_count']);
?>
<div class="row justify-content-center">
    <div class="col-12 col-lg-7">
        <div class="hk-pub-scoreboard p-4 text-white mb-4">
            <span class="badge bg-warning text-dark mb-2">SELF-REGISTRATION OPEN</span>
            <h1 class="h3 fw-bold mb-1"><?= e((string) $link['tournament_name']) ?></h1>
            <div class="small text-white-75">
                <?= e((string) $link['title']) ?> &middot; <?= e((string) $link['organization_name']) ?> &middot;
                <?= (int) $link['overs_per_innings'] ?> Overs &middot; <?= (int) $remaining ?> slots left
            </div>
            <?php if ((float) $link['entry_fee_amount'] > 0): ?>
                <div class="mt-2 small fw-semibold" style="color:#fb923c;">
                    Entry Fee: &#8377;<?= number_format((float) $link['entry_fee_amount'], 2) ?>
                    <?php if (!empty($link['payment_upi'])): ?> &middot; UPI: <code><?= e((string) $link['payment_upi']) ?></code><?php endif; ?>
                </div>
            <?php endif; ?>
        </div>

        <div class="hk-card p-4">
            <?php if (!empty($link['instructions'])): ?>
                <div class="alert alert-light border small mb-3"><?= e((string) $link['instructions']) ?></div>
            <?php endif; ?>

            <form method="post" action="/register-team/<?= e(rawurlencode((string) $link['public_code'])) ?>" class="d-flex flex-column gap-3">
                <input type="hidden" name="_csrf_token" value="<?= e($csrf) ?>">
                <div class="row g-3">
                    <div class="col-12 col-sm-8">
                        <label class="form-label small fw-semibold" for="rtName">Team Name *</label>
                        <input type="text" id="rtName" name="team_name" class="form-control" required maxlength="150" placeholder="e.g. Runija Super Kings">
                    </div>
                    <div class="col-12 col-sm-4">
                        <label class="form-label small fw-semibold" for="rtShort">Short Code</label>
                        <input type="text" id="rtShort" name="short_name" class="form-control text-uppercase" maxlength="6" placeholder="RSK">
                    </div>
                </div>
                <div class="row g-3">
                    <div class="col-12 col-sm-4">
                        <label class="form-label small fw-semibold" for="rtCity">City / Village</label>
                        <input type="text" id="rtCity" name="city" class="form-control" maxlength="100" placeholder="Runija">
                    </div>
                    <div class="col-12 col-sm-4">
                        <label class="form-label small fw-semibold" for="rtCap">Captain Name *</label>
                        <input type="text" id="rtCap" name="captain_name" class="form-control" required maxlength="150">
                    </div>
                    <div class="col-12 col-sm-4">
                        <label class="form-label small fw-semibold" for="rtPhone">WhatsApp / Mobile *</label>
                        <input type="text" id="rtPhone" name="captain_phone" class="form-control" required maxlength="20" placeholder="98XXXXXXXX">
                    </div>
                </div>
                <div>
                    <label class="form-label small fw-semibold" for="rtPlayers">Squad Player Names (one per line)</label>
                    <textarea id="rtPlayers" name="players_list" rows="5" class="form-control" placeholder="Rohit Sharma&#10;Virat Patel&#10;Arjun Verma..."></textarea>
                </div>
                <div>
                    <label class="form-label small fw-semibold" for="rtPayRef">UPI / Payment Transaction Ref (optional)</label>
                    <input type="text" id="rtPayRef" name="payment_ref" class="form-control" maxlength="120" placeholder="Leave blank if paying at ground">
                </div>
                <button type="submit" class="btn hk-btn-accent py-2" <?= $remaining <= 0 ? 'disabled' : '' ?>>
                    <?= $remaining <= 0 ? 'Registration Full' : 'Submit Team Registration' ?>
                </button>
            </form>
        </div>
    </div>
</div>
