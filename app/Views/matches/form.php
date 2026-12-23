<?php
/**
 * Phase 7 — Match Create/Edit Form View
 * @var string $mode
 * @var string $formAction
 * @var array<string, mixed> $match
 * @var array<int, array<string, mixed>> $tournaments
 * @var array<int, array<string, mixed>> $venues
 * @var array<int, array<string, mixed>> $orgMembers
 * @var array<string, string> $statuses
 * @var array<string, string> $visibilities
 * @var array<string, string[]> $errors
 */
$csrfToken = \App\Core\Session::csrfToken();
$err = static fn (string $field): string => isset($errors[$field][0]) ? (string) $errors[$field][0] : '';
$metaJson = json_encode($tournaments, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '[]';
$selectedTourn = (string) ($match['tournament_uuid'] ?? '');
$selectedStage = (string) ($match['stage_uuid'] ?? '');
$selectedGroup = (string) ($match['group_uuid'] ?? '');
$selectedTeamA = (string) ($match['team_a_uuid'] ?? '');
$selectedTeamB = (string) ($match['team_b_uuid'] ?? '');
$selectedVenue = (string) ($match['venue_uuid'] ?? '');
?>
<div class="d-flex align-items-center justify-content-between mb-4">
    <div>
        <h1 class="h4 fw-bold mb-1" style="color: var(--hk-primary);"><?= $mode === 'edit' ? 'Edit Match' : 'Create Match' ?></h1>
        <p class="small text-muted mb-0">Teams must be registered in the selected tournament. Enter times in Indian Standard Time (<?= e(app_tz_label()) ?>); they are stored safely in UTC.</p>
    </div>
    <a href="/matches" class="btn btn-outline-secondary btn-sm">&larr; Back to Matches</a>
</div>

<section class="hk-card p-3 p-md-4" data-tournament-meta="<?= e($metaJson) ?>">
    <?php if ($tournaments === []): ?>
        <div class="hk-empty-state">
            <div class="fw-semibold mb-1">No active tournaments available</div>
            <div class="small mb-3">Create a tournament and register at least two teams before creating a match.</div>
            <a href="/tournaments/create" class="btn hk-btn-accent btn-sm px-3">Create Tournament</a>
        </div>
    <?php else: ?>
        <form method="post" action="<?= e($formAction) ?>" novalidate>
            <input type="hidden" name="_csrf_token" value="<?= e($csrfToken) ?>">
            <div class="row g-3">
                <div class="col-12 col-md-6">
                    <label for="mTournament" class="form-label small fw-semibold">Tournament <span class="text-danger">*</span></label>
                    <select id="mTournament" name="tournament_uuid" data-role="tournament-select" class="form-select<?= $err('tournament_uuid') ? ' is-invalid' : '' ?>"<?= $mode === 'edit' ? ' disabled' : '' ?> required>
                        <option value="">Select Tournament</option>
                        <?php foreach ($tournaments as $t): ?>
                            <option value="<?= e((string) $t['uuid']) ?>"<?= $selectedTourn === (string) $t['uuid'] ? ' selected' : '' ?>><?= e((string) $t['name']) ?> (<?= (int) $t['overs_per_innings'] ?> ov)</option>
                        <?php endforeach; ?>
                    </select>
                    <?php if ($mode === 'edit'): ?><input type="hidden" name="tournament_uuid" value="<?= e($selectedTourn) ?>"><?php endif; ?>
                    <?php if ($err('tournament_uuid')): ?><div class="invalid-feedback"><?= e($err('tournament_uuid')) ?></div><?php endif; ?>
                </div>
                <div class="col-12 col-md-3">
                    <label for="mStage" class="form-label small fw-semibold">Stage</label>
                    <select id="mStage" name="stage_uuid" data-role="stage-select" data-selected="<?= e($selectedStage) ?>" class="form-select<?= $err('stage_uuid') ? ' is-invalid' : '' ?>">
                        <option value="">— Optional Stage —</option>
                    </select>
                    <?php if ($err('stage_uuid')): ?><div class="invalid-feedback"><?= e($err('stage_uuid')) ?></div><?php endif; ?>
                </div>
                <div class="col-12 col-md-3">
                    <label for="mGroup" class="form-label small fw-semibold">Group</label>
                    <select id="mGroup" name="group_uuid" data-role="group-select" data-selected="<?= e($selectedGroup) ?>" class="form-select<?= $err('group_uuid') ? ' is-invalid' : '' ?>">
                        <option value="">— Optional Group —</option>
                    </select>
                    <?php if ($err('group_uuid')): ?><div class="invalid-feedback"><?= e($err('group_uuid')) ?></div><?php endif; ?>
                </div>

                <div class="col-12 col-md-6">
                    <label for="mTeamA" class="form-label small fw-semibold">Team A <span class="text-danger">*</span></label>
                    <select id="mTeamA" name="team_a_uuid" data-role="team-a-select" data-selected="<?= e($selectedTeamA) ?>" class="form-select<?= $err('team_a_uuid') ? ' is-invalid' : '' ?>" required>
                        <option value="">Select Team A</option>
                    </select>
                    <?php if ($err('team_a_uuid')): ?><div class="invalid-feedback"><?= e($err('team_a_uuid')) ?></div><?php endif; ?>
                </div>
                <div class="col-12 col-md-6">
                    <label for="mTeamB" class="form-label small fw-semibold">Team B <span class="text-danger">*</span></label>
                    <select id="mTeamB" name="team_b_uuid" data-role="team-b-select" data-selected="<?= e($selectedTeamB) ?>" class="form-select<?= $err('team_b_uuid') ? ' is-invalid' : '' ?>" required>
                        <option value="">Select Team B</option>
                    </select>
                    <?php if ($err('team_b_uuid')): ?><div class="invalid-feedback"><?= e($err('team_b_uuid')) ?></div><?php endif; ?>
                </div>

                <div class="col-12 col-md-4">
                    <label for="mVenue" class="form-label small fw-semibold">Venue</label>
                    <select id="mVenue" name="venue_uuid" class="form-select<?= $err('venue_uuid') ? ' is-invalid' : '' ?>">
                        <option value="">— TBD —</option>
                        <?php foreach ($venues as $v): ?>
                            <option value="<?= e((string) $v['uuid']) ?>"<?= $selectedVenue === (string) $v['uuid'] ? ' selected' : '' ?>><?= e((string) $v['name']) ?><?= !empty($v['city']) ? ' (' . e((string) $v['city']) . ')' : '' ?></option>
                        <?php endforeach; ?>
                    </select>
                    <?php if ($err('venue_uuid')): ?><div class="invalid-feedback"><?= e($err('venue_uuid')) ?></div><?php endif; ?>
                </div>
                <div class="col-12 col-md-4">
                    <label for="mScheduled" class="form-label small fw-semibold">Date &amp; Time (<?= e(app_tz_label()) ?>)</label>
                    <input type="datetime-local" id="mScheduled" name="scheduled_at" value="<?= e((string) ($match['scheduled_at'] ?? '')) ?>" class="form-control<?= $err('scheduled_at') ? ' is-invalid' : '' ?>">
                    <?php if ($err('scheduled_at')): ?><div class="invalid-feedback"><?= e($err('scheduled_at')) ?></div><?php endif; ?>
                </div>
                <div class="col-6 col-md-2">
                    <label for="mOvers" class="form-label small fw-semibold">Overs <span class="text-danger">*</span></label>
                    <input type="number" id="mOvers" name="overs_per_innings" data-role="overs-input" value="<?= e((string) ($match['overs_per_innings'] ?? 20)) ?>" min="1" max="90" class="form-control<?= $err('overs_per_innings') ? ' is-invalid' : '' ?>" required>
                    <?php if ($err('overs_per_innings')): ?><div class="invalid-feedback"><?= e($err('overs_per_innings')) ?></div><?php endif; ?>
                </div>
                <div class="col-6 col-md-2">
                    <label for="mBpo" class="form-label small fw-semibold">Balls / Over</label>
                    <input type="number" id="mBpo" name="balls_per_over" data-role="bpo-input" value="<?= e((string) ($match['balls_per_over'] ?? 6)) ?>" min="4" max="8" class="form-control">
                </div>

                <div class="col-12 col-md-4">
                    <label for="mTitle" class="form-label small fw-semibold">Match Title (optional)</label>
                    <input type="text" id="mTitle" name="title" value="<?= e((string) ($match['title'] ?? '')) ?>" maxlength="180" class="form-control" placeholder="e.g. Opening Match / Semi Final 1">
                </div>
                <div class="col-6 col-md-2">
                    <label for="mNumber" class="form-label small fw-semibold">Match #</label>
                    <input type="number" id="mNumber" name="match_number" value="<?= e((string) ($match['match_number'] ?? '')) ?>" min="1" class="form-control" placeholder="Auto">
                </div>
                <div class="col-6 col-md-2">
                    <label for="mRound" class="form-label small fw-semibold">Round #</label>
                    <input type="number" id="mRound" name="fixture_round" value="<?= e((string) ($match['fixture_round'] ?? '')) ?>" min="1" class="form-control">
                </div>
                <div class="col-6 col-md-2">
                    <label for="mStatus" class="form-label small fw-semibold">Status</label>
                    <select id="mStatus" name="status" class="form-select">
                        <?php foreach ($statuses as $k => $lbl): ?>
                            <option value="<?= e($k) ?>"<?= ((string) ($match['status'] ?? 'scheduled')) === $k ? ' selected' : '' ?>><?= e($lbl) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-6 col-md-2">
                    <label for="mVis" class="form-label small fw-semibold">Visibility</label>
                    <select id="mVis" name="visibility" class="form-select">
                        <?php foreach ($visibilities as $k => $lbl): ?>
                            <option value="<?= e($k) ?>"<?= ((string) ($match['visibility'] ?? 'public')) === $k ? ' selected' : '' ?>><?= e($lbl) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <?php if ($mode === 'create' && $orgMembers !== []): ?>
                    <div class="col-12"><hr class="my-2"><div class="small fw-bold" style="color: var(--hk-primary);">Optional Initial Match Officials</div></div>
                    <div class="col-12 col-md-3">
                        <label for="mScorer" class="form-label small">Primary Scorer</label>
                        <select id="mScorer" name="primary_scorer_uuid" class="form-select form-select-sm">
                            <option value="">— Assign Later —</option>
                            <?php foreach ($orgMembers as $mem): ?>
                                <option value="<?= e((string) $mem['user_uuid']) ?>"><?= e((string) $mem['full_name']) ?> (<?= e((string) $mem['role_name']) ?>)</option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-12 col-md-3">
                        <label for="mAsstScorer" class="form-label small">Assistant Scorer</label>
                        <select id="mAsstScorer" name="assistant_scorer_uuid" class="form-select form-select-sm">
                            <option value="">— Assign Later —</option>
                            <?php foreach ($orgMembers as $mem): ?>
                                <option value="<?= e((string) $mem['user_uuid']) ?>"><?= e((string) $mem['full_name']) ?> (<?= e((string) $mem['role_name']) ?>)</option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-12 col-md-3">
                        <label for="mUmp1" class="form-label small">On-Field Umpire 1</label>
                        <select id="mUmp1" name="umpire_1_uuid" class="form-select form-select-sm">
                            <option value="">— Assign Later —</option>
                            <?php foreach ($orgMembers as $mem): ?>
                                <option value="<?= e((string) $mem['user_uuid']) ?>"><?= e((string) $mem['full_name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-12 col-md-3">
                        <label for="mMgr" class="form-label small">Match Manager</label>
                        <select id="mMgr" name="match_manager_uuid" class="form-select form-select-sm">
                            <option value="">— Assign Later —</option>
                            <?php foreach ($orgMembers as $mem): ?>
                                <option value="<?= e((string) $mem['user_uuid']) ?>"><?= e((string) $mem['full_name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                <?php endif; ?>
            </div>

            <div class="mt-4 d-flex gap-2">
                <button type="submit" class="btn hk-btn-accent px-4"><?= $mode === 'edit' ? 'Update Match' : 'Create Match' ?></button>
                <a href="/matches" class="btn btn-outline-secondary">Cancel</a>
            </div>
        </form>
    <?php endif; ?>
</section>
<script src="/assets/js/matches.js" defer></script>
