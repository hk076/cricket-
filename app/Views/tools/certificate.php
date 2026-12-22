<?php
/**
 * Phase 15 — Printable QR-Verified Award & Winner Certificate
 * @var string $recipient
 * @var string $award
 * @var string $tournament
 * @var string $team
 * @var string $metric
 * @var string $date
 * @var string $developer
 * @var string $qrSvg
 * @var string $verifyUrl
 */
?>
<div class="hk-no-print mb-4">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
        <div>
            <div class="small text-uppercase fw-bold hk-brand-accent">Print-Ready A4 &middot; QR Verified</div>
            <h1 class="h4 fw-bold mb-0" style="color: var(--hk-primary);">Award &amp; Winner Certificate Generator</h1>
        </div>
        <button type="button" class="btn hk-btn-accent px-4" onclick="window.print();">Print / Save PDF</button>
    </div>

    <form method="get" action="/certificate" class="hk-card p-3">
        <div class="row g-2">
            <div class="col-12 col-md-3"><input type="text" name="recipient" class="form-control form-control-sm" value="<?= e($recipient) ?>" placeholder="Player / Team Name"></div>
            <div class="col-6 col-md-2">
                <select name="award" class="form-select form-select-sm">
                    <?php foreach (['Champion Winner', 'Runner-Up', 'Man of the Match', 'Player of the Tournament', 'Orange Cap (Most Runs)', 'Purple Cap (Most Wickets)', 'Emerging Player', 'Best Fielder'] as $opt): ?>
                        <option value="<?= e($opt) ?>" <?= $award === $opt ? 'selected' : '' ?>><?= e($opt) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-6 col-md-3"><input type="text" name="tournament" class="form-control form-control-sm" value="<?= e($tournament) ?>" placeholder="Tournament Name"></div>
            <div class="col-6 col-md-2"><input type="text" name="team" class="form-control form-control-sm" value="<?= e($team) ?>" placeholder="Team (optional)"></div>
            <div class="col-6 col-md-1"><input type="text" name="metric" class="form-control form-control-sm" value="<?= e($metric) ?>" placeholder="Stats"></div>
            <div class="col-12 col-md-1"><button type="submit" class="btn hk-btn-primary btn-sm w-100">Update</button></div>
        </div>
    </form>
</div>

<div class="hk-cert-sheet text-center">
    <div class="hk-cert-inner">
        <div class="small text-uppercase fw-bold mb-2" style="color:#b45309;letter-spacing:0.18em;">Official Cricket Honor &middot; <?= e($developer) ?></div>
        <h2 class="hk-cert-title display-5 fw-bold mb-2">CERTIFICATE OF EXCELLENCE</h2>
        <div class="text-muted mb-3">This certificate is proudly presented to</div>

        <div class="my-3">
            <div class="hk-cert-name"><?= e($recipient) ?></div>
        </div>

        <?php if ($team !== ''): ?>
            <div class="fw-semibold text-secondary mb-2">Representing <?= e($team) ?></div>
        <?php endif; ?>

        <p class="fs-5 mt-3 mb-2" style="color:#1e293b;">
            for outstanding achievement as <strong style="color:#b45309;"><?= e($award) ?></strong>
        </p>
        <p class="mb-3 fw-semibold" style="color:#0b1f4d;">
            in <em><?= e($tournament) ?></em>
            <?php if ($metric !== ''): ?> &middot; Performance: <strong><?= e($metric) ?></strong><?php endif; ?>
        </p>

        <div class="row align-items-end mt-4 pt-3 border-top border-warning-subtle g-3">
            <div class="col-4 text-start">
                <div class="small text-muted">Date Awarded</div>
                <div class="fw-bold"><?= e($date) ?></div>
            </div>
            <div class="col-4 text-center">
                <div class="d-inline-block bg-white p-1 border rounded"><?= $qrSvg ?></div>
                <div class="text-muted" style="font-size:0.65rem;">Scan to Verify</div>
            </div>
            <div class="col-4 text-end">
                <div class="border-top border-dark d-inline-block px-3 pt-1 small fw-bold">Tournament Organizer</div>
            </div>
        </div>
    </div>
</div>
