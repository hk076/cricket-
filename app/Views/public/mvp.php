<?php
/**
 * Phase 16 — Public IPL-Style MVP & Fantasy Points Leaderboard (`/mvp`)
 * @var array<int, array<string, mixed>> $leaders
 */
?>
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
    <div>
        <div class="small text-uppercase fw-bold hk-brand-accent">IPL-Style Fantasy Ranking</div>
        <h1 class="h3 fw-bold mb-1" style="color: var(--hk-primary);">Most Valuable Players (MVP)</h1>
        <p class="small text-muted mb-0">Weighted points from live runs, boundaries, strike rate, wickets (+25), maidens (+12), economy &amp; catches (+8).</p>
    </div>
    <a href="/compare" class="btn hk-btn-accent btn-sm px-3">Compare Players &rarr;</a>
</div>

<?php if ($leaders === []): ?>
    <div class="hk-card p-5 text-center text-muted small">MVP rankings will appear automatically once public matches have ball-by-ball statistics!</div>
<?php else: ?>
    <!-- Top 3 Podium -->
    <div class="row g-3 mb-4">
        <?php foreach (array_slice($leaders, 0, 3) as $idx => $p):
            $medal = $idx === 0 ? '#eab308' : ($idx === 1 ? '#94a3b8' : '#b45309');
            $badge = $idx === 0 ? 'MVP LEADER' : ('RANK #' . ($idx + 1));
        ?>
            <div class="col-12 col-md-4">
                <a href="/player/<?= e((string) $p['player_uuid']) ?>" class="hk-card p-4 d-block text-decoration-none text-dark h-100" style="border-top:4px solid <?= $medal ?>;">
                    <div class="d-flex justify-content-between align-items-center mb-2">
                        <span class="badge text-dark fw-bold" style="background:<?= $medal ?>;"><?= $badge ?></span>
                        <span class="fw-bold small text-muted"><?= e((string) $p['team_short']) ?></span>
                    </div>
                    <div class="d-flex align-items-center gap-2 mb-2">
                        <?php if (!empty($p['photo_path'])): ?>
                            <img src="<?= e((string) $p['photo_path']) ?>" alt="<?= e((string) $p['full_name']) ?>" class="rounded-circle border" style="width:46px;height:46px;object-fit:cover;flex-shrink:0;">
                        <?php else: ?>
                            <div class="rounded-circle d-inline-flex align-items-center justify-content-center fw-bold text-white" style="width:46px;height:46px;background:<?= e((string) ($p['team_color'] ?: '#0B1F4D')) ?>;flex-shrink:0;"><?= e(strtoupper(mb_substr((string) $p['full_name'], 0, 2))) ?></div>
                        <?php endif; ?>
                        <h2 class="h5 fw-bold mb-0 text-truncate" style="color: var(--hk-primary);"><?= e((string) $p['full_name']) ?></h2>
                    </div>
                    <div class="display-5 fw-bold hk-score-num mb-1" style="color:#f97316;"><?= number_format((float) $p['mvp_points'], 1) ?> <span class="fs-6 text-muted">pts</span></div>
                    <div class="small text-muted">
                        <strong><?= (int) $p['runs_scored'] ?></strong> runs &middot; <strong><?= (int) $p['wickets_credited'] ?></strong> wkts &middot; <strong><?= (int) $p['catches_taken'] ?></strong> catches
                    </div>
                </a>
            </div>
        <?php endforeach; ?>
    </div>

    <!-- Full Table -->
    <section class="hk-card overflow-hidden">
        <div class="table-responsive">
            <table class="table table-hover mb-0 small align-middle">
                <thead class="table-light">
                    <tr><th>#</th><th>Player</th><th>Team</th><th class="text-end">M</th><th class="text-end">Runs</th><th class="text-end">4s/6s</th><th class="text-end">Wkts</th><th class="text-end">Cat</th><th class="text-end">MVP Pts</th></tr>
                </thead>
                <tbody>
                    <?php foreach ($leaders as $i => $p): ?>
                        <tr>
                            <td class="fw-bold text-muted"><?= $i + 1 ?></td>
                            <td>
                                <div class="d-flex align-items-center gap-2">
                                    <?php if (!empty($p['photo_path'])): ?>
                                        <img src="<?= e((string) $p['photo_path']) ?>" alt="" class="rounded-circle border" style="width:32px;height:32px;object-fit:cover;flex-shrink:0;">
                                    <?php else: ?>
                                        <span class="rounded-circle d-inline-flex align-items-center justify-content-center fw-bold text-white" style="width:32px;height:32px;font-size:0.7rem;background:<?= e((string) ($p['team_color'] ?: '#0B1F4D')) ?>;flex-shrink:0;"><?= e(strtoupper(mb_substr((string) $p['full_name'], 0, 2))) ?></span>
                                    <?php endif; ?>
                                    <div>
                                        <a href="/player/<?= e((string) $p['player_uuid']) ?>" class="fw-bold text-decoration-none" style="color:var(--hk-primary);"><?= e((string) $p['full_name']) ?></a>
                                        <div class="text-muted" style="font-size:0.7rem;"><?= e(ucwords(str_replace('_', ' ', (string) ($p['player_role'] ?? '')))) ?></div>
                                    </div>
                                </div>
                            </td>
                            <td><span class="badge text-white" style="background:<?= e((string) ($p['team_color'] ?: '#0B1F4D')) ?>;"><?= e((string) $p['team_short']) ?></span></td>
                            <td class="text-end"><?= (int) $p['matches_played'] ?></td>
                            <td class="text-end fw-semibold"><?= (int) $p['runs_scored'] ?></td>
                            <td class="text-end text-muted"><?= (int) $p['fours_hit'] ?>/<?= (int) $p['sixes_hit'] ?></td>
                            <td class="text-end fw-semibold"><?= (int) $p['wickets_credited'] ?></td>
                            <td class="text-end"><?= (int) $p['catches_taken'] ?></td>
                            <td class="text-end fw-bold fs-6" style="color:#f97316;"><?= number_format((float) $p['mvp_points'], 1) ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </section>
<?php endif; ?>
