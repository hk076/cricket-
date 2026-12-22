<?php
/**
 * Phase 10 — Public Player Profile (stats from public tournaments only; zero PII)
 * @var array<string, mixed> $profile
 */
$p = $profile['player'];
$c = $profile['career'];
$teams = $profile['teams'];
$initials = mb_strtoupper(mb_substr((string) $p['full_name'], 0, 2));
?>
<section class="hk-card p-3 p-md-4 mb-4">
    <div class="d-flex flex-column flex-md-row align-items-md-center gap-3">
        <?php if (!empty($p['photo_path'])): ?>
            <img src="<?= e((string) $p['photo_path']) ?>" alt="<?= e((string) $p['full_name']) ?>" class="hk-tourn-logo-lg rounded-circle">
        <?php else: ?>
            <div class="hk-pub-logo-xl rounded-circle" style="background: var(--hk-primary);"><?= e($initials) ?></div>
        <?php endif; ?>
        <div>
            <div class="small text-muted mb-1"><?= e((string) $p['organization_name']) ?></div>
            <h1 class="h3 fw-bold mb-1" style="color: var(--hk-primary);">
                <?= e((string) $p['full_name']) ?>
                <?php if (!empty($p['jersey_number'])): ?>
                    <span class="hk-brand-accent fs-5 ms-1">#<?= (int) $p['jersey_number'] ?></span>
                <?php endif; ?>
            </h1>
            <div class="d-flex flex-wrap gap-2 small text-muted">
                <span class="badge bg-light text-dark border"><?= e(ucwords(str_replace('_', ' ', (string) $p['player_role']))) ?></span>
                <span>Bat: <?= e(ucwords(str_replace('_', ' ', (string) $p['batting_style']))) ?></span>
                <?php if (!empty($p['bowling_style'])): ?><span>&middot; Bowl: <?= e((string) $p['bowling_style']) ?></span><?php endif; ?>
                <?php if (!empty($p['city'])): ?><span>&middot; <?= e((string) $p['city']) ?></span><?php endif; ?>
            </div>
            <div class="mt-2">
                <a href="/player/<?= e((string) $p['uuid']) ?>/card" class="btn hk-btn-accent btn-sm py-1 px-3">Digital QR Card &rarr;</a>
            </div>
        </div>
    </div>
</section>

<!-- Career Stats (Public Tournaments Only) -->
<div class="row g-3 mb-4">
    <div class="col-6 col-md-3"><div class="hk-card p-3 text-center"><div class="small text-muted">Matches</div><div class="h4 fw-bold mb-0" style="color: var(--hk-primary);"><?= (int) $c['matches_played'] ?></div></div></div>
    <div class="col-6 col-md-3"><div class="hk-card p-3 text-center"><div class="small text-muted">Runs</div><div class="h4 fw-bold mb-0" style="color: var(--hk-primary);"><?= (int) $c['runs_scored'] ?></div></div></div>
    <div class="col-6 col-md-3"><div class="hk-card p-3 text-center"><div class="small text-muted">Wickets</div><div class="h4 fw-bold mb-0" style="color: var(--hk-secondary);"><?= (int) $c['wickets_credited'] ?></div></div></div>
    <div class="col-6 col-md-3"><div class="hk-card p-3 text-center"><div class="small text-muted">Catches</div><div class="h4 fw-bold mb-0" style="color: var(--hk-primary);"><?= (int) $c['catches_taken'] ?></div></div></div>
</div>

<div class="row g-4">
    <div class="col-12 col-lg-6">
        <section class="hk-card p-3 p-md-4 h-100">
            <h2 class="h6 fw-bold mb-3" style="color: var(--hk-primary);">Batting Summary (Public Matches)</h2>
            <div class="table-responsive">
                <table class="table table-sm hk-table mb-0">
                    <tbody>
                        <tr><td class="text-muted">Innings</td><td class="text-end fw-semibold"><?= (int) $c['batting_innings'] ?> (NO: <?= (int) $c['not_outs'] ?>)</td></tr>
                        <tr><td class="text-muted">Runs Scored</td><td class="text-end fw-bold"><?= (int) $c['runs_scored'] ?></td></tr>
                        <tr><td class="text-muted">Balls Faced</td><td class="text-end"><?= (int) $c['balls_faced'] ?></td></tr>
                        <tr><td class="text-muted">Highest Score</td><td class="text-end fw-semibold"><?= e((string) $c['highest_score_text']) ?></td></tr>
                        <tr><td class="text-muted">Average</td><td class="text-end"><?= number_format((float) $c['batting_average'], 2) ?></td></tr>
                        <tr><td class="text-muted">Strike Rate</td><td class="text-end"><?= number_format((float) $c['strike_rate'], 2) ?></td></tr>
                        <tr><td class="text-muted">4s / 6s</td><td class="text-end"><?= (int) $c['fours_hit'] ?> / <?= (int) $c['sixes_hit'] ?></td></tr>
                        <tr><td class="text-muted">50s / 100s</td><td class="text-end"><?= (int) $c['fifties'] ?> / <?= (int) $c['hundreds'] ?></td></tr>
                    </tbody>
                </table>
            </div>
        </section>
    </div>
    <div class="col-12 col-lg-6">
        <section class="hk-card p-3 p-md-4 h-100">
            <h2 class="h6 fw-bold mb-3" style="color: var(--hk-primary);">Bowling &amp; Fielding Summary</h2>
            <div class="table-responsive">
                <table class="table table-sm hk-table mb-0">
                    <tbody>
                        <tr><td class="text-muted">Bowling Innings</td><td class="text-end fw-semibold"><?= (int) $c['bowling_innings'] ?></td></tr>
                        <tr><td class="text-muted">Overs Bowled</td><td class="text-end"><?= e((string) $c['overs_bowled_text']) ?></td></tr>
                        <tr><td class="text-muted">Maidens</td><td class="text-end"><?= (int) $c['maidens_bowled'] ?></td></tr>
                        <tr><td class="text-muted">Runs Conceded</td><td class="text-end"><?= (int) $c['runs_conceded'] ?></td></tr>
                        <tr><td class="text-muted">Wickets</td><td class="text-end fw-bold"><?= (int) $c['wickets_credited'] ?></td></tr>
                        <tr><td class="text-muted">Best Figures</td><td class="text-end fw-semibold"><?= e((string) $c['best_figures_text']) ?></td></tr>
                        <tr><td class="text-muted">Economy</td><td class="text-end"><?= number_format((float) $c['economy'], 2) ?></td></tr>
                        <tr><td class="text-muted">Catches / Stumpings</td><td class="text-end"><?= (int) $c['catches_taken'] ?> / <?= (int) $c['stumpings_made'] ?></td></tr>
                    </tbody>
                </table>
            </div>
        </section>
    </div>
</div>

<?php if ($teams !== []): ?>
    <section class="hk-card p-3 p-md-4 mt-4">
        <h2 class="h6 fw-bold mb-3" style="color: var(--hk-primary);">Teams</h2>
        <div class="d-flex flex-wrap gap-2">
            <?php foreach ($teams as $tm): ?>
                <a href="/team/<?= e((string) $tm['uuid']) ?>" class="btn btn-outline-secondary btn-sm">
                    <?= e((string) $tm['name']) ?> (<?= e((string) $tm['short_name']) ?>)
                </a>
            <?php endforeach; ?>
        </div>
    </section>
<?php endif; ?>
