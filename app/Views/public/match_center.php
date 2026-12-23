<?php
/**
 * Phase 10 — Public Live Match Center
 * Live AJAX polling updates score, overs, CRR, RRR, target, batters, bowler,
 * partnership, last six deliveries, and ball-by-ball commentary without reload.
 *
 * @var array<string, mixed> $payload
 */
$m = $payload['match'];
$live = $payload['live'];
$briefs = $payload['innings_briefs'];
$inningsCards = $payload['innings_cards'] ?? [];
$awards = $payload['awards'] ?? [];
$pollMs = (int) ($payload['poll_interval_ms'] ?? 0);
$matchUuid = (string) $m['uuid'];

$renderLogoLg = static function (?string $logoPath, string $shortName, string $color): string {
    $safeColor = preg_match('/^#[0-9a-fA-F]{6}$/', $color) ? $color : '#0B1F4D';
    if ($logoPath !== null && $logoPath !== '') {
        return '<img src="' . e($logoPath) . '" alt="' . e($shortName) . '" class="hk-pub-logo-md">';
    }
    return '<span class="hk-pub-logo-md-fallback" style="background:' . e($safeColor) . ';">' . e(mb_strtoupper(mb_substr($shortName, 0, 3))) . '</span>';
};
$isLiveState = in_array((string) $m['status'], ['live', 'innings_break', 'super_over'], true);
?>
<div id="hk-match-center"
     data-match-uuid="<?= e($matchUuid) ?>"
     data-poll-url="/api/v1/public/match/<?= e($matchUuid) ?>?compact=1"
     data-poll-interval="<?= $pollMs ?>"
     data-state-version="<?= (int) ($live['state_version'] ?? 0) ?>">

    <!-- Breadcrumb -->
    <div class="d-flex flex-column flex-md-row align-items-md-center justify-content-between gap-2 mb-3">
        <div class="small text-muted">
            <a href="/series/<?= e((string) $m['tournament_uuid']) ?>" class="text-decoration-none fw-semibold"><?= e((string) $m['tournament_name']) ?></a>
            <?php if (!empty($m['stage_name'])): ?> &middot; <?= e((string) $m['stage_name']) ?><?php endif; ?>
            <?php if (!empty($m['group_name'])): ?> &middot; <?= e((string) $m['group_name']) ?><?php endif; ?>
            <?php if (!empty($m['venue_name'])): ?> &middot; <?= e((string) $m['venue_name']) ?><?php endif; ?>
        </div>
        <div class="d-flex flex-wrap align-items-center gap-2">
            <span class="small text-muted" id="mc-updated-clock"></span>
            <?php if (is_int(\App\Core\Session::get('auth_user_id')) && \App\Core\Session::get('auth_user_id') > 0): ?>
                <button type="button" class="btn btn-outline-secondary btn-sm d-none" id="hkPushToggleBtn">Enable Alerts</button>
            <?php endif; ?>
            <a href="/match/<?= e($matchUuid) ?>/tv" target="_blank" rel="noopener" class="btn btn-outline-dark btn-sm">TV Mode &#8599;</a>
            <?php if (!empty($waUrl)): ?>
                <a href="<?= e((string) $waUrl) ?>" target="_blank" rel="noopener" class="btn btn-success btn-sm">WhatsApp</a>
            <?php endif; ?>
            <a href="/match/<?= e($matchUuid) ?>/scorecard" class="btn hk-btn-secondary btn-sm">Full Scorecard</a>
        </div>
    </div>

    <!-- Hero Scoreboard Card -->
    <section class="hk-pub-scoreboard rounded-4 p-3 p-md-4 text-white mb-4">
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
            <div class="d-flex align-items-center gap-2">
                <span class="hk-pub-live-badge" id="mc-status-badge">
                    <?php if ($isLiveState): ?><span class="hk-live-dot hk-live-dot-white me-1"></span><?php endif; ?>
                    <?= e(strtoupper((string) $m['status_label'])) ?>
                </span>
                <span class="small text-white-75"><?= (int) $m['overs_per_innings'] ?> overs &middot; <?= e((string) $m['organization_name']) ?></span>
            </div>
            <?php if (!empty($m['toss_winner_name'])): ?>
                <div class="small text-white-75">
                    Toss: <strong><?= e((string) $m['toss_winner_name']) ?></strong> (<?= e((string) $m['toss_decision']) ?>)
                </div>
            <?php endif; ?>
        </div>

        <div class="row align-items-center g-3 mb-3">
            <div class="col-12 col-md-5 d-flex align-items-center gap-3">
                <?= $renderLogoLg($m['team_a_logo'] ?? null, (string) $m['team_a_short'], (string) $m['team_a_color']) ?>
                <div class="min-w-0">
                    <a href="/team/<?= e((string) $m['team_a_uuid']) ?>" class="h5 fw-bold text-white text-decoration-none d-block text-truncate mb-0">
                        <?= e((string) $m['team_a_name']) ?>
                    </a>
                    <div class="small text-white-75"><?= e((string) $m['team_a_short']) ?></div>
                </div>
            </div>
            <div class="col-12 col-md-2 text-md-center">
                <span class="badge bg-white text-dark px-3 py-1">VS</span>
            </div>
            <div class="col-12 col-md-5 d-flex align-items-center justify-content-md-end gap-3 text-md-end">
                <div class="min-w-0 order-2 order-md-1">
                    <a href="/team/<?= e((string) $m['team_b_uuid']) ?>" class="h5 fw-bold text-white text-decoration-none d-block text-truncate mb-0">
                        <?= e((string) $m['team_b_name']) ?>
                    </a>
                    <div class="small text-white-75"><?= e((string) $m['team_b_short']) ?></div>
                </div>
                <div class="order-1 order-md-2">
                    <?= $renderLogoLg($m['team_b_logo'] ?? null, (string) $m['team_b_short'], (string) $m['team_b_color']) ?>
                </div>
            </div>
        </div>

        <div class="border-top border-light border-opacity-25 pt-3">
            <div class="row align-items-end g-3">
                <div class="col-12 col-md-7">
                    <div class="small text-white-75" id="mc-batting-team">
                        <?= !empty($live['batting_team']) ? e((string) $live['batting_team']) : 'Match Score' ?>
                    </div>
                    <div class="d-flex align-items-baseline gap-2 flex-wrap">
                        <span class="display-5 fw-bold mb-0" id="mc-score"><?= e((string) $live['score_text']) ?></span>
                        <span class="fs-5 text-white-75" id="mc-overs">(<?= e((string) $live['overs_text']) ?> ov)</span>
                    </div>
                    <div class="small fw-semibold hk-brand-accent mt-1" id="mc-equation">
                        <?php if (!empty($m['result_summary'])): ?>
                            <?= e((string) $m['result_summary']) ?>
                        <?php elseif ($live['target_runs'] !== null && $live['runs_needed'] !== null): ?>
                            Target <?= (int) $live['target_runs'] ?> &middot; Need <?= (int) $live['runs_needed'] ?> runs from <?= (int) $live['balls_remaining'] ?> balls
                        <?php elseif (!empty($live['has_innings'])): ?>
                            Innings in progress
                        <?php elseif (!empty($m['scheduled_at_utc'])): ?>
                            Scheduled: <?= e(utc_to_local((string) $m['scheduled_at_utc'])) ?>
                        <?php endif; ?>
                    </div>
                </div>
                <div class="col-12 col-md-5">
                    <div class="d-flex flex-wrap gap-2 justify-content-md-end">
                        <div class="hk-pub-rate-box">
                            <div class="small text-white-75">CRR</div>
                            <div class="fw-bold fs-5" id="mc-crr"><?= number_format((float) $live['run_rate'], 2) ?></div>
                        </div>
                        <div class="hk-pub-rate-box <?= $live['required_rr'] === null ? 'd-none' : '' ?>" id="mc-rrr-wrap">
                            <div class="small text-white-75">RRR</div>
                            <div class="fw-bold fs-5 hk-brand-accent" id="mc-rrr"><?= $live['required_rr'] !== null ? number_format((float) $live['required_rr'], 2) : '—' ?></div>
                        </div>
                        <div class="hk-pub-rate-box <?= $live['target_runs'] === null ? 'd-none' : '' ?>" id="mc-target-wrap">
                            <div class="small text-white-75">Target</div>
                            <div class="fw-bold fs-5" id="mc-target"><?= $live['target_runs'] !== null ? (int) $live['target_runs'] : '—' ?></div>
                        </div>
                    </div>
                </div>
            </div>

            <?php if ($briefs !== []): ?>
                <div class="d-flex flex-wrap gap-2 mt-3" id="mc-innings-briefs">
                    <?php foreach ($briefs as $ib): ?>
                        <span class="badge bg-white bg-opacity-10 text-white fw-normal px-2 py-1">
                            <?= !empty($ib['is_super_over']) ? 'SO ' : 'Inn ' . (int) $ib['innings_number'] . ': ' ?>
                            <strong><?= e((string) $ib['batting_team_short']) ?></strong>
                            <?= (int) $ib['total_runs'] ?>/<?= (int) $ib['wickets_lost'] ?> (<?= e((string) $ib['overs_text']) ?>)
                        </span>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
    </section>

    <?php $streams = is_array($payload['streams'] ?? null) ? $payload['streams'] : []; ?>
    <div class="row g-4 mb-4">
        <?php if ($streams !== []): ?>
            <div class="col-12 col-lg-7">
                <?php $primaryStream = $streams[0]; ?>
                <section class="hk-card hk-card-3d overflow-hidden h-100">
                    <div class="px-3 py-2 border-bottom d-flex justify-content-between align-items-center" style="background:#f8fafd;">
                        <h2 class="h6 fw-bold mb-0 d-flex align-items-center gap-2" style="color: var(--hk-primary);">
                            <span class="hk-live-dot"></span> <?= e((string) ($primaryStream['label'] ?? 'Live Stream')) ?>
                        </h2>
                        <span class="small text-muted text-uppercase"><?= e((string) ($primaryStream['platform'] ?? 'stream')) ?></span>
                    </div>
                    <?php if (!empty($primaryStream['embed_url'])): ?>
                        <div class="ratio ratio-16x9 bg-dark">
                            <iframe src="<?= e((string) $primaryStream['embed_url']) ?>"
                                    title="<?= e((string) ($primaryStream['label'] ?? 'Live Cricket Stream')) ?>"
                                    allow="accelerometer; autoplay; clipboard-write; encrypted-media; gyroscope; picture-in-picture"
                                    allowfullscreen
                                    loading="lazy"
                                    referrerpolicy="strict-origin-when-cross-origin"></iframe>
                        </div>
                    <?php else: ?>
                        <div class="p-4 text-center">
                            <p class="small text-muted mb-3">Watch this live broadcast on <?= e(ucfirst((string) ($primaryStream['platform'] ?? 'external stream'))) ?>.</p>
                            <a href="<?= e((string) $primaryStream['stream_url']) ?>" target="_blank" rel="noopener noreferrer" class="btn hk-btn-accent btn-sm px-4">Open Live Stream &rarr;</a>
                        </div>
                    <?php endif; ?>
                </section>
            </div>
        <?php endif; ?>

        <div class="col-12 <?= $streams !== [] ? 'col-lg-5' : '' ?>">
            <section class="hk-stadium-stage hk-stadium-stage-sm h-100"
                     data-hk-stadium-3d="1"
                     data-camera="broadcast"
                     data-team-a-color="<?= e((string) ($m['team_a_color'] ?? '#0ea5e9')) ?>"
                     data-team-b-color="<?= e((string) ($m['team_b_color'] ?? '#ff7a00')) ?>">
                <canvas class="hk-stadium-canvas" aria-label="3D live match pitch visualizer"></canvas>
                <div class="hk-stadium-hud-top">
                    <span class="hk-stadium-badge"><span class="hk-live-dot"></span> 3D Match Replay</span>
                </div>
                <div class="hk-stadium-callout" aria-live="polite"></div>
                <div class="hk-stadium-controls">
                    <div class="hk-cam-group">
                        <button type="button" class="hk-cam-btn is-active" data-cam-preset="stadium">Stadium</button>
                        <button type="button" class="hk-cam-btn" data-cam-preset="hawkeye">Hawk-Eye</button>
                        <button type="button" class="hk-cam-btn" data-cam-preset="wagon">Wagon</button>
                    </div>
                    <div class="d-flex gap-1">
                        <button type="button" class="hk-shot-btn hk-shot-four" data-sim-shot="four">4</button>
                        <button type="button" class="hk-shot-btn hk-shot-six" data-sim-shot="six">6</button>
                        <button type="button" class="hk-shot-btn hk-shot-wicket" data-sim-shot="wicket">W</button>
                    </div>
                </div>
            </section>
        </div>
    </div>

    <div class="row g-4 mb-4">
        <!-- Left: Active Batters, Bowler, Partnership & Last 6 Balls -->
        <div class="col-12 col-lg-7">
            <!-- Current Batting -->
            <section class="hk-card p-3 mb-3">
                <div class="d-flex justify-content-between align-items-center mb-2">
                    <h2 class="h6 fw-bold mb-0" style="color: var(--hk-primary);">Batting</h2>
                    <span class="small text-muted" id="mc-partnership">
                        <?php if (!empty($live['partnership'])): ?>
                            Partnership: <strong><?= (int) $live['partnership']['total_runs'] ?></strong> (<?= (int) $live['partnership']['total_balls'] ?>b)
                        <?php endif; ?>
                    </span>
                </div>
                <div class="table-responsive">
                    <table class="table table-sm hk-table mb-0">
                        <thead>
                            <tr><th>Batter</th><th class="text-end">R</th><th class="text-end">B</th><th class="text-end">4s</th><th class="text-end">6s</th><th class="text-end">SR</th></tr>
                        </thead>
                        <tbody id="mc-batters-body">
                            <?php if (empty($live['striker']) && empty($live['non_striker'])): ?>
                                <tr><td colspan="6" class="small text-muted py-2">Waiting for batters to take guard.</td></tr>
                            <?php else: ?>
                                <?php foreach (['striker' => true, 'non_striker' => false] as $key => $isStrike): ?>
                                    <?php if (!empty($live[$key])): $bt = $live[$key]; ?>
                                        <tr>
                                            <td class="fw-semibold"><?= e((string) $bt['player_name']) ?><?= $isStrike ? ' <span class="hk-brand-accent">*</span>' : '' ?></td>
                                            <td class="text-end fw-bold"><?= (int) $bt['runs_scored'] ?></td>
                                            <td class="text-end"><?= (int) $bt['balls_faced'] ?></td>
                                            <td class="text-end"><?= (int) $bt['fours_hit'] ?></td>
                                            <td class="text-end"><?= (int) $bt['sixes_hit'] ?></td>
                                            <td class="text-end"><?= number_format((float) $bt['strike_rate'], 2) ?></td>
                                        </tr>
                                    <?php endif; ?>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </section>

            <!-- Current Bowler -->
            <section class="hk-card p-3 mb-3">
                <h2 class="h6 fw-bold mb-2" style="color: var(--hk-primary);">Bowling</h2>
                <div class="table-responsive">
                    <table class="table table-sm hk-table mb-0">
                        <thead>
                            <tr><th>Bowler</th><th class="text-end">O</th><th class="text-end">M</th><th class="text-end">R</th><th class="text-end">W</th><th class="text-end">Eco</th></tr>
                        </thead>
                        <tbody id="mc-bowler-body">
                            <?php if (empty($live['bowler'])): ?>
                                <tr><td colspan="6" class="small text-muted py-2">No active bowler yet.</td></tr>
                            <?php else: $bw = $live['bowler']; ?>
                                <tr>
                                    <td class="fw-semibold"><?= e((string) $bw['player_name']) ?></td>
                                    <td class="text-end"><?= e((string) $bw['overs_text']) ?></td>
                                    <td class="text-end"><?= (int) $bw['maidens_bowled'] ?></td>
                                    <td class="text-end"><?= (int) $bw['runs_conceded'] ?></td>
                                    <td class="text-end fw-bold"><?= (int) $bw['wickets_credited'] ?></td>
                                    <td class="text-end"><?= number_format((float) $bw['economy'], 2) ?></td>
                                </tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </section>

            <!-- Last Six Deliveries -->
            <section class="hk-card p-3">
                <h2 class="h6 fw-bold mb-2" style="color: var(--hk-primary);">Last Six Deliveries</h2>
                <div class="d-flex flex-wrap gap-2" id="mc-last-six">
                    <?php if (empty($live['last_six'])): ?>
                        <span class="small text-muted">No deliveries bowled yet.</span>
                    <?php else: ?>
                        <?php foreach ($live['last_six'] as $ball): ?>
                            <?php
                            $cls = 'hk-ball-chip';
                            if (!empty($ball['is_wicket'])) $cls .= ' hk-ball-w';
                            elseif (!empty($ball['is_boundary'])) $cls .= ' hk-ball-b';
                            elseif (in_array((string) $ball['extra_type'], ['wide', 'no_ball', 'penalty'], true)) $cls .= ' hk-ball-e';
                            ?>
                            <span class="<?= $cls ?>" title="Over <?= e((string) $ball['over_label']) ?>"><?= e((string) $ball['label']) ?></span>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
            </section>
        </div>

        <!-- Right: Ball-by-Ball Commentary -->
        <div class="col-12 col-lg-5">
            <section class="hk-card p-3 h-100">
                <h2 class="h6 fw-bold mb-3" style="color: var(--hk-primary);">Ball-by-Ball Commentary</h2>
                <div class="hk-commentary-list" id="mc-commentary">
                    <?php if (empty($live['commentary'])): ?>
                        <div class="small text-muted py-3 text-center">Commentary will stream here as soon as the first ball is bowled.</div>
                    <?php else: ?>
                        <?php foreach ($live['commentary'] as $cm): ?>
                            <?php
                            $cls = 'hk-ball-chip flex-shrink-0';
                            if (!empty($cm['is_wicket'])) $cls .= ' hk-ball-w';
                            elseif (!empty($cm['is_boundary'])) $cls .= ' hk-ball-b';
                            elseif (in_array((string) $cm['extra_type'], ['wide', 'no_ball', 'penalty'], true)) $cls .= ' hk-ball-e';
                            ?>
                            <div class="d-flex align-items-start gap-2 py-2 border-bottom small">
                                <span class="text-muted fw-semibold flex-shrink-0" style="min-width: 34px;"><?= e((string) $cm['over_label']) ?></span>
                                <span class="<?= $cls ?>"><?= e((string) $cm['badge']) ?></span>
                                <span class="text-dark"><?= e((string) $cm['text']) ?></span>
                            </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
            </section>
        </div>
    </div>

    <!-- Complete Verified Scorecard Preview -->
    <?php if ($inningsCards !== []): ?>
        <section class="hk-card overflow-hidden">
            <div class="px-3 px-md-4 py-3 d-flex justify-content-between align-items-center border-bottom bg-light">
                <h2 class="h6 fw-bold mb-0" style="color: var(--hk-primary);">Complete Scorecard</h2>
                <a href="/match/<?= e($matchUuid) ?>/scorecard" class="small fw-semibold text-decoration-none" style="color: var(--hk-secondary);">Open Full Page &rarr;</a>
            </div>
            <div class="p-3 p-md-4">
                <?php foreach ($inningsCards as $ic): ?>
                    <div class="mb-4">
                        <div class="d-flex justify-content-between align-items-center mb-2">
                            <h3 class="h6 fw-bold mb-0" style="color: var(--hk-primary);">
                                <?= !empty($ic['innings']['is_super_over']) ? 'Super Over — ' : '' ?><?= e((string) $ic['innings']['batting_team_name']) ?>
                            </h3>
                            <span class="fw-bold small"><?= (int) $ic['state']['total_runs'] ?>/<?= (int) $ic['state']['wickets_lost'] ?> (<?= e((string) $ic['state']['overs_text']) ?> ov)</span>
                        </div>
                        <div class="table-responsive">
                            <table class="table table-sm hk-table mb-0 small">
                                <thead>
                                    <tr><th>Batter</th><th>Dismissal</th><th class="text-end">R</th><th class="text-end">B</th><th class="text-end">4s</th><th class="text-end">6s</th><th class="text-end">SR</th></tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($ic['batting'] as $b): ?>
                                        <tr>
                                            <td class="fw-semibold"><?= e((string) $b['player_name']) ?><?= empty($b['is_out']) ? ' <span class="hk-brand-accent">*</span>' : '' ?></td>
                                            <td class="text-muted"><?= e((string) $b['dismissal_summary']) ?></td>
                                            <td class="text-end fw-bold"><?= (int) $b['runs_scored'] ?></td>
                                            <td class="text-end"><?= (int) $b['balls_faced'] ?></td>
                                            <td class="text-end"><?= (int) $b['fours_hit'] ?></td>
                                            <td class="text-end"><?= (int) $b['sixes_hit'] ?></td>
                                            <td class="text-end"><?= number_format((float) $b['strike_rate'], 2) ?></td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        </section>
    <?php endif; ?>
    <!-- Phase 15: Run Worm SVG Chart + Live Fan Poll -->
    <div class="row g-4 mt-2 mb-4">
        <div class="col-12 col-lg-7">
            <section class="hk-card p-3 p-md-4 h-100">
                <h2 class="h6 fw-bold mb-3" style="color: var(--hk-primary);">Run Worm Comparison (Over-by-Over)</h2>
                <div data-hk-worm="<?= e(json_encode($wormSeries ?? [])) ?>"></div>
            </section>
        </div>
        <div class="col-12 col-lg-5">
            <?php if (!empty($fanPoll)):
                $fp = $fanPoll;
                $hasC = !empty($fp['option_c']);
                $pct = \App\Services\Phase15Helper::calculatePollPercentages((int) $fp['votes_a'], (int) $fp['votes_b'], (int) $fp['votes_c'], $hasC);
            ?>
                <section class="hk-card p-3 p-md-4 h-100" data-hk-poll="<?= e((string) $fp['uuid']) ?>">
                    <div class="d-flex justify-content-between align-items-center mb-2">
                        <span class="badge bg-warning-subtle text-warning-emphasis">LIVE FAN POLL</span>
                        <span class="small text-muted" data-poll-total><?= $pct['total'] ?> votes</span>
                    </div>
                    <h2 class="h6 fw-bold mb-3"><?= e((string) $fp['question']) ?></h2>
                    <div class="d-flex flex-column gap-2">
                        <?php foreach ([['a', (string) $fp['option_a'], $pct['pct_a'], (int) $fp['votes_a']], ['b', (string) $fp['option_b'], $pct['pct_b'], (int) $fp['votes_b']]] as $opt): ?>
                            <div>
                                <div class="d-flex justify-content-between align-items-center small mb-1">
                                    <button type="button" class="btn btn-outline-primary btn-sm py-0 px-2 fw-semibold" data-poll-vote="<?= $opt[0] ?>"><?= e($opt[1]) ?></button>
                                    <span class="text-muted fw-semibold" data-poll-pct="<?= $opt[0] ?>"><?= $opt[2] ?>% (<?= $opt[3] ?>)</span>
                                </div>
                                <div class="progress" style="height:8px;"><div class="progress-bar bg-success" data-poll-bar="<?= $opt[0] ?>" style="width:<?= $opt[2] ?>%;"></div></div>
                            </div>
                        <?php endforeach; ?>
                        <?php if ($hasC): ?>
                            <div>
                                <div class="d-flex justify-content-between align-items-center small mb-1">
                                    <button type="button" class="btn btn-outline-secondary btn-sm py-0 px-2 fw-semibold" data-poll-vote="c"><?= e((string) $fp['option_c']) ?></button>
                                    <span class="text-muted fw-semibold" data-poll-pct="c"><?= $pct['pct_c'] ?>% (<?= (int) $fp['votes_c'] ?>)</span>
                                </div>
                                <div class="progress" style="height:8px;"><div class="progress-bar bg-warning" data-poll-bar="c" style="width:<?= $pct['pct_c'] ?>%;"></div></div>
                            </div>
                        <?php endif; ?>
                    </div>
                    <div class="small text-success fw-semibold mt-2" data-poll-msg></div>
                </section>
            <?php endif; ?>
        </div>
    </div>

    <!-- Phase 16: IPL Pro Analytics Suite (Live DB-backed) -->
    <div id="hkProAnalytics" data-match-uuid="<?= e($matchUuid) ?>" class="mt-2 mb-4">
        <div class="alert alert-danger py-2 fw-bold small d-none" id="proPenalty"></div>
        <div class="row g-2 mb-3 text-center">
            <div class="col-6 col-md-3"><div class="hk-card p-2"><div class="text-muted" style="font-size:0.68rem;">POWERPLAY</div><div class="fw-bold small" id="proPowerplay">—</div></div></div>
            <div class="col-6 col-md-3"><div class="hk-card p-2"><div class="text-muted" style="font-size:0.68rem;">DRS REVIEWS LEFT</div><div class="fw-bold small" id="proDrs">—</div></div></div>
            <div class="col-6 col-md-3"><div class="hk-card p-2"><div class="text-muted" style="font-size:0.68rem;">VENUE AVG (1ST INN)</div><div class="fw-bold small" id="proVenueAvg">—</div></div></div>
            <div class="col-6 col-md-3"><div class="hk-card p-2"><div class="text-muted" style="font-size:0.68rem;">RECENT FORM (A / B)</div><div class="small"><span id="proFormA"></span> <span id="proFormB"></span></div></div></div>
        </div>
        <div id="proDlsNote" class="small fw-bold text-primary mb-2"></div>

        <div class="row g-3 mb-3">
            <div class="col-12 col-md-6">
                <section class="hk-card p-3 h-100">
                    <div class="d-flex justify-content-between align-items-center mb-2">
                        <h2 class="h6 fw-bold mb-0">Real Wagon Wheel 360&deg;</h2>
                        <span class="badge bg-success-subtle text-success" style="font-size:0.65rem;">LIVE DB</span>
                    </div>
                    <div id="proWagonWheel"></div>
                </section>
            </div>
            <div class="col-12 col-md-6">
                <section class="hk-card p-3 h-100">
                    <div class="d-flex justify-content-between align-items-center mb-2">
                        <h2 class="h6 fw-bold mb-0">Real Hawk-Eye Pitch Map</h2>
                        <span class="badge bg-primary-subtle text-primary" style="font-size:0.65rem;">BOUNCE ZONES</span>
                    </div>
                    <div id="proPitchMap"></div>
                </section>
            </div>
        </div>

        <div class="row g-3 mb-3">
            <div class="col-12 col-lg-6">
                <section class="hk-card p-3 h-100">
                    <h2 class="h6 fw-bold mb-2">Manhattan (Runs Per Over)</h2>
                    <div id="proManhattan"></div>
                </section>
            </div>
            <div class="col-12 col-lg-6">
                <section class="hk-card p-3 h-100">
                    <h2 class="h6 fw-bold mb-2">Win Probability Curve (Chase %)</h2>
                    <div id="proWinProb"></div>
                </section>
            </div>
        </div>

        <div class="row g-3">
            <div class="col-12 col-lg-6">
                <section class="hk-card p-3 h-100">
                    <h2 class="h6 fw-bold mb-2">Partnerships</h2>
                    <div id="proPartnerships"></div>
                </section>
            </div>
            <div class="col-12 col-lg-6">
                <section class="hk-card p-3 h-100">
                    <h2 class="h6 fw-bold mb-2">Fall of Wickets &amp; Impact Substitutions</h2>
                    <div id="proFow" class="mb-2"></div>
                    <div class="border-top pt-2 mt-2 small">
                        <div class="text-muted fw-bold mb-1" style="font-size:0.68rem;">IMPACT PLAYER / SUBSTITUTIONS</div>
                        <div id="proSubs"></div>
                    </div>
                </section>
            </div>
        </div>
    </div>

    <?php if (!empty($sponsors)): ?>
        <section class="hk-card p-3 mb-4">
            <div class="small text-muted fw-bold text-uppercase mb-2">Official Match Sponsors</div>
            <div class="d-flex flex-wrap gap-2">
                <?php foreach ($sponsors as $sp):
                    $spUrl = \App\Services\Phase15Helper::validateSafeAppUrl((string) ($sp['website_url'] ?? ''));
                ?>
                    <a href="<?= e($spUrl ?: '#') ?>" <?= $spUrl ? 'target="_blank" rel="noopener"' : '' ?> class="badge text-decoration-none px-3 py-2 text-white" style="background:<?= e((string) $sp['logo_color']) ?>;" data-sponsor-track="<?= e((string) $sp['uuid']) ?>">
                        <?= e((string) $sp['name']) ?><?php if (!empty($sp['tagline'])): ?> &middot; <?= e((string) $sp['tagline']) ?><?php endif; ?>
                    </a>
                <?php endforeach; ?>
            </div>
        </section>
    <?php endif; ?>
</div>

<script src="/assets/js/public_live.js?v=2" defer></script>
<script src="/assets/js/phase16-pro.js?v=1" defer></script>
