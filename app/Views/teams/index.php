<?php
/**
 * Phase 6 — Teams Directory View
 * @var array<int, array<string, mixed>> $items
 * @var int $total
 * @var int $page
 * @var int $totalPages
 * @var string $search
 * @var string $status
 * @var array<string, string> $statuses
 * @var bool $canManage
 */
?>

<div class="d-flex flex-column flex-md-row align-items-md-center justify-content-between gap-2 mb-4">
    <div>
        <h1 class="h4 fw-bold mb-1" style="color: var(--hk-primary);">Teams</h1>
        <p class="small text-muted mb-0">Manage club teams, logos, squads, leadership, and tournament registrations (<?= (int) $total ?> total).</p>
    </div>
    <?php if ($canManage): ?>
        <a href="/teams/create" class="btn hk-btn-accent btn-sm px-3">+ Create Team</a>
    <?php endif; ?>
</div>

<section class="hk-card p-3 p-md-4 mb-4">
    <form method="get" action="/teams" class="row g-2 mb-3">
        <div class="col-12 col-md-6 col-lg-5">
            <label for="teamSearch" class="visually-hidden">Search teams</label>
            <input type="search" id="teamSearch" name="search" value="<?= e($search) ?>" maxlength="80" class="form-control form-control-sm" placeholder="Search team name, short name, city, or manager...">
        </div>
        <div class="col-7 col-md-3 col-lg-3">
            <label for="teamStatus" class="visually-hidden">Filter status</label>
            <select id="teamStatus" name="status" class="form-select form-select-sm">
                <option value="all"<?= $status === 'all' ? ' selected' : '' ?>>All Statuses</option>
                <?php foreach ($statuses as $k => $lbl): ?>
                    <option value="<?= e($k) ?>"<?= $status === $k ? ' selected' : '' ?>><?= e($lbl) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-5 col-md-3 col-lg-4 d-flex gap-2">
            <button type="submit" class="btn hk-btn-primary btn-sm px-3">Filter</button>
            <a href="/teams" class="btn btn-outline-secondary btn-sm">Reset</a>
        </div>
    </form>

    <?php if ($items === []): ?>
        <div class="hk-empty-state">
            <div class="fw-semibold mb-1">No teams found</div>
            <div class="small mb-3">Create teams to build squads and register them into tournaments.</div>
            <?php if ($canManage): ?>
                <a href="/teams/create" class="btn hk-btn-accent btn-sm px-3">Create Team</a>
            <?php endif; ?>
        </div>
    <?php else: ?>
        <div class="row g-3">
            <?php foreach ($items as $tm): ?>
                <div class="col-12 col-md-6 col-xl-4">
                    <div class="border rounded-3 p-3 h-100 bg-white d-flex flex-column">
                        <div class="d-flex align-items-center gap-3 mb-2">
                            <?php if (!empty($tm['logo_path'])): ?>
                                <img src="<?= e((string) $tm['logo_path']) ?>" alt="<?= e((string) $tm['name']) ?> logo" class="hk-tourn-thumb">
                            <?php else: ?>
                                <div class="hk-tourn-thumb-fallback" style="background-color: <?= e((string) ($tm['primary_color'] ?: '#0B1F4D')) ?>;">
                                    <?= e(strtoupper(mb_substr((string) $tm['short_name'], 0, 3))) ?>
                                </div>
                            <?php endif; ?>
                            <div class="min-w-0 flex-grow-1">
                                <a href="/teams/<?= e((string) $tm['uuid']) ?>" class="fw-bold text-decoration-none d-block text-truncate" style="color: var(--hk-primary);">
                                    <?= e((string) $tm['name']) ?>
                                </a>
                                <div class="small text-muted">
                                    <?= e((string) $tm['short_name']) ?>
                                    <?php if (!empty($tm['city'])): ?>&middot; <?= e((string) $tm['city']) ?><?php endif; ?>
                                </div>
                            </div>
                            <span class="hk-status-pill <?= $tm['status'] === 'active' ? 'hk-status-completed' : 'hk-status-other' ?>">
                                <?= e(ucfirst((string) $tm['status'])) ?>
                            </span>
                        </div>
                        <div class="small text-muted mb-3">
                            <div>Manager: <strong><?= e((string) ($tm['manager_name'] ?: '—')) ?></strong></div>
                            <div>C: <strong><?= e((string) ($tm['captain_name'] ?: 'Unassigned')) ?></strong> &middot; VC: <strong><?= e((string) ($tm['vice_captain_name'] ?: 'Unassigned')) ?></strong></div>
                            <div><?= (int) $tm['squad_count'] ?> active players &middot; <?= (int) $tm['tournaments_count'] ?> tournaments</div>
                        </div>
                        <div class="mt-auto d-flex gap-2">
                            <a href="/teams/<?= e((string) $tm['uuid']) ?>" class="btn hk-btn-primary btn-sm flex-grow-1">Manage Squad</a>
                            <?php if ($canManage): ?>
                                <a href="/teams/<?= e((string) $tm['uuid']) ?>/edit" class="btn btn-outline-secondary btn-sm">Edit</a>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>

        <?php if ($totalPages > 1): ?>
            <nav class="mt-3" aria-label="Teams pagination">
                <ul class="pagination pagination-sm justify-content-end mb-0">
                    <?php
                        $bq = ['status' => $status];
                        if ($search !== '') $bq['search'] = $search;
                    ?>
                    <li class="page-item<?= $page <= 1 ? ' disabled' : '' ?>"><a class="page-link" href="/teams?<?= e(http_build_query($bq + ['page' => max(1, $page - 1)])) ?>">Prev</a></li>
                    <?php for ($p = max(1, $page - 2); $p <= min($totalPages, $page + 2); $p++): ?>
                        <li class="page-item<?= $p === $page ? ' active' : '' ?>"><a class="page-link" href="/teams?<?= e(http_build_query($bq + ['page' => $p])) ?>"><?= $p ?></a></li>
                    <?php endfor; ?>
                    <li class="page-item<?= $page >= $totalPages ? ' disabled' : '' ?>"><a class="page-link" href="/teams?<?= e(http_build_query($bq + ['page' => min($totalPages, $page + 1)])) ?>">Next</a></li>
                </ul>
            </nav>
        <?php endif; ?>
    <?php endif; ?>
</section>
