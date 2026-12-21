<?php
/**
 * Phase 6 — Player Registry List View
 * @var array<int, array<string, mixed>> $items
 * @var int $total
 * @var int $page
 * @var int $totalPages
 * @var string $search
 * @var string $role
 * @var string $status
 * @var array<string, string> $roles
 * @var array<string, string> $statuses
 * @var bool $canManage
 * @var string[] $csvErrors
 */
$csrf = \App\Core\Session::csrfToken();
?>

<div class="d-flex flex-column flex-md-row align-items-md-center justify-content-between gap-2 mb-4">
    <div>
        <h1 class="h4 fw-bold mb-1" style="color: var(--hk-primary);">Players</h1>
        <p class="small text-muted mb-0">Centralized, duplicate-protected player registry across your organization (<?= (int) $total ?> total).</p>
    </div>
    <?php if ($canManage): ?>
        <a href="/players/create" class="btn hk-btn-accent btn-sm px-3">+ Create Player</a>
    <?php endif; ?>
</div>

<?php if (!empty($csvErrors)): ?>
    <div class="alert alert-warning small">
        <strong>CSV Import Warnings:</strong>
        <ul class="mb-0 mt-1">
            <?php foreach ($csvErrors as $eLine): ?>
                <li><?= e((string) $eLine) ?></li>
            <?php endforeach; ?>
        </ul>
    </div>
<?php endif; ?>

<?php if ($canManage): ?>
    <section class="hk-card p-3 mb-4">
        <form method="post" action="/players/import-csv" enctype="multipart/form-data" class="row g-2 align-items-center">
            <input type="hidden" name="_csrf_token" value="<?= e($csrf) ?>">
            <div class="col-12 col-lg-5 small">
                <strong>Bulk CSV Import</strong>
                <span class="text-muted"> — Columns: <code>full_name, batting_style, bowling_style, player_role, phone, city, jersey_number</code></span>
            </div>
            <div class="col-8 col-lg-5">
                <input type="file" name="csv_file" accept=".csv,text/csv" required class="form-control form-control-sm">
            </div>
            <div class="col-4 col-lg-2">
                <button type="submit" class="btn hk-btn-primary btn-sm w-100">Import CSV</button>
            </div>
        </form>
    </section>
<?php endif; ?>

<section class="hk-card p-3 p-md-4">
    <form method="get" action="/players" class="row g-2 mb-3">
        <div class="col-12 col-md-5 col-lg-4">
            <label for="plSearch" class="visually-hidden">Search players</label>
            <input type="search" id="plSearch" name="search" value="<?= e($search) ?>" maxlength="80" class="form-control form-control-sm" placeholder="Search name, city, phone, or bowling style...">
        </div>
        <div class="col-6 col-md-3 col-lg-3">
            <select name="role" class="form-select form-select-sm" aria-label="Filter by role">
                <option value="all"<?= $role === 'all' ? ' selected' : '' ?>>All Roles</option>
                <?php foreach ($roles as $k => $lbl): ?>
                    <option value="<?= e($k) ?>"<?= $role === $k ? ' selected' : '' ?>><?= e($lbl) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-6 col-md-2 col-lg-3">
            <select name="status" class="form-select form-select-sm" aria-label="Filter by status">
                <option value="all"<?= $status === 'all' ? ' selected' : '' ?>>All Statuses</option>
                <?php foreach ($statuses as $k => $lbl): ?>
                    <option value="<?= e($k) ?>"<?= $status === $k ? ' selected' : '' ?>><?= e($lbl) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-12 col-md-2 d-flex gap-2">
            <button type="submit" class="btn hk-btn-primary btn-sm px-3">Filter</button>
            <a href="/players" class="btn btn-outline-secondary btn-sm">Reset</a>
        </div>
    </form>

    <?php if ($items === []): ?>
        <div class="hk-empty-state">
            <div class="fw-semibold mb-1">No players found</div>
            <div class="small mb-3">Add players individually or bulk import using a CSV file.</div>
            <?php if ($canManage): ?>
                <a href="/players/create" class="btn hk-btn-accent btn-sm px-3">Create Player</a>
            <?php endif; ?>
        </div>
    <?php else: ?>
        <div class="table-responsive">
            <table class="table table-hover align-middle hk-table mb-0">
                <thead>
                    <tr>
                        <th>Player</th>
                        <th>Role</th>
                        <th>Batting / Bowling</th>
                        <th>City</th>
                        <th>Phone</th>
                        <th>Teams</th>
                        <th class="text-end">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($items as $p): ?>
                        <tr>
                            <td>
                                <div class="d-flex align-items-center gap-2">
                                    <?php if (!empty($p['photo_path'])): ?>
                                        <img src="<?= e((string) $p['photo_path']) ?>" alt="<?= e((string) $p['full_name']) ?>" class="hk-tourn-thumb rounded-circle">
                                    <?php else: ?>
                                        <div class="hk-tourn-thumb-fallback rounded-circle"><?= e(strtoupper(mb_substr((string) $p['full_name'], 0, 2))) ?></div>
                                    <?php endif; ?>
                                    <div>
                                        <a href="/players/<?= e((string) $p['uuid']) ?>" class="fw-semibold text-decoration-none" style="color: var(--hk-primary);"><?= e((string) $p['full_name']) ?></a>
                                        <?php if ($p['jersey_number'] !== null): ?><div class="small text-muted">Jersey #<?= (int) $p['jersey_number'] ?></div><?php endif; ?>
                                    </div>
                                </div>
                            </td>
                            <td class="small"><?= e($roles[(string) $p['player_role']] ?? (string) $p['player_role']) ?></td>
                            <td class="small text-muted"><?= e(ucwords(str_replace('_', ' ', (string) $p['batting_style']))) ?><?= !empty($p['bowling_style']) ? ' / ' . e((string) $p['bowling_style']) : '' ?></td>
                            <td class="small"><?= e((string) ($p['city'] ?: '—')) ?></td>
                            <td class="small"><?= e((string) ($p['phone'] ?: '—')) ?></td>
                            <td class="small"><?= (int) $p['teams_count'] ?></td>
                            <td class="text-end text-nowrap">
                                <a href="/players/<?= e((string) $p['uuid']) ?>" class="btn btn-outline-primary btn-sm">Profile</a>
                                <?php if ($canManage): ?>
                                    <a href="/players/<?= e((string) $p['uuid']) ?>/edit" class="btn btn-outline-secondary btn-sm">Edit</a>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <?php if ($totalPages > 1): ?>
            <nav class="mt-3" aria-label="Players pagination">
                <ul class="pagination pagination-sm justify-content-end mb-0">
                    <?php
                        $bq = ['role' => $role, 'status' => $status];
                        if ($search !== '') $bq['search'] = $search;
                    ?>
                    <li class="page-item<?= $page <= 1 ? ' disabled' : '' ?>"><a class="page-link" href="/players?<?= e(http_build_query($bq + ['page' => max(1, $page - 1)])) ?>">Prev</a></li>
                    <?php for ($i = max(1, $page - 2); $i <= min($totalPages, $page + 2); $i++): ?>
                        <li class="page-item<?= $i === $page ? ' active' : '' ?>"><a class="page-link" href="/players?<?= e(http_build_query($bq + ['page' => $i])) ?>"><?= $i ?></a></li>
                    <?php endfor; ?>
                    <li class="page-item<?= $page >= $totalPages ? ' disabled' : '' ?>"><a class="page-link" href="/players?<?= e(http_build_query($bq + ['page' => min($totalPages, $page + 1)])) ?>">Next</a></li>
                </ul>
            </nav>
        <?php endif; ?>
    <?php endif; ?>
</section>
