<?php
/**
 * Phase 9 — Tournament Awards & Auto-Suggested Recipients
 * @var array<string, mixed> $data
 * @var bool $canManage
 */
$csrf = \App\Core\Session::csrfToken();
$tournaments = $data['tournaments'];
$selected = $data['tournament'];
$awards = $data['awards'];
$suggestions = $data['suggestions'];
$players = $data['players'];
$teams = $data['teams'];
$matches = $data['matches'];
$awardTypes = $data['award_types'];
?>
<div class="d-flex flex-column flex-md-row align-items-md-center justify-content-between gap-2 mb-4">
    <div>
        <h1 class="h4 fw-bold mb-1" style="color: var(--hk-primary);">Tournament Awards</h1>
        <p class="small text-muted mb-0">Assign Player of the Match, MVP, Orange/Purple Cap, and custom honors backed by verified stats.</p>
    </div>
    <?php if ($selected !== null): ?>
        <div class="d-flex flex-wrap gap-2">
            <a href="/points-table?tournament=<?= e((string) $selected['uuid']) ?>" class="btn btn-outline-secondary btn-sm">Points Table</a>
            <a href="/statistics?tournament=<?= e((string) $selected['uuid']) ?>" class="btn btn-outline-secondary btn-sm">Statistics</a>
        </div>
    <?php endif; ?>
</div>

<?php if ($tournaments === []): ?>
    <div class="hk-card hk-empty-state">
        <h2 class="h6 fw-bold">No tournaments available</h2>
        <p class="small text-muted mb-0">Create a tournament first to manage awards.</p>
    </div>
<?php else: ?>
    <form method="get" action="/awards" class="hk-card p-3 mb-4 d-flex flex-wrap align-items-center gap-2">
        <label for="awTourn" class="small fw-semibold mb-0">Tournament:</label>
        <select id="awTourn" name="tournament" class="form-select form-select-sm w-auto" style="min-width: 240px;">
            <?php foreach ($tournaments as $t): ?>
                <option value="<?= e((string) $t['uuid']) ?>" <?= ($selected && (string) $selected['uuid'] === (string) $t['uuid']) ? 'selected' : '' ?>>
                    <?= e((string) $t['name']) ?>
                </option>
            <?php endforeach; ?>
        </select>
        <button type="submit" class="btn hk-btn-primary btn-sm">Load</button>
    </form>

    <?php if ($suggestions !== []): ?>
        <section class="hk-card p-3 p-md-4 mb-4">
            <h2 class="h6 fw-bold mb-3" style="color: var(--hk-primary);">Suggested Award Winners (From Verified Stats)</h2>
            <div class="row g-3">
                <?php foreach ($suggestions as $sg): ?>
                    <div class="col-12 col-md-6 col-xl-3">
                        <div class="p-3 h-100 hk-award-3d-card">
                            <div class="small text-muted fw-semibold text-uppercase"><?= e((string) $sg['award_title']) ?></div>
                            <div class="fw-bold fs-6 mt-1" style="color: var(--hk-primary);"><?= e((string) $sg['player_name']) ?></div>
                            <div class="small text-muted mb-2"><?= e((string) $sg['team_name']) ?> &middot; <?= e((string) $sg['metric_value']) ?></div>
                            <?php if ($canManage && $selected !== null): ?>
                                <form method="post" action="/awards" class="m-0">
                                    <input type="hidden" name="_csrf_token" value="<?= e($csrf) ?>">
                                    <input type="hidden" name="tournament_uuid" value="<?= e((string) $selected['uuid']) ?>">
                                    <input type="hidden" name="award_type" value="<?= e((string) $sg['award_type']) ?>">
                                    <input type="hidden" name="award_title" value="<?= e((string) $sg['award_title']) ?>">
                                    <input type="hidden" name="player_uuid" value="<?= e((string) $sg['player_uuid']) ?>">
                                    <input type="hidden" name="metric_value" value="<?= e((string) $sg['metric_value']) ?>">
                                    <button type="submit" class="btn hk-btn-secondary btn-sm w-100">Assign Award</button>
                                </form>
                            <?php endif; ?>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        </section>
    <?php endif; ?>

    <div class="row g-4">
        <div class="col-12 <?= $canManage ? 'col-lg-7' : '' ?>">
            <section class="hk-card overflow-hidden">
                <div class="px-3 px-md-4 py-2 border-bottom" style="background: #f8fafd;">
                    <h2 class="h6 fw-bold mb-0" style="color: var(--hk-primary);">Assigned Awards (<?= count($awards) ?>)</h2>
                </div>
                <?php if ($awards === []): ?>
                    <div class="p-4 text-center text-muted small">No awards assigned yet.</div>
                <?php else: ?>
                    <div class="table-responsive">
                        <table class="table table-sm hk-table mb-0">
                            <thead>
                                <tr>
                                    <th>Award</th>
                                    <th>Recipient</th>
                                    <th>Metric</th>
                                    <?php if ($canManage): ?><th class="text-end">Action</th><?php endif; ?>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($awards as $aw): ?>
                                    <tr>
                                        <td>
                                            <div class="fw-semibold small"><?= e((string) $aw['award_title']) ?></div>
                                            <?php if (!empty($aw['match_number'])): ?>
                                                <div class="text-muted" style="font-size: 0.72rem;">Match <?= (int) $aw['match_number'] ?></div>
                                            <?php endif; ?>
                                        </td>
                                        <td class="small">
                                            <?= e((string) ($aw['player_name'] ?: ($aw['team_name'] ?: '—'))) ?>
                                            <?php if (!empty($aw['notes'])): ?>
                                                <div class="text-muted" style="font-size: 0.72rem;"><?= e((string) $aw['notes']) ?></div>
                                            <?php endif; ?>
                                        </td>
                                        <td class="small fw-semibold"><?= e((string) ($aw['metric_value'] ?: '—')) ?></td>
                                        <?php if ($canManage): ?>
                                            <td class="text-end text-nowrap">
                                                <a href="/certificate?<?= e(http_build_query(['recipient' => (string) ($aw['player_name'] ?: ($aw['team_name'] ?: '')), 'award' => (string) $aw['award_title'], 'tournament' => (string) ($selected['name'] ?? ''), 'metric' => (string) ($aw['metric_value'] ?? '')])) ?>" class="btn btn-outline-success btn-sm py-0 px-2 me-1" target="_blank" rel="noopener">Cert</a>
                                                <form method="post" action="/awards/<?= e((string) $aw['uuid']) ?>/delete" class="d-inline m-0">
                                                    <input type="hidden" name="_csrf_token" value="<?= e($csrf) ?>">
                                                    <input type="hidden" name="tournament_uuid" value="<?= e((string) ($selected['uuid'] ?? '')) ?>">
                                                    <button type="submit" class="btn btn-outline-danger btn-sm py-0 px-2">Remove</button>
                                                </form>
                                            </td>
                                        <?php endif; ?>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </section>
        </div>

        <?php if ($canManage && $selected !== null): ?>
            <div class="col-12 col-lg-5">
                <section class="hk-card p-3 p-md-4">
                    <h2 class="h6 fw-bold mb-3" style="color: var(--hk-primary);">Add Award</h2>
                    <form method="post" action="/awards" class="d-flex flex-column gap-3">
                        <input type="hidden" name="_csrf_token" value="<?= e($csrf) ?>">
                        <input type="hidden" name="tournament_uuid" value="<?= e((string) $selected['uuid']) ?>">

                        <div>
                            <label for="awardType" class="form-label small fw-semibold">Award Type</label>
                            <select id="awardType" name="award_type" class="form-select form-select-sm">
                                <?php foreach ($awardTypes as $k => $lbl): ?>
                                    <option value="<?= e($k) ?>"><?= e($lbl) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div>
                            <label for="awardTitle" class="form-label small fw-semibold">Display Title</label>
                            <input id="awardTitle" name="award_title" type="text" maxlength="150" class="form-control form-control-sm" placeholder="Optional custom title">
                        </div>

                        <div>
                            <label for="awardMatch" class="form-label small fw-semibold">Match (Optional)</label>
                            <select id="awardMatch" name="match_uuid" class="form-select form-select-sm">
                                <option value="">Tournament-wide Award</option>
                                <?php foreach ($matches as $m): ?>
                                    <option value="<?= e((string) $m['uuid']) ?>">
                                        <?= $m['match_number'] !== null ? 'M' . (int) $m['match_number'] . ': ' : '' ?><?= e((string) $m['team_a_name']) ?> vs <?= e((string) $m['team_b_name']) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div>
                            <label for="awardPlayer" class="form-label small fw-semibold">Player Recipient</label>
                            <select id="awardPlayer" name="player_uuid" class="form-select form-select-sm">
                                <option value="">— Select Player —</option>
                                <?php foreach ($players as $pl): ?>
                                    <option value="<?= e((string) $pl['uuid']) ?>"><?= e((string) $pl['full_name']) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div>
                            <label for="awardTeam" class="form-label small fw-semibold">Team Recipient (e.g. Fair Play)</label>
                            <select id="awardTeam" name="team_uuid" class="form-select form-select-sm">
                                <option value="">— Optional Team —</option>
                                <?php foreach ($teams as $tm): ?>
                                    <option value="<?= e((string) $tm['team_uuid']) ?>"><?= e((string) $tm['team_name']) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div>
                            <label for="awardMetric" class="form-label small fw-semibold">Highlight Metric</label>
                            <input id="awardMetric" name="metric_value" type="text" maxlength="60" class="form-control form-control-sm" placeholder="e.g. 84* (45b) or 4/18">
                        </div>

                        <div>
                            <label for="awardNotes" class="form-label small fw-semibold">Notes</label>
                            <input id="awardNotes" name="notes" type="text" maxlength="255" class="form-control form-control-sm" placeholder="Optional citation">
                        </div>

                        <button type="submit" class="btn hk-btn-primary btn-sm">Save Award</button>
                    </form>
                </section>
            </div>
        <?php endif; ?>
    </div>
<?php endif; ?>
