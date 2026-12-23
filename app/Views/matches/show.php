<?php
/**
 * Phase 7 — Match Center / Match Setup Detail View
 * @var array<string, mixed> $match
 * @var string $battingFirstLabel
 * @var array<int, array<string, mixed>> $officials
 * @var array<string, string> $officialRoles
 * @var array<int, array<string, mixed>> $orgMembers
 * @var array<int, array<string, mixed>> $innings
 * @var array<int, array<string, mixed>> $venues
 * @var array<string, string> $statuses
 * @var array<int, array<string, mixed>> $teamAPlayers
 * @var array<int, array<string, mixed>> $teamBPlayers
 * @var array<int, array<string, mixed>> $teamASquad
 * @var array<int, array<string, mixed>> $teamBSquad
 * @var bool $hasBalls
 * @var bool $canManage
 */
$csrfToken = \App\Core\Session::csrfToken();
$matchUuid = (string) $match['uuid'];
$isLockedHistorical = in_array((string) $match['status'], ['completed', 'abandoned'], true);
$statusPill = match ((string) $match['status']) {
    'live', 'innings_break', 'super_over' => 'hk-status-live',
    'scheduled', 'toss'                   => 'hk-status-upcoming',
    'completed'                           => 'hk-status-completed',
    default                               => 'hk-status-other',
};
$scheduledLocal = utc_to_input($match['scheduled_at_utc'] ?? null);

$buildSelectionMap = static function (array $rows): array {
    $map = ['xi' => [], 'sub' => [], 'c' => '', 'vc' => '', 'wk' => ''];
    foreach ($rows as $r) {
        $pu = (string) $r['player_uuid'];
        if (!empty($r['is_playing_xi'])) $map['xi'][$pu] = true;
        if (!empty($r['is_substitute'])) $map['sub'][$pu] = true;
        if (!empty($r['is_captain'])) $map['c'] = $pu;
        if (!empty($r['is_vice_captain'])) $map['vc'] = $pu;
        if (!empty($r['is_wicket_keeper'])) $map['wk'] = $pu;
    }
    return $map;
};
/**
 * When no Playing XI has been saved yet, pre-fill from the team squad:
 * captain / vice-captain / keeper radios from the squad roles, and those
 * players pre-ticked in the XI (the whole squad when it has 11 or fewer).
 */
$withSquadDefaults = static function (array $sel, array $saved, array $squad): array {
    if ($saved !== [] || $squad === []) {
        return $sel;
    }
    $tickAll = count($squad) <= 11;
    foreach ($squad as $pl) {
        $pu = (string) $pl['player_uuid'];
        if (!empty($pl['is_captain']) && $sel['c'] === '') $sel['c'] = $pu;
        if (!empty($pl['is_vice_captain']) && $sel['vc'] === '') $sel['vc'] = $pu;
        if (!empty($pl['is_wicket_keeper']) && $sel['wk'] === '') $sel['wk'] = $pu;
        if ($tickAll || !empty($pl['is_captain']) || !empty($pl['is_vice_captain']) || !empty($pl['is_wicket_keeper'])) {
            $sel['xi'][$pu] = true;
        }
    }
    return $sel;
};
$selA = $withSquadDefaults($buildSelectionMap($teamAPlayers), $teamAPlayers, $teamASquad ?? []);
$selB = $withSquadDefaults($buildSelectionMap($teamBPlayers), $teamBPlayers, $teamBSquad ?? []);
?>
<div class="d-flex flex-column flex-md-row align-items-md-center justify-content-between gap-2 mb-4">
    <div>
        <div class="small text-muted mb-1">
            <a href="/matches" class="text-decoration-none">Matches</a> &middot;
            <a href="/tournaments/<?= e((string) $match['tournament_uuid']) ?>" class="text-decoration-none"><?= e((string) $match['tournament_name']) ?></a>
            <?php if (!empty($match['stage_name'])): ?> &middot; <?= e((string) $match['stage_name']) ?><?php endif; ?>
            <?php if (!empty($match['group_name'])): ?> &middot; <?= e((string) $match['group_name']) ?><?php endif; ?>
        </div>
        <h1 class="h4 fw-bold mb-1" style="color: var(--hk-primary);">
            <?= $match['match_number'] !== null ? 'Match ' . (int) $match['match_number'] . ': ' : '' ?>
            <?= e((string) $match['team_a_name']) ?> <span class="hk-brand-accent">vs</span> <?= e((string) $match['team_b_name']) ?>
        </h1>
        <div class="d-flex flex-wrap align-items-center gap-2 small text-muted">
            <span class="hk-status-pill <?= $statusPill ?>"><?= e($statuses[(string) $match['status']] ?? ucwords(str_replace('_', ' ', (string) $match['status']))) ?></span>
            <span><?= (int) $match['overs_per_innings'] ?> overs (<?= (int) $match['max_legal_balls_per_innings'] ?> legal balls)</span>
            <span>&middot; Venue: <strong><?= e((string) ($match['venue_name'] ?: 'TBD')) ?></strong></span>
            <span>&middot; Kickoff: <strong class="hk-mono"><?= e(utc_to_local($match['scheduled_at_utc'] ?? null)) ?></strong></span>
        </div>
    </div>
    <div class="d-flex flex-wrap gap-2">
        <a href="/matches/<?= e($matchUuid) ?>/scorecard" class="btn btn-outline-primary btn-sm">Full Scorecard</a>
        <a href="/matches/<?= e($matchUuid) ?>/print" target="_blank" rel="noopener" class="btn btn-outline-dark btn-sm">Print Sheet</a>
        <?php if (\App\Core\TenantContext::hasPermission('scoring.assist') || \App\Core\TenantContext::hasPermission('scoring.live')): ?>
            <a href="/scoring/<?= e($matchUuid) ?>" class="btn hk-btn-accent btn-sm">Live Scorer</a>
        <?php endif; ?>
        <?php if ($canManage): ?>
            <a href="/streaming?match=<?= e($matchUuid) ?>" class="btn btn-outline-warning btn-sm">Stream / OBS</a>
            <a href="/matches/<?= e($matchUuid) ?>/edit" class="btn btn-outline-secondary btn-sm">Edit Details</a>
        <?php endif; ?>
        <a href="/fixtures" class="btn hk-btn-primary btn-sm">Fixtures</a>
    </div>
</div>

<?php if (!empty($match['status_notes'])): ?>
    <div class="alert alert-light border small mb-4"><strong>Status Note:</strong> <?= e((string) $match['status_notes']) ?></div>
<?php endif; ?>

<!-- Status, Reschedule & Cancellation Row -->
<?php if ($canManage): ?>
<div class="row g-3 mb-4">
    <div class="col-12 col-lg-4">
        <section class="hk-card p-3 h-100">
            <h2 class="h6 fw-bold mb-2" style="color: var(--hk-primary);">Match Status</h2>
            <form method="post" action="/matches/<?= e($matchUuid) ?>/status" class="d-flex flex-column gap-2">
                <input type="hidden" name="_csrf_token" value="<?= e($csrfToken) ?>">
                <select name="status" class="form-select form-select-sm">
                    <?php foreach ($statuses as $k => $lbl): ?>
                        <option value="<?= e($k) ?>"<?= (string) $match['status'] === $k ? ' selected' : '' ?>><?= e($lbl) ?></option>
                    <?php endforeach; ?>
                </select>
                <input type="text" name="status_notes" maxlength="255" value="<?= e((string) ($match['status_notes'] ?? '')) ?>" class="form-control form-control-sm" placeholder="Optional note (rain, pitch delay...)">
                <button type="submit" class="btn hk-btn-primary btn-sm">Update Status</button>
            </form>
        </section>
    </div>

    <div class="col-12 col-lg-5">
        <section class="hk-card p-3 h-100">
            <h2 class="h6 fw-bold mb-2" style="color: var(--hk-primary);">Reschedule Match</h2>
            <?php if ($isLockedHistorical): ?>
                <div class="small text-muted">Completed or abandoned matches cannot be rescheduled.</div>
            <?php else: ?>
                <form method="post" action="/matches/<?= e($matchUuid) ?>/reschedule" class="row g-2">
                    <input type="hidden" name="_csrf_token" value="<?= e($csrfToken) ?>">
                    <div class="col-12 col-sm-6">
                        <input type="datetime-local" name="scheduled_at" value="<?= e($scheduledLocal) ?>" class="form-control form-control-sm" required>
                    </div>
                    <div class="col-12 col-sm-6">
                        <select name="venue_uuid" class="form-select form-select-sm">
                            <option value="">Keep current venue</option>
                            <?php foreach ($venues as $v): ?>
                                <option value="<?= e((string) $v['uuid']) ?>"<?= ((string) ($match['venue_uuid'] ?? '')) === (string) $v['uuid'] ? ' selected' : '' ?>><?= e((string) $v['name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-12">
                        <input type="text" name="reason" maxlength="255" class="form-control form-control-sm" placeholder="Reschedule reason">
                    </div>
                    <div class="col-12">
                        <button type="submit" class="btn btn-outline-primary btn-sm">Save New Schedule</button>
                    </div>
                </form>
            <?php endif; ?>
        </section>
    </div>

    <div class="col-12 col-lg-3">
        <section class="hk-card p-3 h-100">
            <h2 class="h6 fw-bold mb-2 text-danger">Cancel / Postpone</h2>
            <form method="post" action="/matches/<?= e($matchUuid) ?>/cancel" class="d-flex flex-column gap-2">
                <input type="hidden" name="_csrf_token" value="<?= e($csrfToken) ?>">
                <select name="cancel_status" class="form-select form-select-sm">
                    <option value="postponed">Postpone Match</option>
                    <option value="abandoned">Cancel / Abandon</option>
                </select>
                <input type="text" name="reason" maxlength="255" class="form-control form-control-sm" placeholder="Reason">
                <button type="submit" class="btn btn-outline-danger btn-sm">Apply</button>
            </form>
        </section>
    </div>
</div>
<?php endif; ?>

<!-- Toss & Batting First Setup -->
<section class="hk-card p-3 p-md-4 mb-4" id="toss">
    <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
        <h2 class="h6 fw-bold mb-0" style="color: var(--hk-primary);">Toss &amp; Batting First Setup</h2>
        <div class="small text-muted">
            Batting First: <strong style="color: var(--hk-primary);"><?= e($battingFirstLabel) ?></strong>
        </div>
    </div>
    <?php if (!empty($match['toss_winner_name'])): ?>
        <div class="alert alert-light border small py-2 mb-3">
            <strong><?= e((string) $match['toss_winner_name']) ?></strong> won the toss and elected to <strong><?= e((string) $match['toss_decision']) ?></strong> first.
            <?php if ($innings !== []): ?>
                <div class="mt-1 text-muted">
                    <?php foreach ($innings as $inn): ?>
                        <span class="me-3">Innings <?= (int) $inn['innings_number'] ?>: <?= e((string) $inn['batting_team_short']) ?> batting vs <?= e((string) $inn['bowling_team_short']) ?> (<?= e((string) $inn['status']) ?>)</span>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
    <?php endif; ?>

    <?php if ($canManage && !$hasBalls): ?>
        <form method="post" action="/matches/<?= e($matchUuid) ?>/toss" class="row g-2 align-items-end">
            <input type="hidden" name="_csrf_token" value="<?= e($csrfToken) ?>">
            <div class="col-12 col-md-4">
                <label class="form-label small fw-semibold">Toss Winner</label>
                <select name="toss_winner_team_uuid" class="form-select form-select-sm" required>
                    <option value="">Select Winner</option>
                    <option value="<?= e((string) $match['team_a_uuid']) ?>"<?= ((string) ($match['toss_winner_uuid'] ?? '')) === (string) $match['team_a_uuid'] ? ' selected' : '' ?>><?= e((string) $match['team_a_name']) ?></option>
                    <option value="<?= e((string) $match['team_b_uuid']) ?>"<?= ((string) ($match['toss_winner_uuid'] ?? '')) === (string) $match['team_b_uuid'] ? ' selected' : '' ?>><?= e((string) $match['team_b_name']) ?></option>
                </select>
            </div>
            <div class="col-12 col-md-4">
                <label class="form-label small fw-semibold">Toss Decision</label>
                <select name="toss_decision" class="form-select form-select-sm" required>
                    <option value="bat"<?= ((string) ($match['toss_decision'] ?? '')) === 'bat' ? ' selected' : '' ?>>Bat First</option>
                    <option value="bowl"<?= ((string) ($match['toss_decision'] ?? '')) === 'bowl' ? ' selected' : '' ?>>Bowl First</option>
                </select>
            </div>
            <div class="col-12 col-md-4">
                <button type="submit" class="btn hk-btn-accent btn-sm px-4 w-100">Save Toss &amp; Sync Innings</button>
            </div>
        </form>
    <?php elseif ($hasBalls): ?>
        <div class="small text-muted">Toss is locked because live ball events have already been recorded.</div>
    <?php endif; ?>
</section>

<!-- Officials Assignment -->
<section class="hk-card p-3 p-md-4 mb-4" id="officials">
    <h2 class="h6 fw-bold mb-3" style="color: var(--hk-primary);">Match Officials (Scorers, Umpires &amp; Manager)</h2>
    <?php if ($officials === []): ?>
        <div class="small text-muted mb-3">No officials assigned yet.</div>
    <?php else: ?>
        <div class="table-responsive mb-3">
            <table class="table table-sm align-middle mb-0">
                <thead>
                    <tr><th>Role</th><th>Name</th><th>Account</th><th>Phone</th><?php if ($canManage): ?><th class="text-end">Action</th><?php endif; ?></tr>
                </thead>
                <tbody>
                    <?php foreach ($officials as $off): ?>
                        <tr>
                            <td><span class="hk-status-pill hk-status-upcoming"><?= e($officialRoles[(string) $off['official_role']] ?? (string) $off['official_role']) ?></span></td>
                            <td class="fw-semibold small"><?= e((string) $off['official_name']) ?></td>
                            <td class="small text-muted"><?= e((string) ($off['user_email'] ?: 'External / Manual')) ?></td>
                            <td class="small"><?= e((string) ($off['phone'] ?: '—')) ?></td>
                            <?php if ($canManage): ?>
                                <td class="text-end">
                                    <form method="post" action="/matches/<?= e($matchUuid) ?>/officials/<?= e((string) $off['uuid']) ?>/remove" class="d-inline">
                                        <input type="hidden" name="_csrf_token" value="<?= e($csrfToken) ?>">
                                        <button type="submit" class="btn btn-outline-danger btn-sm py-0">Remove</button>
                                    </form>
                                </td>
                            <?php endif; ?>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>

    <?php if ($canManage): ?>
        <form method="post" action="/matches/<?= e($matchUuid) ?>/officials" class="row g-2 align-items-end pt-2 border-top">
            <input type="hidden" name="_csrf_token" value="<?= e($csrfToken) ?>">
            <div class="col-12 col-md-3">
                <label class="form-label small">Role</label>
                <select name="official_role" class="form-select form-select-sm" required>
                    <?php foreach ($officialRoles as $rk => $rlbl): ?>
                        <option value="<?= e($rk) ?>"><?= e($rlbl) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-12 col-md-3">
                <label class="form-label small">Org Member (optional)</label>
                <select name="user_uuid" class="form-select form-select-sm">
                    <option value="">— External Name —</option>
                    <?php foreach ($orgMembers as $mem): ?>
                        <option value="<?= e((string) $mem['user_uuid']) ?>"><?= e((string) $mem['full_name']) ?> (<?= e((string) $mem['role_name']) ?>)</option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-12 col-md-3">
                <label class="form-label small">Official Name</label>
                <input type="text" name="official_name" maxlength="150" class="form-control form-control-sm" placeholder="Required if external">
            </div>
            <div class="col-8 col-md-2">
                <label class="form-label small">Phone</label>
                <input type="text" name="phone" maxlength="30" class="form-control form-control-sm">
            </div>
            <div class="col-4 col-md-1">
                <button type="submit" class="btn hk-btn-primary btn-sm w-100">Assign</button>
            </div>
        </form>
    <?php endif; ?>
</section>

<!-- Playing XI & Substitutes -->
<section class="hk-card p-3 p-md-4" id="squads">
    <h2 class="h6 fw-bold mb-1" style="color: var(--hk-primary);">Playing XI &amp; Substitute Players</h2>
    <p class="small text-muted mb-3">
        <?= $isLockedHistorical ? 'Historical Playing XI is locked for completed/abandoned matches.' : 'Select up to 11 Playing XI players and optional substitutes from each team squad.' ?>
    </p>
    <div class="row g-3">
        <?php
        $sides = [
            ['label' => (string) $match['team_a_name'], 'uuid' => (string) $match['team_a_uuid'], 'squad' => $teamASquad, 'saved' => $teamAPlayers, 'sel' => $selA],
            ['label' => (string) $match['team_b_name'], 'uuid' => (string) $match['team_b_uuid'], 'squad' => $teamBSquad, 'saved' => $teamBPlayers, 'sel' => $selB],
        ];
        foreach ($sides as $side):
        ?>
            <div class="col-12 col-xl-6">
                <div class="border rounded-3 p-3 h-100 bg-white">
                    <form method="post" action="/matches/<?= e($matchUuid) ?>/playing-xi" data-playing-xi-form>
                        <input type="hidden" name="_csrf_token" value="<?= e($csrfToken) ?>">
                        <input type="hidden" name="team_uuid" value="<?= e($side['uuid']) ?>">
                        <div class="d-flex align-items-center justify-content-between mb-2">
                            <h3 class="h6 fw-bold mb-0" style="color: var(--hk-primary);"><?= e($side['label']) ?></h3>
                            <span class="hk-status-pill hk-status-upcoming" data-xi-counter><?= count($side['sel']['xi']) ?> / 11 XI</span>
                        </div>

                        <?php if ($side['squad'] === [] && $side['saved'] === []): ?>
                            <div class="small text-muted py-3">
                                No squad players found. <a href="/teams">Add players to the team squad</a> first.
                            </div>
                        <?php else: ?>
                            <?php $pool = $isLockedHistorical ? $side['saved'] : $side['squad']; ?>
                            <div class="table-responsive" style="max-height: 360px; overflow-y: auto;">
                                <table class="table table-sm align-middle mb-2">
                                    <thead>
                                        <tr><th>XI</th><th>Sub</th><th>Player</th><th>Role</th><th>C</th><th>VC</th><th>WK</th></tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($pool as $pl): ?>
                                            <?php $pu = (string) $pl['player_uuid']; ?>
                                            <tr>
                                                <td><input type="checkbox" name="playing_xi[]" value="<?= e($pu) ?>" class="form-check-input"<?= isset($side['sel']['xi'][$pu]) ? ' checked' : '' ?><?= (!$canManage || $isLockedHistorical) ? ' disabled' : '' ?>></td>
                                                <td><input type="checkbox" name="substitutes[]" value="<?= e($pu) ?>" class="form-check-input"<?= isset($side['sel']['sub'][$pu]) ? ' checked' : '' ?><?= (!$canManage || $isLockedHistorical) ? ' disabled' : '' ?>></td>
                                                <td class="small fw-semibold"><?= e((string) $pl['full_name']) ?></td>
                                                <td class="small text-muted"><?= e(ucwords(str_replace('_', ' ', (string) ($pl['player_role'] ?? '')))) ?></td>
                                                <td><input type="radio" name="captain_uuid" value="<?= e($pu) ?>" class="form-check-input"<?= $side['sel']['c'] === $pu ? ' checked' : '' ?><?= (!$canManage || $isLockedHistorical) ? ' disabled' : '' ?>></td>
                                                <td><input type="radio" name="vice_captain_uuid" value="<?= e($pu) ?>" class="form-check-input"<?= $side['sel']['vc'] === $pu ? ' checked' : '' ?><?= (!$canManage || $isLockedHistorical) ? ' disabled' : '' ?>></td>
                                                <td><input type="radio" name="wicket_keeper_uuid" value="<?= e($pu) ?>" class="form-check-input"<?= $side['sel']['wk'] === $pu ? ' checked' : '' ?><?= (!$canManage || $isLockedHistorical) ? ' disabled' : '' ?>></td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                            <?php if ($canManage && !$isLockedHistorical): ?>
                                <button type="submit" class="btn hk-btn-primary btn-sm">Save <?= e($side['label']) ?> XI</button>
                            <?php endif; ?>
                        <?php endif; ?>
                    </form>
                </div>
            </div>
        <?php endforeach; ?>
    </div>
</section>
<script src="/assets/js/matches.js" defer></script>
