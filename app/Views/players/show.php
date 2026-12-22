<?php
/**
 * Phase 6 — Player Profile, Photo Upload, Career Stats & Historical Membership View
 * @var array<string, mixed> $player
 * @var array<string, int|float|string> $stats
 * @var array<int, array<string, mixed>> $history
 * @var array<string, string> $battingStyles
 * @var array<string, string> $roles
 * @var bool $canManage
 */
$csrf = \App\Core\Session::csrfToken();
$pUuid = (string) $player['uuid'];
?>

<!-- Profile Header -->
<section class="hk-card p-3 p-md-4 mb-4">
    <div class="d-flex flex-column flex-md-row align-items-md-center justify-content-between gap-3">
        <div class="d-flex align-items-center gap-3">
            <?php if (!empty($player['photo_path'])): ?>
                <img id="plShowAvatar" src="<?= e((string) $player['photo_path']) ?>" alt="<?= e((string) $player['full_name']) ?>" class="hk-tourn-logo-lg rounded-circle" style="object-fit:cover;">
            <?php else: ?>
                <div id="plShowPlaceholder" class="hk-tourn-logo-lg hk-tourn-thumb-fallback rounded-circle fs-4"><?= e(strtoupper(mb_substr((string) $player['full_name'], 0, 2))) ?></div>
                <img id="plShowAvatar" src="" alt="<?= e((string) $player['full_name']) ?>" class="hk-tourn-logo-lg rounded-circle d-none" style="object-fit:cover;">
            <?php endif; ?>
            <div>
                <div class="d-flex align-items-center gap-2 mb-1">
                    <span class="hk-status-pill hk-status-upcoming"><?= e($roles[(string) $player['player_role']] ?? (string) $player['player_role']) ?></span>
                    <span class="hk-status-pill <?= $player['status'] === 'active' ? 'hk-status-completed' : 'hk-status-other' ?>"><?= e(ucfirst((string) $player['status'])) ?></span>
                    <?php if ($player['jersey_number'] !== null): ?><span class="small fw-semibold text-muted">#<?= (int) $player['jersey_number'] ?></span><?php endif; ?>
                </div>
                <h1 class="h4 fw-bold mb-0" style="color: var(--hk-primary);"><?= e((string) $player['full_name']) ?></h1>
                <div class="small text-muted">
                    <?= e($battingStyles[(string) $player['batting_style']] ?? 'Unspecified') ?>
                    <?php if (!empty($player['bowling_style'])): ?> &middot; <?= e((string) $player['bowling_style']) ?><?php endif; ?>
                    <?php if (!empty($player['city'])): ?> &middot; <?= e((string) $player['city']) ?><?php endif; ?>
                    <?php if (!empty($player['phone'])): ?> &middot; <?= e((string) $player['phone']) ?><?php endif; ?>
                </div>
            </div>
        </div>
        <div class="d-flex gap-2">
            <a href="/players" class="btn btn-outline-secondary btn-sm">All Players</a>
            <?php if ($canManage): ?>
                <a href="/players/<?= e($pUuid) ?>/edit" class="btn hk-btn-primary btn-sm px-3">Edit Profile</a>
            <?php endif; ?>
        </div>
    </div>

    <?php if ($canManage): ?>
        <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mt-3 pt-3 border-top">
            <form method="post" action="/players/<?= e($pUuid) ?>/photo" enctype="multipart/form-data" class="d-flex flex-wrap align-items-center gap-2 m-0">
                <input type="hidden" name="_csrf_token" value="<?= e($csrf) ?>">
                <span class="small fw-semibold">Update Photo (PNG/JPEG/WebP, max 8 MB &middot; auto 400&times;400):</span>
                <input type="file" id="plShowPhotoInput" name="photo" accept="image/png,image/jpeg,image/webp" required class="form-control form-control-sm" style="max-width:260px;">
                <button type="submit" class="btn hk-btn-primary btn-sm">Upload Photo</button>
            </form>
            <?php if (!empty($player['photo_path'])): ?>
                <form method="post" action="/players/<?= e($pUuid) ?>/photo/remove" class="m-0">
                    <input type="hidden" name="_csrf_token" value="<?= e($csrf) ?>">
                    <button type="submit" class="btn btn-outline-danger btn-sm">Remove Photo</button>
                </form>
            <?php endif; ?>
        </div>
        <script>
        (function () {
          'use strict';
          var inp = document.getElementById('plShowPhotoInput');
          var av = document.getElementById('plShowAvatar');
          var ph = document.getElementById('plShowPlaceholder');
          if (!inp || !av) return;
          inp.addEventListener('change', function () {
            var f = inp.files && inp.files[0];
            if (!f || !f.type || f.type.indexOf('image/') !== 0 || f.type === 'image/svg+xml') return;
            av.src = URL.createObjectURL(f);
            av.classList.remove('d-none');
            if (ph) ph.classList.add('d-none');
          });
        })();
        </script>
    <?php endif; ?>
</section>

<!-- Career Statistics (Live Aggregated from player_match_statistics) -->
<section class="row g-3 mb-4">
    <div class="col-12 col-lg-4">
        <div class="hk-card p-3 h-100">
            <h2 class="h6 fw-bold mb-3">Batting Summary</h2>
            <div class="row g-2 small">
                <div class="col-6"><span class="text-muted">Matches:</span> <strong><?= (int) $stats['matches'] ?></strong></div>
                <div class="col-6"><span class="text-muted">Innings:</span> <strong><?= (int) $stats['innings'] ?></strong></div>
                <div class="col-6"><span class="text-muted">Runs:</span> <strong><?= (int) $stats['runs'] ?></strong></div>
                <div class="col-6"><span class="text-muted">Highest:</span> <strong><?= (int) $stats['highest_score'] ?></strong></div>
                <div class="col-6"><span class="text-muted">Average:</span> <strong><?= number_format((float) $stats['batting_average'], 2) ?></strong></div>
                <div class="col-6"><span class="text-muted">Strike Rate:</span> <strong><?= number_format((float) $stats['strike_rate'], 2) ?></strong></div>
                <div class="col-6"><span class="text-muted">4s / 6s:</span> <strong><?= (int) $stats['fours'] ?> / <?= (int) $stats['sixes'] ?></strong></div>
            </div>
        </div>
    </div>
    <div class="col-12 col-lg-4">
        <div class="hk-card p-3 h-100">
            <h2 class="h6 fw-bold mb-3">Bowling Summary</h2>
            <div class="row g-2 small">
                <div class="col-6"><span class="text-muted">Overs:</span> <strong><?= e((string) $stats['overs_bowled_text']) ?></strong></div>
                <div class="col-6"><span class="text-muted">Wickets:</span> <strong><?= (int) $stats['wickets'] ?></strong></div>
                <div class="col-6"><span class="text-muted">Runs Conceded:</span> <strong><?= (int) $stats['runs_conceded'] ?></strong></div>
                <div class="col-6"><span class="text-muted">Maidens:</span> <strong><?= (int) $stats['maidens'] ?></strong></div>
                <div class="col-6"><span class="text-muted">Economy:</span> <strong><?= number_format((float) $stats['economy_rate'], 2) ?></strong></div>
            </div>
        </div>
    </div>
    <div class="col-12 col-lg-4">
        <div class="hk-card p-3 h-100">
            <h2 class="h6 fw-bold mb-3">Fielding Summary</h2>
            <div class="row g-2 small">
                <div class="col-6"><span class="text-muted">Catches:</span> <strong><?= (int) $stats['catches'] ?></strong></div>
                <div class="col-6"><span class="text-muted">Stumpings:</span> <strong><?= (int) $stats['stumpings'] ?></strong></div>
                <div class="col-6"><span class="text-muted">Run Outs:</span> <strong><?= (int) $stats['run_outs'] ?></strong></div>
            </div>
            <?php if ((int) $stats['matches'] === 0): ?>
                <div class="small text-muted mt-3">Live statistics populate automatically once scored matches are recorded.</div>
            <?php endif; ?>
        </div>
    </div>
</section>

<!-- Historical Team & Tournament Memberships -->
<section class="hk-card p-3 p-md-4">
    <h2 class="h5 fw-bold mb-1">Team &amp; Tournament History</h2>
    <p class="small text-muted mb-3">Preserved across every club roster and tournament season.</p>

    <?php if ($history === []): ?>
        <div class="hk-empty-state py-3"><div class="small">This player has not been added to any team squad yet.</div></div>
    <?php else: ?>
        <div class="table-responsive">
            <table class="table table-sm hk-table mb-0">
                <thead>
                    <tr>
                        <th>Team</th>
                        <th>Scope / Tournament</th>
                        <th>Role / Tag</th>
                        <th>Jersey</th>
                        <th>Status</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($history as $h): ?>
                        <tr>
                            <td><a href="/teams/<?= e((string) $h['team_uuid']) ?>" class="fw-semibold text-decoration-none" style="color: var(--hk-primary);"><?= e((string) $h['team_name']) ?></a></td>
                            <td class="small"><?= !empty($h['tournament_name']) ? e((string) $h['tournament_name']) : 'Club Roster' ?></td>
                            <td class="small">
                                <?php if (!empty($h['is_captain'])): ?><span class="hk-status-pill hk-status-live">Captain</span><?php endif; ?>
                                <?php if (!empty($h['is_vice_captain'])): ?><span class="hk-status-pill hk-status-upcoming">Vice Captain</span><?php endif; ?>
                                <?php if (!empty($h['is_wicket_keeper'])): ?><span class="hk-status-pill hk-status-other">WK</span><?php endif; ?>
                                <?php if (empty($h['is_captain']) && empty($h['is_vice_captain']) && empty($h['is_wicket_keeper'])): ?>Squad Player<?php endif; ?>
                            </td>
                            <td class="small"><?= $h['jersey_number'] !== null ? '#' . (int) $h['jersey_number'] : '—' ?></td>
                            <td><span class="hk-status-pill <?= $h['status'] === 'active' ? 'hk-status-completed' : 'hk-status-other' ?>"><?= e(ucfirst((string) $h['status'])) ?></span></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>
