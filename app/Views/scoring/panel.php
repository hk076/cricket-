<?php
/**
 * Phase 8 + Phase 11 — Professional Ball-by-Ball Live Cricket Scoring Console
 * Enhanced cockpit with quick runs keypad, extras modifier drawer, interactive wicket panel,
 * one-tap strike swap, bowler rotation with consecutive-over guard, and offline sync queue.
 *
 * @var array<string, mixed> $data
 * @var array<string, string> $dismissalTypes
 * @var int $actorUserId
 * @var bool $canScore
 * @var bool $canCorrect
 * @var bool $isAssistant
 */
$csrfToken = \App\Core\Session::csrfToken();
$match = $data['match'];
$matchUuid = (string) $match['uuid'];
$inningsList = $data['innings_list'];
$activeInnings = $data['active_innings'];
$scorecard = $data['scorecard'];
$st = $scorecard['state'] ?? null;
$battingPool = $data['batting_pool'] ?? [];
$bowlingPool = $data['bowling_pool'] ?? [];
$revisions = $data['revisions'] ?? [];
$bpo = max(1, (int) ($match['balls_per_over'] ?? 6));

$ctrlUserId = $st['controller_user_id'] ?? null;
$isLockedByOther = ($ctrlUserId !== null && (int) $ctrlUserId !== $actorUserId);
$canSubmitBall = $canScore && !$isLockedByOther && $activeInnings !== null && (string) $activeInnings['status'] === 'in_progress';
$stateVersion = (int) ($st['state_version'] ?? 0);
$innUuid = $activeInnings ? (string) $activeInnings['uuid'] : '';

$nameById = [];
foreach (array_merge($battingPool, $bowlingPool) as $p) {
    $nameById[(int) $p['player_id']] = (string) $p['full_name'];
}
$strikerId = (int) ($st['striker_player_id'] ?? 0);
$nonStrikerId = (int) ($st['non_striker_player_id'] ?? 0);
$bowlerId = (int) ($st['current_bowler_player_id'] ?? 0);
$prevOverBowlerId = (int) ($st['previous_over_bowler_id'] ?? 0);
$atStartOfNewOver = !empty($st['at_start_of_new_over']);
$isFreeHit = !empty($st['free_hit_pending']);

$findBatRow = static function (array $rows, int $pid): array {
    foreach ($rows as $r) {
        if ((int) $r['player_id'] === $pid) {
            return $r;
        }
    }
    return ['runs_scored' => 0, 'balls_faced' => 0, 'fours_hit' => 0, 'sixes_hit' => 0, 'strike_rate' => 0.0];
};
$findBowlRow = static function (array $rows, int $pid): array {
    foreach ($rows as $r) {
        if ((int) $r['player_id'] === $pid) {
            return $r;
        }
    }
    return ['overs_text' => '0.0', 'maidens_bowled' => 0, 'runs_conceded' => 0, 'wickets_credited' => 0, 'economy' => 0.0, 'legal_balls_bowled' => 0];
};

$bowlStatsById = [];
foreach (($scorecard['bowling'] ?? []) as $bwRow) {
    $bowlStatsById[(int) $bwRow['player_id']] = $bwRow;
}
$dismissedIds = [];
foreach (($scorecard['batting'] ?? []) as $btRow) {
    if (!empty($btRow['is_out'])) {
        $dismissedIds[(int) $btRow['player_id']] = true;
    }
}

$strikerStats = $findBatRow($scorecard['batting'] ?? [], $strikerId);
$nonStrikerStats = $findBatRow($scorecard['batting'] ?? [], $nonStrikerId);
$bowlerStats = $findBowlRow($scorecard['bowling'] ?? [], $bowlerId);

$totalRuns = (int) ($st['total_runs'] ?? 0);
$wicketsLost = (int) ($st['wickets_lost'] ?? 0);
$legalBalls = (int) ($st['legal_balls'] ?? 0);
$maxLegalBalls = $activeInnings ? (int) $activeInnings['max_legal_balls'] : 0;
$targetRuns = ($activeInnings && $activeInnings['target_runs'] !== null) ? (int) $activeInnings['target_runs'] : null;
$runsNeeded = $targetRuns !== null ? max(0, $targetRuns - $totalRuns) : null;
$ballsRemaining = $maxLegalBalls > 0 ? max(0, $maxLegalBalls - $legalBalls) : 0;
$reqRunRate = ($targetRuns !== null && $ballsRemaining > 0 && $runsNeeded > 0
    && $activeInnings && (string) $activeInnings['status'] === 'in_progress'
    && !in_array((string) $match['status'], ['completed', 'tied', 'no_result', 'abandoned'], true))
    ? round(($runsNeeded / $ballsRemaining) * $bpo, 2)
    : null;

$recentBalls = $scorecard['recent_balls'] ?? [];
$currentOverBalls = [];
$legalInThisOver = 0;
if (!$atStartOfNewOver && $recentBalls !== []) {
    $lastBall = $recentBalls[count($recentBalls) - 1];
    $lastOverNum = (int) explode('.', (string) ($lastBall['over_label'] ?? '0.0'))[0];
    for ($i = count($recentBalls) - 1; $i >= 0; $i--) {
        $rbItem = $recentBalls[$i];
        $ovNum = (int) explode('.', (string) ($rbItem['over_label'] ?? '0.0'))[0];
        if ($ovNum !== $lastOverNum) {
            break;
        }
        array_unshift($currentOverBalls, $rbItem);
        if (!in_array((string) ($rbItem['extra_type'] ?? 'none'), ['wide', 'no_ball', 'penalty'], true)) {
            $legalInThisOver++;
        }
    }
}
$ballsLeftInOver = $atStartOfNewOver ? $bpo : max(0, $bpo - $legalInThisOver);
$displayOverNo = intdiv($legalBalls, $bpo) + 1;

$primaryDismissals = [
    'bowled'            => 'Bowled',
    'caught'            => 'Caught',
    'caught_and_bowled' => 'C & B',
    'lbw'               => 'LBW',
    'run_out'           => 'Run Out',
    'stumped'           => 'Stumped',
    'hit_wicket'        => 'Hit Wicket',
    'retired_hurt'      => 'Ret. Hurt',
    'retired_out'       => 'Ret. Out',
];
$bowlerSwapNeeded = $atStartOfNewOver && $prevOverBowlerId > 0 && $bowlerId === $prevOverBowlerId;
$matchStatus = (string) $match['status'];
?>
<div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
    <div class="min-w-0">
        <div class="small text-muted">
            <a href="/scoring" class="text-decoration-none">Live Scoring</a>
            <span class="mx-1">/</span>
            <a href="/matches/<?= e($matchUuid) ?>" class="text-decoration-none">Match Center</a>
        </div>
        <h1 class="h5 fw-bold mb-0 text-truncate hk-console-title">
            <?= e((string) $match['team_a_short']) ?> vs <?= e((string) $match['team_b_short']) ?>
            <?php if (!empty($match['match_number'])): ?>
                <span class="fw-normal text-muted small">· Match <?= (int) $match['match_number'] ?></span>
            <?php endif; ?>
        </h1>
    </div>
    <div class="d-flex flex-wrap gap-2 align-items-center">
        <?php if ($isFreeHit): ?>
            <span class="hk-console-freehit-tag">FREE HIT</span>
        <?php endif; ?>
        <span class="hk-status-pill <?= in_array($matchStatus, ['live', 'super_over'], true) ? 'hk-status-live' : 'hk-status-upcoming' ?>">
            <?= e(ucwords(str_replace('_', ' ', $matchStatus))) ?>
        </span>
    </div>
</div>

<!-- Innings Switcher -->
<?php if ($inningsList !== []): ?>
    <nav class="hk-inn-tabs d-flex flex-wrap gap-2 mb-3" aria-label="Innings selector">
        <?php foreach ($inningsList as $inn): ?>
            <?php $isCurrent = $activeInnings && (int) $inn['id'] === (int) $activeInnings['id']; ?>
            <a href="/scoring/<?= e($matchUuid) ?>?innings=<?= e((string) $inn['uuid']) ?>"
               class="btn btn-sm hk-inn-tab <?= $isCurrent ? 'hk-btn-primary' : 'btn-outline-secondary' ?>"
               <?= $isCurrent ? 'aria-current="page"' : '' ?>>
                <?= !empty($inn['is_super_over']) ? 'SO ' : 'Inn ' ?><?= (int) $inn['innings_number'] ?>: <?= e((string) $inn['batting_team_short']) ?>
                <span class="opacity-75 ms-1"><?= e(ucwords(str_replace('_', ' ', (string) $inn['status']))) ?></span>
            </a>
        <?php endforeach; ?>
    </nav>
<?php endif; ?>

<?php if (!empty($match['result_summary'])): ?>
    <div class="alert alert-success fw-semibold text-center mb-3" role="status"><?= e((string) $match['result_summary']) ?></div>
<?php endif; ?>

<?php if ($isAssistant): ?>
    <div class="alert alert-info small mb-3">Assistant Scorer mode (read-only live console). Only an authorized Primary Scorer may submit or undo deliveries.</div>
<?php endif; ?>

<?php if ($isLockedByOther && $activeInnings): ?>
    <div class="alert alert-warning d-flex flex-wrap align-items-center justify-content-between gap-2 small mb-3">
        <span>Active scoring control is locked by <strong><?= e((string) ($st['controller_name'] ?: 'another scorer')) ?></strong>.</span>
        <?php if ($canCorrect): ?>
            <form method="post" action="/scoring/<?= e($matchUuid) ?>/take-over" class="m-0">
                <input type="hidden" name="_csrf_token" value="<?= e($csrfToken) ?>">
                <input type="hidden" name="innings_uuid" value="<?= e($innUuid) ?>">
                <button type="submit" class="btn btn-warning btn-sm fw-semibold">Take Over Control</button>
            </form>
        <?php endif; ?>
    </div>
<?php endif; ?>

<?php if ($activeInnings === null): ?>
    <section class="hk-card p-4 text-center">
        <div class="fw-bold mb-1 hk-console-title">Toss Setup Required</div>
        <div class="small text-muted mb-3">Complete the toss and batting-first setup in Match Center before starting live scoring.</div>
        <a href="/matches/<?= e($matchUuid) ?>#toss" class="btn hk-btn-accent btn-sm px-4">Open Toss Setup</a>
    </section>
<?php else: ?>
    <?php
        $lastEv = $recentBalls !== [] ? $recentBalls[count($recentBalls) - 1] : null;
        $lastIsWicket = $lastEv !== null && !empty($lastEv['is_wicket']);
        $lastIsBoundary = $lastEv !== null && !empty($lastEv['is_boundary']);
        $lastHasRuns = $lastEv !== null && (int) ($lastEv['total_runs'] ?? 0) > 0;
        $heroAnimCls = $lastIsBoundary ? 'hk-anim-hero-boundary' : '';
        $scoreAnimCls = $lastIsWicket
            ? 'hk-anim-score-wicket'
            : ($lastIsBoundary ? 'hk-anim-score-boundary' : ($lastHasRuns ? 'hk-anim-score-run' : ''));
    ?>
    <!-- Live Scoreboard Hero Banner -->
    <section class="hk-hero hk-console-hero p-3 p-md-4 mb-3 <?= $heroAnimCls ?>">
        <div class="row align-items-center g-3">
            <div class="col-12 col-md-7">
                <div class="small opacity-75 text-uppercase fw-semibold letter-spacing-sm">
                    <?= !empty($activeInnings['is_super_over']) ? 'Super Over · ' : '' ?><?= e((string) $activeInnings['batting_team_name']) ?>
                </div>
                <div class="d-flex align-items-baseline gap-3 flex-wrap">
                    <div class="hk-score-big <?= $scoreAnimCls ?>"><?= $totalRuns ?>/<?= $wicketsLost ?></div>
                    <div class="hk-overs-readout">
                        <span class="fw-bold text-white"><?= e((string) ($st['overs_text'] ?? '0.0')) ?></span>
                        <span class="opacity-75">/ <?= e(\App\Services\Scoring\StrikeAndOverCalculator::formatOvers($maxLegalBalls, $bpo)) ?> ov</span>
                    </div>
                </div>
                <div class="small opacity-75 mt-1">
                    CRR <strong class="text-white hk-mono"><?= number_format((float) ($st['run_rate'] ?? 0), 2) ?></strong>
                    <span class="mx-2">·</span>
                    Extras <strong class="text-white hk-mono"><?= (int) ($st['extras_total'] ?? 0) ?></strong>
                    (Wd <?= (int) ($st['wides'] ?? 0) ?>, Nb <?= (int) ($st['no_balls'] ?? 0) ?>, B <?= (int) ($st['byes'] ?? 0) ?>, Lb <?= (int) ($st['leg_byes'] ?? 0) ?>, P <?= (int) ($st['penalties'] ?? 0) ?>)
                </div>
            </div>
            <div class="col-12 col-md-5 text-md-end">
                <?php if ($targetRuns !== null): ?>
                    <div class="hk-chase-box">
                        <div class="small text-uppercase opacity-75 fw-semibold">Target <?= $targetRuns ?></div>
                        <div class="fw-bold text-white fs-6 hk-mono">
                            Need <?= $runsNeeded ?> off <?= $ballsRemaining ?> ball<?= $ballsRemaining === 1 ? '' : 's' ?>
                        </div>
                        <?php if ($reqRunRate !== null): ?>
                            <div class="small opacity-75">RRR <strong class="text-white hk-mono"><?= number_format($reqRunRate, 2) ?></strong></div>
                        <?php endif; ?>
                    </div>
                <?php else: ?>
                    <div class="small opacity-75">
                        Boundaries: <strong class="text-white hk-mono"><?= (int) ($st['fours'] ?? 0) ?></strong> fours · <strong class="text-white hk-mono"><?= (int) ($st['sixes'] ?? 0) ?></strong> sixes
                    </div>
                    <div class="small opacity-75 mt-1">
                        Bowling: <strong class="text-white"><?= e((string) ($activeInnings['bowling_team_short'] ?? 'Fielding')) ?></strong>
                    </div>
                <?php endif; ?>
            </div>
        </div>
        <?php if ($isFreeHit): ?>
            <div class="hk-freehit-strip mt-3">
                Free Hit active — only Run Out, Retired Hurt/Out, Obstructing the Field, or Hit Twice can dismiss a batter.
            </div>
        <?php endif; ?>
    </section>

    <!-- Start Innings Form (when pending) -->
    <?php if ((string) $activeInnings['status'] === 'pending' && $canScore): ?>
        <section class="hk-card p-3 p-md-4 mb-3">
            <h2 class="h6 fw-bold mb-3 hk-console-title">Start <?= !empty($activeInnings['is_super_over']) ? 'Super Over ' : '' ?>Innings <?= (int) $activeInnings['innings_number'] ?></h2>
            <form method="post" action="/scoring/<?= e($matchUuid) ?>/start-innings" class="row g-2 align-items-end">
                <input type="hidden" name="_csrf_token" value="<?= e($csrfToken) ?>">
                <input type="hidden" name="innings_uuid" value="<?= e($innUuid) ?>">
                <div class="col-12 col-md-4">
                    <label class="form-label small fw-semibold" for="hkStartStriker">Opening Striker</label>
                    <select id="hkStartStriker" name="striker_player_id" class="form-select" required>
                        <option value="">Select Striker</option>
                        <?php foreach ($battingPool as $p): ?>
                            <option value="<?= (int) $p['player_id'] ?>"><?= e((string) $p['full_name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-12 col-md-4">
                    <label class="form-label small fw-semibold" for="hkStartNonStriker">Opening Non-Striker</label>
                    <select id="hkStartNonStriker" name="non_striker_player_id" class="form-select" required>
                        <option value="">Select Non-Striker</option>
                        <?php foreach ($battingPool as $p): ?>
                            <option value="<?= (int) $p['player_id'] ?>"><?= e((string) $p['full_name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-12 col-md-4">
                    <label class="form-label small fw-semibold" for="hkStartBowler">Opening Bowler</label>
                    <select id="hkStartBowler" name="bowler_player_id" class="form-select" required>
                        <option value="">Select Bowler</option>
                        <?php foreach ($bowlingPool as $p): ?>
                            <option value="<?= (int) $p['player_id'] ?>"><?= e((string) $p['full_name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-12 mt-2">
                    <button type="submit" class="btn hk-btn-accent px-4">Start Innings &amp; Lock Control</button>
                </div>
            </form>
        </section>
    <?php endif; ?>

    <!-- Live Console Cockpit (2-Column on Desktop) -->
    <?php if ((string) $activeInnings['status'] === 'in_progress'): ?>
        <div class="row g-3 mb-3 align-items-start">
            <!-- LEFT: Crease, Current Over, Offline Queue, Scoring Keypad -->
            <div class="col-12 col-lg-8">
                <!-- Active Crease Bar with One-Tap Strike Swap -->
                <section class="hk-card hk-crease-card mb-3" aria-label="Active batters on strike">
                    <div class="hk-crease-grid">
                        <div class="hk-crease-slot hk-crease-striker">
                            <div class="small fw-semibold hk-label-accent">STRIKER *</div>
                            <div class="fw-bold text-truncate hk-console-title"><?= e($nameById[$strikerId] ?? 'Select batter') ?></div>
                            <div class="small hk-mono text-muted">
                                <strong class="text-dark"><?= (int) $strikerStats['runs_scored'] ?></strong> (<?= (int) $strikerStats['balls_faced'] ?>)
                                · 4s: <?= (int) $strikerStats['fours_hit'] ?> · 6s: <?= (int) $strikerStats['sixes_hit'] ?>
                                · SR <?= number_format((float) ($strikerStats['strike_rate'] ?? 0), 1) ?>
                            </div>
                        </div>

                        <?php if ($canSubmitBall): ?>
                            <div class="hk-crease-swap-wrap">
                                <button type="button"
                                        class="btn hk-swap-btn"
                                        id="hkSwapStrikeBtn"
                                        data-striker-id="<?= $nonStrikerId ?>"
                                        data-non-striker-id="<?= $strikerId ?>"
                                        title="Swap Strike (Shortcut: S)"
                                        aria-label="Swap striker and non-striker">
                                    ⇄
                                </button>
                            </div>
                        <?php endif; ?>

                        <div class="hk-crease-slot">
                            <div class="small fw-semibold text-muted">NON-STRIKER</div>
                            <div class="fw-bold text-truncate hk-console-title"><?= e($nameById[$nonStrikerId] ?? 'Select batter') ?></div>
                            <div class="small hk-mono text-muted">
                                <strong class="text-dark"><?= (int) $nonStrikerStats['runs_scored'] ?></strong> (<?= (int) $nonStrikerStats['balls_faced'] ?>)
                                · 4s: <?= (int) $nonStrikerStats['fours_hit'] ?> · 6s: <?= (int) $nonStrikerStats['sixes_hit'] ?>
                                · SR <?= number_format((float) ($nonStrikerStats['strike_rate'] ?? 0), 1) ?>
                            </div>
                        </div>
                    </div>
                </section>

                <!-- End-of-Over Bowler Prompt -->
                <?php if ($bowlerSwapNeeded && $canSubmitBall): ?>
                    <div class="hk-new-over-alert mb-3" role="alert">
                        <div>
                            <div class="fw-bold small">End of Over <?= intdiv($legalBalls, $bpo) ?> — Select Next Bowler</div>
                            <div class="small opacity-75">
                                <?= e($nameById[$prevOverBowlerId] ?? 'Previous bowler') ?> bowled the last over and cannot bowl consecutive overs.
                            </div>
                        </div>
                        <button type="button" class="btn btn-sm hk-btn-accent fw-semibold" id="hkFocusBowlerBtn">Choose Bowler</button>
                    </div>
                <?php endif; ?>

                <!-- Current Over & Recent Balls Timeline -->
                <section class="hk-card p-3 mb-3">
                    <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-2">
                        <div class="small fw-bold hk-console-title">
                            Over <?= $displayOverNo ?>
                            <span class="fw-normal text-muted ms-1">· <?= $ballsLeftInOver ?> legal ball<?= $ballsLeftInOver === 1 ? '' : 's' ?> left</span>
                        </div>
                        <div class="small text-muted">Last <?= count($recentBalls) ?> deliveries</div>
                    </div>
                    <div class="hk-over-track mb-2" aria-label="Current over deliveries">
                        <?php $cbTotal = count($currentOverBalls); ?>
                        <?php foreach ($currentOverBalls as $cbIdx => $cb): ?>
                            <?php
                                $cls = !empty($cb['is_wicket']) ? 'hk-ball-w' : (!empty($cb['is_boundary']) ? 'hk-ball-b' : ($cb['extra_type'] !== 'none' ? 'hk-ball-e' : ''));
                                $enterCls = ($cbIdx === $cbTotal - 1)
                                    ? (!empty($cb['is_wicket']) ? 'hk-ball-enter-wicket' : (!empty($cb['is_boundary']) ? 'hk-ball-enter-boundary' : 'hk-ball-enter'))
                                    : '';
                            ?>
                            <span class="hk-ball-chip <?= $cls ?> <?= $enterCls ?>" title="Over <?= e((string) $cb['over_label']) ?>"><?= e((string) $cb['label']) ?></span>
                        <?php endforeach; ?>
                        <?php for ($slot = 0; $slot < $ballsLeftInOver; $slot++): ?>
                            <span class="hk-ball-slot" aria-hidden="true"></span>
                        <?php endfor; ?>
                    </div>
                    <?php if (count($recentBalls) > count($currentOverBalls)): ?>
                        <div class="hk-recent-strip">
                            <?php foreach (array_slice($recentBalls, 0, count($recentBalls) - count($currentOverBalls)) as $rb): ?>
                                <?php
                                    $cls = !empty($rb['is_wicket']) ? 'hk-ball-w' : (!empty($rb['is_boundary']) ? 'hk-ball-b' : ($rb['extra_type'] !== 'none' ? 'hk-ball-e' : ''));
                                ?>
                                <span class="hk-ball-chip hk-ball-chip-sm <?= $cls ?>" title="Over <?= e((string) $rb['over_label']) ?>"><?= e((string) $rb['label']) ?></span>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </section>

                <!-- Offline Scoring Queue & Sync Status (Phase 11 PWA) -->
                <div id="hkOfflineQueueBar"></div>

                <!-- Scoring Action Feedback Banner (DOM-safe updates from scoring.js) -->
                <div id="hkConsoleAlert" class="alert small py-2 px-3 mb-3 d-none" role="status" aria-live="polite"></div>

                <!-- Quick Ball-by-Ball Scoring Keypad -->
                <?php if ($canSubmitBall): ?>
                    <section class="hk-card p-3 mb-3">
                        <form method="post"
                              action="/scoring/<?= e($matchUuid) ?>/ball"
                              id="hkScoringForm"
                              data-match-uuid="<?= e($matchUuid) ?>"
                              data-innings-uuid="<?= e($innUuid) ?>"
                              data-state-version="<?= $stateVersion ?>"
                              data-api-ball-url="/api/v1/scoring/<?= e($matchUuid) ?>/ball"
                              data-api-players-url="/api/v1/scoring/<?= e($matchUuid) ?>/players"
                              data-api-sync-url="/api/v1/scoring/<?= e($matchUuid) ?>/sync"
                              data-striker-id="<?= $strikerId ?>"
                              data-non-striker-id="<?= $nonStrikerId ?>"
                              data-bowler-id="<?= $bowlerId ?>"
                              data-free-hit="<?= $isFreeHit ? '1' : '0' ?>">
                            <input type="hidden" name="_csrf_token" value="<?= e($csrfToken) ?>">
                            <input type="hidden" name="innings_uuid" value="<?= e($innUuid) ?>">
                            <input type="hidden" name="expected_state_version" value="<?= $stateVersion ?>">
                            <input type="hidden" name="idempotency_key" id="hkIdemKey" value="">
                            <input type="hidden" name="extra_type" id="hkExtraType" value="none">
                            <input type="hidden" name="runs_batter" id="hkRunsBatter" value="0">
                            <input type="hidden" name="runs_extra" id="hkRunsExtra" value="0">
                            <input type="hidden" name="runs_penalty" id="hkRunsPenalty" value="0">
                            <input type="hidden" name="is_boundary" id="hkIsBoundary" value="0">
                            <input type="hidden" name="crossed_on_wicket" id="hkCrossedOnWicket" value="0">

                            <!-- Primary Runs Row -->
                            <div class="d-flex align-items-center justify-content-between mb-2">
                                <span class="small fw-bold hk-console-title">Runs</span>
                                <span class="small text-muted d-none d-md-inline">One-tap submits ball</span>
                            </div>
                            <div class="hk-pad-runs-grid mb-3">
                                <?php foreach ([0 => 'DOT', 1 => '1', 2 => '2', 3 => '3', 4 => '4', 6 => '6'] as $r => $lbl): ?>
                                    <button type="button"
                                            class="btn hk-pad-btn <?= in_array($r, [4, 6], true) ? 'hk-pad-boundary' : '' ?>"
                                            data-quick-ball="none"
                                            data-runs="<?= $r ?>"
                                            data-boundary="<?= in_array($r, [4, 6], true) ? '1' : '0' ?>"
                                            data-shortcut="<?= $r ?>">
                                        <span class="hk-pad-main"><?= e($lbl) ?></span>
                                        <span class="hk-pad-sub d-none d-lg-block"><?= $r === 0 ? '0' : ($r === 4 ? 'FOUR' : ($r === 6 ? 'SIX' : 'run' . ($r > 1 ? 's' : ''))) ?></span>
                                    </button>
                                <?php endforeach; ?>
                            </div>

                            <!-- Quick Extras & Wicket Row -->
                            <div class="small fw-bold hk-console-title mb-2">Extras &amp; Wicket</div>
                            <div class="hk-pad-actions-grid mb-2">
                                <button type="button" class="btn hk-pad-btn hk-pad-extra" data-quick-ball="wide" data-extra="0">WD</button>
                                <button type="button" class="btn hk-pad-btn hk-pad-extra" data-quick-ball="no_ball" data-runs="0">NB</button>
                                <button type="button" class="btn hk-pad-btn hk-pad-extra" data-quick-ball="bye" data-extra="1">1 B</button>
                                <button type="button" class="btn hk-pad-btn hk-pad-extra" data-quick-ball="leg_bye" data-extra="1">1 LB</button>
                                <button type="button" class="btn hk-pad-btn hk-pad-extra" data-quick-ball="penalty" data-penalty="5">+5 P</button>
                                <button type="button" class="btn hk-pad-btn hk-pad-more" id="hkToggleExtras" aria-expanded="false" aria-controls="hkExtrasPanel">EXTRAS +</button>
                                <button type="button" class="btn hk-pad-btn hk-pad-wicket" id="hkToggleWicket" aria-expanded="false" aria-controls="hkWicketPanel">WICKET</button>
                            </div>

                            <!-- Expandable Extras Modifier Drawer -->
                            <div id="hkExtrasPanel" class="hk-drawer mt-3 d-none">
                                <div class="d-flex align-items-center justify-content-between mb-2">
                                    <div class="small fw-bold hk-console-title">Extras Quick Picker</div>
                                    <button type="button" class="btn btn-link btn-sm text-decoration-none p-0 text-muted" id="hkCloseExtras">Close</button>
                                </div>
                                <div class="hk-extra-group mb-2">
                                    <span class="hk-extra-label">Wide</span>
                                    <div class="d-flex flex-wrap gap-2">
                                        <?php foreach ([0 => 'WD', 1 => 'WD+1', 2 => 'WD+2', 3 => 'WD+3', 4 => 'WD+4'] as $ex => $lbl): ?>
                                            <button type="button" class="btn btn-sm hk-chip-btn" data-quick-ball="wide" data-extra="<?= $ex ?>"><?= e($lbl) ?></button>
                                        <?php endforeach; ?>
                                    </div>
                                </div>
                                <div class="hk-extra-group mb-2">
                                    <span class="hk-extra-label">No Ball</span>
                                    <div class="d-flex flex-wrap gap-2">
                                        <?php foreach ([0 => 'NB', 1 => 'NB+1', 2 => 'NB+2', 3 => 'NB+3', 4 => 'NB+4', 6 => 'NB+6'] as $rn => $lbl): ?>
                                            <button type="button" class="btn btn-sm hk-chip-btn" data-quick-ball="no_ball" data-runs="<?= $rn ?>" data-boundary="<?= in_array($rn, [4, 6], true) ? '1' : '0' ?>"><?= e($lbl) ?></button>
                                        <?php endforeach; ?>
                                    </div>
                                </div>
                                <div class="hk-extra-group mb-2">
                                    <span class="hk-extra-label">Byes</span>
                                    <div class="d-flex flex-wrap gap-2">
                                        <?php foreach ([1, 2, 3, 4] as $ex): ?>
                                            <button type="button" class="btn btn-sm hk-chip-btn" data-quick-ball="bye" data-extra="<?= $ex ?>"><?= $ex ?> B</button>
                                        <?php endforeach; ?>
                                    </div>
                                </div>
                                <div class="hk-extra-group">
                                    <span class="hk-extra-label">Leg Byes</span>
                                    <div class="d-flex flex-wrap gap-2">
                                        <?php foreach ([1, 2, 3, 4] as $ex): ?>
                                            <button type="button" class="btn btn-sm hk-chip-btn" data-quick-ball="leg_bye" data-extra="<?= $ex ?>"><?= $ex ?> LB</button>
                                        <?php endforeach; ?>
                                    </div>
                                </div>
                            </div>

                            <!-- Interactive Wicket Drawer -->
                            <div id="hkWicketPanel" class="hk-drawer hk-wicket-drawer mt-3 d-none">
                                <div class="d-flex align-items-center justify-content-between mb-2">
                                    <div class="small fw-bold text-danger">Record Wicket / Dismissal</div>
                                    <button type="button" class="btn btn-link btn-sm text-decoration-none p-0 text-muted" id="hkCloseWicket">Cancel</button>
                                </div>

                                <?php if ($isFreeHit): ?>
                                    <div class="small text-warning-emphasis bg-warning-subtle rounded-2 px-2 py-1 mb-2">
                                        Free Hit ball: only Run Out, Retired Hurt/Out, Obstructing, or Hit Twice are allowed.
                                    </div>
                                <?php endif; ?>

                                <!-- One-tap Dismissal Type Selector -->
                                <div class="hk-dismissal-grid mb-3" role="group" aria-label="Dismissal type">
                                    <?php foreach ($primaryDismissals as $dk => $dlbl): ?>
                                        <button type="button" class="btn btn-sm hk-dismissal-btn" data-dismissal-type="<?= e($dk) ?>"><?= e($dlbl) ?></button>
                                    <?php endforeach; ?>
                                </div>

                                <div class="row g-2">
                                    <div class="col-12 col-md-4">
                                        <label class="form-label small fw-semibold" for="hkDismissalSelect">Dismissal Type</label>
                                        <select name="dismissal_type" id="hkDismissalSelect" class="form-select form-select-sm">
                                            <option value="">— Select Dismissal —</option>
                                            <?php foreach ($dismissalTypes as $dk => $dlbl): ?>
                                                <option value="<?= e($dk) ?>"><?= e($dlbl) ?></option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>

                                    <div class="col-6 col-md-4">
                                        <label class="form-label small fw-semibold" for="hkDismissedSelect">Dismissed Batter</label>
                                        <select name="dismissed_player_id" id="hkDismissedSelect" class="form-select form-select-sm">
                                            <option value="<?= $strikerId ?>"><?= e($nameById[$strikerId] ?? 'Striker') ?> (Striker)</option>
                                            <option value="<?= $nonStrikerId ?>"><?= e($nameById[$nonStrikerId] ?? 'Non-Striker') ?> (Non-Striker)</option>
                                        </select>
                                    </div>

                                    <div class="col-6 col-md-4" id="hkFielderWrap">
                                        <label class="form-label small fw-semibold" for="hkFielderSelect">Fielder / WK</label>
                                        <select name="fielder_player_id" id="hkFielderSelect" class="form-select form-select-sm">
                                            <option value="">— Optional —</option>
                                            <?php foreach ($bowlingPool as $p): ?>
                                                <option value="<?= (int) $p['player_id'] ?>"><?= e((string) $p['full_name']) ?></option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>

                                    <div class="col-12 col-md-4">
                                        <label class="form-label small fw-semibold" for="hkIncomingSelect">Incoming Batter</label>
                                        <select name="incoming_batter_player_id" id="hkIncomingSelect" class="form-select form-select-sm">
                                            <option value="">— Select After —</option>
                                            <?php foreach ($battingPool as $p): ?>
                                                <?php
                                                    $pid = (int) $p['player_id'];
                                                    if ($pid === $strikerId || $pid === $nonStrikerId || isset($dismissedIds[$pid])) {
                                                        continue;
                                                    }
                                                ?>
                                                <option value="<?= $pid ?>"><?= e((string) $p['full_name']) ?></option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>

                                    <div class="col-6 col-md-4">
                                        <label class="form-label small fw-semibold" for="hkCustomExtra">Ball Extra</label>
                                        <select id="hkCustomExtra" class="form-select form-select-sm">
                                            <option value="none">Legal Delivery</option>
                                            <option value="wide">Wide + Wicket</option>
                                            <option value="no_ball">No Ball + Run Out</option>
                                            <option value="bye">Bye</option>
                                            <option value="leg_bye">Leg Bye</option>
                                        </select>
                                    </div>

                                    <div class="col-6 col-md-4">
                                        <label class="form-label small fw-semibold" for="hkWicketRuns">Runs on Ball</label>
                                        <select id="hkWicketRuns" class="form-select form-select-sm">
                                            <option value="0">0 runs</option>
                                            <option value="1">1 run</option>
                                            <option value="2">2 runs</option>
                                            <option value="3">3 runs</option>
                                            <option value="4">4 runs</option>
                                        </select>
                                    </div>

                                    <div class="col-12 d-flex flex-wrap align-items-center justify-content-between gap-2 pt-1">
                                        <div class="form-check m-0" id="hkCrossedWrap">
                                            <input class="form-check-input" type="checkbox" id="hkCrossedCheck">
                                            <label class="form-check-label small" for="hkCrossedCheck">Batters crossed before dismissal</label>
                                        </div>
                                        <button type="submit" class="btn btn-danger fw-semibold px-4" id="hkSubmitWicket">Confirm Wicket</button>
                                    </div>
                                </div>
                            </div>
                        </form>

                        <!-- Utility Controls Footer -->
                        <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mt-3 pt-3 border-top">
                            <div class="d-flex flex-wrap gap-2">
                                <?php if ($canCorrect): ?>
                                    <form method="post" action="/scoring/<?= e($matchUuid) ?>/undo" class="m-0">
                                        <input type="hidden" name="_csrf_token" value="<?= e($csrfToken) ?>">
                                        <input type="hidden" name="innings_uuid" value="<?= e($innUuid) ?>">
                                        <input type="hidden" name="reason" value="Undo last ball">
                                        <button type="submit" class="btn btn-outline-warning btn-sm fw-semibold">&#8630; Undo Last Ball</button>
                                    </form>
                                <?php endif; ?>
                            </div>
                            <form method="post" action="/scoring/<?= e($matchUuid) ?>/end-innings" class="m-0">
                                <input type="hidden" name="_csrf_token" value="<?= e($csrfToken) ?>">
                                <input type="hidden" name="innings_uuid" value="<?= e($innUuid) ?>">
                                <button type="submit" class="btn btn-outline-danger btn-sm">End Innings</button>
                            </form>
                        </div>

                        <div class="hk-shortcuts-hint d-none d-lg-flex flex-wrap gap-3 mt-2 pt-2 border-top small text-muted">
                            <span><kbd>0</kbd>–<kbd>4</kbd>, <kbd>6</kbd> Runs</span>
                            <span><kbd>E</kbd> Extras</span>
                            <span><kbd>W</kbd> Wicket</span>
                            <span><kbd>S</kbd> Swap Strike</span>
                            <span><kbd>B</kbd> Rotate Bowler</span>
                        </div>
                    </section>
                <?php endif; ?>
            </div>

            <!-- RIGHT: Bowler Rotation Rail & Manual Crease Override -->
            <div class="col-12 col-lg-4">
                <section class="hk-card p-3 mb-3 hk-bowler-rail" id="hkBowlerPanel" aria-label="Bowler rotation">
                    <div class="d-flex align-items-center justify-content-between mb-2">
                        <h2 class="h6 fw-bold mb-0 hk-console-title">Bowler Rotation</h2>
                        <?php if ($atStartOfNewOver): ?>
                            <span class="small fw-semibold hk-label-accent">New Over</span>
                        <?php endif; ?>
                    </div>

                    <!-- Current Active Bowler Summary -->
                    <div class="hk-active-bowler mb-3">
                        <div class="small text-muted fw-semibold">BOWLING NOW</div>
                        <div class="fw-bold hk-console-title text-truncate"><?= e($nameById[$bowlerId] ?? 'Select bowler') ?></div>
                        <div class="small hk-mono text-muted">
                            <strong class="text-dark"><?= (int) $bowlerStats['wickets_credited'] ?>-<?= (int) $bowlerStats['runs_conceded'] ?></strong>
                            (<?= e((string) $bowlerStats['overs_text']) ?>)
                            · M: <?= (int) $bowlerStats['maidens_bowled'] ?>
                            · Econ <?= number_format((float) ($bowlerStats['economy'] ?? 0), 2) ?>
                        </div>
                    </div>

                    <?php if ($canSubmitBall): ?>
                        <div class="small text-muted mb-2">Tap a bowler to rotate immediately:</div>
                        <div class="hk-bowler-list" role="list">
                            <?php foreach ($bowlingPool as $bp): ?>
                                <?php
                                    $bpid = (int) $bp['player_id'];
                                    $bStats = $bowlStatsById[$bpid] ?? ['wickets_credited' => 0, 'runs_conceded' => 0, 'overs_text' => '0.0', 'economy' => 0.0];
                                    $isCurrentBowler = ($bpid === $bowlerId);
                                    $isBlockedConsecutive = ($atStartOfNewOver && $prevOverBowlerId > 0 && $bpid === $prevOverBowlerId);
                                ?>
                                <button type="button"
                                        class="hk-bowler-row <?= $isCurrentBowler ? 'is-active' : '' ?> <?= $isBlockedConsecutive ? 'is-locked' : '' ?>"
                                        data-rotate-bowler="<?= $bpid ?>"
                                        data-bowler-name="<?= e((string) $bp['full_name']) ?>"
                                        <?= $isBlockedConsecutive ? 'disabled' : '' ?>>
                                    <span class="text-start min-w-0">
                                        <span class="d-block fw-semibold text-truncate small"><?= e((string) $bp['full_name']) ?></span>
                                        <span class="d-block hk-mono text-muted hk-bowler-meta">
                                            <?= (int) $bStats['wickets_credited'] ?>-<?= (int) $bStats['runs_conceded'] ?> (<?= e((string) $bStats['overs_text']) ?>)
                                            · Econ <?= number_format((float) ($bStats['economy'] ?? 0), 2) ?>
                                        </span>
                                    </span>
                                    <span class="hk-bowler-state small fw-semibold">
                                        <?php if ($isBlockedConsecutive): ?>
                                            Last over
                                        <?php elseif ($isCurrentBowler): ?>
                                            Active
                                        <?php else: ?>
                                            Bowl
                                        <?php endif; ?>
                                    </span>
                                </button>
                            <?php endforeach; ?>
                        </div>

                        <!-- Hidden Fallback Form for Bowler Rotation / Strike Swap -->
                        <form method="post" action="/scoring/<?= e($matchUuid) ?>/players" id="hkQuickPlayersForm" class="d-none">
                            <input type="hidden" name="_csrf_token" value="<?= e($csrfToken) ?>">
                            <input type="hidden" name="innings_uuid" value="<?= e($innUuid) ?>">
                            <input type="hidden" name="striker_player_id" id="hkQpStriker" value="">
                            <input type="hidden" name="non_striker_player_id" id="hkQpNonStriker" value="">
                            <input type="hidden" name="bowler_player_id" id="hkQpBowler" value="">
                        </form>
                    <?php endif; ?>
                </section>

                <!-- Manual Batter / Bowler Override (collapsed by default for clean console) -->
                <?php if ($canSubmitBall): ?>
                    <details class="hk-card p-3 mb-3">
                        <summary class="small fw-bold hk-console-title hk-summary-clean">Manual Batter / Bowler Override</summary>
                        <form method="post" action="/scoring/<?= e($matchUuid) ?>/players" class="row g-2 mt-2">
                            <input type="hidden" name="_csrf_token" value="<?= e($csrfToken) ?>">
                            <input type="hidden" name="innings_uuid" value="<?= e($innUuid) ?>">
                            <div class="col-12">
                                <label class="form-label small mb-1" for="hkManualStriker">Striker</label>
                                <select id="hkManualStriker" name="striker_player_id" class="form-select form-select-sm">
                                    <?php foreach ($battingPool as $p): ?>
                                        <option value="<?= (int) $p['player_id'] ?>"<?= (int) $p['player_id'] === $strikerId ? ' selected' : '' ?>><?= e((string) $p['full_name']) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="col-12">
                                <label class="form-label small mb-1" for="hkManualNonStriker">Non-Striker</label>
                                <select id="hkManualNonStriker" name="non_striker_player_id" class="form-select form-select-sm">
                                    <?php foreach ($battingPool as $p): ?>
                                        <option value="<?= (int) $p['player_id'] ?>"<?= (int) $p['player_id'] === $nonStrikerId ? ' selected' : '' ?>><?= e((string) $p['full_name']) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="col-12">
                                <label class="form-label small mb-1" for="hkManualBowler">Bowler</label>
                                <select id="hkManualBowler" name="bowler_player_id" class="form-select form-select-sm">
                                    <?php foreach ($bowlingPool as $p): ?>
                                        <option value="<?= (int) $p['player_id'] ?>"<?= (int) $p['player_id'] === $bowlerId ? ' selected' : '' ?>><?= e((string) $p['full_name']) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="col-12">
                                <button type="submit" class="btn hk-btn-primary btn-sm w-100">Apply Players</button>
                            </div>
                        </form>
                    </details>
                <?php endif; ?>
            </div>
        </div>
    <?php endif; ?>

    <!-- Super Over Trigger if Tied -->
    <?php if ($matchStatus === 'tied' && !empty($match['super_over_enabled']) && $canScore): ?>
        <section class="hk-card p-3 mb-3 text-center">
            <div class="fw-bold mb-2">Match Tied! Super Over is enabled for this tournament.</div>
            <form method="post" action="/scoring/<?= e($matchUuid) ?>/super-over" class="m-0">
                <input type="hidden" name="_csrf_token" value="<?= e($csrfToken) ?>">
                <button type="submit" class="btn hk-btn-accent px-4">Start Super Over</button>
            </form>
        </section>
    <?php endif; ?>

    <!-- Reconstructed Batting & Bowling Scorecard -->
    <div class="row g-3 mb-3">
        <div class="col-12 col-xl-7">
            <section class="hk-card p-3 h-100">
                <h2 class="h6 fw-bold mb-2 hk-console-title">Batting Scorecard</h2>
                <div class="table-responsive">
                    <table class="table table-sm align-middle mb-0">
                        <thead><tr><th>Batter</th><th>Status</th><th>R</th><th>B</th><th>4s</th><th>6s</th><th>SR</th></tr></thead>
                        <tbody>
                            <?php if (empty($scorecard['batting'])): ?>
                                <tr><td colspan="7" class="small text-muted text-center py-3">No batting stats yet.</td></tr>
                            <?php else: ?>
                                <?php foreach ($scorecard['batting'] as $br): ?>
                                    <?php $isAtCrease = ((int) $br['player_id'] === $strikerId || (int) $br['player_id'] === $nonStrikerId) && empty($br['is_out']); ?>
                                    <tr class="<?= $isAtCrease ? 'hk-row-active' : '' ?>">
                                        <td class="small fw-semibold">
                                            <?= e((string) $br['player_name']) ?><?= (int) $br['player_id'] === $strikerId && empty($br['is_out']) ? ' *' : '' ?>
                                        </td>
                                        <td class="small text-muted"><?= e((string) $br['dismissal_summary']) ?></td>
                                        <td class="small fw-bold hk-mono"><?= (int) $br['runs_scored'] ?></td>
                                        <td class="small hk-mono"><?= (int) $br['balls_faced'] ?></td>
                                        <td class="small hk-mono"><?= (int) $br['fours_hit'] ?></td>
                                        <td class="small hk-mono"><?= (int) $br['sixes_hit'] ?></td>
                                        <td class="small hk-mono"><?= number_format((float) $br['strike_rate'], 1) ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
                <?php if (!empty($scorecard['fall_of_wickets'])): ?>
                    <div class="mt-3 pt-2 border-top">
                        <div class="small fw-semibold text-muted mb-2">Fall of Wickets</div>
                        <div class="d-flex flex-wrap gap-2">
                            <?php foreach ($scorecard['fall_of_wickets'] as $fow): ?>
                                <span class="hk-fow-chip hk-mono">
                                    <?= (int) $fow['wicket_number'] ?>-<?= (int) $fow['runs'] ?> (<?= e((string) $fow['player_name']) ?>, <?= e((string) $fow['overs']) ?>)
                                </span>
                            <?php endforeach; ?>
                        </div>
                    </div>
                <?php endif; ?>
            </section>
        </div>
        <div class="col-12 col-xl-5">
            <section class="hk-card p-3 h-100">
                <h2 class="h6 fw-bold mb-2 hk-console-title">Bowling Figures</h2>
                <div class="table-responsive">
                    <table class="table table-sm align-middle mb-0">
                        <thead><tr><th>Bowler</th><th>O</th><th>M</th><th>R</th><th>W</th><th>Econ</th></tr></thead>
                        <tbody>
                            <?php if (empty($scorecard['bowling'])): ?>
                                <tr><td colspan="6" class="small text-muted text-center py-3">No bowling stats yet.</td></tr>
                            <?php else: ?>
                                <?php foreach ($scorecard['bowling'] as $bwr): ?>
                                    <tr class="<?= (int) $bwr['player_id'] === $bowlerId ? 'hk-row-active' : '' ?>">
                                        <td class="small fw-semibold"><?= e((string) $bwr['player_name']) ?><?= (int) $bwr['player_id'] === $bowlerId ? ' *' : '' ?></td>
                                        <td class="small hk-mono"><?= e((string) $bwr['overs_text']) ?></td>
                                        <td class="small hk-mono"><?= (int) $bwr['maidens_bowled'] ?></td>
                                        <td class="small hk-mono"><?= (int) $bwr['runs_conceded'] ?></td>
                                        <td class="small fw-bold hk-mono"><?= (int) $bwr['wickets_credited'] ?></td>
                                        <td class="small hk-mono"><?= number_format((float) $bwr['economy'], 2) ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </section>
        </div>
    </div>

    <?php if ($revisions !== []): ?>
        <section class="hk-card p-3">
            <h2 class="h6 fw-bold mb-2 hk-console-title">Scoring Audit &amp; Revision History</h2>
            <div class="table-responsive">
                <table class="table table-sm mb-0">
                    <thead><tr><th>Type</th><th>Reason</th><th>By</th><th>Time (<?= e(app_tz_label()) ?>)</th></tr></thead>
                    <tbody>
                        <?php foreach ($revisions as $rev): ?>
                            <tr>
                                <td><span class="hk-status-pill hk-status-other"><?= e((string) $rev['revision_type']) ?></span></td>
                                <td class="small"><?= e((string) $rev['reason']) ?></td>
                                <td class="small"><?= e((string) $rev['revised_by_name']) ?></td>
                                <td class="small hk-mono"><?= e(utc_to_local((string) $rev['created_at'], 'd M Y, h:i:s A', false)) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </section>
    <?php endif; ?>

    <!-- Phase 16: Collapsible IPL Pro Controls -->
    <section class="hk-card p-3 mt-3">
        <details>
            <summary class="fw-bold small text-uppercase" style="cursor:pointer;color:var(--hk-primary);">&#9889; IPL Pro Controls (Wagon/Pitch Tag &middot; DRS &middot; Impact Player &middot; Timeout &middot; DLS Apply)</summary>
            <div class="row g-3 mt-2">
                <!-- 1. Tag Latest Ball Shot/Hawk-Eye Data -->
                <div class="col-12 col-lg-6">
                    <div class="p-3 border rounded-3 bg-light h-100">
                        <div class="fw-bold small mb-2">Tag Latest Ball (Real Wagon Wheel &amp; Pitch Map)</div>
                        <div class="row g-2 mb-2">
                            <div class="col-6">
                                <select id="p16Shot" class="form-select form-select-sm">
                                    <?php foreach (\App\Services\IplProHelper::SHOT_TYPES as $sk => $sl): ?>
                                        <option value="<?= e($sk) ?>"><?= e($sl) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="col-6"><input type="number" step="0.1" id="p16Speed" class="form-control form-control-sm" placeholder="Speed (km/h) e.g. 138.4"></div>
                            <div class="col-3"><input type="number" id="p16Wx" class="form-control form-control-sm" placeholder="Wagon X" min="-100" max="100" value="65"></div>
                            <div class="col-3"><input type="number" id="p16Wy" class="form-control form-control-sm" placeholder="Wagon Y" min="-100" max="100" value="-50"></div>
                            <div class="col-3"><input type="number" id="p16Px" class="form-control form-control-sm" placeholder="Pitch X" min="-100" max="100" value="12"></div>
                            <div class="col-3"><input type="number" id="p16Py" class="form-control form-control-sm" placeholder="Pitch Y" min="0" max="100" value="28"></div>
                        </div>
                        <button type="button" id="p16TagBtn" class="btn hk-btn-accent btn-sm w-100">Save Shot &amp; Pitch Data to Latest Ball</button>
                        <div id="p16TagMsg" class="small text-success fw-semibold mt-1"></div>
                    </div>
                </div>

                <!-- 2. DRS Review Logger -->
                <div class="col-12 col-md-6 col-lg-3">
                    <form method="post" action="/matches/<?= e($matchUuid) ?>/drs" class="p-3 border rounded-3 bg-light h-100 d-flex flex-column gap-2">
                        <input type="hidden" name="_csrf_token" value="<?= e($csrfToken) ?>">
                        <div class="fw-bold small">DRS Review (A: <?= (int) ($match['drs_left_team_a'] ?? 2) ?> | B: <?= (int) ($match['drs_left_team_b'] ?? 2) ?>)</div>
                        <select name="team_side" class="form-select form-select-sm"><option value="a"><?= e((string) ($match['team_a_name'] ?? 'Team A')) ?></option><option value="b"><?= e((string) ($match['team_b_name'] ?? 'Team B')) ?></option></select>
                        <select name="review_type" class="form-select form-select-sm"><option value="lbw">LBW</option><option value="caught_behind">Caught Behind</option><option value="wide_noball">Wide / No-Ball</option><option value="run_out_stumping">Run Out / Stumping</option></select>
                        <select name="decision" class="form-select form-select-sm"><option value="retained">Retained</option><option value="lost">Lost (-1)</option><option value="umpires_call">Umpire's Call</option></select>
                        <button type="submit" class="btn btn-dark btn-sm mt-auto">Log DRS</button>
                    </form>
                </div>

                <!-- 3. Impact Player / Concussion Sub -->
                <div class="col-12 col-md-6 col-lg-3">
                    <form method="post" action="/matches/<?= e($matchUuid) ?>/substitute" class="p-3 border rounded-3 bg-light h-100 d-flex flex-column gap-2">
                        <input type="hidden" name="_csrf_token" value="<?= e($csrfToken) ?>">
                        <div class="fw-bold small">Impact Player / Sub</div>
                        <select name="team_side" class="form-select form-select-sm"><option value="a">Team A</option><option value="b">Team B</option></select>
                        <select name="sub_type" class="form-select form-select-sm"><option value="impact_player">Impact Player</option><option value="concussion_sub">Concussion Sub</option><option value="twelfth_man">12th Man</option></select>
                        <select name="player_in_id" class="form-select form-select-sm" required>
                            <option value="">Incoming Player</option>
                            <?php foreach (array_merge($battingPool, $bowlingPool) as $pl): ?>
                                <option value="<?= (int) $pl['player_id'] ?>"><?= e((string) $pl['full_name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                        <button type="submit" class="btn btn-primary btn-sm mt-auto">Record Sub</button>
                    </form>
                </div>

                <!-- 4. Timeouts, Over-Rate Penalty & Rules -->
                <div class="col-12 col-lg-6">
                    <div class="p-3 border rounded-3 bg-light d-flex flex-wrap gap-2 align-items-center">
                        <form method="post" action="/matches/<?= e($matchUuid) ?>/pro-control" class="m-0"><input type="hidden" name="_csrf_token" value="<?= e($csrfToken) ?>"><input type="hidden" name="action" value="timeout_a"><button type="submit" class="btn btn-sm <?= !empty($match['strategic_timeout_taken_a']) ? 'btn-warning' : 'btn-outline-warning' ?>">Timeout A</button></form>
                        <form method="post" action="/matches/<?= e($matchUuid) ?>/pro-control" class="m-0"><input type="hidden" name="_csrf_token" value="<?= e($csrfToken) ?>"><input type="hidden" name="action" value="timeout_b"><button type="submit" class="btn btn-sm <?= !empty($match['strategic_timeout_taken_b']) ? 'btn-warning' : 'btn-outline-warning' ?>">Timeout B</button></form>
                        <form method="post" action="/matches/<?= e($matchUuid) ?>/pro-control" class="m-0"><input type="hidden" name="_csrf_token" value="<?= e($csrfToken) ?>"><input type="hidden" name="action" value="penalty_a"><button type="submit" class="btn btn-sm <?= !empty($match['slow_over_rate_penalty_a']) ? 'btn-danger' : 'btn-outline-danger' ?>">Slow Rate A</button></form>
                        <form method="post" action="/matches/<?= e($matchUuid) ?>/pro-control" class="m-0"><input type="hidden" name="_csrf_token" value="<?= e($csrfToken) ?>"><input type="hidden" name="action" value="penalty_b"><button type="submit" class="btn btn-sm <?= !empty($match['slow_over_rate_penalty_b']) ? 'btn-danger' : 'btn-outline-danger' ?>">Slow Rate B</button></form>
                    </div>
                </div>

                <!-- 5. Quick DLS Apply to Match -->
                <div class="col-12 col-lg-6">
                    <form method="post" action="/matches/<?= e($matchUuid) ?>/apply-dls" class="p-3 border rounded-3 bg-light d-flex flex-wrap gap-2 align-items-center">
                        <input type="hidden" name="_csrf_token" value="<?= e($csrfToken) ?>">
                        <input type="number" name="revised_overs" class="form-control form-control-sm" style="width:105px;" placeholder="Overs" min="1" max="50" required>
                        <input type="number" name="revised_target" class="form-control form-control-sm" style="width:115px;" placeholder="Target" min="1" required>
                        <button type="submit" class="btn btn-info btn-sm text-white fw-bold">Apply DLS Target</button>
                        <a href="/tools/dls" target="_blank" rel="noopener" class="small ms-auto">DLS Calc &#8599;</a>
                    </form>
                </div>
            </div>
        </details>
    </section>
    <script>
    (function () {
      'use strict';
      var btn = document.getElementById('p16TagBtn');
      if (!btn) return;
      btn.addEventListener('click', function () {
        var csrf = (document.querySelector('meta[name="csrf-token"]') || {}).content || '';
        var payload = {
          shot_type: document.getElementById('p16Shot').value,
          ball_speed_kmph: document.getElementById('p16Speed').value,
          wagon_x: document.getElementById('p16Wx').value,
          wagon_y: document.getElementById('p16Wy').value,
          pitch_x: document.getElementById('p16Px').value,
          pitch_y: document.getElementById('p16Py').value
        };
        fetch('/scoring/<?= e($matchUuid) ?>/tag-shot', {
          method: 'POST', credentials: 'same-origin',
          headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-Token': csrf },
          body: JSON.stringify(payload)
        }).then(function (r) { return r.json(); }).then(function (j) {
          document.getElementById('p16TagMsg').textContent = j.message || 'Saved!';
        }).catch(function () {});
      });
    })();
    </script>
<?php endif; ?>
<script src="/assets/js/offline_scoring.js" defer></script>
<script src="/assets/js/scoring.js?v=7" defer></script>
