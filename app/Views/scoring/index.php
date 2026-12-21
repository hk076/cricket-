<?php
/**
 * Phase 8 — Live Scoring Console Directory
 * @var array<int, array<string, mixed>> $liveMatches
 * @var array<int, array<string, mixed>> $readyMatches
 * @var bool $canScore
 */
?>
<div class="d-flex flex-column flex-md-row align-items-md-center justify-content-between gap-2 mb-4">
    <div>
        <h1 class="h4 fw-bold mb-1" style="color: var(--hk-primary);">Live Scoring Console</h1>
        <p class="small text-muted mb-0">Select a match to open the mobile-first ball-by-ball scorer panel.</p>
    </div>
    <a href="/matches" class="btn btn-outline-secondary btn-sm">All Matches</a>
</div>

<section class="hk-card p-3 p-md-4 mb-4">
    <h2 class="h6 fw-bold mb-3" style="color: var(--hk-primary);">Live &amp; In-Progress Matches</h2>
    <?php if ($liveMatches === []): ?>
        <div class="small text-muted">No matches are currently live.</div>
    <?php else: ?>
        <div class="row g-3">
            <?php foreach ($liveMatches as $m): ?>
                <div class="col-12 col-md-6 col-xl-4">
                    <div class="border rounded-3 p-3 bg-white h-100 d-flex flex-column">
                        <div class="d-flex justify-content-between align-items-center mb-2">
                            <span class="hk-status-pill hk-status-live"><?= e(ucwords(str_replace('_', ' ', (string) $m['status']))) ?></span>
                            <span class="small text-muted"><?= (int) $m['overs_per_innings'] ?> ov</span>
                        </div>
                        <div class="fw-bold mb-1" style="color: var(--hk-primary);"><?= e((string) $m['team_a_name']) ?> vs <?= e((string) $m['team_b_name']) ?></div>
                        <div class="small text-muted mb-3"><?= e((string) $m['tournament_name']) ?></div>
                        <a href="/scoring/<?= e((string) $m['uuid']) ?>" class="btn hk-btn-accent btn-sm mt-auto"><?= $canScore ? 'Open Live Scorer' : 'View Live Board' ?></a>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</section>

<section class="hk-card p-3 p-md-4">
    <h2 class="h6 fw-bold mb-3" style="color: var(--hk-primary);">Ready / Scheduled Matches</h2>
    <?php if ($readyMatches === []): ?>
        <div class="small text-muted">No scheduled matches found. Schedule a match first.</div>
    <?php else: ?>
        <div class="table-responsive">
            <table class="table table-hover align-middle hk-table mb-0">
                <thead>
                    <tr><th>Match</th><th>Tournament</th><th>Schedule (UTC)</th><th>Status</th><th class="text-end">Action</th></tr>
                </thead>
                <tbody>
                    <?php foreach ($readyMatches as $m): ?>
                        <tr>
                            <td class="fw-semibold"><?= e((string) $m['team_a_name']) ?> vs <?= e((string) $m['team_b_name']) ?></td>
                            <td class="small"><?= e((string) $m['tournament_name']) ?></td>
                            <td class="small hk-mono"><?= !empty($m['scheduled_at_utc']) ? e(substr((string) $m['scheduled_at_utc'], 0, 16)) : 'TBD' ?></td>
                            <td><span class="hk-status-pill hk-status-upcoming"><?= e(ucfirst((string) $m['status'])) ?></span></td>
                            <td class="text-end text-nowrap">
                                <a href="/scoring/<?= e((string) $m['uuid']) ?>" class="btn hk-btn-primary btn-sm">Open Scorer</a>
                                <a href="/matches/<?= e((string) $m['uuid']) ?>" class="btn btn-outline-secondary btn-sm">Toss / XI</a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>
