<?php
/**
 * Phase 15 — Public Player vs Player & Team Head-to-Head Compare
 * @var string $mode
 * @var array<int, array<string, mixed>> $players
 * @var array<int, array<string, mixed>> $teams
 * @var array<string, mixed>|null $p1
 * @var array<string, mixed>|null $p2
 * @var array<string, mixed>|null $t1
 * @var array<string, mixed>|null $t2
 * @var string $p1Uuid
 * @var string $p2Uuid
 * @var string $t1Uuid
 * @var string $t2Uuid
 * @var array<int, array<string, mixed>> $h2h
 */
$statRow = static function (string $label, float|int $v1, float|int $v2): string {
    $max = max(1, (float) $v1, (float) $v2);
    $w1 = (int) round(((float) $v1 / $max) * 100);
    $w2 = (int) round(((float) $v2 / $max) * 100);
    return '<div class="mb-3">'
        . '<div class="d-flex justify-content-between small fw-bold mb-1"><span>' . e((string) $v1) . '</span><span class="text-muted text-uppercase">' . e($label) . '</span><span>' . e((string) $v2) . '</span></div>'
        . '<div class="d-flex gap-1" style="height:10px;">'
        . '<div class="w-50 d-flex justify-content-end bg-light rounded-start overflow-hidden"><div style="width:' . $w1 . '%;background:#0284c7;"></div></div>'
        . '<div class="w-50 d-flex justify-content-start bg-light rounded-end overflow-hidden"><div style="width:' . $w2 . '%;background:#f97316;"></div></div>'
        . '</div></div>';
};
?>
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
    <div>
        <div class="small text-uppercase fw-bold hk-brand-accent">Head-to-Head Stats</div>
        <h1 class="h4 fw-bold mb-0" style="color: var(--hk-primary);">Player &amp; Team Comparison</h1>
    </div>
    <div class="btn-group btn-group-sm">
        <a href="/compare?mode=players" class="btn <?= $mode === 'players' ? 'btn-dark' : 'btn-outline-dark' ?>">Players</a>
        <a href="/compare?mode=teams" class="btn <?= $mode === 'teams' ? 'btn-dark' : 'btn-outline-dark' ?>">Teams</a>
    </div>
</div>

<?php if ($mode === 'players'): ?>
    <form method="get" action="/compare" class="hk-card p-3 mb-4">
        <input type="hidden" name="mode" value="players">
        <div class="row g-2 align-items-end">
            <div class="col-12 col-md-5">
                <label class="form-label small fw-semibold">Player 1</label>
                <select name="p1" class="form-select form-select-sm">
                    <?php foreach ($players as $pl): ?>
                        <option value="<?= e((string) $pl['uuid']) ?>" <?= $p1Uuid === (string) $pl['uuid'] ? 'selected' : '' ?>><?= e((string) $pl['full_name']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-12 col-md-5">
                <label class="form-label small fw-semibold">Player 2</label>
                <select name="p2" class="form-select form-select-sm">
                    <?php foreach ($players as $pl): ?>
                        <option value="<?= e((string) $pl['uuid']) ?>" <?= $p2Uuid === (string) $pl['uuid'] ? 'selected' : '' ?>><?= e((string) $pl['full_name']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-12 col-md-2"><button type="submit" class="btn hk-btn-accent btn-sm w-100">Compare</button></div>
        </div>
    </form>

    <?php if ($p1 && $p2): ?>
        <section class="hk-card p-4">
            <div class="row text-center mb-4">
                <div class="col-5">
                    <?php if (!empty($p1['player']['photo_path'])): ?><img src="<?= e((string) $p1['player']['photo_path']) ?>" alt="" class="rounded-circle border mb-2" style="width:64px;height:64px;object-fit:cover;"><?php endif; ?>
                    <div class="h5 fw-bold text-primary mb-0"><?= e((string) $p1['player']['full_name']) ?></div>
                    <div class="small text-muted"><?= e((string) ($p1['player']['playing_role'] ?? '')) ?></div>
                </div>
                <div class="col-2 d-flex align-items-center justify-content-center"><span class="badge bg-dark">VS</span></div>
                <div class="col-5">
                    <?php if (!empty($p2['player']['photo_path'])): ?><img src="<?= e((string) $p2['player']['photo_path']) ?>" alt="" class="rounded-circle border mb-2" style="width:64px;height:64px;object-fit:cover;"><?php endif; ?>
                    <div class="h5 fw-bold hk-brand-accent mb-0"><?= e((string) $p2['player']['full_name']) ?></div>
                    <div class="small text-muted"><?= e((string) ($p2['player']['playing_role'] ?? '')) ?></div>
                </div>
            </div>
            <?= $statRow('Innings', $p1['innings'], $p2['innings']) ?>
            <?= $statRow('Total Runs', $p1['runs'], $p2['runs']) ?>
            <?= $statRow('Highest Score', $p1['highest_score'], $p2['highest_score']) ?>
            <?= $statRow('Average', $p1['average'], $p2['average']) ?>
            <?= $statRow('Strike Rate', $p1['strike_rate'], $p2['strike_rate']) ?>
            <?= $statRow('Fours (4s)', $p1['fours'], $p2['fours']) ?>
            <?= $statRow('Sixes (6s)', $p1['sixes'], $p2['sixes']) ?>
            <?= $statRow('Wickets', $p1['wickets'], $p2['wickets']) ?>
            <?= $statRow('Economy', $p1['economy'], $p2['economy']) ?>
        </section>
    <?php else: ?>
        <div class="hk-card p-4 text-center text-muted small">Add active players in your organization to compare career stats.</div>
    <?php endif; ?>
<?php else: ?>
    <form method="get" action="/compare" class="hk-card p-3 mb-4">
        <input type="hidden" name="mode" value="teams">
        <div class="row g-2 align-items-end">
            <div class="col-12 col-md-5">
                <label class="form-label small fw-semibold">Team 1</label>
                <select name="t1" class="form-select form-select-sm">
                    <?php foreach ($teams as $tm): ?>
                        <option value="<?= e((string) $tm['uuid']) ?>" <?= $t1Uuid === (string) $tm['uuid'] ? 'selected' : '' ?>><?= e((string) $tm['name']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-12 col-md-5">
                <label class="form-label small fw-semibold">Team 2</label>
                <select name="t2" class="form-select form-select-sm">
                    <?php foreach ($teams as $tm): ?>
                        <option value="<?= e((string) $tm['uuid']) ?>" <?= $t2Uuid === (string) $tm['uuid'] ? 'selected' : '' ?>><?= e((string) $tm['name']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-12 col-md-2"><button type="submit" class="btn hk-btn-accent btn-sm w-100">Compare</button></div>
        </div>
    </form>

    <?php if ($t1 && $t2): ?>
        <section class="hk-card p-4 mb-4">
            <div class="row text-center mb-4">
                <div class="col-5"><div class="h5 fw-bold text-primary mb-0"><?= e((string) $t1['team']['name']) ?></div></div>
                <div class="col-2 d-flex align-items-center justify-content-center"><span class="badge bg-dark">VS</span></div>
                <div class="col-5"><div class="h5 fw-bold hk-brand-accent mb-0"><?= e((string) $t2['team']['name']) ?></div></div>
            </div>
            <?= $statRow('Matches Played', $t1['played'], $t2['played']) ?>
            <?= $statRow('Wins', $t1['won'], $t2['won']) ?>
            <?= $statRow('Losses', $t1['lost'], $t2['lost']) ?>
            <?= $statRow('Win Rate %', $t1['win_rate'], $t2['win_rate']) ?>
        </section>

        <section class="hk-card p-4">
            <h2 class="h6 fw-bold mb-3">Past Head-to-Head Meetings (<?= count($h2h) ?>)</h2>
            <?php if ($h2h === []): ?>
                <div class="small text-muted">No recorded head-to-head matches between these teams yet.</div>
            <?php else: ?>
                <div class="list-group list-group-flush">
                    <?php foreach ($h2h as $hm): ?>
                        <a href="/match/<?= e((string) $hm['uuid']) ?>" class="list-group-item list-group-item-action px-0 py-2 small">
                            <div class="d-flex justify-content-between">
                                <span class="fw-bold"><?= e((string) $hm['team_a_short']) ?> vs <?= e((string) $hm['team_b_short']) ?></span>
                                <span class="text-muted"><?= e((string) $hm['tournament_name']) ?></span>
                            </div>
                            <div class="text-success"><?= e((string) ($hm['result_summary'] ?: ucfirst((string) $hm['status']))) ?></div>
                        </a>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </section>
    <?php endif; ?>
<?php endif; ?>
