<?php
/**
 * Phase 6 — Unified Create / Edit Player Form
 * @var string $mode
 * @var string $formAction
 * @var array<string, mixed> $player
 * @var array<string, string> $battingStyles
 * @var array<string, string> $roles
 * @var array<string, string> $statuses
 * @var array<string, string[]> $errors
 */
$csrf = \App\Core\Session::csrfToken();
$isEdit = $mode === 'edit';
$err = static fn (string $f): string => isset($errors[$f][0]) ? (string) $errors[$f][0] : '';
?>

<div class="d-flex justify-content-between align-items-center mb-4">
    <div>
        <h1 class="h4 fw-bold mb-1" style="color: var(--hk-primary);"><?= $isEdit ? 'Edit Player' : 'Create Player' ?></h1>
        <p class="small text-muted mb-0">Duplicate identities inside your organization (same phone or name + city) are prevented automatically.</p>
    </div>
    <a href="<?= $isEdit && !empty($player['uuid']) ? '/players/' . e((string) $player['uuid']) : '/players' ?>" class="btn btn-outline-secondary btn-sm">Back</a>
</div>

<form method="post" action="<?= e($formAction) ?>" enctype="multipart/form-data" class="hk-card p-3 p-md-4">
    <input type="hidden" name="_csrf_token" value="<?= e($csrf) ?>">
    <div class="d-flex flex-column flex-sm-row align-items-sm-center gap-3 pb-3 mb-3 border-bottom">
        <div id="plPhotoPreviewWrap" class="flex-shrink-0">
            <?php if (!empty($player['photo_path'])): ?>
                <img id="plPhotoPreviewImg" src="<?= e((string) $player['photo_path']) ?>" alt="Player photo preview" class="rounded-circle border" style="width:72px;height:72px;object-fit:cover;">
            <?php else: ?>
                <div id="plPhotoPlaceholder" class="rounded-circle border d-flex align-items-center justify-content-center fw-bold text-white" style="width:72px;height:72px;background:linear-gradient(135deg,#0b1f4d,#162b4d);font-size:1.3rem;">
                    <?= e($isEdit && !empty($player['full_name']) ? strtoupper(mb_substr((string) $player['full_name'], 0, 2)) : '+') ?>
                </div>
                <img id="plPhotoPreviewImg" src="" alt="Player photo preview" class="rounded-circle border d-none" style="width:72px;height:72px;object-fit:cover;">
            <?php endif; ?>
        </div>
        <div class="flex-grow-1">
            <label for="plPhotoInput" class="form-label small fw-bold mb-1">Player Photo (Optional &middot; PNG, JPEG, WebP &middot; Max 8 MB &middot; Auto-Crop 400&times;400)</label>
            <input type="file" id="plPhotoInput" name="photo" accept="image/png,image/jpeg,image/webp" class="form-control form-control-sm" style="max-width:340px;">
            <div class="form-text small">Upload a clear face/jersey photo — it appears on the Digital QR Card, MVP Leaderboard, Compare &amp; Public Profile.</div>
        </div>
    </div>
    <div class="row g-3">
        <div class="col-12 col-md-5">
            <label for="plName" class="form-label small fw-semibold">Player Name <span class="text-danger">*</span></label>
            <input type="text" id="plName" name="full_name" value="<?= e((string) ($player['full_name'] ?? '')) ?>" required maxlength="150" class="form-control<?= $err('full_name') ? ' is-invalid' : '' ?>">
            <?php if ($err('full_name')): ?><div class="invalid-feedback"><?= e($err('full_name')) ?></div><?php endif; ?>
        </div>
        <div class="col-6 col-md-4">
            <label for="plDisplay" class="form-label small fw-semibold">Scoreboard Short Name</label>
            <input type="text" id="plDisplay" name="display_name" value="<?= e((string) ($player['display_name'] ?? '')) ?>" maxlength="80" class="form-control" placeholder="e.g. R. Sharma">
        </div>
        <div class="col-6 col-md-3">
            <label for="plJersey" class="form-label small fw-semibold">Jersey Number</label>
            <input type="number" id="plJersey" name="jersey_number" min="0" max="999" value="<?= e((string) ($player['jersey_number'] ?? '')) ?>" class="form-control<?= $err('jersey_number') ? ' is-invalid' : '' ?>">
            <?php if ($err('jersey_number')): ?><div class="invalid-feedback"><?= e($err('jersey_number')) ?></div><?php endif; ?>
        </div>
        <div class="col-6 col-md-4">
            <label for="plRole" class="form-label small fw-semibold">Playing Role <span class="text-danger">*</span></label>
            <select id="plRole" name="player_role" class="form-select">
                <?php foreach ($roles as $k => $lbl): ?>
                    <option value="<?= e($k) ?>"<?= (string) ($player['player_role'] ?? 'all_rounder') === $k ? ' selected' : '' ?>><?= e($lbl) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-6 col-md-4">
            <label for="plBat" class="form-label small fw-semibold">Batting Style</label>
            <select id="plBat" name="batting_style" class="form-select">
                <?php foreach ($battingStyles as $k => $lbl): ?>
                    <option value="<?= e($k) ?>"<?= (string) ($player['batting_style'] ?? 'right_hand') === $k ? ' selected' : '' ?>><?= e($lbl) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-12 col-md-4">
            <label for="plBowl" class="form-label small fw-semibold">Bowling Style</label>
            <input type="text" id="plBowl" name="bowling_style" value="<?= e((string) ($player['bowling_style'] ?? '')) ?>" maxlength="80" class="form-control" placeholder="e.g. Right-arm Medium, Leg Spin">
        </div>
        <div class="col-6 col-md-3">
            <label for="plPhone" class="form-label small fw-semibold">Phone</label>
            <input type="text" id="plPhone" name="phone" value="<?= e((string) ($player['phone'] ?? '')) ?>" maxlength="30" class="form-control<?= $err('phone') ? ' is-invalid' : '' ?>">
            <?php if ($err('phone')): ?><div class="invalid-feedback"><?= e($err('phone')) ?></div><?php endif; ?>
        </div>
        <div class="col-6 col-md-3">
            <label for="plCity" class="form-label small fw-semibold">City / Village</label>
            <input type="text" id="plCity" name="city" value="<?= e((string) ($player['city'] ?? '')) ?>" maxlength="100" class="form-control">
        </div>
        <div class="col-6 col-md-3">
            <label for="plEmail" class="form-label small fw-semibold">Email</label>
            <input type="email" id="plEmail" name="email" value="<?= e((string) ($player['email'] ?? '')) ?>" maxlength="191" class="form-control<?= $err('email') ? ' is-invalid' : '' ?>">
            <?php if ($err('email')): ?><div class="invalid-feedback"><?= e($err('email')) ?></div><?php endif; ?>
        </div>
        <div class="col-6 col-md-3">
            <label for="plDob" class="form-label small fw-semibold">Date of Birth</label>
            <input type="date" id="plDob" name="date_of_birth" value="<?= e((string) ($player['date_of_birth'] ?? '')) ?>" class="form-control<?= $err('date_of_birth') ? ' is-invalid' : '' ?>">
        </div>
        <div class="col-6 col-md-3">
            <label for="plStatus" class="form-label small fw-semibold">Status</label>
            <select id="plStatus" name="status" class="form-select">
                <?php foreach ($statuses as $k => $lbl): ?>
                    <option value="<?= e($k) ?>"<?= (string) ($player['status'] ?? 'active') === $k ? ' selected' : '' ?>><?= e($lbl) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
    </div>
    <div class="d-flex justify-content-end gap-2 mt-4">
        <a href="<?= $isEdit && !empty($player['uuid']) ? '/players/' . e((string) $player['uuid']) : '/players' ?>" class="btn btn-outline-secondary">Cancel</a>
        <button type="submit" class="btn hk-btn-accent px-4"><?= $isEdit ? 'Save Changes' : 'Create Player' ?></button>
    </div>
</form>
<script>
(function () {
  'use strict';
  var input = document.getElementById('plPhotoInput');
  var img = document.getElementById('plPhotoPreviewImg');
  var ph = document.getElementById('plPhotoPlaceholder');
  if (!input || !img) return;
  input.addEventListener('change', function () {
    var file = input.files && input.files[0];
    if (!file || !file.type || file.type.indexOf('image/') !== 0) return;
    if (file.type === 'image/svg+xml') return;
    img.src = URL.createObjectURL(file);
    img.classList.remove('d-none');
    if (ph) ph.classList.add('d-none');
  });
})();
</script>
