<?php
/**
 * Reusable KPI Stat Card Partial
 * @var string $statKey
 * @var string $statLabel
 * @var int    $statValue
 * @var string $statSub
 * @var string $statVariant  ('default'|'accent'|'live')
 */
$variant = (string) ($statVariant ?? 'default');
$variantClass = match ($variant) {
    'accent' => ' hk-stat-card-accent',
    'live'   => ' hk-stat-card-live',
    default  => '',
};
?>
<div class="col-6 col-md-4 col-xl-2">
    <div class="hk-stat-card<?= $variantClass ?>">
        <div class="hk-stat-label"><?= e((string) ($statLabel ?? '')) ?></div>
        <div class="hk-stat-value" data-stat-key="<?= e((string) ($statKey ?? '')) ?>"><?= number_format((int) ($statValue ?? 0)) ?></div>
        <?php if (!empty($statSub)): ?>
            <div class="hk-stat-sub"><?= e((string) $statSub) ?></div>
        <?php endif; ?>
    </div>
</div>
