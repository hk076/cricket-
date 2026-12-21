<?php
/**
 * Reusable Flash Alert Partial
 * Reads optional $flash = ['type' => 'success|danger|warning|info', 'message' => '...']
 */
if (isset($flash) && is_array($flash) && !empty($flash['message'])) {
    $allowedTypes = ['primary', 'secondary', 'success', 'danger', 'warning', 'info'];
    $type = in_array($flash['type'] ?? 'info', $allowedTypes, true) ? (string) $flash['type'] : 'info';
    ?>
    <div class="alert alert-<?= e($type) ?> alert-dismissible fade show mb-4" role="alert">
        <?= e((string) $flash['message']) ?>
        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
    </div>
    <?php
}
