<?php
/**
 * Phase 7 — Matches Listing View
 * @var array<int, array<string, mixed>> $items
 * @var int $total
 * @var int $page
 * @var int $totalPages
 * @var array<string, string> $filters
 * @var array<string, string> $statuses
 * @var array<int, array<string, mixed>> $tournaments
 * @var array<int, array<string, mixed>> $venues
 * @var bool $canManage
 */
$statusPillClass = static function (string $st): string {
    return match ($st) {
        'live', 'innings_break', 'super_over' => 'hk-status-live',
        'scheduled', 'toss'                   => 'hk-status-upcoming',
        'completed'                           => 'hk-status-completed',
        default                               => 'hk-status-other',
    };
};
?>
<div class="d-flex flex-column flex-md-row align-items-md-center justify-content-between gap-2 mb-4">
    <div>
        <h1 class="h4 fw-bold mb-1" style="color: var(--hk-primary);">Matches</h1>
        <p class="small text-muted mb-0">Schedule, configure toss &amp; Playing XI, assign officials, and manage status (<?= (int) $total ?> total).</p>
    </div>
    <div class="d-flex flex-wrap gap-2">
        <a href="/fixtures/calendar" class="btn btn-outline-secondary btn-sm">Calendar View</a>
        <a href="/fixtures" class="btn btn-outline-secondary btn-sm">Fixture Generator</a>
        <?php if ($canManage): ?>
            <a href="/matches/create" class="btn hk-btn-accent btn-sm px-3">+ Create Match</a>
        <?php endif; ?>
    </div>
</div>

<section class="hk-card p-3 p-md-4">
    <form method="get" action="/matches" class="row g-2 mb-3">
        <div class="col-12 col-md-4 col-lg-3">
            <input type="search" name="search" value="<?= e($filters['search']) ?>" maxlength="80" class="form-control form-control-sm" placeholder="Search team, title, tournament, venue...">
        </div>
        <div class="col-6 col-md-3 col-lg-3">
            <select name="tournament" class="form-select form-select-sm">
                <option value="">All Tournaments</option>
                <?php foreach ($tournaments as $t): ?>
                    <option value="<?= e((string) $t['uuid']) ?>"<?= $filters['tournament'] === (string) $t['uuid'] ? ' selected' : '' ?>><?= e((string) $t['name']) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-6 col-md-3 col-lg-2">
            <select name="venue" class="form-select form-select-sm">
                <option value="">All Venues</option>
                <?php foreach ($venues as $v): ?>
                    <option value="<?= e((string) $v['uuid']) ?>"<?= $filters['venue'] === (string) $v['uuid'] ? ' selected' : '' ?>><?= e((string) $v['name']) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-6 col-md-2 col-lg-2">
            <select name="status" class="form-select form-select-sm">
                <option value="all"<?= $filters['status'] === 'all' ? ' selected' : '' ?>>All Statuses</option>
                <?php foreach ($statuses as $k => $lbl): ?>
                    <option value="<?= e($k) ?>"<?= $filters['status'] === $k ? ' selected' : '' ?>><?= e($lbl) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-6 col-lg-2 d-flex gap-2">
            <button type="submit" class="btn hk-btn-primary btn-sm flex-grow-1">Filter</button>
            <a href="/matches" class="btn btn-outline-secondary btn-sm">Reset</a>
        </div>
    </form>

    <?php if ($items === []): ?>
        <div class="hk-empty-state">
            <div class="fw-semibold mb-1">No matches found</div>
            <div class="small mb-3">Create a match manually or auto-generate League / Knockout fixtures.</div>
            <?php if ($canManage): ?>
                <div class="d-flex justify-content-center gap-2 flex-wrap">
                    <a href="/matches/create" class="btn hk-btn-accent btn-sm px-3">Create Match</a>
                    <a href="/fixtures" class="btn hk-btn-primary btn-sm px-3">Generate Fixtures</a>
                </div>
            <?php endif; ?>
        </div>
    <?php else: ?>
        <div class="table-responsive">
            <table class="table table-hover align-middle hk-table mb-0">
                <thead>
                    <tr>
                        <th>#</th>
                        <th>Match</th>
                        <th>Tournament / Stage</th>
                        <th>Schedule (UTC)</th>
                        <th>Venue</th>
                        <th>Overs</th>
                        <th>Status</th>
                        <th class="text-end">Action</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($items as $m): ?>
                        <tr>
                            <td class="small fw-semibold text-muted"><?= $m['match_number'] !== null ? 'M' . (int) $m['match_number'] : '—' ?></td>
                            <td>
                                <a href="/matches/<?= e((string) $m['uuid']) ?>" class="fw-bold text-decoration-none" style="color: var(--hk-primary);">
                                    <?= e((string) $m['team_a_short']) ?> vs <?= e((string) $m['team_b_short']) ?>
                                </a>
                                <div class="small text-muted"><?= e((string) $m['team_a_name']) ?> vs <?= e((string) $m['team_b_name']) ?></div>
                            </td>
                            <td class="small">
                                <div class="fw-semibold"><?= e((string) $m['tournament_name']) ?></div>
                                <div class="text-muted">
                                    <?= e((string) ($m['stage_name'] ?: 'General')) ?>
                                    <?php if (!empty($m['group_name'])): ?>&middot; <?= e((string) $m['group_name']) ?><?php endif; ?>
                                </div>
                            </td>
                            <td class="small hk-mono"><?= !empty($m['scheduled_at_utc']) ? e(substr((string) $m['scheduled_at_utc'], 0, 16)) : 'TBD' ?></td>
                            <td class="small"><?= e((string) ($m['venue_name'] ?: 'TBD')) ?></td>
                            <td class="small"><?= (int) $m['overs_per_innings'] ?> ov</td>
                            <td>
                                <span class="hk-status-pill <?= $statusPillClass((string) $m['status']) ?>">
                                    <?= e($statuses[(string) $m['status']] ?? ucwords(str_replace('_', ' ', (string) $m['status']))) ?>
                                </span>
                            </td>
                            <td class="text-end text-nowrap">
                                <a href="/matches/<?= e((string) $m['uuid']) ?>" class="btn hk-btn-primary btn-sm">Setup</a>
                                <?php if ($canManage): ?>
                                    <a href="/matches/<?= e((string) $m['uuid']) ?>/edit" class="btn btn-outline-secondary btn-sm">Edit</a>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <?php if ($totalPages > 1): ?>
            <nav class="mt-3" aria-label="Matches pagination">
                <ul class="pagination pagination-sm justify-content-end mb-0">
                    <?php $bq = array_filter($filters, static fn (string $v): bool => $v !== '' && $v !== 'all'); ?>
                    <li class="page-item<?= $page <= 1 ? ' disabled' : '' ?>"><a class="page-link" href="/matches?<?= e(http_build_query($bq + ['page' => max(1, $page - 1)])) ?>">Prev</a></li>
                    <?php for ($p = max(1, $page - 2); $p <= min($totalPages, $page + 2); $p++): ?>
                        <li class="page-item<?= $p === $page ? ' active' : '' ?>"><a class="page-link" href="/matches?<?= e(http_build_query($bq + ['page' => $p])) ?>"><?= $p ?></a></li>
                    <?php endfor; ?>
                    <li class="page-item<?= $page >= $totalPages ? ' disabled' : '' ?>"><a class="page-link" href="/matches?<?= e(http_build_query($bq + ['page' => min($totalPages, $page + 1)])) ?>">Next</a></li>
                </ul>
            </nav>
        <?php endif; ?>
    <?php endif; ?>
</section>
