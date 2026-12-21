<?php
/**
 * Phase 9 — Verified Full Match Scorecard View
 * @var array<string, mixed> $card
 * @var bool $canScore
 */
$m = $card['match'];
$inningsCards = $card['innings_cards'];
$awards = $card['awards'];
$totalBalls = (int) $card['total_ball_events'];
$matchUuid = (string) $m['uuid'];
?>
<div class="d-flex flex-column flex-md-row align-items-md-center justify-content-between gap-2 mb-4">
    <div>
        <div class="small text-muted mb-1">
            <a href="/matches/<?= e($matchUuid) ?>" class="text-decoration-none">Match Center</a> &middot;
            <a href="/points-table?tournament=<?= e((string) $m['tournament_uuid']) ?>" class="text-decoration-none"><?= e((string) $m['tournament_name']) ?></a>
            <?php if (!empty($m['stage_name'])): ?> &middot; <?= e((string) $m['stage_name']) ?><?php endif; ?>
            <?php if (!empty($m['group_name'])): ?> &middot; <?= e((string) $m['group_name']) ?><?php endif; ?>
        </div>
        <h1 class="h4 fw-bold mb-1" style="color: var(--hk-primary);">
            <?= e((string) $m['team_a_name']) ?> <span class="hk-brand-accent">vs</span> <?= e((string) $m['team_b_name']) ?>
        </h1>
        <div class="d-flex flex-wrap align-items-center gap-2 small text-muted">
            <span class="hk-status-pill <?= in_array((string) $m['status'], ['live', 'innings_break', 'super_over'], true) ? 'hk-status-live' : ((string) $m['status'] === 'completed' ? 'hk-status-completed' : 'hk-status-other') ?>">
                <?= e(ucwords(str_replace('_', ' ', (string) $m['status']))) ?>
            </span>
            <span><?= (int) $m['overs_per_innings'] ?> overs</span>
            <?php if (!empty($m['venue_name'])): ?><span>&middot; <?= e((string) $m['venue_name']) ?></span><?php endif; ?>
            <?php if ($totalBalls > 0): ?>
                <span>&middot; Verified from <strong><?= $totalBalls ?></strong> ball events</span>
            <?php endif; ?>
        </div>
    </div>
    <div class="d-flex flex-wrap gap-2">
        <?php if ($canScore): ?>
            <a href="/scoring/<?= e($matchUuid) ?>" class="btn hk-btn-secondary btn-sm">Live Scorer</a>
        <?php endif; ?>
        <a href="/matches/<?= e($matchUuid) ?>" class="btn btn-outline-secondary btn-sm">Match Center</a>
    </div>
</div>

<!-- Result & Toss Summary Banner -->
<section class="hk-card p-3 p-md-4 mb-4">
    <div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-2">
        <div>
            <?php if (!empty($m['result_summary'])): ?>
                <div class="h5 fw-bold mb-1" style="color: var(--hk-primary);"><?= e((string) $m['result_summary']) ?></div>
            <?php else: ?>
                <div class="fw-semibold text-muted mb-1">Match Result Pending</div>
            <?php endif; ?>
            <?php if (!empty($m['toss_winner_name'])): ?>
                <div class="small text-muted">
                    Toss: <strong><?= e((string) $m['toss_winner_name']) ?></strong> won the toss and elected to <strong><?= e((string) $m['toss_decision']) ?></strong> first.
                </div>
            <?php endif; ?>
        </div>
        <?php if ($awards !== []): ?>
            <div class="d-flex flex-wrap gap-2">
                <?php foreach ($awards as $aw): ?>
                    <div class="px-3 py-2 rounded-3" style="background: #fff4ea; border: 1px solid #ffd8b5;">
                        <div class="small text-muted"><?= e((string) $aw['award_title']) ?></div>
                        <div class="fw-bold small" style="color: var(--hk-primary);">
                            <?= e((string) ($aw['player_name'] ?: ($aw['team_name'] ?: '—'))) ?>
                            <?php if (!empty($aw['metric_value'])): ?><span class="text-muted fw-normal"> (<?= e((string) $aw['metric_value']) ?>)</span><?php endif; ?>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>
</section>

<?php if ($inningsCards === [] || $totalBalls === 0): ?>
    <div class="hk-card hk-empty-state">
        <h2 class="h6 fw-bold">No ball-by-ball records yet</h2>
        <p class="small text-muted mb-0">Start live scoring to generate batting, bowling, extras, partnerships, fall of wickets, and over-by-over scorecards.</p>
    </div>
<?php else: ?>
    <?php foreach ($inningsCards as $ic): ?>
        <?php
        $inn = $ic['innings'];
        $st = $ic['state'];
        $batting = $ic['batting'];
        $bowling = $ic['bowling'];
        $fow = $ic['fall_of_wickets'];
        $partnerships = $ic['partnerships'];
        $overs = $ic['over_summary'];
        $dnb = $ic['did_not_bat'];
        ?>
        <section class="hk-card mb-4 overflow-hidden">
            <div class="px-3 px-md-4 py-3 text-white d-flex flex-wrap justify-content-between align-items-center gap-2" style="background: var(--hk-primary);">
                <div>
                    <span class="fw-bold">
                        <?= !empty($inn['is_super_over']) ? 'Super Over — ' : '' ?>
                        Innings <?= (int) $inn['innings_number'] ?>: <?= e((string) $inn['batting_team_name']) ?>
                    </span>
                    <span class="small opacity-75 ms-2">vs <?= e((string) $inn['bowling_team_name']) ?></span>
                </div>
                <div class="fw-bold fs-5">
                    <?= (int) $st['total_runs'] ?>/<?= (int) $st['wickets_lost'] ?>
                    <span class="small fw-normal opacity-75 ms-1">(<?= e((string) $st['overs_text']) ?> ov &middot; RR <?= number_format((float) $st['run_rate'], 2) ?>)</span>
                </div>
            </div>

            <div class="p-3 p-md-4">
                <!-- 1. Batting Scorecard -->
                <h2 class="h6 fw-bold mb-2" style="color: var(--hk-primary);">Batting</h2>
                <div class="table-responsive mb-3">
                    <table class="table table-sm hk-table mb-0">
                        <thead>
                            <tr>
                                <th>Batter</th>
                                <th>Dismissal</th>
                                <th class="text-end">R</th>
                                <th class="text-end">B</th>
                                <th class="text-end">4s</th>
                                <th class="text-end">6s</th>
                                <th class="text-end">SR</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if ($batting === []): ?>
                                <tr><td colspan="7" class="text-muted small py-2">No batting deliveries recorded.</td></tr>
                            <?php else: ?>
                                <?php foreach ($batting as $b): ?>
                                    <tr>
                                        <td class="fw-semibold"><?= e((string) $b['player_name']) ?><?= empty($b['is_out']) ? ' <span class="hk-brand-accent">*</span>' : '' ?></td>
                                        <td class="small text-muted"><?= e((string) $b['dismissal_summary']) ?></td>
                                        <td class="text-end fw-bold"><?= (int) $b['runs_scored'] ?></td>
                                        <td class="text-end"><?= (int) $b['balls_faced'] ?></td>
                                        <td class="text-end"><?= (int) $b['fours_hit'] ?></td>
                                        <td class="text-end"><?= (int) $b['sixes_hit'] ?></td>
                                        <td class="text-end"><?= number_format((float) $b['strike_rate'], 2) ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                        <tfoot>
                            <tr class="small">
                                <td colspan="2" class="fw-semibold">
                                    Extras: <strong><?= (int) $st['extras_total'] ?></strong>
                                    <span class="text-muted ms-1">
                                        (W <?= (int) $st['wides'] ?>, NB <?= (int) $st['no_balls'] ?>, B <?= (int) $st['byes'] ?>, LB <?= (int) $st['leg_byes'] ?>, P <?= (int) $st['penalties'] ?>)
                                    </span>
                                </td>
                                <td colspan="5" class="text-end fw-bold">
                                    Total: <?= (int) $st['total_runs'] ?>/<?= (int) $st['wickets_lost'] ?> (<?= e((string) $st['overs_text']) ?> ov)
                                </td>
                            </tr>
                        </tfoot>
                    </table>
                </div>

                <?php if ($dnb !== []): ?>
                    <div class="small text-muted mb-3">
                        <strong>Did Not Bat:</strong> <?= e(implode(', ', $dnb)) ?>
                    </div>
                <?php endif; ?>

                <!-- 2. Bowling Scorecard -->
                <h2 class="h6 fw-bold mb-2" style="color: var(--hk-primary);">Bowling</h2>
                <div class="table-responsive mb-4">
                    <table class="table table-sm hk-table mb-0">
                        <thead>
                            <tr>
                                <th>Bowler</th>
                                <th class="text-end">O</th>
                                <th class="text-end">M</th>
                                <th class="text-end">R</th>
                                <th class="text-end">W</th>
                                <th class="text-end">Wd</th>
                                <th class="text-end">Nb</th>
                                <th class="text-end">Eco</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if ($bowling === []): ?>
                                <tr><td colspan="8" class="text-muted small py-2">No bowling deliveries recorded.</td></tr>
                            <?php else: ?>
                                <?php foreach ($bowling as $bw): ?>
                                    <tr>
                                        <td class="fw-semibold"><?= e((string) $bw['player_name']) ?></td>
                                        <td class="text-end"><?= e((string) $bw['overs_text']) ?></td>
                                        <td class="text-end"><?= (int) $bw['maidens_bowled'] ?></td>
                                        <td class="text-end"><?= (int) $bw['runs_conceded'] ?></td>
                                        <td class="text-end fw-bold"><?= (int) $bw['wickets_credited'] ?></td>
                                        <td class="text-end"><?= (int) $bw['wides_bowled'] ?></td>
                                        <td class="text-end"><?= (int) $bw['no_balls_bowled'] ?></td>
                                        <td class="text-end"><?= number_format((float) $bw['economy'], 2) ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>

                <div class="row g-3 mb-4">
                    <!-- 3. Fall of Wickets -->
                    <div class="col-12 col-lg-5">
                        <h2 class="h6 fw-bold mb-2" style="color: var(--hk-primary);">Fall of Wickets</h2>
                        <?php if ($fow === []): ?>
                            <div class="small text-muted">No wickets fell.</div>
                        <?php else: ?>
                            <div class="d-flex flex-wrap gap-2">
                                <?php foreach ($fow as $fw): ?>
                                    <span class="hk-fow-chip">
                                        <strong><?= (int) $fw['runs'] ?>-<?= (int) $fw['wicket_number'] ?></strong>
                                        (<?= e((string) $fw['player_name']) ?>, <?= e((string) $fw['overs']) ?>)
                                    </span>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>
                    </div>

                    <!-- 4. Partnerships -->
                    <div class="col-12 col-lg-7">
                        <h2 class="h6 fw-bold mb-2" style="color: var(--hk-primary);">Partnerships</h2>
                        <?php if ($partnerships === []): ?>
                            <div class="small text-muted">No partnerships recorded.</div>
                        <?php else: ?>
                            <div class="table-responsive">
                                <table class="table table-sm hk-table mb-0">
                                    <thead>
                                        <tr>
                                            <th>Wkt</th>
                                            <th>Pair</th>
                                            <th class="text-end">Stand</th>
                                            <th class="text-end">Overs</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($partnerships as $ps): ?>
                                            <tr>
                                                <td class="small"><?= (int) $ps['wicket_number'] ?><?= !empty($ps['is_unbroken']) ? '*' : '' ?></td>
                                                <td class="small">
                                                    <?= e((string) $ps['player_a_name']) ?> (<?= (int) $ps['runs_a'] ?>/<?= (int) $ps['balls_a'] ?>) &amp;
                                                    <?= e((string) $ps['player_b_name']) ?> (<?= (int) $ps['runs_b'] ?>/<?= (int) $ps['balls_b'] ?>)
                                                </td>
                                                <td class="text-end fw-bold small"><?= (int) $ps['total_runs'] ?> (<?= (int) $ps['total_balls'] ?>b)</td>
                                                <td class="text-end small text-muted"><?= e((string) $ps['start_overs']) ?>–<?= e((string) $ps['end_overs']) ?></td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>

                <!-- 5. Over-by-Over Summary -->
                <h2 class="h6 fw-bold mb-2" style="color: var(--hk-primary);">Over-by-Over Summary</h2>
                <?php if ($overs === []): ?>
                    <div class="small text-muted">No overs recorded.</div>
                <?php else: ?>
                    <div class="d-flex flex-column gap-2">
                        <?php foreach ($overs as $ov): ?>
                            <div class="hk-over-row">
                                <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-1">
                                    <div class="small fw-bold" style="color: var(--hk-primary);">
                                        Over <?= (int) $ov['over_number'] ?>
                                        <span class="fw-normal text-muted ms-1">&middot; <?= e(implode(', ', $ov['bowler_names'])) ?></span>
                                    </div>
                                    <div class="small">
                                        <strong><?= (int) $ov['runs'] ?> runs</strong>
                                        <?php if ((int) $ov['wickets'] > 0): ?>, <strong class="text-danger"><?= (int) $ov['wickets'] ?> wkt</strong><?php endif; ?>
                                        <span class="text-muted ms-2">Total: <?= (int) $ov['cumulative_runs'] ?>/<?= (int) $ov['cumulative_wickets'] ?></span>
                                    </div>
                                </div>
                                <div class="d-flex flex-wrap gap-1">
                                    <?php foreach ($ov['balls'] as $ball): ?>
                                        <?php
                                        $cls = 'hk-ball-chip';
                                        if (!empty($ball['is_wicket'])) $cls .= ' hk-ball-w';
                                        elseif (!empty($ball['is_boundary'])) $cls .= ' hk-ball-b';
                                        elseif (in_array((string) $ball['extra_type'], ['wide', 'no_ball', 'penalty'], true)) $cls .= ' hk-ball-e';
                                        ?>
                                        <span class="<?= $cls ?>"><?= e((string) $ball['label']) ?></span>
                                    <?php endforeach; ?>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>
        </section>
    <?php endforeach; ?>
<?php endif; ?>
