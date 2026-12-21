<?php
/**
 * Phase 5 — Tournament List View
 * @var array<int, array<string, mixed>> $items
 * @var int $total
 * @var int $page
 * @var int $totalPages
 * @var string $search
 * @var string $status
 * @var string $format
 * @var bool $canManage
 * @var array<string, string> $statuses
 * @var array<string, string> $formats
 */
$statusClass = static function (string $st): string {
    return match ($st) {
        'live'         => 'hk-status-pill hk-status-live',
        'registration' => 'hk-status-pill hk-status-upcoming',
        'completed'    => 'hk-status-pill hk-status-completed',
        default        => 'hk-status-pill hk-status-other',
    };
};
?>

<div class="d-flex flex-column flex-md-row align-items-md-center justify-content-between gap-2 mb-4">
    <div>
        <h1 class="h4 fw-bold mb-1" style="color: var(--hk-primary);">Tournaments</h1>
        <p class="small text-muted mb-0">Manage your organization's cricket tournaments, stages, groups, and rules (<?= (int) $total ?> total).</p>
    </div>
    <?php if ($canManage): ?>
        <a href="/tournaments/create" class="btn hk-btn-accent btn-sm px-3">+ Create Tournament</a>
    <?php endif; ?>
</div>

<section class="hk-card p-3 p-md-4 mb-4">
    <form method="get" action="/tournaments" class="row g-2 mb-3">
        <div class="col-12 col-md-5 col-lg-4">
            <label for="tournSearch" class="visually-hidden">Search tournaments</label>
            <input type="search" id="tournSearch" name="search" value="<?= e($search) ?>" maxlength="80" class="form-control form-control-sm" placeholder="Search name, short name, or season...">
        </div>
        <div class="col-6 col-md-3 col-lg-3">
            <label for="tournStatus" class="visually-hidden">Filter status</label>
            <select id="tournStatus" name="status" class="form-select form-select-sm">
                <option value="all"<?= $status === 'all' ? ' selected' : '' ?>>All Statuses</option>
                <?php foreach ($statuses as $key => $label): ?>
                    <option value="<?= e($key) ?>"<?= $status === $key ? ' selected' : '' ?>><?= e($label) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-6 col-md-2 col-lg-3">
            <label for="tournFormat" class="visually-hidden">Filter format</label>
            <select id="tournFormat" name="format" class="form-select form-select-sm">
                <option value="all"<?= $format === 'all' ? ' selected' : '' ?>>All Formats</option>
                <?php foreach ($formats as $key => $label): ?>
                    <option value="<?= e($key) ?>"<?= $format === $key ? ' selected' : '' ?>><?= e($label) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-12 col-md-2 d-flex gap-2">
            <button type="submit" class="btn hk-btn-primary btn-sm px-3">Filter</button>
            <a href="/tournaments" class="btn btn-outline-secondary btn-sm">Reset</a>
        </div>
    </form>

    <?php if ($items === []): ?>
        <div class="hk-empty-state">
            <div class="fw-semibold mb-1">No tournaments found</div>
            <div class="small mb-3">Create your first tournament to configure overs, rules, stages, and groups.</div>
            <?php if ($canManage): ?>
                <a href="/tournaments/create" class="btn hk-btn-accent btn-sm px-3">Create Tournament</a>
            <?php endif; ?>
        </div>
    <?php else: ?>
        <div class="table-responsive">
            <table class="table table-hover align-middle hk-table mb-0">
                <thead>
                    <tr>
                        <th>Tournament</th>
                        <th>Format</th>
                        <th>Overs</th>
                        <th>Dates</th>
                        <th>Structure</th>
                        <th>Status</th>
                        <th class="text-end">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($items as $t): ?>
                        <tr>
                            <td>
                                <div class="d-flex align-items-center gap-2">
                                    <?php if (!empty($t['logo_path'])): ?>
                                        <img src="<?= e((string) $t['logo_path']) ?>" alt="<?= e((string) $t['name']) ?> logo" class="hk-tourn-thumb">
                                    <?php else: ?>
                                        <div class="hk-tourn-thumb-fallback"><?= e(strtoupper(mb_substr((string) ($t['short_name'] ?: $t['name']), 0, 2))) ?></div>
                                    <?php endif; ?>
                                    <div>
                                        <a href="/tournaments/<?= e((string) $t['uuid']) ?>" class="fw-semibold text-decoration-none" style="color: var(--hk-primary);">
                                            <?= e((string) $t['name']) ?>
                                        </a>
                                        <div class="small text-muted">
                                            <?= e((string) ($t['season_label'] ?: 'No season')) ?>
                                            &middot; <?= e(ucfirst((string) $t['visibility'])) ?>
                                        </div>
                                    </div>
                                </div>
                            </td>
                            <td class="small text-nowrap"><?= e((string) $t['format_label']) ?></td>
                            <td class="small text-nowrap"><?= (int) $t['overs_per_innings'] ?> ov</td>
                            <td class="small text-nowrap">
                                <?= e((string) ($t['start_date'] ?: 'TBD')) ?>
                                <?php if (!empty($t['end_date'])): ?>
                                    <span class="text-muted">to</span> <?= e((string) $t['end_date']) ?>
                                <?php endif; ?>
                            </td>
                            <td class="small text-muted text-nowrap">
                                <?= (int) $t['stages_count'] ?> stages &middot; <?= (int) $t['groups_count'] ?> groups &middot; <?= (int) $t['teams_count'] ?>/<?= (int) $t['max_teams'] ?> teams
                            </td>
                            <td>
                                <span class="<?= $statusClass((string) $t['status']) ?>"><?= e(ucfirst((string) $t['status'])) ?></span>
                            </td>
                            <td class="text-end text-nowrap">
                                <a href="/tournaments/<?= e((string) $t['uuid']) ?>" class="btn btn-outline-primary btn-sm">View</a>
                                <?php if ($canManage && $t['status'] !== 'archived'): ?>
                                    <a href="/tournaments/<?= e((string) $t['uuid']) ?>/edit" class="btn btn-outline-secondary btn-sm">Edit</a>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <?php if ($totalPages > 1): ?>
            <nav class="mt-3" aria-label="Tournament pagination">
                <ul class="pagination pagination-sm justify-content-end mb-0">
                    <?php
                        $bq = ['status' => $status, 'format' => $format];
                        if ($search !== '') $bq['search'] = $search;
                    ?>
                    <li class="page-item<?= $page <= 1 ? ' disabled' : '' ?>">
                        <a class="page-link" href="/tournaments?<?= e(http_build_query($bq + ['page' => max(1, $page - 1)])) ?>">Prev</a>
                    </li>
                    <?php for ($p = max(1, $page - 2); $p <= min($totalPages, $page + 2); $p++): ?>
                        <li class="page-item<?= $p === $page ? ' active' : '' ?>">
                            <a class="page-link" href="/tournaments?<?= e(http_build_query($bq + ['page' => $p])) ?>"><?= $p ?></a>
                        </li>
                    <?php endfor; ?>
                    <li class="page-item<?= $page >= $totalPages ? ' disabled' : '' ?>">
                        <a class="page-link" href="/tournaments?<?= e(http_build_query($bq + ['page' => min($totalPages, $page + 1)])) ?>">Next</a>
                    </li>
                </ul>
            </nav>
        <?php endif; ?>
    <?php endif; ?>
</section>
