<?php
/**
 * Phase 9 — Tournament Points Table & Net Run Rate View
 * @var array<string, mixed> $data
 * @var bool $canManage
 */
$csrf = \App\Core\Session::csrfToken();
$tournaments = $data['tournaments'];
$selected = $data['tournament'];
$groups = $data['groups'];
$ballsUsed = (int) ($data['ball_events_used'] ?? 0);
?>
<div class="d-flex flex-column flex-md-row align-items-md-center justify-content-between gap-2 mb-4">
    <div>
        <h1 class="h4 fw-bold mb-1" style="color: var(--hk-primary);">Points Table &amp; Net Run Rate</h1>
        <p class="small text-muted mb-0">Calculated strictly from tournament playing conditions and verified ball-level integer overs.</p>
    </div>
    <div class="d-flex flex-wrap gap-2">
        <?php if ($selected !== null && $canManage): ?>
            <form method="post" action="/points-table/recalculate" class="m-0">
                <input type="hidden" name="_csrf_token" value="<?= e($csrf) ?>">
                <input type="hidden" name="tournament_uuid" value="<?= e((string) $selected['uuid']) ?>">
                <button type="submit" class="btn hk-btn-secondary btn-sm">Recalculate Stats &amp; NRR</button>
            </form>
        <?php endif; ?>
        <?php if ($selected !== null): ?>
            <a href="/statistics?tournament=<?= e((string) $selected['uuid']) ?>" class="btn btn-outline-secondary btn-sm">Leaderboards</a>
            <a href="/awards?tournament=<?= e((string) $selected['uuid']) ?>" class="btn btn-outline-secondary btn-sm">Awards</a>
        <?php endif; ?>
    </div>
</div>

<?php if ($tournaments === []): ?>
    <div class="hk-card hk-empty-state">
        <h2 class="h6 fw-bold">No tournaments yet</h2>
        <p class="small text-muted mb-0">Create a tournament and register teams to view standings and Net Run Rate.</p>
    </div>
<?php else: ?>
    <form method="get" action="/points-table" class="hk-card p-3 mb-4 d-flex flex-wrap align-items-center gap-2">
        <label for="ptTourn" class="small fw-semibold mb-0">Tournament:</label>
        <select id="ptTourn" name="tournament" class="form-select form-select-sm w-auto" style="min-width: 240px;">
            <?php foreach ($tournaments as $t): ?>
                <option value="<?= e((string) $t['uuid']) ?>" <?= ($selected && (string) $selected['uuid'] === (string) $t['uuid']) ? 'selected' : '' ?>>
                    <?= e((string) $t['name']) ?>
                </option>
            <?php endforeach; ?>
        </select>
        <button type="submit" class="btn hk-btn-primary btn-sm">View</button>
        <?php if ($selected !== null): ?>
            <div class="ms-md-auto d-flex flex-wrap gap-2 small text-muted">
                <span>Win <strong><?= number_format((float) $selected['points_win'], 1) ?></strong></span>
                <span>&middot; Tie <strong><?= number_format((float) $selected['points_tie'], 1) ?></strong></span>
                <span>&middot; NR <strong><?= number_format((float) $selected['points_no_result'], 1) ?></strong></span>
                <span>&middot; Loss <strong><?= number_format((float) $selected['points_loss'], 1) ?></strong></span>
                <span>&middot; All-Out NRR: <strong><?= !empty($selected['nrr_all_out_full_quota']) ? 'Full Quota' : 'Actual Overs' ?></strong></span>
                <span>&middot; Events: <strong><?= $ballsUsed ?></strong></span>
            </div>
        <?php endif; ?>
    </form>

    <?php if ($groups === []): ?>
        <div class="hk-card hk-empty-state">
            <h2 class="h6 fw-bold">No teams registered</h2>
            <p class="small text-muted mb-0">Register teams in this tournament to populate the standings table.</p>
        </div>
    <?php else: ?>
        <?php foreach ($groups as $groupLabel => $rows): ?>
            <section class="hk-card mb-4 overflow-hidden">
                <div class="px-3 px-md-4 py-2 border-bottom d-flex justify-content-between align-items-center" style="background: #f8fafd;">
                    <h2 class="h6 fw-bold mb-0" style="color: var(--hk-primary);"><?= e((string) $groupLabel) ?></h2>
                    <span class="small text-muted"><?= count($rows) ?> teams</span>
                </div>
                <div class="table-responsive">
                    <table class="table table-sm hk-table mb-0">
                        <thead>
                            <tr>
                                <th class="text-center">#</th>
                                <th>Team</th>
                                <th class="text-end">P</th>
                                <th class="text-end">W</th>
                                <th class="text-end">L</th>
                                <th class="text-end">T</th>
                                <th class="text-end">NR</th>
                                <th class="text-end">Pts</th>
                                <th class="text-end">Runs For</th>
                                <th class="text-end">Ov Faced</th>
                                <th class="text-end">Runs Agst</th>
                                <th class="text-end">Ov Bowled</th>
                                <th class="text-end">NRR</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($rows as $r): ?>
                                <tr class="<?= !empty($r['is_qualified']) ? 'hk-qual-row' : '' ?>">
                                    <td class="text-center fw-bold"><?= (int) $r['position'] ?></td>
                                    <td>
                                        <span class="fw-semibold"><?= e((string) $r['team_name']) ?></span>
                                        <?php if (!empty($r['is_qualified'])): ?>
                                            <span class="ms-1 small fw-bold" style="color: #137333;" title="Qualification Zone">Q</span>
                                        <?php endif; ?>
                                    </td>
                                    <td class="text-end"><?= (int) $r['played'] ?></td>
                                    <td class="text-end"><?= (int) $r['won'] ?></td>
                                    <td class="text-end"><?= (int) $r['lost'] ?></td>
                                    <td class="text-end"><?= (int) $r['tied'] ?></td>
                                    <td class="text-end"><?= (int) $r['no_result'] ?></td>
                                    <td class="text-end fw-bold" style="color: var(--hk-primary);"><?= number_format((float) $r['points'], (fmod((float) $r['points'], 1.0) !== 0.0 ? 2 : 0)) ?></td>
                                    <td class="text-end"><?= (int) $r['runs_scored'] ?></td>
                                    <td class="text-end text-muted"><?= e((string) $r['overs_faced_text']) ?></td>
                                    <td class="text-end"><?= (int) $r['runs_conceded'] ?></td>
                                    <td class="text-end text-muted"><?= e((string) $r['overs_bowled_text']) ?></td>
                                    <td class="text-end fw-bold <?= ((float) $r['nrr']) >= 0 ? 'text-success' : 'text-danger' ?>">
                                        <?= e((string) $r['nrr_formatted']) ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </section>
        <?php endforeach; ?>
    <?php endif; ?>
<?php endif; ?>
