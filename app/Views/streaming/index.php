<?php
/**
 * Phase 12 — Organizer Streaming & 3D OBS Broadcast Hub
 * @var array<string, mixed> $hub
 * @var string|null $newOverlayToken
 * @var bool $canManage
 */
$csrf = \App\Core\Session::csrfToken();
$links = is_array($hub['links'] ?? null) ? $hub['links'] : [];
$matches = is_array($hub['matches'] ?? null) ? $hub['matches'] : [];
$platforms = is_array($hub['platforms'] ?? null) ? $hub['platforms'] : [];
$filter = (string) ($hub['filter'] ?? '');
$scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
$host = (string) ($_SERVER['HTTP_HOST'] ?? 'localhost:8080');
$baseOrigin = $scheme . '://' . $host;
?>
<div class="d-flex flex-column flex-md-row align-items-md-center justify-content-between gap-2 mb-4">
    <div>
        <div class="small text-uppercase fw-semibold hk-brand-accent mb-1">Phase 12 &middot; Broadcast Studio</div>
        <h1 class="h4 fw-bold mb-1" style="color: var(--hk-primary);">YouTube Live &amp; 3D OBS Broadcast Overlays</h1>
        <p class="small text-muted mb-0">Embed YouTube Live streams on public match pages and generate secure, token-authenticated 3D OBS Browser Source overlays.</p>
    </div>
    <div class="d-flex flex-wrap gap-2">
        <a href="/3d-stadium" class="btn hk-btn-accent btn-sm px-3" target="_blank" rel="noopener">Preview 3D Stadium</a>
        <a href="/matches" class="btn btn-outline-secondary btn-sm">Matches</a>
    </div>
</div>

<?php if ($newOverlayToken !== null && $newOverlayToken !== ''): ?>
    <?php
    $overlayLower = $baseOrigin . '/overlay/' . rawurlencode($newOverlayToken) . '?bg=transparent&theme=navy&mode=lower-third';
    $overlayCorner = $baseOrigin . '/overlay/' . rawurlencode($newOverlayToken) . '?bg=transparent&theme=navy&mode=corner-bug';
    $overlayChroma = $baseOrigin . '/overlay/' . rawurlencode($newOverlayToken) . '?bg=chroma&theme=emerald&mode=lower-third';
    ?>
    <section class="hk-card hk-card-3d p-4 mb-4 border-warning" style="border-width: 2px;">
        <div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-2">
            <div>
                <span class="badge bg-warning text-dark mb-1">Shown Only Once</span>
                <h2 class="h6 fw-bold mb-0" style="color: var(--hk-primary);">Your New OBS Broadcast Overlay URLs</h2>
            </div>
            <a href="<?= e('/overlay/' . rawurlencode($newOverlayToken) . '?bg=dark&theme=navy&mode=lower-third') ?>" target="_blank" rel="noopener" class="btn hk-btn-primary btn-sm">Open Preview</a>
        </div>
        <p class="small text-muted mb-3">For security, only the SHA-256 hash of this token is stored. Copy your preferred OBS Browser Source URL now (Recommended OBS size: <code>1920 x 1080</code>).</p>
        <div class="mb-2">
            <label class="form-label small fw-semibold mb-1" for="hkObsLowerUrl">3D Lower-Third (Transparent)</label>
            <div class="input-group input-group-sm">
                <input type="text" id="hkObsLowerUrl" class="form-control hk-mono" readonly value="<?= e($overlayLower) ?>">
                <button type="button" class="btn hk-btn-primary" data-copy-target="hkObsLowerUrl">Copy</button>
            </div>
        </div>
        <div class="mb-2">
            <label class="form-label small fw-semibold mb-1" for="hkObsCornerUrl">Corner Bug (Top-Left Compact)</label>
            <div class="input-group input-group-sm">
                <input type="text" id="hkObsCornerUrl" class="form-control hk-mono" readonly value="<?= e($overlayCorner) ?>">
                <button type="button" class="btn btn-outline-primary" data-copy-target="hkObsCornerUrl">Copy</button>
            </div>
        </div>
        <div>
            <label class="form-label small fw-semibold mb-1" for="hkObsChromaUrl">Chroma Key Green Screen (Emerald 3D)</label>
            <div class="input-group input-group-sm">
                <input type="text" id="hkObsChromaUrl" class="form-control hk-mono" readonly value="<?= e($overlayChroma) ?>">
                <button type="button" class="btn btn-outline-success" data-copy-target="hkObsChromaUrl">Copy</button>
            </div>
        </div>
    </section>
<?php endif; ?>

<div class="row g-4">
    <!-- Add Stream / Create OBS Overlay Form -->
    <?php if ($canManage): ?>
    <div class="col-12 col-lg-5">
        <section class="hk-card hk-card-3d p-4 h-100">
            <h2 class="h6 fw-bold mb-3" style="color: var(--hk-primary);">Add Stream or 3D OBS Overlay</h2>
            <?php if ($matches === []): ?>
                <div class="alert alert-light border small mb-0">Schedule a match first to configure YouTube Live or OBS broadcast overlays.</div>
            <?php else: ?>
                <form method="post" action="/streaming" class="d-flex flex-column gap-3" id="hkStreamForm">
                    <input type="hidden" name="_csrf_token" value="<?= e($csrf) ?>">
                    <div>
                        <label for="stMatch" class="form-label small fw-semibold">Match</label>
                        <select id="stMatch" name="match_uuid" class="form-select form-select-sm" required>
                            <?php foreach ($matches as $m): ?>
                                <?php $mu = (string) $m['uuid']; ?>
                                <option value="<?= e($mu) ?>"<?= $filter === $mu ? ' selected' : '' ?>>
                                    <?= $m['match_number'] !== null ? 'M' . (int) $m['match_number'] . ': ' : '' ?><?= e((string) $m['team_a_short']) ?> vs <?= e((string) $m['team_b_short']) ?> (<?= e((string) $m['tournament_name']) ?>) — <?= e(ucfirst((string) $m['status'])) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div>
                        <label for="stPlatform" class="form-label small fw-semibold">Platform / Type</label>
                        <select id="stPlatform" name="platform" class="form-select form-select-sm" required>
                            <?php foreach ($platforms as $k => $lbl): ?>
                                <option value="<?= e($k) ?>"><?= e($lbl) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div>
                        <label for="stLabel" class="form-label small fw-semibold">Broadcast Label</label>
                        <input type="text" id="stLabel" name="label" maxlength="120" class="form-control form-control-sm" placeholder="e.g. Main Ground Camera HD">
                    </div>
                    <div id="stUrlWrap">
                        <label for="stUrl" class="form-label small fw-semibold">HTTPS Stream URL</label>
                        <input type="url" id="stUrl" name="stream_url" maxlength="500" class="form-control form-control-sm" placeholder="https://www.youtube.com/watch?v=...">
                        <div class="form-text small">Supports YouTube Live, watch, youtu.be, embed, Facebook Live, Twitch, or HTTPS streams.</div>
                    </div>
                    <div id="stExpiryWrap" class="d-none">
                        <label for="stExpiry" class="form-label small fw-semibold">Overlay Token Expiry</label>
                        <select id="stExpiry" name="expiry_hours" class="form-select form-select-sm">
                            <option value="12">12 Hours</option>
                            <option value="24" selected>24 Hours (Match Day)</option>
                            <option value="72">3 Days</option>
                            <option value="168">7 Days (Tournament Week)</option>
                            <option value="720">30 Days</option>
                            <option value="0">Never Expire (Manual Revoke)</option>
                        </select>
                    </div>
                    <div class="form-check">
                        <input class="form-check-input" type="checkbox" id="stPrimary" name="is_primary" value="1" checked>
                        <label class="form-check-label small" for="stPrimary">Set as primary stream for this match</label>
                    </div>
                    <button type="submit" class="btn hk-btn-accent btn-sm py-2">Create Stream / Generate Token</button>
                </form>
            <?php endif; ?>
        </section>
    </div>
    <?php endif; ?>

    <!-- Active Links Table -->
    <div class="col-12 <?= $canManage ? 'col-lg-7' : '' ?>">
        <section class="hk-card hk-card-3d overflow-hidden h-100">
            <div class="px-3 px-md-4 py-3 border-bottom d-flex justify-content-between align-items-center" style="background: #f8fafd;">
                <h2 class="h6 fw-bold mb-0" style="color: var(--hk-primary);">Configured Streams &amp; Overlays (<?= count($links) ?>)</h2>
                <?php if ($filter !== ''): ?>
                    <a href="/streaming" class="small text-decoration-none">Show all matches</a>
                <?php endif; ?>
            </div>
            <?php if ($links === []): ?>
                <div class="p-4 text-center text-muted small">
                    No streaming links or OBS overlays configured yet. Add a YouTube Live URL or generate a 3D OBS Browser Source token.
                </div>
            <?php else: ?>
                <div class="table-responsive">
                    <table class="table table-sm hk-table mb-0 align-middle">
                        <thead>
                            <tr>
                                <th>Match &amp; Label</th>
                                <th>Type</th>
                                <th>Status</th>
                                <?php if ($canManage): ?><th class="text-end">Actions</th><?php endif; ?>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($links as $lnk): ?>
                                <?php
                                $isObs = (string) $lnk['platform'] === 'obs_overlay';
                                $isActive = !empty($lnk['is_active']);
                                $lu = (string) $lnk['uuid'];
                                ?>
                                <tr>
                                    <td class="small">
                                        <div class="fw-semibold" style="color: var(--hk-primary);">
                                            <?= e((string) $lnk['team_a_short']) ?> vs <?= e((string) $lnk['team_b_short']) ?>
                                            <?php if (!empty($lnk['is_primary'])): ?>
                                                <span class="badge bg-primary-subtle text-primary ms-1">Primary</span>
                                            <?php endif; ?>
                                        </div>
                                        <div><?= e((string) $lnk['label']) ?></div>
                                        <?php if (!$isObs && !empty($lnk['stream_url'])): ?>
                                            <div class="text-muted text-truncate" style="max-width: 240px; font-size: 0.72rem;"><?= e((string) $lnk['stream_url']) ?></div>
                                        <?php elseif ($isObs): ?>
                                            <div class="text-muted" style="font-size: 0.72rem;">
                                                Token: <?= !empty($lnk['has_overlay_token']) ? 'SHA-256 secured' : 'Missing' ?>
                                                &middot; Expires: <?= !empty($lnk['expires_at_utc']) ? e(substr((string) $lnk['expires_at_utc'], 0, 16) . ' UTC') : 'Never' ?>
                                            </div>
                                        <?php endif; ?>
                                    </td>
                                    <td class="small">
                                        <span class="hk-status-pill <?= $isObs ? 'hk-status-upcoming' : 'hk-status-other' ?>">
                                            <?= e($platforms[(string) $lnk['platform']] ?? (string) $lnk['platform']) ?>
                                        </span>
                                    </td>
                                    <td>
                                        <span class="hk-status-pill <?= $isActive ? 'hk-status-live' : 'hk-status-other' ?>">
                                            <?= $isActive ? 'Active' : 'Paused' ?>
                                        </span>
                                    </td>
                                    <?php if ($canManage): ?>
                                    <td class="text-end text-nowrap">
                                        <form method="post" action="/streaming/<?= e($lu) ?>/toggle" class="d-inline m-0">
                                            <input type="hidden" name="_csrf_token" value="<?= e($csrf) ?>">
                                            <button type="submit" class="btn btn-outline-secondary btn-sm py-0 px-2"><?= $isActive ? 'Pause' : 'Activate' ?></button>
                                        </form>
                                        <?php if ($isObs): ?>
                                            <form method="post" action="/streaming/<?= e($lu) ?>/rotate-token" class="d-inline m-0">
                                                <input type="hidden" name="_csrf_token" value="<?= e($csrf) ?>">
                                                <input type="hidden" name="expiry_hours" value="24">
                                                <button type="submit" class="btn btn-outline-warning btn-sm py-0 px-2">Rotate Key</button>
                                            </form>
                                        <?php endif; ?>
                                        <form method="post" action="/streaming/<?= e($lu) ?>/delete" class="d-inline m-0">
                                            <input type="hidden" name="_csrf_token" value="<?= e($csrf) ?>">
                                            <button type="submit" class="btn btn-outline-danger btn-sm py-0 px-2">Delete</button>
                                        </form>
                                    </td>
                                    <?php endif; ?>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </section>
    </div>
</div>

<!-- OBS Setup Guide -->
<section class="hk-card hk-card-3d p-4 mt-4">
    <h2 class="h6 fw-bold mb-2" style="color: var(--hk-primary);">OBS Studio Setup Guide (3D Broadcast Scoreboard)</h2>
    <div class="row g-3 small text-muted">
        <div class="col-12 col-md-4">
            <strong class="text-dark d-block mb-1">1. Generate Overlay Token</strong>
            Choose <em>OBS Browser Overlay (3D)</em> above for your live match. Each URL contains a 192-bit cryptographic key.
        </div>
        <div class="col-12 col-md-4">
            <strong class="text-dark d-block mb-1">2. Add Browser Source in OBS</strong>
            In OBS Studio, click <strong>+ &rarr; Browser</strong>, paste the overlay URL, set Width <code>1920</code>, Height <code>1080</code>, and check <em>Shutdown source when not visible</em>.
        </div>
        <div class="col-12 col-md-4">
            <strong class="text-dark d-block mb-1">3. Switch Themes &amp; Modes</strong>
            Append <code>?mode=lower-third|corner-bug</code>, <code>&amp;bg=transparent|chroma|dark</code>, or <code>&amp;theme=navy|emerald|dark</code> to customize your broadcast!
        </div>
    </div>
</section>

<script>
(function () {
  'use strict';
  var platSel = document.getElementById('stPlatform');
  var urlWrap = document.getElementById('stUrlWrap');
  var urlInput = document.getElementById('stUrl');
  var expWrap = document.getElementById('stExpiryWrap');

  function syncFields() {
    if (!platSel) return;
    var isObs = platSel.value === 'obs_overlay';
    if (urlWrap) urlWrap.classList.toggle('d-none', isObs);
    if (expWrap) expWrap.classList.toggle('d-none', !isObs);
    if (urlInput) urlInput.required = !isObs;
  }
  if (platSel) {
    platSel.addEventListener('change', syncFields);
    syncFields();
  }

  document.querySelectorAll('[data-copy-target]').forEach(function (btn) {
    btn.addEventListener('click', function () {
      var id = btn.getAttribute('data-copy-target');
      var input = id ? document.getElementById(id) : null;
      if (!input) return;
      input.select();
      if (navigator.clipboard && navigator.clipboard.writeText) {
        navigator.clipboard.writeText(input.value).then(function () {
          var orig = btn.textContent;
          btn.textContent = 'Copied!';
          window.setTimeout(function () { btn.textContent = orig; }, 1600);
        }).catch(function () {});
      }
    });
  });
})();
</script>
