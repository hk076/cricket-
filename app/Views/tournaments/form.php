<?php
/**
 * Phase 5 — Unified Create / Edit Tournament Form
 * @var string $mode ('create'|'edit')
 * @var string $formAction
 * @var array<string, mixed> $tournament
 * @var array<string, string> $formats
 * @var array<string, string> $ballTypes
 * @var array<string, string> $visibilities
 * @var array<string, string[]> $errors
 */
$csrf = \App\Core\Session::csrfToken();
$t = $tournament;
$err = static function (string $field) use ($errors): string {
    return isset($errors[$field][0]) ? (string) $errors[$field][0] : '';
};
$isEdit = $mode === 'edit';
?>

<div class="d-flex flex-column flex-md-row align-items-md-center justify-content-between gap-2 mb-4">
    <div>
        <h1 class="h4 fw-bold mb-1" style="color: var(--hk-primary);">
            <?= $isEdit ? 'Edit Tournament' : 'Create Tournament' ?>
        </h1>
        <p class="small text-muted mb-0">Configure format, overs, schedule, entry fee, prize pool, and tournament rules.</p>
    </div>
    <a href="<?= $isEdit && !empty($t['uuid']) ? '/tournaments/' . e((string) $t['uuid']) : '/tournaments' ?>" class="btn btn-outline-secondary btn-sm">Back</a>
</div>

<form method="post" action="<?= e($formAction) ?>" class="hk-card p-3 p-md-4">
    <input type="hidden" name="_csrf_token" value="<?= e($csrf) ?>">

    <!-- Basic Details -->
    <h2 class="h6 fw-bold border-bottom pb-2 mb-3">1. Basic Information</h2>
    <div class="row g-3 mb-4">
        <div class="col-12 col-md-6">
            <label for="tName" class="form-label small fw-semibold">Tournament Name <span class="text-danger">*</span></label>
            <input type="text" id="tName" name="name" value="<?= e((string) ($t['name'] ?? '')) ?>" required maxlength="180" class="form-control<?= $err('name') ? ' is-invalid' : '' ?>">
            <?php if ($err('name')): ?><div class="invalid-feedback"><?= e($err('name')) ?></div><?php endif; ?>
        </div>
        <div class="col-6 col-md-3">
            <label for="tShort" class="form-label small fw-semibold">Short Name</label>
            <input type="text" id="tShort" name="short_name" value="<?= e((string) ($t['short_name'] ?? '')) ?>" maxlength="40" class="form-control" placeholder="e.g. RPL 2026">
        </div>
        <div class="col-6 col-md-3">
            <label for="tSeason" class="form-label small fw-semibold">Season</label>
            <input type="text" id="tSeason" name="season_label" value="<?= e((string) ($t['season_label'] ?? '')) ?>" maxlength="40" class="form-control" placeholder="e.g. 2026">
        </div>
        <div class="col-12 col-md-4">
            <label for="tFormat" class="form-label small fw-semibold">Tournament Format <span class="text-danger">*</span></label>
            <select id="tFormat" name="format" class="form-select<?= $err('format') ? ' is-invalid' : '' ?>">
                <?php foreach ($formats as $key => $label): ?>
                    <option value="<?= e($key) ?>"<?= (string) ($t['format'] ?? '') === $key ? ' selected' : '' ?>><?= e($label) ?></option>
                <?php endforeach; ?>
            </select>
            <?php if ($err('format')): ?><div class="invalid-feedback"><?= e($err('format')) ?></div><?php endif; ?>
        </div>
        <div class="col-6 col-md-4">
            <label for="tBall" class="form-label small fw-semibold">Ball Type</label>
            <select id="tBall" name="ball_type" class="form-select">
                <?php foreach ($ballTypes as $key => $label): ?>
                    <option value="<?= e($key) ?>"<?= (string) ($t['ball_type'] ?? 'leather') === $key ? ' selected' : '' ?>><?= e($label) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-6 col-md-4">
            <label for="tVis" class="form-label small fw-semibold">Visibility</label>
            <select id="tVis" name="visibility" class="form-select">
                <?php foreach ($visibilities as $key => $label): ?>
                    <option value="<?= e($key) ?>"<?= (string) ($t['visibility'] ?? 'public') === $key ? ' selected' : '' ?>><?= e($label) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-12">
            <label for="tDesc" class="form-label small fw-semibold">Description</label>
            <textarea id="tDesc" name="description" rows="3" maxlength="5000" class="form-control" placeholder="Overview of the tournament, venues, eligibility, and highlights..."><?= e((string) ($t['description'] ?? '')) ?></textarea>
        </div>
    </div>

    <!-- Schedule & Registration -->
    <h2 class="h6 fw-bold border-bottom pb-2 mb-3">2. Schedule, Registration &amp; Fees</h2>
    <div class="row g-3 mb-4">
        <div class="col-6 col-md-3">
            <label for="tStart" class="form-label small fw-semibold">Start Date</label>
            <input type="date" id="tStart" name="start_date" value="<?= e((string) ($t['start_date'] ?? '')) ?>" class="form-control<?= $err('start_date') ? ' is-invalid' : '' ?>">
            <?php if ($err('start_date')): ?><div class="invalid-feedback"><?= e($err('start_date')) ?></div><?php endif; ?>
        </div>
        <div class="col-6 col-md-3">
            <label for="tEnd" class="form-label small fw-semibold">End Date</label>
            <input type="date" id="tEnd" name="end_date" value="<?= e((string) ($t['end_date'] ?? '')) ?>" class="form-control<?= $err('end_date') ? ' is-invalid' : '' ?>">
            <?php if ($err('end_date')): ?><div class="invalid-feedback"><?= e($err('end_date')) ?></div><?php endif; ?>
        </div>
        <div class="col-6 col-md-3">
            <label for="tRegDeadline" class="form-label small fw-semibold">Registration Deadline</label>
            <input type="date" id="tRegDeadline" name="registration_deadline" value="<?= e((string) ($t['registration_deadline'] ?? '')) ?>" class="form-control<?= $err('registration_deadline') ? ' is-invalid' : '' ?>">
            <?php if ($err('registration_deadline')): ?><div class="invalid-feedback"><?= e($err('registration_deadline')) ?></div><?php endif; ?>
        </div>
        <div class="col-6 col-md-3">
            <label for="tFee" class="form-label small fw-semibold">Entry Fee</label>
            <div class="input-group">
                <input type="text" name="entry_fee_currency" value="<?= e((string) ($t['entry_fee_currency'] ?? 'INR')) ?>" maxlength="3" class="form-control" style="max-width: 72px;">
                <input type="number" step="0.01" min="0" id="tFee" name="entry_fee" value="<?= e((string) ($t['entry_fee'] ?? '0')) ?>" class="form-control<?= $err('entry_fee') ? ' is-invalid' : '' ?>">
            </div>
            <?php if ($err('entry_fee')): ?><div class="text-danger small mt-1"><?= e($err('entry_fee')) ?></div><?php endif; ?>
        </div>
    </div>

    <!-- Prize Configuration -->
    <h2 class="h6 fw-bold border-bottom pb-2 mb-3">3. Prize Configuration</h2>
    <div class="row g-3 mb-4">
        <div class="col-6 col-md-4">
            <label for="pPool" class="form-label small fw-semibold">Total Prize Pool</label>
            <input type="number" step="0.01" min="0" id="pPool" name="prize_total_pool" value="<?= e((string) ($t['prize_total_pool'] ?? '0')) ?>" class="form-control<?= $err('prize_total_pool') ? ' is-invalid' : '' ?>">
            <?php if ($err('prize_total_pool')): ?><div class="invalid-feedback"><?= e($err('prize_total_pool')) ?></div><?php endif; ?>
        </div>
        <div class="col-6 col-md-4">
            <label for="pWinner" class="form-label small fw-semibold">Winner Prize</label>
            <input type="text" id="pWinner" name="prize_winner" value="<?= e((string) ($t['prize_winner'] ?? '')) ?>" maxlength="120" class="form-control" placeholder="e.g. INR 50,000 + Trophy">
        </div>
        <div class="col-6 col-md-4">
            <label for="pRunner" class="form-label small fw-semibold">Runner-up Prize</label>
            <input type="text" id="pRunner" name="prize_runner_up" value="<?= e((string) ($t['prize_runner_up'] ?? '')) ?>" maxlength="120" class="form-control" placeholder="e.g. INR 25,000 + Trophy">
        </div>
        <div class="col-6 col-md-4">
            <label for="pMvp" class="form-label small fw-semibold">Player of the Tournament (MVP)</label>
            <input type="text" id="pMvp" name="prize_mvp" value="<?= e((string) ($t['prize_mvp'] ?? '')) ?>" maxlength="120" class="form-control">
        </div>
        <div class="col-6 col-md-4">
            <label for="pBat" class="form-label small fw-semibold">Best Batter</label>
            <input type="text" id="pBat" name="prize_best_batter" value="<?= e((string) ($t['prize_best_batter'] ?? '')) ?>" maxlength="120" class="form-control">
        </div>
        <div class="col-6 col-md-4">
            <label for="pBowl" class="form-label small fw-semibold">Best Bowler</label>
            <input type="text" id="pBowl" name="prize_best_bowler" value="<?= e((string) ($t['prize_best_bowler'] ?? '')) ?>" maxlength="120" class="form-control">
        </div>
        <div class="col-12">
            <label for="pNotes" class="form-label small fw-semibold">Additional Prize Notes</label>
            <input type="text" id="pNotes" name="prize_notes" value="<?= e((string) ($t['prize_notes'] ?? '')) ?>" maxlength="500" class="form-control">
        </div>
    </div>

    <!-- Overs, Points & Cricket Rules -->
    <h2 class="h6 fw-bold border-bottom pb-2 mb-3">4. Overs &amp; Match Rules</h2>
    <div class="row g-3 mb-4">
        <div class="col-6 col-md-2">
            <label for="tOvers" class="form-label small fw-semibold">Overs/Innings <span class="text-danger">*</span></label>
            <input type="number" id="tOvers" name="overs_per_innings" min="1" max="90" value="<?= e((string) ($t['overs_per_innings'] ?? 20)) ?>" required class="form-control<?= $err('overs_per_innings') ? ' is-invalid' : '' ?>">
        </div>
        <div class="col-6 col-md-2">
            <label for="tBalls" class="form-label small fw-semibold">Balls/Over</label>
            <input type="number" id="tBalls" name="balls_per_over" min="4" max="8" value="<?= e((string) ($t['balls_per_over'] ?? 6)) ?>" class="form-control">
        </div>
        <div class="col-6 col-md-2">
            <label for="tMaxTeams" class="form-label small fw-semibold">Max Teams</label>
            <input type="number" id="tMaxTeams" name="max_teams" min="2" max="128" value="<?= e((string) ($t['max_teams'] ?? 16)) ?>" class="form-control">
        </div>
        <div class="col-6 col-md-3">
            <label for="tWide" class="form-label small fw-semibold">Wide Runs</label>
            <input type="number" id="tWide" name="wide_runs" min="0" max="5" value="<?= e((string) ($t['wide_runs'] ?? 1)) ?>" class="form-control">
        </div>
        <div class="col-6 col-md-3">
            <label for="tNoBall" class="form-label small fw-semibold">No-Ball Runs</label>
            <input type="number" id="tNoBall" name="no_ball_runs" min="0" max="5" value="<?= e((string) ($t['no_ball_runs'] ?? 1)) ?>" class="form-control">
        </div>

        <div class="col-6 col-md-3">
            <label for="ptsWin" class="form-label small fw-semibold">Points (Win)</label>
            <input type="number" step="0.5" min="0" max="10" id="ptsWin" name="points_win" value="<?= e((string) ($t['points_win'] ?? 2)) ?>" class="form-control">
        </div>
        <div class="col-6 col-md-3">
            <label for="ptsTie" class="form-label small fw-semibold">Points (Tie)</label>
            <input type="number" step="0.5" min="0" max="10" id="ptsTie" name="points_tie" value="<?= e((string) ($t['points_tie'] ?? 1)) ?>" class="form-control">
        </div>
        <div class="col-6 col-md-3">
            <label for="ptsNr" class="form-label small fw-semibold">Points (No Result)</label>
            <input type="number" step="0.5" min="0" max="10" id="ptsNr" name="points_no_result" value="<?= e((string) ($t['points_no_result'] ?? 1)) ?>" class="form-control">
        </div>
        <div class="col-6 col-md-3">
            <label for="ptsLoss" class="form-label small fw-semibold">Points (Loss)</label>
            <input type="number" step="0.5" min="0" max="10" id="ptsLoss" name="points_loss" value="<?= e((string) ($t['points_loss'] ?? 0)) ?>" class="form-control">
        </div>

        <div class="col-12 d-flex flex-wrap gap-4 pt-1">
            <div class="form-check">
                <input class="form-check-input" type="checkbox" id="chkFreeHit" name="free_hit_on_no_ball" value="1"<?= !empty($t['free_hit_on_no_ball']) ? ' checked' : '' ?>>
                <label class="form-check-label small" for="chkFreeHit">Free hit on no-ball</label>
            </div>
            <div class="form-check">
                <input class="form-check-input" type="checkbox" id="chkSuperOver" name="super_over_enabled" value="1"<?= !empty($t['super_over_enabled']) ? ' checked' : '' ?>>
                <label class="form-check-label small" for="chkSuperOver">Super Over for tied knockouts</label>
            </div>
            <div class="form-check">
                <input class="form-check-input" type="checkbox" id="chkNrrFull" name="nrr_all_out_full_quota" value="1"<?= !empty($t['nrr_all_out_full_quota']) ? ' checked' : '' ?>>
                <label class="form-check-label small" for="chkNrrFull">All-out counts full quota overs in NRR</label>
            </div>
        </div>

        <div class="col-12">
            <label for="tRules" class="form-label small fw-semibold">Tournament Rules &amp; Code of Conduct</label>
            <textarea id="tRules" name="custom_rules" rows="4" maxlength="8000" class="form-control" placeholder="List powerplay rules, bowler over limits, player eligibility, dress code, DLS/rain policies..."><?= e((string) ($t['custom_rules'] ?? '')) ?></textarea>
        </div>
    </div>

    <div class="d-flex justify-content-end gap-2">
        <a href="<?= $isEdit && !empty($t['uuid']) ? '/tournaments/' . e((string) $t['uuid']) : '/tournaments' ?>" class="btn btn-outline-secondary">Cancel</a>
        <button type="submit" class="btn hk-btn-accent px-4">
            <?= $isEdit ? 'Save Changes' : 'Create Tournament' ?>
        </button>
    </div>
</form>
