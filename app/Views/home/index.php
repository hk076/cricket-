<?php
/**
 * Phase 10 — Public Cricket Website Homepage
 * @var string $developer
 * @var string $founder
 * @var string $tagline
 * @var array<string, int> $counts
 * @var array<int, array<string, mixed>> $live
 * @var array<int, array<string, mixed>> $upcoming
 * @var array<int, array<string, mixed>> $completed
 * @var array<int, array<string, mixed>> $tournaments
 */
$renderLogo = static function (?string $logoPath, string $shortName, string $color = '#0B1F4D'): string {
    $safeColor = preg_match('/^#[0-9a-fA-F]{6}$/', $color) ? $color : '#0B1F4D';
    if ($logoPath !== null && $logoPath !== '') {
        return '<img src="' . e($logoPath) . '" alt="' . e($shortName) . '" class="hk-pub-logo">';
    }
    return '<span class="hk-pub-logo-fallback" style="background:' . e($safeColor) . ';">' . e(mb_strtoupper(mb_substr($shortName, 0, 3))) . '</span>';
};
?>
<section class="hk-pub-hero p-4 p-md-5 text-white mb-4">
    <div class="row align-items-center g-4">
        <div class="col-12 col-lg-7">
            <div class="small text-uppercase fw-bold mb-2" style="color:#fb923c;letter-spacing:0.12em;"><?= e($tagline) ?> &middot; PUBLIC BROADCAST PORTAL</div>
            <h1 class="display-6 fw-bold mb-2">Live Cricket Scores, Hawk-Eye 3D &amp; Verified Scorecards</h1>
            <p class="mb-4 text-white-75" style="max-width:560px;">
                Follow real-time scores, interactive 3D stadium ball tracking, pitch maps, wagon wheels, league standings, and YouTube Live streams powered by <?= e($developer) ?>.
            </p>
            <div class="d-flex flex-wrap gap-2 mb-4">
                <a href="/3d-stadium" class="btn hk-btn-accent px-4">Open 3D Match Center</a>
                <a href="/live" class="btn btn-outline-light px-4">Live Matches</a>
                <a href="/admin" class="btn btn-sm btn-outline-light px-3 d-inline-flex align-items-center opacity-75">Admin Backend &rarr;</a>
            </div>
            <div class="row g-2 text-center" style="max-width:500px;">
                <div class="col-3">
                    <div class="hk-pub-hero-stat py-2">
                        <div class="h4 fw-bold mb-0" style="color:#fb923c;"><?= (int) ($counts['live'] ?? 0) ?></div>
                        <div class="small text-white-75">Live</div>
                    </div>
                </div>
                <div class="col-3">
                    <div class="hk-pub-hero-stat py-2">
                        <div class="h4 fw-bold mb-0"><?= (int) ($counts['tournaments'] ?? 0) ?></div>
                        <div class="small text-white-75">Series</div>
                    </div>
                </div>
                <div class="col-3">
                    <div class="hk-pub-hero-stat py-2">
                        <div class="h4 fw-bold mb-0"><?= (int) ($counts['upcoming'] ?? 0) ?></div>
                        <div class="small text-white-75">Upcoming</div>
                    </div>
                </div>
                <div class="col-3">
                    <div class="hk-pub-hero-stat py-2">
                        <div class="h4 fw-bold mb-0"><?= (int) ($counts['completed'] ?? 0) ?></div>
                        <div class="small text-white-75">Results</div>
                    </div>
                </div>
            </div>
        </div>
        <div class="col-12 col-lg-5">
            <div class="hk-stadium-stage hk-stadium-stage-sm"
                 data-hk-stadium-3d="1"
                 data-camera="stadium"
                 data-auto-demo="true">
                <canvas class="hk-stadium-canvas" aria-label="Photorealistic 3D cricket stadium broadcast preview"></canvas>
                <div class="hk-stadium-hud-top">
                    <span class="hk-stadium-badge"><span class="hk-live-pip-sm"></span> HAWK-EYE 3D</span>
                </div>
                <div class="hk-stadium-callout" aria-live="polite"></div>
                <div class="hk-stadium-controls">
                    <div class="d-flex gap-1">
                        <button type="button" class="hk-shot-btn hk-shot-four" data-sim-shot="four">4</button>
                        <button type="button" class="hk-shot-btn hk-shot-six" data-sim-shot="six">6</button>
                        <button type="button" class="hk-shot-btn hk-shot-wicket" data-sim-shot="wicket">W</button>
                    </div>
                    <a href="/3d-stadium" class="hk-cam-btn is-active text-decoration-none">Full Broadcast &rarr;</a>
                </div>
            </div>
        </div>
    </div>
</section>

<!-- Mobile App Download Promo Strip -->
<section class="hk-app-promo p-3 p-md-4 mb-4" aria-label="Download HK Cricket Mobile App">
    <div class="d-flex flex-column flex-md-row align-items-start align-items-md-center justify-content-between gap-3">
        <div class="d-flex align-items-center gap-3">
            <div class="hk-app-icon-tile">
                <img src="/assets/icons/icon-192.png" alt="HK Cricket App Icon">
            </div>
            <div>
                <div class="badge bg-success-subtle text-success mb-1" style="font-size:0.65rem;letter-spacing:0.06em;">ANDROID &middot; IPHONE &middot; PC &middot; &lt; 2 MB</div>
                <h2 class="h6 fw-bold text-white mb-0">Get the HK Cricket Mobile App</h2>
                <div class="small text-white-75">Live ball-by-ball scores, 3D Hawk-Eye &amp; offline ground scoring right on your Home Screen.</div>
            </div>
        </div>
        <div class="d-flex align-items-center gap-2 flex-shrink-0">
            <a href="/download-app" class="hk-getapp-btn px-4 py-2">
                <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="7 10 12 15 17 10"/><line x1="12" y1="15" x2="12" y2="3"/></svg>
                <span>Download App</span>
            </a>
        </div>
    </div>
</section>

<!-- Quick Ground & Pro Tools Strip (1-Tap Easy Access) -->
<section class="mb-4" aria-label="Quick ground tools">
    <div class="row g-2">
        <div class="col-6 col-md-4 col-lg-2"><a href="/quick-match" class="hk-card d-block p-2 text-center text-decoration-none h-100"><div class="fw-bold small" style="color:var(--hk-primary);">&#9889; Quick Match</div><div class="text-muted" style="font-size:0.7rem;">10-Sec Scorer</div></a></div>
        <div class="col-6 col-md-4 col-lg-2"><a href="/tools/toss" class="hk-card d-block p-2 text-center text-decoration-none h-100"><div class="fw-bold small" style="color:var(--hk-primary);">&#129689; 3D Coin Toss</div><div class="text-muted" style="font-size:0.7rem;">Fair Flip</div></a></div>
        <div class="col-6 col-md-4 col-lg-2"><a href="/compare" class="hk-card d-block p-2 text-center text-decoration-none h-100"><div class="fw-bold small" style="color:var(--hk-primary);">&#9878; Compare</div><div class="text-muted" style="font-size:0.7rem;">Player &amp; Team</div></a></div>
        <div class="col-6 col-md-4 col-lg-2"><a href="/certificate" class="hk-card d-block p-2 text-center text-decoration-none h-100"><div class="fw-bold small" style="color:var(--hk-primary);">&#127942; Certificate</div><div class="text-muted" style="font-size:0.7rem;">QR Verified</div></a></div>
        <div class="col-6 col-md-4 col-lg-2"><a href="/tools/dls" class="hk-card d-block p-2 text-center text-decoration-none h-100"><div class="fw-bold small" style="color:var(--hk-primary);">&#127783; DLS Calc</div><div class="text-muted" style="font-size:0.7rem;">Rain Target</div></a></div>
        <div class="col-6 col-md-4 col-lg-2"><a href="/tools/poster" class="hk-card d-block p-2 text-center text-decoration-none h-100"><div class="fw-bold small" style="color:var(--hk-primary);">&#127912; Poster</div><div class="text-muted" style="font-size:0.7rem;">WhatsApp HD</div></a></div>
    </div>
</section>

<!-- Live Matches Strip -->
<section class="mb-5">
    <div class="d-flex justify-content-between align-items-center mb-3">
        <h2 class="h5 fw-bold mb-0 d-flex align-items-center gap-2" style="color: var(--hk-primary);">
            <span class="hk-live-dot"></span> Live Matches
        </h2>
        <a href="/live" class="small fw-semibold text-decoration-none" style="color: var(--hk-secondary);">View all &rarr;</a>
    </div>
    <?php if ($live === []): ?>
        <div class="hk-card p-4 text-center text-muted small">No matches are live right now. Check upcoming fixtures or recent results below.</div>
    <?php else: ?>
        <div class="row g-3">
            <?php foreach ($live as $m): ?>
                <?php
                $scores = [];
                foreach ($m['innings_scores'] ?? [] as $is) {
                    $scores[(int) $is['batting_team_id']] = $is;
                }
                $sA = $scores[(int) $m['team_a_id']] ?? null;
                $sB = $scores[(int) $m['team_b_id']] ?? null;
                ?>
                <div class="col-12 col-md-6 col-xl-4">
                    <a href="/match/<?= e((string) $m['uuid']) ?>" class="hk-card hk-pub-match-card d-block p-3 text-decoration-none text-dark h-100">
                        <div class="d-flex justify-content-between align-items-center mb-2 small">
                            <span class="text-muted text-truncate pe-2"><?= e((string) $m['tournament_name']) ?></span>
                            <span class="hk-pub-live-badge flex-shrink-0"><?= e(strtoupper(str_replace('_', ' ', (string) $m['status']))) ?></span>
                        </div>
                        <div class="d-flex align-items-center justify-content-between mb-2">
                            <div class="d-flex align-items-center gap-2 text-truncate">
                                <?= $renderLogo($m['team_a_logo'] ?? null, (string) $m['team_a_short'], (string) ($m['team_a_color'] ?? '#0B1F4D')) ?>
                                <span class="fw-semibold text-truncate"><?= e((string) $m['team_a_name']) ?></span>
                            </div>
                            <span class="fw-bold ms-2 flex-shrink-0">
                                <?= $sA ? ((int) $sA['total_runs'] . '/' . (int) $sA['wickets_lost'] . ' <span class="small fw-normal text-muted">(' . e((string) $sA['overs_text']) . ')</span>') : '—' ?>
                            </span>
                        </div>
                        <div class="d-flex align-items-center justify-content-between mb-2">
                            <div class="d-flex align-items-center gap-2 text-truncate">
                                <?= $renderLogo($m['team_b_logo'] ?? null, (string) $m['team_b_short'], (string) ($m['team_b_color'] ?? '#FF7A00')) ?>
                                <span class="fw-semibold text-truncate"><?= e((string) $m['team_b_name']) ?></span>
                            </div>
                            <span class="fw-bold ms-2 flex-shrink-0">
                                <?= $sB ? ((int) $sB['total_runs'] . '/' . (int) $sB['wickets_lost'] . ' <span class="small fw-normal text-muted">(' . e((string) $sB['overs_text']) . ')</span>') : '—' ?>
                            </span>
                        </div>
                        <div class="small text-muted border-top pt-2 mt-2 d-flex justify-content-between">
                            <span class="text-truncate"><?= e((string) ($m['venue_name'] ?: ($m['stage_name'] ?: 'Match Center'))) ?></span>
                            <span class="fw-semibold" style="color: var(--hk-secondary);">Watch Live &rarr;</span>
                        </div>
                    </a>
                </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</section>

<!-- Featured Tournaments -->
<section class="mb-5">
    <div class="d-flex justify-content-between align-items-center mb-3">
        <h2 class="h5 fw-bold mb-0" style="color: var(--hk-primary);">Featured Tournaments</h2>
        <a href="/series" class="small fw-semibold text-decoration-none" style="color: var(--hk-secondary);">All tournaments &rarr;</a>
    </div>
    <?php if ($tournaments === []): ?>
        <div class="hk-card p-4 text-center text-muted small">Public tournaments will appear here once published by organizers.</div>
    <?php else: ?>
        <div class="row g-3">
            <?php foreach ($tournaments as $t): ?>
                <div class="col-12 col-md-6 col-lg-4">
                    <a href="/series/<?= e((string) $t['uuid']) ?>" class="hk-card hk-pub-match-card d-block overflow-hidden text-decoration-none text-dark h-100">
                        <?php if (!empty($t['banner_path'])): ?>
                            <div class="hk-pub-banner-sm" style="background-image:url('<?= e((string) $t['banner_path']) ?>');"></div>
                        <?php else: ?>
                            <div class="hk-pub-banner-sm hk-pub-banner-default"></div>
                        <?php endif; ?>
                        <div class="p-3">
                            <div class="d-flex justify-content-between align-items-start gap-2 mb-1">
                                <h3 class="h6 fw-bold mb-0" style="color: var(--hk-primary);"><?= e((string) $t['name']) ?></h3>
                                <span class="hk-status-pill <?= (string) $t['status'] === 'live' ? 'hk-status-live' : 'hk-status-other' ?>">
                                    <?= e(ucfirst((string) $t['status'])) ?>
                                </span>
                            </div>
                            <div class="small text-muted mb-2"><?= e((string) $t['organization_name']) ?> &middot; <?= (int) $t['overs_per_innings'] ?> overs</div>
                            <div class="d-flex gap-3 small text-muted">
                                <span><strong><?= (int) $t['teams_count'] ?></strong> teams</span>
                                <span><strong><?= (int) $t['matches_count'] ?></strong> matches</span>
                            </div>
                        </div>
                    </a>
                </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</section>

<div class="row g-4">
    <!-- Upcoming -->
    <div class="col-12 col-lg-6">
        <div class="d-flex justify-content-between align-items-center mb-3">
            <h2 class="h5 fw-bold mb-0" style="color: var(--hk-primary);">Upcoming Fixtures</h2>
            <a href="/upcoming" class="small fw-semibold text-decoration-none" style="color: var(--hk-secondary);">More &rarr;</a>
        </div>
        <div class="hk-card p-3">
            <?php if ($upcoming === []): ?>
                <div class="small text-muted py-3 text-center">No upcoming fixtures scheduled yet.</div>
            <?php else: ?>
                <div class="list-group list-group-flush">
                    <?php foreach ($upcoming as $m): ?>
                        <a href="/match/<?= e((string) $m['uuid']) ?>" class="list-group-item list-group-item-action px-0 py-2">
                            <div class="d-flex justify-content-between small text-muted mb-1">
                                <span class="text-truncate"><?= e((string) $m['tournament_name']) ?></span>
                                <span class="flex-shrink-0"><?= !empty($m['scheduled_at_utc']) ? e(substr((string) $m['scheduled_at_utc'], 0, 16) . ' UTC') : 'TBA' ?></span>
                            </div>
                            <div class="fw-semibold small" style="color: var(--hk-primary);">
                                <?= e((string) $m['team_a_name']) ?> <span class="hk-brand-accent">vs</span> <?= e((string) $m['team_b_name']) ?>
                            </div>
                            <?php if (!empty($m['venue_name'])): ?>
                                <div class="small text-muted"><?= e((string) $m['venue_name']) ?></div>
                            <?php endif; ?>
                        </a>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <!-- Completed Results -->
    <div class="col-12 col-lg-6">
        <div class="d-flex justify-content-between align-items-center mb-3">
            <h2 class="h5 fw-bold mb-0" style="color: var(--hk-primary);">Recent Results</h2>
            <a href="/results" class="small fw-semibold text-decoration-none" style="color: var(--hk-secondary);">More &rarr;</a>
        </div>
        <div class="hk-card p-3">
            <?php if ($completed === []): ?>
                <div class="small text-muted py-3 text-center">No completed matches yet.</div>
            <?php else: ?>
                <div class="list-group list-group-flush">
                    <?php foreach ($completed as $m): ?>
                        <a href="/match/<?= e((string) $m['uuid']) ?>/scorecard" class="list-group-item list-group-item-action px-0 py-2">
                            <div class="d-flex justify-content-between small text-muted mb-1">
                                <span class="text-truncate"><?= e((string) $m['tournament_name']) ?></span>
                                <span class="flex-shrink-0"><?= e(ucwords(str_replace('_', ' ', (string) $m['status']))) ?></span>
                            </div>
                            <div class="fw-semibold small" style="color: var(--hk-primary);">
                                <?= e((string) $m['team_a_short']) ?> vs <?= e((string) $m['team_b_short']) ?>
                            </div>
                            <div class="small text-success"><?= e((string) ($m['result_summary'] ?: 'View full verified scorecard')) ?></div>
                        </a>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>
