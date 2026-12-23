<?php
/**
 * Generic styled error page (rendered inside layouts/main by Response::errorPage()).
 * @var int    $statusCode
 * @var string $heading
 * @var string $message
 */
$statusCode = (int) ($statusCode ?? 500);
$isExpired  = $statusCode === 419;
$isAuth     = in_array($statusCode, [401, 403], true);
?>
<div class="hk-card hk-empty-state py-5 text-center">
    <div class="display-5 fw-bold hk-brand-accent mb-2"><?= e((string) $statusCode) ?></div>
    <h1 class="h5 fw-bold mb-2" style="color: var(--hk-primary);"><?= e($heading ?? 'Error') ?></h1>
    <p class="small text-muted mb-4"><?= e($message ?? 'Something went wrong.') ?></p>
    <div class="d-flex justify-content-center flex-wrap gap-2">
        <?php if ($isExpired): ?>
            <a href="javascript:history.back()" class="btn hk-btn-primary btn-sm px-4">Go Back &amp; Retry</a>
        <?php endif; ?>
        <a href="/" class="btn <?= $isExpired ? 'btn-outline-secondary' : 'hk-btn-primary' ?> btn-sm px-4">Back to Home</a>
        <?php if ($isAuth): ?>
            <a href="/dashboard" class="btn btn-outline-secondary btn-sm px-4">My Dashboard</a>
        <?php else: ?>
            <a href="/series" class="btn btn-outline-secondary btn-sm px-4">Browse Tournaments</a>
        <?php endif; ?>
    </div>
</div>
