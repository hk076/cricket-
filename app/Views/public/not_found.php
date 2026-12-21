<?php
/**
 * Phase 10 — Public 404 Not Found View
 * @var string $message
 */
?>
<div class="hk-card hk-empty-state py-5">
    <div class="display-5 fw-bold hk-brand-accent mb-2">404</div>
    <h1 class="h5 fw-bold mb-2" style="color: var(--hk-primary);">Content Not Available</h1>
    <p class="small text-muted mb-4"><?= e($message ?? 'The requested page could not be found or is private.') ?></p>
    <div class="d-flex justify-content-center gap-2">
        <a href="/" class="btn hk-btn-primary btn-sm px-4">Back to Home</a>
        <a href="/series" class="btn btn-outline-secondary btn-sm px-4">Browse Tournaments</a>
    </div>
</div>
