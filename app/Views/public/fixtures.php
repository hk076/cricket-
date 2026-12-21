<?php
/**
 * Phase 10 — Public Tournament Fixtures Page
 * @var array<string, mixed> $tournament
 * @var array<int, array<string, mixed>> $matches
 */
$tUuid = (string) $tournament['uuid'];
?>
<div class="d-flex flex-column flex-md-row align-items-md-center justify-content-between gap-2 mb-4">
    <div>
        <div class="small text-muted mb-1"><a href="/series/<?= e($tUuid) ?>" class="text-decoration-none">&larr; <?= e((string) $tournament['name']) ?></a></div>
        <h1 class="h3 fw-bold mb-0" style="color: var(--hk-primary);">Fixtures &amp; Results</h1>
    </div>
    <div class="d-flex gap-2">
        <a href="/series/<?= e($tUuid) ?>/points-table" class="btn hk-btn-secondary btn-sm">Points Table</a>
    </div>
</div>

<?php if ($matches === []): ?>
    <div class="hk-card hk-empty-state">
        <h2 class="h6 fw-bold">No fixtures published yet</h2>
        <p class="small text-muted mb-0">Check back later once the organizer publishes match schedules.</p>
    </div>
<?php else: ?>
    <div class="hk-card overflow-hidden">
        <div class="table-responsive">
            <table class="table table-hover hk-table mb-0 align-middle">
                <thead>
                    <tr>
                        <th>#</th>
                        <th>Match</th>
                        <th>Schedule</th>
                        <th>Venue</th>
                        <th>Status / Result</th>
                        <th class="text-end">View</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($matches as $m): ?>
                        <tr>
                            <td class="small text-muted"><?= $m['match_number'] !== null ? (int) $m['match_number'] : '—' ?></td>
                            <td>
                                <div class="fw-semibold small" style="color: var(--hk-primary);">
                                    <?= e((string) $m['team_a_name']) ?> <span class="hk-brand-accent">vs</span> <?= e((string) $m['team_b_name']) ?>
                                </div>
                                <?php if (!empty($m['stage_name']) || !empty($m['group_name'])): ?>
                                    <div class="small text-muted"><?= e(trim(($m['stage_name'] ?? '') . ' ' . ($m['group_name'] ?? ''))) ?></div>
                                <?php endif; ?>
                            </td>
                            <td class="small text-muted"><?= !empty($m['scheduled_at_utc']) ? e(substr((string) $m['scheduled_at_utc'], 0, 16) . ' UTC') : 'TBA' ?></td>
                            <td class="small text-muted"><?= e((string) ($m['venue_name'] ?: '—')) ?></td>
                            <td class="small">
                                <span class="hk-status-pill <?= in_array((string) $m['status'], ['live', 'innings_break', 'super_over'], true) ? 'hk-status-live' : ((string) $m['status'] === 'completed' ? 'hk-status-completed' : 'hk-status-other') ?>">
                                    <?= e(ucwords(str_replace('_', ' ', (string) $m['status']))) ?>
                                </span>
                                <?php if (!empty($m['result_summary'])): ?>
                                    <div class="text-success mt-1"><?= e((string) $m['result_summary']) ?></div>
                                <?php endif; ?>
                            </td>
                            <td class="text-end text-nowrap">
                                <a href="/match/<?= e((string) $m['uuid']) ?>" class="btn btn-outline-primary btn-sm">Match</a>
                                <a href="/match/<?= e((string) $m['uuid']) ?>/scorecard" class="btn btn-outline-secondary btn-sm">Card</a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
<?php endif; ?>
