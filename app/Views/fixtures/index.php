<?php
/**
 * Phase 7 — Fixtures Listing & League/Knockout Generator View
 * @var array<int, array<string, mixed>> $items
 * @var int $total
 * @var int $page
 * @var int $totalPages
 * @var array<string, string> $filters
 * @var array<string, string> $statuses
 * @var array<string, string> $modes
 * @var array<int, array<string, mixed>> $tournaments
 * @var array<int, array<string, mixed>> $venues
 * @var array<int, array<string, mixed>> $byeSummaries
 * @var bool $canManage
 */
$csrfToken = \App\Core\Session::csrfToken();
$metaJson = json_encode($tournaments, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '[]';
?>
<div class="d-flex flex-column flex-md-row align-items-md-center justify-content-between gap-2 mb-4">
    <div>
        <h1 class="h4 fw-bold mb-1" style="color: var(--hk-primary);">Fixtures &amp; Generator</h1>
        <p class="small text-muted mb-0">Generate League (Single/Double Round-Robin) or Knockout brackets with automatic BYE handling and zero duplicate protection.</p>
    </div>
    <div class="d-flex flex-wrap gap-2">
        <a href="/fixtures/calendar" class="btn btn-outline-secondary btn-sm">Fixture Calendar</a>
        <a href="/matches" class="btn btn-outline-secondary btn-sm">All Matches</a>
        <?php if ($canManage): ?>
            <a href="/matches/create" class="btn hk-btn-accent btn-sm px-3">+ Manual Match</a>
        <?php endif; ?>
    </div>
</div>

<?php if ($canManage): ?>
<section class="hk-card p-3 p-md-4 mb-4" data-tournament-meta="<?= e($metaJson) ?>">
    <h2 class="h6 fw-bold mb-1" style="color: var(--hk-primary);">Generate Fixtures</h2>
    <p class="small text-muted mb-3">Existing and completed matches are always preserved. Duplicate pairings in the same stage/group are skipped automatically.</p>

    <?php if ($tournaments === []): ?>
        <div class="small text-muted">Create a tournament and register at least 2 teams first.</div>
    <?php else: ?>
        <form method="post" action="/fixtures/generate" class="row g-3">
            <input type="hidden" name="_csrf_token" value="<?= e($csrfToken) ?>">
            <div class="col-12 col-md-4">
                <label for="fxTourn" class="form-label small fw-semibold">Tournament <span class="text-danger">*</span></label>
                <select id="fxTourn" name="tournament_uuid" data-role="tournament-select" class="form-select form-select-sm" required>
                    <option value="">Select Tournament</option>
                    <?php foreach ($tournaments as $t): ?>
                        <option value="<?= e((string) $t['uuid']) ?>"<?= $filters['tournament'] === (string) $t['uuid'] ? ' selected' : '' ?>><?= e((string) $t['name']) ?> (<?= count($t['teams'] ?? []) ?> teams)</option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-12 col-md-4">
                <label for="fxMode" class="form-label small fw-semibold">Fixture Pattern <span class="text-danger">*</span></label>
                <select id="fxMode" name="mode" class="form-select form-select-sm" required>
                    <?php foreach ($modes as $mk => $mlbl): ?>
                        <option value="<?= e($mk) ?>"><?= e($mlbl) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-6 col-md-2">
                <label for="fxStage" class="form-label small fw-semibold">Stage</label>
                <select id="fxStage" name="stage_uuid" data-role="stage-select" class="form-select form-select-sm">
                    <option value="">— Optional —</option>
                </select>
            </div>
            <div class="col-6 col-md-2">
                <label for="fxGroup" class="form-label small fw-semibold">Group</label>
                <select id="fxGroup" name="group_uuid" data-role="group-select" class="form-select form-select-sm">
                    <option value="">— All Teams —</option>
                </select>
            </div>

            <div class="col-6 col-md-3">
                <label for="fxStart" class="form-label small fw-semibold">Start Date (UTC)</label>
                <input type="date" id="fxStart" name="start_date" class="form-control form-control-sm">
            </div>
            <div class="col-6 col-md-2">
                <label for="fxTime" class="form-label small fw-semibold">First Slot</label>
                <input type="time" id="fxTime" name="start_time" value="09:30" class="form-control form-control-sm">
            </div>
            <div class="col-6 col-md-2">
                <label for="fxPerDay" class="form-label small fw-semibold">Matches / Day</label>
                <input type="number" id="fxPerDay" name="matches_per_day" value="2" min="1" max="12" class="form-control form-control-sm">
            </div>
            <div class="col-6 col-md-2">
                <label for="fxInterval" class="form-label small fw-semibold">Days Interval</label>
                <input type="number" id="fxInterval" name="days_interval" value="1" min="1" max="14" class="form-control form-control-sm">
            </div>
            <div class="col-12 col-md-3">
                <label for="fxVenue" class="form-label small fw-semibold">Venue</label>
                <select id="fxVenue" name="venue_uuids[]" class="form-select form-select-sm">
                    <option value="">— Assign Later —</option>
                    <?php foreach ($venues as $v): ?>
                        <option value="<?= e((string) $v['uuid']) ?>"><?= e((string) $v['name']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-12">
                <button type="submit" class="btn hk-btn-accent btn-sm px-4">Generate Fixtures Safely</button>
            </div>
        </form>
    <?php endif; ?>
</section>
<?php endif; ?>

<?php if ($byeSummaries !== []): ?>
    <section class="hk-card p-3 p-md-4 mb-4">
        <h2 class="h6 fw-bold mb-2" style="color: var(--hk-primary);">Assigned BYE Slots</h2>
        <div class="row g-2">
            <?php foreach ($byeSummaries as $bs): ?>
                <div class="col-12">
                    <div class="small fw-semibold mb-1"><?= e($bs['tournament_name']) ?> &middot; <?= e($modes[$bs['mode']] ?? $bs['mode']) ?></div>
                    <div class="d-flex flex-wrap gap-2">
                        <?php foreach ($bs['byes'] as $b): ?>
                            <span class="hk-status-pill hk-status-other">Round <?= (int) ($b['round'] ?? 1) ?> BYE: <?= e((string) ($b['team_name'] ?? '')) ?></span>
                        <?php endforeach; ?>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    </section>
<?php endif; ?>

<section class="hk-card p-3 p-md-4">
    <form method="get" action="/fixtures" class="row g-2 mb-3">
        <div class="col-12 col-md-5">
            <select name="tournament" class="form-select form-select-sm">
                <option value="">All Tournaments</option>
                <?php foreach ($tournaments as $t): ?>
                    <option value="<?= e((string) $t['uuid']) ?>"<?= $filters['tournament'] === (string) $t['uuid'] ? ' selected' : '' ?>><?= e((string) $t['name']) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-7 col-md-4">
            <select name="status" class="form-select form-select-sm">
                <option value="all"<?= $filters['status'] === 'all' ? ' selected' : '' ?>>All Statuses</option>
                <?php foreach ($statuses as $k => $lbl): ?>
                    <option value="<?= e($k) ?>"<?= $filters['status'] === $k ? ' selected' : '' ?>><?= e($lbl) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-5 col-md-3 d-flex gap-2">
            <button type="submit" class="btn hk-btn-primary btn-sm flex-grow-1">Apply</button>
            <a href="/fixtures" class="btn btn-outline-secondary btn-sm">Reset</a>
        </div>
    </form>

    <?php if ($items === []): ?>
        <div class="hk-empty-state">
            <div class="fw-semibold mb-1">No fixtures scheduled yet</div>
            <div class="small">Select a tournament above and click Generate Fixtures Safely.</div>
        </div>
    <?php else: ?>
        <div class="table-responsive">
            <table class="table table-hover align-middle hk-table mb-0">
                <thead>
                    <tr>
                        <th>Round</th>
                        <th>Match</th>
                        <th>Tournament / Group</th>
                        <th>Schedule (UTC)</th>
                        <th>Venue</th>
                        <th>Status</th>
                        <th class="text-end">Action</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($items as $m): ?>
                        <tr>
                            <td class="small fw-semibold"><?= $m['fixture_round'] !== null ? 'R' . (int) $m['fixture_round'] : '—' ?></td>
                            <td>
                                <a href="/matches/<?= e((string) $m['uuid']) ?>" class="fw-bold text-decoration-none" style="color: var(--hk-primary);">
                                    <?= e((string) ($m['title'] ?: ($m['team_a_short'] . ' vs ' . $m['team_b_short']))) ?>
                                </a>
                                <div class="small text-muted"><?= e((string) $m['team_a_name']) ?> vs <?= e((string) $m['team_b_name']) ?></div>
                            </td>
                            <td class="small">
                                <div><?= e((string) $m['tournament_name']) ?></div>
                                <div class="text-muted"><?= e((string) ($m['stage_name'] ?: '')) ?><?= !empty($m['group_name']) ? ' · ' . e((string) $m['group_name']) : '' ?></div>
                            </td>
                            <td class="small hk-mono"><?= !empty($m['scheduled_at_utc']) ? e(substr((string) $m['scheduled_at_utc'], 0, 16)) : 'TBD' ?></td>
                            <td class="small"><?= e((string) ($m['venue_name'] ?: 'TBD')) ?></td>
                            <td><span class="hk-status-pill <?= in_array((string) $m['status'], ['live', 'innings_break'], true) ? 'hk-status-live' : ((string) $m['status'] === 'completed' ? 'hk-status-completed' : 'hk-status-upcoming') ?>"><?= e($statuses[(string) $m['status']] ?? ucfirst((string) $m['status'])) ?></span></td>
                            <td class="text-end"><a href="/matches/<?= e((string) $m['uuid']) ?>" class="btn hk-btn-primary btn-sm">Open</a></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>
<script src="/assets/js/matches.js" defer></script>
