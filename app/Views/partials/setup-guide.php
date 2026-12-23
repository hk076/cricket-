<?php
/**
 * Organizer guided setup card.
 * @var array{steps: array<int, array<string, mixed>>, next: ?array<string, mixed>, tournament: ?array<string, mixed>, done: int, total: int} $guide
 * @var bool $guideCompact  show only the next step + progress
 */
$g = $guide;
$compact = !empty($guideCompact);
$next = $g['next'];
$pct = $g['total'] > 0 ? (int) round($g['done'] * 100 / $g['total']) : 0;
?>
<section class="hk-card p-3 p-md-4 mb-4" aria-label="Tournament setup guide">
    <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-2">
        <div>
            <h2 class="h5 fw-bold mb-0">Tournament setup guide <small class="text-muted fw-normal">/ टूर्नामेंट गाइड</small></h2>
            <div class="small text-muted"><?= (int) $g['done'] ?> of <?= (int) $g['total'] ?> steps done<?= $g['tournament'] ? ' · ' . e((string) $g['tournament']['name']) : '' ?></div>
        </div>
        <?php if ($compact): ?>
            <a href="/dashboard/setup" class="btn btn-outline-primary hk-tap">See all steps / सभी स्टेप</a>
        <?php endif; ?>
    </div>
    <div class="progress mb-3" role="progressbar" aria-valuenow="<?= $pct ?>" aria-valuemin="0" aria-valuemax="100" style="height:10px;">
        <div class="progress-bar bg-success" style="width: <?= $pct ?>%"></div>
    </div>

    <?php if ($next): ?>
        <div class="hk-guide-next d-flex flex-column flex-md-row align-items-md-center justify-content-between gap-2 mb-3">
            <div>
                <div class="small fw-semibold text-uppercase" style="color:#B45309;">Next step <?= (int) $next['num'] ?> / अगला कदम</div>
                <div class="h6 fw-bold mb-1"><?= e((string) $next['en']) ?> — <?= e((string) $next['hi']) ?></div>
                <div class="small text-muted"><?= e((string) $next['hint']) ?></div>
            </div>
            <a href="<?= e((string) $next['href']) ?>" class="btn hk-btn-accent btn-lg hk-tap px-4 text-nowrap">Go / शुरू करें &rarr;</a>
        </div>
    <?php else: ?>
        <div class="alert alert-success mb-3">All steps done — your tournament is running. / सभी स्टेप पूरे हो गए! 🎉</div>
    <?php endif; ?>

    <?php if (!$compact): ?>
    <div class="hk-guide-steps">
        <?php foreach ($g['steps'] as $s): ?>
            <?php $isNext = $next && $next['key'] === $s['key']; ?>
            <a href="<?= e((string) $s['href']) ?>" class="hk-guide-step<?= $s['done'] ? ' is-done' : '' ?><?= $isNext ? ' is-next' : '' ?>">
                <span class="hk-guide-num"><?= $s['done'] ? '&#10003;' : (int) $s['num'] ?></span>
                <span class="min-w-0">
                    <span class="hk-guide-title"><?= e((string) $s['en']) ?><small><?= e((string) $s['hi']) ?></small></span>
                    <span class="hk-guide-status"><?= e((string) $s['status']) ?></span>
                </span>
            </a>
        <?php endforeach; ?>
    </div>
    <?php endif; ?>
</section>
