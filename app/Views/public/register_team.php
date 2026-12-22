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

            <form method="post" action="/register-team/<?= e(rawurlencode((string) $link['public_code'])) ?>" enctype="multipart/form-data" class="d-flex flex-column gap-3">
                <input type="hidden" name="_csrf_token" value="<?= e($csrf) ?>">

                <!-- Optional Team Logo Upload -->
                <div class="d-flex align-items-center gap-3 p-2 border rounded-3 bg-light">
                    <img id="rtLogoPrev" src="" alt="" class="rounded-circle border d-none" style="width:58px;height:58px;object-fit:cover;">
                    <div id="rtLogoPh" class="rounded-circle border d-flex align-items-center justify-content-center fw-bold text-white flex-shrink-0" style="width:58px;height:58px;background:#0b1f4d;">LG</div>
                    <div class="flex-grow-1">
                        <label class="form-label small fw-bold mb-1" for="rtLogoInput">Team Logo / Photo (Optional &middot; Auto 400&times;400)</label>
                        <input type="file" id="rtLogoInput" name="team_logo" accept="image/png,image/jpeg,image/webp" class="form-control form-control-sm">
                    </div>
                </div>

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

                <!-- Player Photo Upload Rows -->
                <div class="border rounded-3 p-3 bg-light">
                    <div class="d-flex justify-content-between align-items-center mb-2">
                        <span class="small fw-bold">Players with Photos (Optional &middot; Max 16)</span>
                        <button type="button" id="rtAddPlayerBtn" class="btn btn-outline-primary btn-sm py-0 px-2">+ Add Player</button>
                    </div>
                    <div id="rtPhotoRows" class="d-flex flex-column gap-2">
                        <div class="row g-2 align-items-center">
                            <div class="col-6"><input type="text" name="photo_player_names[]" class="form-control form-control-sm" placeholder="Player Name (e.g. Rohit)" maxlength="120"></div>
                            <div class="col-6"><input type="file" name="player_photos[]" accept="image/png,image/jpeg,image/webp" class="form-control form-control-sm"></div>
                        </div>
                    </div>
                    <div class="form-text small mt-1">Phone camera photos are auto-cropped &amp; compressed to 400&times;400 WebP/JPEG.</div>
                </div>

                <div>
                    <label class="form-label small fw-semibold" for="rtPlayers">Additional Squad Names (one per line, optional)</label>
                    <textarea id="rtPlayers" name="players_list" rows="3" class="form-control" placeholder="Virat Patel&#10;Arjun Verma..."></textarea>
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
<script>
(function () {
  'use strict';
  var li = document.getElementById('rtLogoInput');
  var lp = document.getElementById('rtLogoPrev');
  var ph = document.getElementById('rtLogoPh');
  if (li && lp) {
    li.addEventListener('change', function () {
      var f = li.files && li.files[0];
      if (!f || !f.type || f.type.indexOf('image/') !== 0 || f.type === 'image/svg+xml') return;
      lp.src = URL.createObjectURL(f); lp.classList.remove('d-none'); if (ph) ph.classList.add('d-none');
    });
  }
  var addBtn = document.getElementById('rtAddPlayerBtn');
  var rows = document.getElementById('rtPhotoRows');
  if (addBtn && rows) {
    addBtn.addEventListener('click', function () {
      if (rows.children.length >= 16) return;
      var row = document.createElement('div');
      row.className = 'row g-2 align-items-center';
      var c1 = document.createElement('div'); c1.className = 'col-6';
      var n = document.createElement('input'); n.type = 'text'; n.name = 'photo_player_names[]'; n.className = 'form-control form-control-sm'; n.placeholder = 'Player Name'; n.maxLength = 120;
      c1.appendChild(n);
      var c2 = document.createElement('div'); c2.className = 'col-6';
      var f = document.createElement('input'); f.type = 'file'; f.name = 'player_photos[]'; f.accept = 'image/png,image/jpeg,image/webp'; f.className = 'form-control form-control-sm';
      c2.appendChild(f);
      row.appendChild(c1); row.appendChild(c2);
      rows.appendChild(row);
    });
  }
})();
</script>
