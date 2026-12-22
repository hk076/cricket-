<?php
/**
 * @var array<string, int> $counts
 * @var array<int, array<string, mixed>> $audit
 * @var array<string, array<string, mixed>> $entities
 */
?>
<div class="mb-3">
    <h1 class="h4 fw-bold mb-1">Super Admin Console <small class="text-muted fw-normal">/ सुपर एडमिन</small></h1>
    <p class="text-muted small mb-0">Everything across all organizations. Changes and deletes are written to the audit log.</p>
</div>

<div class="row g-2 g-md-3 mb-4">
    <?php foreach ($entities as $key => $cfg): ?>
        <div class="col-6 col-md-4 col-lg-3">
            <a href="/platform/admin/<?= e($key) ?>" class="hk-sa-stat text-decoration-none">
                <span class="hk-sa-stat-num"><?= e((string) ($counts[$key] ?? 0)) ?></span>
                <span class="hk-sa-stat-label"><?= e((string) $cfg['label']) ?> <small><?= e((string) ($cfg['label_hi'] ?? '')) ?></small></span>
            </a>
        </div>
    <?php endforeach; ?>
    <div class="col-6 col-md-4 col-lg-3">
        <div class="hk-sa-stat">
            <span class="hk-sa-stat-num text-danger"><?= e((string) ($counts['live_matches'] ?? 0)) ?></span>
            <span class="hk-sa-stat-label">Live matches now</span>
        </div>
    </div>
    <div class="col-6 col-md-4 col-lg-3">
        <div class="hk-sa-stat">
            <span class="hk-sa-stat-num"><?= e((string) ($counts['suspended_users'] ?? 0)) ?></span>
            <span class="hk-sa-stat-label">Suspended users</span>
        </div>
    </div>
</div>

<div class="hk-card p-3 p-md-4">
    <div class="d-flex justify-content-between align-items-center mb-2">
        <h2 class="h6 fw-bold mb-0">Recent activity</h2>
        <a href="/platform/admin/audit" class="small">Full audit log &rarr;</a>
    </div>
    <?php require __DIR__ . '/_audit_table.php'; ?>
</div>
