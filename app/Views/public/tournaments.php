<?php
/**
 * Phase 10 — Public Tournament Listing
 * @var string $search
 * @var string $statusFilter
 * @var array<int, array<string, mixed>> $tournaments
 */
?>
<div class="d-flex flex-column flex-md-row align-items-md-center justify-content-between gap-3 mb-4">
    <div>
        <h1 class="h3 fw-bold mb-1" style="color: var(--hk-primary);">Public Tournaments</h1>
        <p class="small text-muted mb-0">Explore active leagues, knockout cups, and completed public championships.</p>
    </div>
    <form method="get" action="/series" class="d-flex flex-wrap gap-2">
        <input type="search" name="q" value="<?= e($search) ?>" class="form-control form-control-sm" placeholder="Search tournament or organizer">
        <select name="status" class="form-select form-select-sm" style="width:auto;">
            <option value="">All Status</option>
            <option value="live" <?= $statusFilter === 'live' ? 'selected' : '' ?>>Live</option>
            <option value="registration" <?= $statusFilter === 'registration' ? 'selected' : '' ?>>Registration</option>
            <option value="completed" <?= $statusFilter === 'completed' ? 'selected' : '' ?>>Completed</option>
        </select>
        <button type="submit" class="btn hk-btn-secondary btn-sm px-3">Search</button>
    </form>
</div>

<?php if ($tournaments === []): ?>
    <div class="hk-card hk-empty-state">
        <h2 class="h6 fw-bold">No public tournaments found</h2>
        <p class="small text-muted mb-0">Only published public tournaments from active organizations are listed here.</p>
    </div>
<?php else: ?>
    <div class="row g-3">
        <?php foreach ($tournaments as $t): ?>
            <div class="col-12 col-md-6 col-lg-4">
                <a href="/series/<?= e((string) $t['uuid']) ?>" class="hk-card hk-pub-match-card d-block overflow-hidden text-decoration-none text-dark h-100">
                    <?php if (!empty($t['banner_path'])): ?>
                        <div class="hk-pub-banner-sm" style="background-image:url('<?= e((string) $t['banner_path']) ?>');"></div>
                    <?php else: ?>
                        <div class="hk-pub-banner-sm hk-pub-banner-default"></div>
                    <?php endif; ?>
                    <div class="p-3">
                        <div class="d-flex justify-content-between align-items-start gap-2 mb-1">
                            <h2 class="h6 fw-bold mb-0" style="color: var(--hk-primary);"><?= e((string) $t['name']) ?></h2>
                            <span class="hk-status-pill <?= (string) $t['status'] === 'live' ? 'hk-status-live' : 'hk-status-other' ?>">
                                <?= e(ucfirst((string) $t['status'])) ?>
                            </span>
                        </div>
                        <div class="small text-muted mb-2">
                            <?= e((string) $t['organization_name']) ?> &middot; <?= e(ucwords(str_replace('_', ' ', (string) $t['format']))) ?> &middot; <?= (int) $t['overs_per_innings'] ?> ov
                        </div>
                        <div class="d-flex flex-wrap gap-3 small text-muted mb-2">
                            <span><strong><?= (int) $t['teams_count'] ?></strong> Teams</span>
                            <span><strong><?= (int) $t['matches_count'] ?></strong> Matches</span>
                            <?php if (!empty($t['start_date'])): ?>
                                <span><?= e((string) $t['start_date']) ?></span>
                            <?php endif; ?>
                        </div>
                        <?php if (!empty($t['prize_summary'])): ?>
                            <div class="small fw-semibold hk-brand-accent">Prize: <?= e((string) $t['prize_summary']) ?></div>
                        <?php endif; ?>
                    </div>
                </a>
            </div>
        <?php endforeach; ?>
    </div>
<?php endif; ?>
