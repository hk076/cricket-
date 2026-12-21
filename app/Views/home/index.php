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
<section class="hk-pub-hero p-4 p-md-5 rounded-4 text-white mb-4">
    <div class="row align-items-center g-4">
        <div class="col-12 col-lg-8">
            <div class="text-uppercase small fw-semibold hk-brand-accent mb-2"><?= e($tagline) ?></div>
            <h1 class="display-6 fw-bold mb-2">Live Cricket Scores, Tournaments &amp; Verified Scorecards</h1>
            <p class="mb-4 text-white-75">
                Follow ball-by-ball action, league standings, net run rates, player stats, and public fixtures across tournaments powered by <?= e($developer) ?>.
            </p>
            <div class="d-flex flex-wrap gap-2">
                <a href="/live" class="btn hk-btn-accent px-4">Live Matches</a>
                <a href="/series" class="btn btn-outline-light px-4">Browse Tournaments</a>
            </div>
        </div>
        <div class="col-12 col-lg-4">
            <div class="row g-2 text-center">
                <div class="col-6">
                    <div class="hk-pub-hero-stat">
                        <div class="h3 fw-bold mb-0 hk-brand-accent"><?= (int) ($counts['live'] ?? 0) ?></div>
                        <div class="small text-white-75">Live Now</div>
                    </div>
                </div>
                <div class="col-6">
                    <div class="hk-pub-hero-stat">
                        <div class="h3 fw-bold mb-0"><?= (int) ($counts['tournaments'] ?? 0) ?></div>
                        <div class="small text-white-75">Tournaments</div>
                    </div>
                </div>
                <div class="col-6">
                    <div class="hk-pub-hero-stat">
                        <div class="h3 fw-bold mb-0"><?= (int) ($counts['upcoming'] ?? 0) ?></div>
                        <div class="small text-white-75">Upcoming</div>
                    </div>
                </div>
                <div class="col-6">
                    <div class="hk-pub-hero-stat">
                        <div class="h3 fw-bold mb-0"><?= (int) ($counts['completed'] ?? 0) ?></div>
                        <div class="small text-white-75">Results</div>
                    </div>
                </div>
            </div>
        </div>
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
