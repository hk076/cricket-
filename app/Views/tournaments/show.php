<?php
/**
 * Phase 5 — Tournament Detail, Media Uploads, Stages & Group Management View
 * @var array<string, mixed> $tournament
 * @var array<int, array<string, mixed>> $stages
 * @var array<int, array<string, mixed>> $groups
 * @var array<int, array<string, mixed>> $tournTeams
 * @var array<string, array<int, array<string, mixed>>> $teamsByGroup
 * @var array<int, array<string, mixed>> $orgTeams
 * @var array<string, array{label: string, stage_type: string}> $stagePresets
 * @var bool $canManage
 */
$csrf = \App\Core\Session::csrfToken();
$t = $tournament;
$tUuid = (string) $t['uuid'];
$prize = is_array($t['prize_config'] ?? null) ? $t['prize_config'] : [];
$groupQual = is_array($t['group_qualification'] ?? null) ? $t['group_qualification'] : [];
$isArchived = $t['status'] === 'archived';
?>

<!-- Header Banner Card -->
<section class="hk-card overflow-hidden mb-4">
    <?php if (!empty($t['banner_path'])): ?>
        <div class="hk-tourn-banner" style="background-image: url('<?= e((string) $t['banner_path']) ?>');"></div>
    <?php else: ?>
        <div class="hk-tourn-banner hk-tourn-banner-default"></div>
    <?php endif; ?>
    <div class="p-3 p-md-4">
        <div class="d-flex flex-column flex-lg-row align-items-lg-center justify-content-between gap-3">
            <div class="d-flex align-items-center gap-3">
                <?php if (!empty($t['logo_path'])): ?>
                    <img src="<?= e((string) $t['logo_path']) ?>" alt="<?= e((string) $t['name']) ?> logo" class="hk-tourn-logo-lg">
                <?php else: ?>
                    <div class="hk-tourn-logo-lg hk-tourn-thumb-fallback fs-4"><?= e(strtoupper(mb_substr((string) ($t['short_name'] ?: $t['name']), 0, 2))) ?></div>
                <?php endif; ?>
                <div>
                    <div class="d-flex flex-wrap align-items-center gap-2 mb-1">
                        <span class="hk-status-pill <?= $t['status'] === 'live' ? 'hk-status-live' : ($t['status'] === 'registration' ? 'hk-status-upcoming' : ($t['status'] === 'completed' ? 'hk-status-completed' : 'hk-status-other')) ?>">
                            <?= e(ucfirst((string) $t['status'])) ?>
                        </span>
                        <span class="hk-status-pill hk-status-other"><?= e((string) $t['format_label']) ?></span>
                        <span class="small text-muted"><?= e(ucfirst((string) $t['visibility'])) ?></span>
                    </div>
                    <h1 class="h4 fw-bold mb-0" style="color: var(--hk-primary);"><?= e((string) $t['name']) ?></h1>
                    <div class="small text-muted">
                        <?= e((string) ($t['season_label'] ?: 'Season TBD')) ?>
                        &middot; <?= (int) $t['overs_per_innings'] ?> overs (<?= (int) $t['balls_per_over'] ?> balls/over)
                        &middot; <?= e(ucfirst(str_replace('_', ' ', (string) $t['ball_type']))) ?> ball
                    </div>
                </div>
            </div>

            <div class="d-flex flex-wrap gap-2">
                <a href="/points-table?tournament=<?= e($tUuid) ?>" class="btn btn-outline-primary btn-sm">Points Table</a>
                <a href="/statistics?tournament=<?= e($tUuid) ?>" class="btn btn-outline-primary btn-sm">Stats</a>
                <a href="/awards?tournament=<?= e($tUuid) ?>" class="btn btn-outline-primary btn-sm">Awards</a>
                <a href="/tournaments" class="btn btn-outline-secondary btn-sm">All Tournaments</a>
                <?php if ($canManage): ?>
                    <form method="post" action="/tournaments/<?= e($tUuid) ?>/clone" class="d-inline m-0">
                        <input type="hidden" name="_csrf_token" value="<?= e($csrf) ?>">
                        <button type="submit" class="btn btn-outline-dark btn-sm">Clone Season</button>
                    </form>
                <?php endif; ?>
                <?php if ($canManage && !$isArchived): ?>
                    <a href="/tournaments/<?= e($tUuid) ?>/edit" class="btn hk-btn-primary btn-sm px-3">Edit</a>
                    <?php if ($t['status'] === 'draft'): ?>
                        <form method="post" action="/tournaments/<?= e($tUuid) ?>/publish" class="d-inline m-0">
                            <input type="hidden" name="_csrf_token" value="<?= e($csrf) ?>">
                            <input type="hidden" name="target_status" value="registration">
                            <button type="submit" class="btn hk-btn-accent btn-sm px-3">Publish (Registration)</button>
                        </form>
                    <?php endif; ?>
                    <?php if ($t['status'] !== 'live'): ?>
                        <form method="post" action="/tournaments/<?= e($tUuid) ?>/publish" class="d-inline m-0">
                            <input type="hidden" name="_csrf_token" value="<?= e($csrf) ?>">
                            <input type="hidden" name="target_status" value="live">
                            <button type="submit" class="btn btn-outline-success btn-sm">Mark Live</button>
                        </form>
                    <?php endif; ?>
                    <form method="post" action="/tournaments/<?= e($tUuid) ?>/archive" class="d-inline m-0">
                        <input type="hidden" name="_csrf_token" value="<?= e($csrf) ?>">
                        <button type="submit" class="btn btn-outline-danger btn-sm">Archive</button>
                    </form>
                <?php endif; ?>
            </div>
        </div>
    </div>
</section>

<!-- Summary KPI Row -->
<section class="row g-3 mb-4">
    <div class="col-6 col-lg-3">
        <div class="hk-stat-card">
            <div class="hk-stat-label">Schedule</div>
            <div class="fw-bold mt-2 small"><?= e((string) ($t['start_date'] ?: 'TBD')) ?> to <?= e((string) ($t['end_date'] ?: 'TBD')) ?></div>
            <div class="hk-stat-sub">Reg deadline: <?= e((string) ($t['registration_deadline'] ?: 'None')) ?></div>
        </div>
    </div>
    <div class="col-6 col-lg-3">
        <div class="hk-stat-card hk-stat-card-accent">
            <div class="hk-stat-label">Entry Fee</div>
            <div class="hk-stat-value fs-4"><?= e((string) $t['entry_fee_currency']) ?> <?= number_format((float) $t['entry_fee'], 2) ?></div>
            <div class="hk-stat-sub">Max <?= (int) $t['max_teams'] ?> teams</div>
        </div>
    </div>
    <div class="col-6 col-lg-3">
        <div class="hk-stat-card">
            <div class="hk-stat-label">Prize Pool</div>
            <div class="hk-stat-value fs-4"><?= e((string) $t['entry_fee_currency']) ?> <?= number_format((float) ($prize['total_pool'] ?? 0), 2) ?></div>
            <div class="hk-stat-sub">Winner: <?= e((string) ($prize['winner'] ?: 'TBD')) ?></div>
        </div>
    </div>
    <div class="col-6 col-lg-3">
        <div class="hk-stat-card hk-stat-card-accent">
            <div class="hk-stat-label">Structure</div>
            <div class="hk-stat-value fs-4"><?= count($stages) ?> / <?= count($groups) ?></div>
            <div class="hk-stat-sub">Stages / Groups &middot; <?= count($tournTeams) ?> teams entered</div>
        </div>
    </div>
</section>

<!-- Details, Rules & Media -->
<section class="row g-3 mb-4">
    <div class="col-12 col-lg-7">
        <div class="hk-card p-3 p-md-4 h-100">
            <h2 class="h6 fw-bold mb-2">Overview &amp; Rules</h2>
            <p class="small text-muted mb-3"><?= nl2br(e((string) ($t['description'] ?: 'No description added yet.'))) ?></p>
            <div class="row g-2 small mb-3">
                <div class="col-6 col-md-4"><span class="text-muted">Win:</span> <strong><?= (float) $t['points_win'] ?> pts</strong></div>
                <div class="col-6 col-md-4"><span class="text-muted">Tie:</span> <strong><?= (float) $t['points_tie'] ?> pts</strong></div>
                <div class="col-6 col-md-4"><span class="text-muted">No Result:</span> <strong><?= (float) $t['points_no_result'] ?> pts</strong></div>
                <div class="col-6 col-md-4"><span class="text-muted">Loss:</span> <strong><?= (float) $t['points_loss'] ?> pts</strong></div>
                <div class="col-6 col-md-4"><span class="text-muted">Wide / No-ball:</span> <strong><?= (int) $t['wide_runs'] ?> / <?= (int) $t['no_ball_runs'] ?></strong></div>
                <div class="col-6 col-md-4"><span class="text-muted">Free Hit:</span> <strong><?= $t['free_hit_on_no_ball'] ? 'Yes' : 'No' ?></strong></div>
            </div>
            <?php if (!empty($prize['runner_up']) || !empty($prize['mvp']) || !empty($prize['best_batter']) || !empty($prize['best_bowler'])): ?>
                <div class="border-top pt-2 mb-3 small">
                    <strong>Prize Breakdown:</strong>
                    <?php if (!empty($prize['runner_up'])): ?> Runner-up: <?= e((string) $prize['runner_up']) ?> &middot;<?php endif; ?>
                    <?php if (!empty($prize['mvp'])): ?> MVP: <?= e((string) $prize['mvp']) ?> &middot;<?php endif; ?>
                    <?php if (!empty($prize['best_batter'])): ?> Best Batter: <?= e((string) $prize['best_batter']) ?> &middot;<?php endif; ?>
                    <?php if (!empty($prize['best_bowler'])): ?> Best Bowler: <?= e((string) $prize['best_bowler']) ?><?php endif; ?>
                </div>
            <?php endif; ?>
            <div class="border-top pt-2">
                <div class="small fw-semibold mb-1">Custom Rules</div>
                <div class="small text-muted"><?= nl2br(e((string) ($t['custom_rules'] ?: 'No custom tournament rules entered yet.'))) ?></div>
            </div>
        </div>
    </div>

    <div class="col-12 col-lg-5">
        <div class="hk-card p-3 p-md-4 h-100">
            <h2 class="h6 fw-bold mb-3">Tournament Branding</h2>
            <?php if ($canManage && !$isArchived): ?>
                <form method="post" action="/tournaments/<?= e($tUuid) ?>/media" enctype="multipart/form-data" class="mb-3 pb-3 border-bottom">
                    <input type="hidden" name="_csrf_token" value="<?= e($csrf) ?>">
                    <input type="hidden" name="kind" value="logo">
                    <label for="tLogoUpload" class="form-label small fw-semibold">Tournament Logo (PNG/JPEG/WebP, max 2 MB)</label>
                    <div class="d-flex gap-2">
                        <input type="file" id="tLogoUpload" name="image" accept="image/png,image/jpeg,image/webp" required class="form-control form-control-sm">
                        <button type="submit" class="btn hk-btn-primary btn-sm text-nowrap">Upload</button>
                    </div>
                </form>
                <form method="post" action="/tournaments/<?= e($tUuid) ?>/media" enctype="multipart/form-data">
                    <input type="hidden" name="_csrf_token" value="<?= e($csrf) ?>">
                    <input type="hidden" name="kind" value="banner">
                    <label for="tBannerUpload" class="form-label small fw-semibold">Tournament Banner (PNG/JPEG/WebP, max 4 MB)</label>
                    <div class="d-flex gap-2">
                        <input type="file" id="tBannerUpload" name="image" accept="image/png,image/jpeg,image/webp" required class="form-control form-control-sm">
                        <button type="submit" class="btn hk-btn-accent btn-sm text-nowrap">Upload</button>
                    </div>
                </form>
            <?php else: ?>
                <p class="small text-muted mb-0">Tournament logo and banner uploads are restricted to tournament managers on active tournaments.</p>
            <?php endif; ?>
        </div>
    </div>
</section>

<!-- Stages Management -->
<section id="stages" class="hk-card p-3 p-md-4 mb-4">
    <h2 class="h5 fw-bold mb-1">Stages</h2>
    <p class="small text-muted mb-3">Configure League, Group, Round of 32, Round of 16, Quarter Final, Semi Final, Final, or Custom stages.</p>

    <?php if ($canManage && !$isArchived): ?>
        <form method="post" action="/tournaments/<?= e($tUuid) ?>/stages" class="row g-2 mb-3 pb-3 border-bottom align-items-end">
            <input type="hidden" name="_csrf_token" value="<?= e($csrf) ?>">
            <div class="col-6 col-md-3">
                <label for="stagePreset" class="form-label small fw-semibold">Stage Preset</label>
                <select id="stagePreset" name="stage_preset" class="form-select form-select-sm">
                    <?php foreach ($stagePresets as $key => $preset): ?>
                        <option value="<?= e($key) ?>"><?= e($preset['label']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-6 col-md-3">
                <label for="stageName" class="form-label small fw-semibold">Custom Label (optional)</label>
                <input type="text" id="stageName" name="name" maxlength="100" class="form-control form-control-sm" placeholder="Leave blank for preset name">
            </div>
            <div class="col-4 col-md-2">
                <label for="stageOrder" class="form-label small fw-semibold">Order</label>
                <input type="number" id="stageOrder" name="stage_order" min="1" max="99" class="form-control form-control-sm" placeholder="Auto">
            </div>
            <div class="col-4 col-md-2">
                <label for="stageAdv" class="form-label small fw-semibold">Advancing Teams</label>
                <input type="number" id="stageAdv" name="advancing_teams_count" min="1" max="64" class="form-control form-control-sm" placeholder="e.g. 4">
            </div>
            <div class="col-4 col-md-2">
                <button type="submit" class="btn hk-btn-primary btn-sm w-100">+ Add Stage</button>
            </div>
        </form>
    <?php endif; ?>

    <?php if ($stages === []): ?>
        <div class="hk-empty-state py-3">
            <div class="small">No stages added yet. Add stages like Group Stage, Semi Final, and Final above.</div>
        </div>
    <?php else: ?>
        <div class="table-responsive">
            <table class="table table-sm align-middle hk-table mb-0">
                <thead>
                    <tr>
                        <th>Order</th>
                        <th>Stage Name</th>
                        <th>Type</th>
                        <th>Advancing</th>
                        <th>Status</th>
                        <?php if ($canManage && !$isArchived): ?><th class="text-end">Action</th><?php endif; ?>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($stages as $s): ?>
                        <tr>
                            <td class="small fw-semibold">#<?= (int) $s['stage_order'] ?></td>
                            <td class="fw-semibold small"><?= e((string) $s['name']) ?></td>
                            <td class="small text-muted"><?= e(ucfirst((string) $s['stage_type'])) ?></td>
                            <td class="small"><?= $s['advancing_teams_count'] !== null ? (int) $s['advancing_teams_count'] : '—' ?></td>
                            <td><span class="hk-status-pill hk-status-other"><?= e(ucfirst((string) $s['status'])) ?></span></td>
                            <?php if ($canManage && !$isArchived): ?>
                                <td class="text-end">
                                    <form method="post" action="/tournaments/<?= e($tUuid) ?>/stages/<?= e((string) $s['uuid']) ?>/delete" class="d-inline m-0">
                                        <input type="hidden" name="_csrf_token" value="<?= e($csrf) ?>">
                                        <button type="submit" class="btn btn-outline-danger btn-sm">Remove</button>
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

<!-- Group Management -->
<section id="groups" class="hk-card p-3 p-md-4">
    <h2 class="h5 fw-bold mb-1">Group Management</h2>
    <p class="small text-muted mb-3">Create groups, define qualification rules, and assign your organization's teams.</p>

    <?php if ($canManage && !$isArchived): ?>
        <form method="post" action="/tournaments/<?= e($tUuid) ?>/groups" class="row g-2 mb-4 pb-3 border-bottom align-items-end">
            <input type="hidden" name="_csrf_token" value="<?= e($csrf) ?>">
            <div class="col-6 col-md-3">
                <label for="gName" class="form-label small fw-semibold">Group Name <span class="text-danger">*</span></label>
                <input type="text" id="gName" name="name" required maxlength="80" class="form-control form-control-sm" placeholder="e.g. Group A">
            </div>
            <div class="col-6 col-md-2">
                <label for="gStage" class="form-label small fw-semibold">Stage</label>
                <select id="gStage" name="stage_uuid" class="form-select form-select-sm">
                    <option value="">None</option>
                    <?php foreach ($stages as $s): ?>
                        <option value="<?= e((string) $s['uuid']) ?>"><?= e((string) $s['name']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-4 col-md-1">
                <label for="gOrder" class="form-label small fw-semibold">Order</label>
                <input type="number" id="gOrder" name="sort_order" min="1" max="999" value="<?= count($groups) + 1 ?>" class="form-control form-control-sm">
            </div>
            <div class="col-4 col-md-2">
                <label for="gQualCount" class="form-label small fw-semibold">Top N Qualify</label>
                <input type="number" id="gQualCount" name="qualify_count" min="0" max="32" value="2" class="form-control form-control-sm">
            </div>
            <div class="col-12 col-md-2">
                <label for="gQualRule" class="form-label small fw-semibold">Rule Note</label>
                <input type="text" id="gQualRule" name="qualification_rule" maxlength="240" class="form-control form-control-sm" placeholder="Top 2 advance">
            </div>
            <div class="col-12 col-md-2">
                <button type="submit" class="btn hk-btn-accent btn-sm w-100">+ Create Group</button>
            </div>
        </form>
    <?php endif; ?>

    <?php if ($groups === []): ?>
        <div class="hk-empty-state py-3">
            <div class="small">No groups created yet. Add groups above to organize participating teams.</div>
        </div>
    <?php else: ?>
        <div class="row g-3">
            <?php foreach ($groups as $g): ?>
                <?php
                    $gUuid = (string) $g['uuid'];
                    $qInfo = is_array($groupQual[$gUuid] ?? null) ? $groupQual[$gUuid] : ['qualify_count' => 2, 'notes' => ''];
                    $assigned = $teamsByGroup[$gUuid] ?? [];
                ?>
                <div class="col-12 col-xl-6">
                    <div class="border rounded-3 p-3 h-100 bg-white">
                        <div class="d-flex justify-content-between align-items-start gap-2 mb-2">
                            <div>
                                <h3 class="h6 fw-bold mb-0"><?= e((string) $g['name']) ?></h3>
                                <div class="small text-muted">
                                    <?= e((string) ($g['stage_name'] ?: 'Unlinked stage')) ?>
                                    &middot; Top <?= (int) ($qInfo['qualify_count'] ?? 2) ?> qualify
                                    <?php if (!empty($qInfo['notes'])): ?>&middot; <?= e((string) $qInfo['notes']) ?><?php endif; ?>
                                </div>
                            </div>
                            <span class="hk-status-pill hk-status-upcoming"><?= count($assigned) ?> Teams</span>
                        </div>

                        <?php if ($assigned === []): ?>
                            <div class="small text-muted fst-italic mb-3">No teams assigned to this group yet.</div>
                        <?php else: ?>
                            <ul class="list-group list-group-flush mb-3">
                                <?php foreach ($assigned as $tm): ?>
                                    <li class="list-group-item px-0 py-1 d-flex justify-content-between align-items-center small">
                                        <span><strong><?= e((string) $tm['team_name']) ?></strong> <span class="text-muted">(<?= e((string) $tm['short_name']) ?>)</span></span>
                                        <?php if ($canManage && !$isArchived): ?>
                                            <form method="post" action="/tournaments/<?= e($tUuid) ?>/groups/<?= e($gUuid) ?>/teams/remove" class="m-0">
                                                <input type="hidden" name="_csrf_token" value="<?= e($csrf) ?>">
                                                <input type="hidden" name="team_uuid" value="<?= e((string) $tm['team_uuid']) ?>">
                                                <button type="submit" class="btn btn-link btn-sm text-danger p-0 text-decoration-none">Remove</button>
                                            </form>
                                        <?php endif; ?>
                                    </li>
                                <?php endforeach; ?>
                            </ul>
                        <?php endif; ?>

                        <?php if ($canManage && !$isArchived): ?>
                            <?php if ($orgTeams !== []): ?>
                                <form method="post" action="/tournaments/<?= e($tUuid) ?>/groups/<?= e($gUuid) ?>/teams" class="d-flex gap-2 mb-3">
                                    <input type="hidden" name="_csrf_token" value="<?= e($csrf) ?>">
                                    <select name="team_uuid" class="form-select form-select-sm" required>
                                        <option value="">Assign team to group...</option>
                                        <?php foreach ($orgTeams as $ot): ?>
                                            <option value="<?= e((string) $ot['uuid']) ?>"><?= e((string) $ot['name']) ?> (<?= e((string) $ot['short_name']) ?>)</option>
                                        <?php endforeach; ?>
                                    </select>
                                    <button type="submit" class="btn hk-btn-primary btn-sm text-nowrap">Add</button>
                                </form>
                            <?php else: ?>
                                <div class="small text-muted mb-3">Create teams in the Teams module to assign them here.</div>
                            <?php endif; ?>

                            <details class="small">
                                <summary class="fw-semibold text-primary" style="cursor: pointer;">Edit group &amp; qualification rules</summary>
                                <form method="post" action="/tournaments/<?= e($tUuid) ?>/groups/<?= e($gUuid) ?>" class="row g-2 mt-2">
                                    <input type="hidden" name="_csrf_token" value="<?= e($csrf) ?>">
                                    <div class="col-6">
                                        <input type="text" name="name" value="<?= e((string) $g['name']) ?>" required maxlength="80" class="form-control form-control-sm" placeholder="Group name">
                                    </div>
                                    <div class="col-6">
                                        <select name="stage_uuid" class="form-select form-select-sm">
                                            <option value="">No stage</option>
                                            <?php foreach ($stages as $s): ?>
                                                <option value="<?= e((string) $s['uuid']) ?>"<?= (string) ($g['stage_uuid'] ?? '') === (string) $s['uuid'] ? ' selected' : '' ?>><?= e((string) $s['name']) ?></option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>
                                    <div class="col-4">
                                        <input type="number" name="sort_order" value="<?= (int) $g['sort_order'] ?>" min="1" max="999" class="form-control form-control-sm" placeholder="Order">
                                    </div>
                                    <div class="col-4">
                                        <input type="number" name="qualify_count" value="<?= (int) ($qInfo['qualify_count'] ?? 2) ?>" min="0" max="32" class="form-control form-control-sm" placeholder="Qualify #">
                                    </div>
                                    <div class="col-4">
                                        <button type="submit" class="btn btn-outline-primary btn-sm w-100">Save</button>
                                    </div>
                                    <div class="col-12">
                                        <input type="text" name="qualification_rule" value="<?= e((string) ($qInfo['notes'] ?? '')) ?>" maxlength="240" class="form-control form-control-sm" placeholder="Qualification rule note">
                                    </div>
                                </form>
                            </details>
                        <?php endif; ?>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</section>
