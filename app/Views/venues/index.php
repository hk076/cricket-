<?php
/**
 * Phase 7 — Venues Directory View
 * @var array<int, array<string, mixed>> $items
 * @var int $total
 * @var int $page
 * @var int $totalPages
 * @var string $search
 * @var string $status
 * @var array<string, string> $statuses
 * @var bool $canManage
 */
$csrfToken = \App\Core\Session::csrfToken();
?>
<div class="d-flex flex-column flex-md-row align-items-md-center justify-content-between gap-2 mb-4">
    <div>
        <h1 class="h4 fw-bold mb-1" style="color: var(--hk-primary);">Venues</h1>
        <p class="small text-muted mb-0">Manage cricket grounds and pitch details for match scheduling (<?= (int) $total ?> total).</p>
    </div>
    <?php if ($canManage): ?>
        <a href="/venues/create" class="btn hk-btn-accent btn-sm px-3">+ Add Venue</a>
    <?php endif; ?>
</div>

<section class="hk-card p-3 p-md-4">
    <form method="get" action="/venues" class="row g-2 mb-3">
        <div class="col-12 col-md-6 col-lg-5">
            <input type="search" name="search" value="<?= e($search) ?>" maxlength="80" class="form-control form-control-sm" placeholder="Search venue name, city, or state...">
        </div>
        <div class="col-7 col-md-3 col-lg-3">
            <select name="status" class="form-select form-select-sm">
                <option value="all"<?= $status === 'all' ? ' selected' : '' ?>>All Statuses</option>
                <?php foreach ($statuses as $k => $lbl): ?>
                    <option value="<?= e($k) ?>"<?= $status === $k ? ' selected' : '' ?>><?= e($lbl) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-5 col-md-3 col-lg-4 d-flex gap-2">
            <button type="submit" class="btn hk-btn-primary btn-sm px-3">Filter</button>
            <a href="/venues" class="btn btn-outline-secondary btn-sm">Reset</a>
        </div>
    </form>

    <?php if ($items === []): ?>
        <div class="hk-empty-state">
            <div class="fw-semibold mb-1">No venues configured</div>
            <div class="small mb-3">Add your cricket grounds so organizers can schedule matches accurately.</div>
            <?php if ($canManage): ?>
                <a href="/venues/create" class="btn hk-btn-accent btn-sm px-3">Add Venue</a>
            <?php endif; ?>
        </div>
    <?php else: ?>
        <div class="table-responsive">
            <table class="table table-hover align-middle hk-table mb-0">
                <thead>
                    <tr>
                        <th>Venue Name</th>
                        <th>Location</th>
                        <th>Pitch Type</th>
                        <th>Capacity</th>
                        <th>Matches</th>
                        <th>Status</th>
                        <?php if ($canManage): ?><th class="text-end">Actions</th><?php endif; ?>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($items as $v): ?>
                        <tr>
                            <td>
                                <div class="fw-semibold" style="color: var(--hk-primary);"><?= e((string) $v['name']) ?></div>
                                <?php if (!empty($v['address'])): ?>
                                    <div class="small text-muted text-truncate" style="max-width: 240px;"><?= e((string) $v['address']) ?></div>
                                <?php endif; ?>
                            </td>
                            <td class="small"><?= e(trim(($v['city'] ?? '') . (!empty($v['city']) && !empty($v['state']) ? ', ' : '') . ($v['state'] ?? '')) ?: '—') ?></td>
                            <td class="small"><?= e((string) ($v['pitch_type'] ?: '—')) ?></td>
                            <td class="small"><?= $v['capacity'] !== null ? e(number_format((int) $v['capacity'])) : '—' ?></td>
                            <td class="small fw-semibold"><?= (int) $v['matches_count'] ?></td>
                            <td>
                                <span class="hk-status-pill <?= $v['status'] === 'active' ? 'hk-status-completed' : 'hk-status-other' ?>">
                                    <?= e(ucfirst((string) $v['status'])) ?>
                                </span>
                            </td>
                            <?php if ($canManage): ?>
                                <td class="text-end text-nowrap">
                                    <a href="/venues/<?= e((string) $v['uuid']) ?>/edit" class="btn btn-outline-secondary btn-sm">Edit</a>
                                    <form method="post" action="/venues/<?= e((string) $v['uuid']) ?>/delete" class="d-inline">
                                        <input type="hidden" name="_csrf_token" value="<?= e($csrfToken) ?>">
                                        <button type="submit" class="btn btn-outline-danger btn-sm"><?= (int) $v['matches_count'] > 0 ? 'Archive' : 'Delete' ?></button>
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
