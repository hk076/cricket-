<?php
/**
 * Upcoming Module Shell View — honest placeholder backed by real tenant DB count.
 * @var bool $notFound
 * @var bool $forbidden
 * @var array<string, mixed>|null $module
 */
?>
<div class="hk-card p-4 p-md-5">
    <?php if (!empty($notFound)): ?>
        <div class="small text-uppercase fw-semibold text-muted mb-2">404 &middot; Not Found</div>
        <h1 class="h4 fw-bold mb-2">Module not found</h1>
        <p class="text-muted mb-4">The requested dashboard module does not exist.</p>
        <a href="/dashboard" class="btn hk-btn-primary btn-sm px-3">Back to Dashboard</a>
    <?php elseif (!empty($forbidden)): ?>
        <div class="small text-uppercase fw-semibold text-danger mb-2">403 &middot; Access Restricted</div>
        <h1 class="h4 fw-bold mb-2">Permission required</h1>
        <p class="text-muted mb-4">Your current role in this organization does not have access to <?= e((string) ($module['title'] ?? 'this module')) ?>.</p>
        <a href="/dashboard" class="btn hk-btn-primary btn-sm px-3">Back to Dashboard</a>
    <?php else: ?>
        <div class="d-flex flex-column flex-md-row align-items-md-center justify-content-between gap-3 mb-4">
            <div>
                <span class="hk-status-pill hk-status-upcoming mb-2"><?= e((string) ($module['phase'] ?? 'Upcoming Phase')) ?></span>
                <h1 class="h3 fw-bold mb-1"><?= e((string) ($module['title'] ?? 'Module')) ?></h1>
                <p class="text-muted mb-0"><?= e((string) ($module['description'] ?? '')) ?></p>
            </div>
            <div class="hk-stat-card hk-stat-card-accent text-center px-4" style="min-width: 170px;">
                <div class="hk-stat-label">Current Records</div>
                <div class="hk-stat-value"><?= number_format((int) ($module['record_count'] ?? 0)) ?></div>
                <div class="hk-stat-sub">Live DB count</div>
            </div>
        </div>
        <div class="alert alert-light border small mb-4">
            This management workflow is scheduled for a dedicated upcoming development phase. Your organization's current live database count is shown above with zero placeholder or mock data.
        </div>
        <a href="/dashboard" class="btn hk-btn-primary btn-sm px-3">Back to Dashboard</a>
    <?php endif; ?>
</div>
