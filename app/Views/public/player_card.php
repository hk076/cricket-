<?php
/**
 * Shareable Digital Player Career Card with Pure-PHP QR Badge
 * @var array<string, mixed> $profile
 * @var string $shareUrl
 * @var string $qrSvg
 */
$p = $profile['player'];
$c = $profile['career'];
?>
<div class="row justify-content-center">
    <div class="col-12 col-md-7 col-lg-5">
        <div class="hk-pub-scoreboard p-4 text-white text-center rounded-4 mb-3">
            <span class="badge bg-warning text-dark mb-3">VERIFIED PLAYER CARD</span>
            <div class="mb-2">
                <?php if (!empty($p['photo_path'])): ?>
                    <img src="<?= e((string) $p['photo_path']) ?>" alt="<?= e((string) $p['full_name']) ?>" class="rounded-circle border border-3 border-warning shadow" style="width:92px;height:92px;object-fit:cover;">
                <?php else: ?>
                    <div class="rounded-circle border border-3 border-warning d-inline-flex align-items-center justify-content-center fw-bold fs-2" style="width:92px;height:92px;background:rgba(255,255,255,0.12);"><?= e(strtoupper(mb_substr((string) $p['full_name'], 0, 2))) ?></div>
                <?php endif; ?>
            </div>
            <h1 class="h3 fw-bold mb-0"><?= e((string) $p['full_name']) ?></h1>
            <div class="small text-white-75 mb-3">
                <?= e(ucwords(str_replace('_', ' ', (string) ($p['player_role'] ?? 'Player')))) ?>
                <?php if (!empty($p['city'])): ?> &middot; <?= e((string) $p['city']) ?><?php endif; ?>
            </div>
            <div class="row g-2 mb-3">
                <div class="col-4"><div class="hk-pub-rate-box p-2"><div class="small text-white-75">Runs</div><div class="h4 fw-bold mb-0" style="color:#fb923c;"><?= (int) ($c['runs_scored'] ?? 0) ?></div></div></div>
                <div class="col-4"><div class="hk-pub-rate-box p-2"><div class="small text-white-75">Wickets</div><div class="h4 fw-bold mb-0"><?= (int) ($c['wickets_credited'] ?? 0) ?></div></div></div>
                <div class="col-4"><div class="hk-pub-rate-box p-2"><div class="small text-white-75">Matches</div><div class="h4 fw-bold mb-0"><?= (int) ($c['matches_played'] ?? 0) ?></div></div></div>
                <div class="col-4"><div class="hk-pub-rate-box p-2"><div class="small text-white-75">High</div><div class="fw-bold"><?= e((string) ($c['highest_score_text'] ?? '—')) ?></div></div></div>
                <div class="col-4"><div class="hk-pub-rate-box p-2"><div class="small text-white-75">SR</div><div class="fw-bold"><?= number_format((float) ($c['strike_rate'] ?? 0), 1) ?></div></div></div>
                <div class="col-4"><div class="hk-pub-rate-box p-2"><div class="small text-white-75">Best</div><div class="fw-bold"><?= e((string) ($c['best_figures_text'] ?? '—')) ?></div></div></div>
            </div>
            <div class="bg-white rounded-3 p-2 d-inline-block mb-2">
                <?= $qrSvg ?>
            </div>
            <div class="small text-white-75">Scan or share: <span class="hk-mono"><?= e($shareUrl) ?></span></div>
        </div>
        <div class="d-grid gap-2">
            <button type="button" class="btn hk-btn-primary btn-sm" onclick="window.print()">Print / Save PDF Card</button>
            <a href="/player/<?= e((string) $p['uuid']) ?>" class="btn btn-outline-secondary btn-sm">Back to Full Profile</a>
        </div>
    </div>
</div>
