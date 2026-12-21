<?php
/**
 * Phase 10 — Reusable Public Matches List (Live, Upcoming, Completed)
 * @var string $mode 'live'|'upcoming'|'completed'
 * @var string $heading
 * @var string $subheading
 * @var string $search
 * @var array<int, array<string, mixed>> $matches
 */
$renderLogo = static function (?string $logoPath, string $shortName, string $color = '#0B1F4D'): string {
    $safeColor = preg_match('/^#[0-9a-fA-F]{6}$/', $color) ? $color : '#0B1F4D';
    if ($logoPath !== null && $logoPath !== '') {
        return '<img src="' . e($logoPath) . '" alt="' . e($shortName) . '" class="hk-pub-logo">';
    }
    return '<span class="hk-pub-logo-fallback" style="background:' . e($safeColor) . ';">' . e(mb_strtoupper(mb_substr($shortName, 0, 3))) . '</span>';
};
$actionUrl = match ($mode) {
    'upcoming'  => '/upcoming',
    'completed' => '/results',
    default     => '/live',
};
?>
<div class="d-flex flex-column flex-md-row align-items-md-center justify-content-between gap-3 mb-4">
    <div>
        <h1 class="h3 fw-bold mb-1 d-flex align-items-center gap-2" style="color: var(--hk-primary);">
            <?php if ($mode === 'live'): ?><span class="hk-live-dot"></span><?php endif; ?>
            <?= e($heading) ?>
        </h1>
        <p class="small text-muted mb-0"><?= e($subheading) ?></p>
    </div>
    <form method="get" action="<?= e($actionUrl) ?>" class="d-flex gap-2">
        <input type="search" name="q" value="<?= e($search) ?>" class="form-control form-control-sm" placeholder="Search team, series, venue">
        <button type="submit" class="btn hk-btn-secondary btn-sm px-3">Filter</button>
    </form>
</div>

<div class="d-flex flex-wrap gap-2 mb-4">
    <a href="/live" class="btn btn-sm <?= $mode === 'live' ? 'hk-btn-primary' : 'btn-outline-secondary' ?>">Live</a>
    <a href="/upcoming" class="btn btn-sm <?= $mode === 'upcoming' ? 'hk-btn-primary' : 'btn-outline-secondary' ?>">Upcoming</a>
    <a href="/results" class="btn btn-sm <?= $mode === 'completed' ? 'hk-btn-primary' : 'btn-outline-secondary' ?>">Completed</a>
</div>

<div id="hk-public-matches-grid"
     data-mode="<?= e($mode) ?>"
     data-search="<?= e($search) ?>"
     <?= $mode === 'live' ? 'data-poll-url="/api/v1/public/live"' : '' ?>>
    <?php if ($matches === []): ?>
        <div class="hk-card hk-empty-state">
            <h2 class="h6 fw-bold">No <?= e($mode) ?> matches found</h2>
            <p class="small text-muted mb-0">Try clearing your search filter or browse public tournaments.</p>
        </div>
    <?php else: ?>
        <div class="row g-3">
            <?php foreach ($matches as $m): ?>
                <?php
                $scores = [];
                foreach ($m['innings_scores'] ?? [] as $is) {
                    $scores[(int) $is['batting_team_id']] = $is;
                }
                $sA = $scores[(int) $m['team_a_id']] ?? null;
                $sB = $scores[(int) $m['team_b_id']] ?? null;
                $linkUrl = $mode === 'completed'
                    ? '/match/' . e((string) $m['uuid']) . '/scorecard'
                    : '/match/' . e((string) $m['uuid']);
                ?>
                <div class="col-12 col-md-6 col-xl-4">
                    <div class="hk-card hk-pub-match-card p-3 h-100 d-flex flex-column justify-content-between">
                        <div>
                            <div class="d-flex justify-content-between align-items-center mb-2 small">
                                <a href="/series/<?= e((string) $m['tournament_uuid']) ?>" class="text-muted text-decoration-none text-truncate pe-2">
                                    <?= e((string) $m['tournament_name']) ?>
                                </a>
                                <span class="hk-status-pill <?= in_array((string) $m['status'], ['live', 'innings_break', 'super_over'], true) ? 'hk-status-live' : ((string) $m['status'] === 'completed' ? 'hk-status-completed' : 'hk-status-other') ?>">
                                    <?= e(ucwords(str_replace('_', ' ', (string) $m['status']))) ?>
                                </span>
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
                            <?php if (!empty($m['result_summary'])): ?>
                                <div class="small text-success fw-semibold mb-2"><?= e((string) $m['result_summary']) ?></div>
                            <?php elseif (!empty($m['scheduled_at_utc'])): ?>
                                <div class="small text-muted mb-2"><?= e(substr((string) $m['scheduled_at_utc'], 0, 16)) ?> UTC</div>
                            <?php endif; ?>
                        </div>
                        <div class="border-top pt-2 mt-2 d-flex justify-content-between align-items-center small">
                            <span class="text-muted text-truncate pe-2"><?= e((string) ($m['venue_name'] ?: ($m['organization_name'] ?? ''))) ?></span>
                            <div class="d-flex gap-2 flex-shrink-0">
                                <a href="/match/<?= e((string) $m['uuid']) ?>" class="fw-semibold text-decoration-none" style="color: var(--hk-primary);">Match Center</a>
                                <?php if ($mode === 'completed' || $sA !== null): ?>
                                    <a href="/match/<?= e((string) $m['uuid']) ?>/scorecard" class="fw-semibold text-decoration-none" style="color: var(--hk-secondary);">Scorecard</a>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</div>

<?php if ($mode === 'live'): ?>
    <div class="small text-muted text-end mt-3" id="hk-live-clock"></div>
    <script src="/assets/js/public_live.js" defer></script>
<?php endif; ?>
