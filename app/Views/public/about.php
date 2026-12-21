<?php
/**
 * Phase 10 — Public About Page
 * @var string $developer
 * @var string $founder
 * @var string $tagline
 */
?>
<section class="hk-pub-hero rounded-4 p-4 p-md-5 text-white mb-4">
    <div class="small text-uppercase fw-semibold hk-brand-accent mb-2"><?= e($tagline) ?></div>
    <h1 class="h2 fw-bold mb-2">About Cricket Tournament Management Platform</h1>
    <p class="mb-0 text-white-75">
        Designed and built by <strong><?= e($developer) ?></strong> (Founder: <?= e($founder) ?>) to power grassroots, club, district, and multi-organizer cricket tournaments with professional live scoring and transparent statistics.
    </p>
</section>

<div class="row g-4">
    <div class="col-12 col-md-4">
        <div class="hk-card p-4 h-100">
            <h2 class="h6 fw-bold mb-2" style="color: var(--hk-primary);">Ball-by-Ball Accuracy</h2>
            <p class="small text-muted mb-0">Every public score, batting average, bowling economy, partnership, and points table row is computed directly from verified ball-by-ball records.</p>
        </div>
    </div>
    <div class="col-12 col-md-4">
        <div class="hk-card p-4 h-100">
            <h2 class="h6 fw-bold mb-2" style="color: var(--hk-primary);">Multi-Tenant Security</h2>
            <p class="small text-muted mb-0">Each tournament organizer operates inside an isolated workspace. Private tournaments, drafts, and organizer contact details are never exposed publicly.</p>
        </div>
    </div>
    <div class="col-12 col-md-4">
        <div class="hk-card p-4 h-100">
            <h2 class="h6 fw-bold mb-2" style="color: var(--hk-primary);">Built for Local &amp; Pro Cricket</h2>
            <p class="small text-muted mb-0">Supports League, Knockout, Group + Knockout, IPL-style playoffs, custom overs, Super Overs, and configurable points/NRR rules.</p>
        </div>
    </div>
</div>
