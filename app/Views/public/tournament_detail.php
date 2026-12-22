<?php
/**
 * Phase 10 — Public Tournament Detail Page
 * @var array<string, mixed> $detail
 */
$t = $detail['tournament'];
$teams = $detail['teams'];
$matches = $detail['matches'];
$standings = $detail['standings'];
$leaderboards = $detail['leaderboards'];
$awards = $detail['awards'];
$uuid = (string) $t['uuid'];
?>
<section class="hk-card overflow-hidden mb-4">
    <?php if (!empty($t['banner_path'])): ?>
        <div class="hk-pub-banner-lg" style="background-image:url('<?= e((string) $t['banner_path']) ?>');"></div>
    <?php else: ?>
        <div class="hk-pub-banner-lg hk-pub-banner-default"></div>
    <?php endif; ?>
    <div class="p-3 p-md-4">
        <div class="d-flex flex-column flex-md-row align-items-md-center justify-content-between gap-3">
            <div class="d-flex align-items-center gap-3">
                <?php if (!empty($t['logo_path'])): ?>
                    <img src="<?= e((string) $t['logo_path']) ?>" alt="<?= e((string) $t['name']) ?>" class="hk-tourn-logo-lg">
                <?php endif; ?>
                <div>
                    <div class="small text-muted mb-1"><?= e((string) $t['organization_name']) ?></div>
                    <h1 class="h4 fw-bold mb-1" style="color: var(--hk-primary);"><?= e((string) $t['name']) ?></h1>
                    <div class="d-flex flex-wrap gap-2 small text-muted">
                        <span class="hk-status-pill <?= (string) $t['status'] === 'live' ? 'hk-status-live' : 'hk-status-other' ?>">
                            <?= e(ucfirst((string) $t['status'])) ?>
                        </span>
                        <span><?= e(ucwords(str_replace('_', ' ', (string) $t['format']))) ?></span>
                        <span>&middot; <?= (int) $t['overs_per_innings'] ?> overs</span>
                        <?php if (!empty($t['ball_type'])): ?><span>&middot; <?= e(ucwords(str_replace('_', ' ', (string) $t['ball_type']))) ?> ball</span><?php endif; ?>
                        <?php if (!empty($t['start_date'])): ?><span>&middot; <?= e((string) $t['start_date']) ?><?php if (!empty($t['end_date'])): ?> to <?= e((string) $t['end_date']) ?><?php endif; ?></span><?php endif; ?>
                    </div>
                </div>
            </div>
            <div class="d-flex flex-wrap gap-2">
                <a href="/series/<?= e($uuid) ?>/fixtures" class="btn hk-btn-primary btn-sm">Fixtures</a>
                <a href="/series/<?= e($uuid) ?>/points-table" class="btn hk-btn-secondary btn-sm">Points Table</a>
                <a href="/series/<?= e($uuid) ?>/bracket" class="btn btn-outline-dark btn-sm">Bracket Tree</a>
            </div>
        </div>
        <?php if (!empty($t['description'])): ?>
            <p class="small text-muted mt-3 mb-0"><?= e((string) $t['description']) ?></p>
        <?php endif; ?>
    </div>
</section>

<div class="row g-4">
    <!-- Left Column: Recent/Upcoming Matches & Teams -->
    <div class="col-12 col-lg-7">
        <section class="hk-card p-3 p-md-4 mb-4">
            <div class="d-flex justify-content-between align-items-center mb-3">
                <h2 class="h6 fw-bold mb-0" style="color: var(--hk-primary);">Matches &amp; Results</h2>
                <a href="/series/<?= e($uuid) ?>/fixtures" class="small text-decoration-none fw-semibold" style="color: var(--hk-secondary);">Full Fixtures &rarr;</a>
            </div>
            <?php if ($matches === []): ?>
                <div class="small text-muted">No public fixtures published yet.</div>
            <?php else: ?>
                <div class="list-group list-group-flush">
                    <?php foreach ($matches as $m): ?>
                        <a href="/match/<?= e((string) $m['uuid']) ?>" class="list-group-item list-group-item-action px-0 py-2">
                            <div class="d-flex justify-content-between small text-muted mb-1">
                                <span><?= e((string) ($m['stage_name'] ?: ($m['group_name'] ?: 'Match ' . ($m['match_number'] ?? '')))) ?></span>
                                <span><?= e(ucwords(str_replace('_', ' ', (string) $m['status']))) ?></span>
                            </div>
                            <div class="fw-semibold small" style="color: var(--hk-primary);">
                                <?= e((string) $m['team_a_name']) ?> <span class="hk-brand-accent">vs</span> <?= e((string) $m['team_b_name']) ?>
                            </div>
                            <?php if (!empty($m['result_summary'])): ?>
                                <div class="small text-success"><?= e((string) $m['result_summary']) ?></div>
                            <?php elseif (!empty($m['scheduled_at_utc'])): ?>
                                <div class="small text-muted"><?= e(substr((string) $m['scheduled_at_utc'], 0, 16)) ?> UTC</div>
                            <?php endif; ?>
                        </a>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </section>

        <section class="hk-card p-3 p-md-4">
            <h2 class="h6 fw-bold mb-3" style="color: var(--hk-primary);">Participating Teams (<?= count($teams) ?>)</h2>
            <?php if ($teams === []): ?>
                <div class="small text-muted">No teams registered yet.</div>
            <?php else: ?>
                <div class="row g-2">
                    <?php foreach ($teams as $tm): ?>
                        <div class="col-6 col-md-4">
                            <a href="/team/<?= e((string) $tm['team_uuid']) ?>" class="d-flex align-items-center gap-2 p-2 rounded border text-decoration-none text-dark h-100">
                                <?php if (!empty($tm['logo_path'])): ?>
                                    <img src="<?= e((string) $tm['logo_path']) ?>" alt="<?= e((string) $tm['team_name']) ?>" class="hk-pub-logo">
                                <?php else: ?>
                                    <span class="hk-pub-logo-fallback" style="background: <?= e(preg_match('/^#[0-9a-fA-F]{6}$/', (string) ($tm['primary_color'] ?? '')) ? (string) $tm['primary_color'] : '#0B1F4D') ?>;"><?= e(mb_strtoupper(mb_substr((string) $tm['short_name'], 0, 3))) ?></span>
                                <?php endif; ?>
                                <span class="small fw-semibold text-truncate"><?= e((string) $tm['team_name']) ?></span>
                            </a>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </section>
    </div>

    <!-- Right Column: Standings Preview, Leaders & Awards -->
    <div class="col-12 col-lg-5">
        <section class="hk-card p-3 p-md-4 mb-4">
            <div class="d-flex justify-content-between align-items-center mb-2">
                <h2 class="h6 fw-bold mb-0" style="color: var(--hk-primary);">Points Table</h2>
                <a href="/series/<?= e($uuid) ?>/points-table" class="small text-decoration-none fw-semibold" style="color: var(--hk-secondary);">Full Table &rarr;</a>
            </div>
            <?php if ($standings === []): ?>
                <div class="small text-muted">Standings appear once teams and results are published.</div>
            <?php else: ?>
                <div class="table-responsive">
                    <table class="table table-sm hk-table mb-0 small">
                        <thead>
                            <tr><th>Team</th><th class="text-end">P</th><th class="text-end">W</th><th class="text-end">Pts</th><th class="text-end">NRR</th></tr>
                        </thead>
                        <tbody>
                            <?php foreach ($standings as $row): ?>
                                <tr>
                                    <td class="fw-semibold">
                                        <a href="/team/<?= e((string) $row['team_uuid']) ?>" class="text-decoration-none text-dark"><?= e((string) ($row['short_name'] ?: $row['team_name'])) ?></a>
                                        <?php if (!empty($row['is_qualified'])): ?><span class="badge bg-success ms-1">Q</span><?php endif; ?>
                                    </td>
                                    <td class="text-end"><?= (int) $row['played'] ?></td>
                                    <td class="text-end"><?= (int) $row['won'] ?></td>
                                    <td class="text-end fw-bold"><?= (float) $row['points'] ?></td>
                                    <td class="text-end"><?= e((string) $row['nrr_formatted']) ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </section>

        <section class="hk-card p-3 p-md-4 mb-4">
            <h2 class="h6 fw-bold mb-3" style="color: var(--hk-primary);">Top Performers</h2>
            <div class="small fw-semibold text-muted mb-1">Most Runs</div>
            <?php if (empty($leaderboards['most_runs'])): ?>
                <div class="small text-muted mb-3">No batting stats yet.</div>
            <?php else: ?>
                <div class="list-group list-group-flush mb-3">
                    <?php foreach (array_slice($leaderboards['most_runs'], 0, 5) as $b): ?>
                        <div class="list-group-item px-0 py-1 d-flex justify-content-between small">
                            <a href="/player/<?= e((string) $b['player_uuid']) ?>" class="text-decoration-none fw-semibold text-dark"><?= e((string) $b['player_name']) ?></a>
                            <span class="fw-bold" style="color: var(--hk-primary);"><?= (int) $b['runs_scored'] ?> <span class="text-muted fw-normal">(<?= (int) $b['balls_faced'] ?>b)</span></span>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>

            <div class="small fw-semibold text-muted mb-1">Most Wickets</div>
            <?php if (empty($leaderboards['most_wickets'])): ?>
                <div class="small text-muted">No bowling stats yet.</div>
            <?php else: ?>
                <div class="list-group list-group-flush">
                    <?php foreach (array_slice($leaderboards['most_wickets'], 0, 5) as $w): ?>
                        <div class="list-group-item px-0 py-1 d-flex justify-content-between small">
                            <a href="/player/<?= e((string) $w['player_uuid']) ?>" class="text-decoration-none fw-semibold text-dark"><?= e((string) $w['player_name']) ?></a>
                            <span class="fw-bold" style="color: var(--hk-secondary);"><?= (int) $w['wickets_credited'] ?> <span class="text-muted fw-normal">(Eco <?= number_format((float) $w['economy'], 2) ?>)</span></span>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </section>

        <?php if ($awards !== []): ?>
            <section class="hk-card p-3 p-md-4">
                <h2 class="h6 fw-bold mb-2" style="color: var(--hk-primary);">Tournament Awards</h2>
                <div class="d-flex flex-column gap-2">
                    <?php foreach ($awards as $aw): ?>
                        <div class="p-2 rounded border small">
                            <div class="text-muted"><?= e((string) $aw['award_title']) ?></div>
                            <div class="fw-bold" style="color: var(--hk-primary);">
                                <?php if (!empty($aw['player_uuid'])): ?>
                                    <a href="/player/<?= e((string) $aw['player_uuid']) ?>" class="text-decoration-none"><?= e((string) $aw['player_name']) ?></a>
                                <?php else: ?>
                                    <?= e((string) ($aw['player_name'] ?: ($aw['team_name'] ?: '—'))) ?>
                                <?php endif; ?>
                                <?php if (!empty($aw['metric_value'])): ?><span class="text-muted fw-normal"> (<?= e((string) $aw['metric_value']) ?>)</span><?php endif; ?>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            </section>
        <?php endif; ?>
    </div>
</div>
