<?php
/**
 * Phase 10 — Public Team Profile (zero private phone/email exposed)
 * @var array<string, mixed> $profile
 */
$team = $profile['team'];
$squad = $profile['squad'];
$tournaments = $profile['tournaments'];
$matches = $profile['matches'];
$safeColor = preg_match('/^#[0-9a-fA-F]{6}$/', (string) ($team['primary_color'] ?? '')) ? (string) $team['primary_color'] : '#0B1F4D';
?>
<section class="hk-card p-3 p-md-4 mb-4">
    <div class="d-flex flex-column flex-md-row align-items-md-center gap-3">
        <?php if (!empty($team['logo_path'])): ?>
            <img src="<?= e((string) $team['logo_path']) ?>" alt="<?= e((string) $team['name']) ?>" class="hk-tourn-logo-lg">
        <?php else: ?>
            <div class="hk-pub-logo-xl" style="background: <?= e($safeColor) ?>;"><?= e(mb_strtoupper(mb_substr((string) $team['short_name'], 0, 3))) ?></div>
        <?php endif; ?>
        <div>
            <div class="small text-muted mb-1"><?= e((string) $team['organization_name']) ?></div>
            <h1 class="h3 fw-bold mb-1" style="color: var(--hk-primary);">
                <?= e((string) $team['name']) ?>
                <span class="badge bg-light text-dark border ms-1 fs-6"><?= e((string) $team['short_name']) ?></span>
            </h1>
            <div class="small text-muted">
                <?php if (!empty($team['city'])): ?><span><?= e((string) $team['city']) ?></span><?php endif; ?>
                <?php if (!empty($team['manager_name'])): ?><span>&middot; Manager: <?= e((string) $team['manager_name']) ?></span><?php endif; ?>
            </div>
        </div>
    </div>
</section>

<div class="row g-4">
    <div class="col-12 col-lg-7">
        <section class="hk-card p-3 p-md-4 mb-4">
            <h2 class="h6 fw-bold mb-3" style="color: var(--hk-primary);">Squad (<?= count($squad) ?>)</h2>
            <?php if ($squad === []): ?>
                <div class="small text-muted">No active players listed publicly for this team.</div>
            <?php else: ?>
                <div class="table-responsive">
                    <table class="table table-sm hk-table mb-0 align-middle">
                        <thead>
                            <tr><th>Player</th><th>Role</th><th>Batting</th><th>Bowling</th></tr>
                        </thead>
                        <tbody>
                            <?php foreach ($squad as $p): ?>
                                <tr>
                                    <td class="fw-semibold">
                                        <a href="/player/<?= e((string) $p['player_uuid']) ?>" class="text-decoration-none" style="color: var(--hk-primary);">
                                            <?= e((string) $p['full_name']) ?>
                                        </a>
                                        <?php if (!empty($p['is_captain'])): ?><span class="badge bg-warning text-dark ms-1">C</span><?php endif; ?>
                                        <?php if (!empty($p['is_vice_captain'])): ?><span class="badge bg-secondary ms-1">VC</span><?php endif; ?>
                                        <?php if (!empty($p['is_wicket_keeper'])): ?><span class="badge bg-info text-dark ms-1">WK</span><?php endif; ?>
                                    </td>
                                    <td class="small text-muted"><?= e(ucwords(str_replace('_', ' ', (string) $p['player_role']))) ?></td>
                                    <td class="small text-muted"><?= e(ucwords(str_replace('_', ' ', (string) $p['batting_style']))) ?></td>
                                    <td class="small text-muted"><?= e((string) ($p['bowling_style'] ?: '—')) ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </section>
    </div>

    <div class="col-12 col-lg-5">
        <section class="hk-card p-3 p-md-4 mb-4">
            <h2 class="h6 fw-bold mb-3" style="color: var(--hk-primary);">Public Tournaments</h2>
            <?php if ($tournaments === []): ?>
                <div class="small text-muted">No public tournaments found.</div>
            <?php else: ?>
                <div class="list-group list-group-flush">
                    <?php foreach ($tournaments as $tr): ?>
                        <a href="/series/<?= e((string) $tr['uuid']) ?>" class="list-group-item list-group-item-action px-0 py-2 d-flex justify-content-between align-items-center small">
                            <span class="fw-semibold" style="color: var(--hk-primary);"><?= e((string) $tr['name']) ?></span>
                            <span class="hk-status-pill <?= (string) $tr['status'] === 'live' ? 'hk-status-live' : 'hk-status-other' ?>"><?= e(ucfirst((string) $tr['status'])) ?></span>
                        </a>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </section>

        <section class="hk-card p-3 p-md-4">
            <h2 class="h6 fw-bold mb-3" style="color: var(--hk-primary);">Recent &amp; Upcoming Matches</h2>
            <?php if ($matches === []): ?>
                <div class="small text-muted">No public matches scheduled yet.</div>
            <?php else: ?>
                <div class="list-group list-group-flush">
                    <?php foreach ($matches as $m): ?>
                        <a href="/match/<?= e((string) $m['uuid']) ?>" class="list-group-item list-group-item-action px-0 py-2 small">
                            <div class="text-muted mb-1"><?= e((string) $m['tournament_name']) ?> &middot; <?= e(ucwords(str_replace('_', ' ', (string) $m['status']))) ?></div>
                            <div class="fw-semibold" style="color: var(--hk-primary);"><?= e((string) $m['team_a_short']) ?> vs <?= e((string) $m['team_b_short']) ?></div>
                            <?php if (!empty($m['result_summary'])): ?>
                                <div class="text-success"><?= e((string) $m['result_summary']) ?></div>
                            <?php endif; ?>
                        </a>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </section>
    </div>
</div>
