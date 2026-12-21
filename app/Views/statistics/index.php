<?php
/**
 * Phase 9 — Player Statistics, Team Statistics & 10 Tournament Leaderboards
 * @var array<string, mixed> $data
 * @var bool $canManage
 */
$tournaments = $data['tournaments'];
$selected = $data['tournament'];
$players = $data['players'];
$teams = $data['teams'];
$boards = $data['leaderboards'];

$boardMeta = [
    'most_runs'            => ['title' => 'Most Runs',            'col' => 'Runs',    'fmt' => static fn (array $r): string => (int) $r['runs_scored'] . ' (' . (int) $r['batting_innings'] . ')'],
    'most_wickets'         => ['title' => 'Most Wickets',         'col' => 'Wkts',    'fmt' => static fn (array $r): string => (int) $r['wickets_credited'] . ' (Eco ' . number_format((float) $r['economy'], 2) . ')'],
    'highest_score'        => ['title' => 'Highest Score',        'col' => 'HS',      'fmt' => static fn (array $r): string => (string) $r['highest_score_text'] . ' (' . (int) $r['highest_balls'] . 'b)'],
    'best_average'         => ['title' => 'Best Average',         'col' => 'Avg',     'fmt' => static fn (array $r): string => number_format((float) $r['batting_average'], 2)],
    'best_strike_rate'     => ['title' => 'Best Strike Rate',     'col' => 'SR',      'fmt' => static fn (array $r): string => number_format((float) $r['strike_rate'], 2)],
    'best_bowling_figures' => ['title' => 'Best Bowling Figures', 'col' => 'BBI',     'fmt' => static fn (array $r): string => (string) $r['best_figures_text']],
    'best_economy'         => ['title' => 'Best Economy',         'col' => 'Eco',     'fmt' => static fn (array $r): string => number_format((float) $r['economy'], 2) . ' (' . $r['overs_bowled_text'] . ')'],
    'most_fours'           => ['title' => 'Most Fours',           'col' => '4s',      'fmt' => static fn (array $r): string => (string) (int) $r['fours_hit']],
    'most_sixes'           => ['title' => 'Most Sixes',           'col' => '6s',      'fmt' => static fn (array $r): string => (string) (int) $r['sixes_hit']],
    'most_catches'         => ['title' => 'Most Catches',         'col' => 'Ct',      'fmt' => static fn (array $r): string => (string) (int) $r['catches_taken']],
];
?>
<div class="d-flex flex-column flex-md-row align-items-md-center justify-content-between gap-2 mb-4">
    <div>
        <h1 class="h4 fw-bold mb-1" style="color: var(--hk-primary);">Statistics &amp; Leaderboards</h1>
        <p class="small text-muted mb-0">Player and team aggregates derived directly from verified ball-by-ball records.</p>
    </div>
    <?php if ($selected !== null): ?>
        <div class="d-flex flex-wrap gap-2">
            <a href="/points-table?tournament=<?= e((string) $selected['uuid']) ?>" class="btn btn-outline-secondary btn-sm">Points Table</a>
            <a href="/awards?tournament=<?= e((string) $selected['uuid']) ?>" class="btn btn-outline-secondary btn-sm">Awards</a>
        </div>
    <?php endif; ?>
</div>

<?php if ($tournaments === []): ?>
    <div class="hk-card hk-empty-state">
        <h2 class="h6 fw-bold">No tournaments available</h2>
        <p class="small text-muted mb-0">Create a tournament and score matches to view statistics and leaderboards.</p>
    </div>
<?php else: ?>
    <form method="get" action="/statistics" class="hk-card p-3 mb-4 d-flex flex-wrap align-items-center gap-2">
        <label for="stTourn" class="small fw-semibold mb-0">Tournament:</label>
        <select id="stTourn" name="tournament" class="form-select form-select-sm w-auto" style="min-width: 240px;">
            <?php foreach ($tournaments as $t): ?>
                <option value="<?= e((string) $t['uuid']) ?>" <?= ($selected && (string) $selected['uuid'] === (string) $t['uuid']) ? 'selected' : '' ?>>
                    <?= e((string) $t['name']) ?>
                </option>
            <?php endforeach; ?>
        </select>
        <button type="submit" class="btn hk-btn-primary btn-sm">Load</button>
    </form>

    <!-- All 10 Leaderboards Grid -->
    <div class="row g-3 mb-4">
        <?php foreach ($boardMeta as $key => $meta): ?>
            <?php $entries = $boards[$key] ?? []; ?>
            <div class="col-12 col-md-6 col-xl-4">
                <section class="hk-card h-100 overflow-hidden hk-leader-card">
                    <div class="px-3 py-2 border-bottom d-flex justify-content-between align-items-center" style="background: #f8fafd;">
                        <h2 class="h6 fw-bold mb-0" style="color: var(--hk-primary);"><?= e($meta['title']) ?></h2>
                        <span class="small text-muted"><?= e($meta['col']) ?></span>
                    </div>
                    <?php if ($entries === []): ?>
                        <div class="p-3 small text-muted">No qualifying records yet.</div>
                    <?php else: ?>
                        <div class="table-responsive">
                            <table class="table table-sm hk-table mb-0">
                                <tbody>
                                    <?php foreach ($entries as $idx => $row): ?>
                                        <tr>
                                            <td class="text-muted small" style="width: 28px;"><?= $idx + 1 ?></td>
                                            <td>
                                                <div class="fw-semibold small"><?= e((string) $row['player_name']) ?></div>
                                                <div class="text-muted" style="font-size: 0.72rem;"><?= e((string) ($row['team_short'] ?: $row['team_name'])) ?></div>
                                            </td>
                                            <td class="text-end fw-bold small" style="color: var(--hk-primary);"><?= e(($meta['fmt'])($row)) ?></td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php endif; ?>
                </section>
            </div>
        <?php endforeach; ?>
    </div>

    <!-- Team Statistics -->
    <section class="hk-card mb-4 overflow-hidden">
        <div class="px-3 px-md-4 py-2 border-bottom" style="background: #f8fafd;">
            <h2 class="h6 fw-bold mb-0" style="color: var(--hk-primary);">Team Statistics</h2>
        </div>
        <div class="table-responsive">
            <table class="table table-sm hk-table mb-0">
                <thead>
                    <tr>
                        <th>Team</th>
                        <th class="text-end">P</th>
                        <th class="text-end">W</th>
                        <th class="text-end">Win %</th>
                        <th class="text-end">High</th>
                        <th class="text-end">Low</th>
                        <th class="text-end">4s</th>
                        <th class="text-end">6s</th>
                        <th class="text-end">Wkts</th>
                        <th class="text-end">Ct</th>
                        <th class="text-end">NRR</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if ($teams === []): ?>
                        <tr><td colspan="11" class="text-muted small p-3">No team statistics yet.</td></tr>
                    <?php else: ?>
                        <?php foreach ($teams as $tm): ?>
                            <tr>
                                <td class="fw-semibold"><?= e((string) $tm['team_name']) ?></td>
                                <td class="text-end"><?= (int) $tm['played'] ?></td>
                                <td class="text-end"><?= (int) $tm['won'] ?></td>
                                <td class="text-end"><?= number_format((float) $tm['win_pct'], 1) ?>%</td>
                                <td class="text-end fw-bold"><?= (int) $tm['highest_total'] ?></td>
                                <td class="text-end text-muted"><?= $tm['lowest_total'] !== null ? (int) $tm['lowest_total'] : '—' ?></td>
                                <td class="text-end"><?= (int) $tm['fours'] ?></td>
                                <td class="text-end"><?= (int) $tm['sixes'] ?></td>
                                <td class="text-end"><?= (int) $tm['wickets_taken'] ?></td>
                                <td class="text-end"><?= (int) $tm['catches'] ?></td>
                                <td class="text-end fw-semibold"><?= e((string) $tm['nrr_formatted']) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </section>

    <!-- Full Player Statistics Table -->
    <section class="hk-card overflow-hidden">
        <div class="px-3 px-md-4 py-2 border-bottom" style="background: #f8fafd;">
            <h2 class="h6 fw-bold mb-0" style="color: var(--hk-primary);">All Player Statistics</h2>
        </div>
        <div class="table-responsive">
            <table class="table table-sm hk-table mb-0">
                <thead>
                    <tr>
                        <th>Player</th>
                        <th>Team</th>
                        <th class="text-end">M</th>
                        <th class="text-end">Runs</th>
                        <th class="text-end">HS</th>
                        <th class="text-end">Avg</th>
                        <th class="text-end">SR</th>
                        <th class="text-end">4s/6s</th>
                        <th class="text-end">Overs</th>
                        <th class="text-end">Wkts</th>
                        <th class="text-end">BBI</th>
                        <th class="text-end">Eco</th>
                        <th class="text-end">Ct</th>
                        <th class="text-end">MVP</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if ($players === []): ?>
                        <tr><td colspan="14" class="text-muted small p-3">No player statistics recorded yet.</td></tr>
                    <?php else: ?>
                        <?php foreach ($players as $pl): ?>
                            <tr>
                                <td class="fw-semibold"><?= e((string) $pl['player_name']) ?></td>
                                <td class="small text-muted"><?= e((string) ($pl['team_short'] ?: $pl['team_name'])) ?></td>
                                <td class="text-end"><?= (int) $pl['matches_played'] ?></td>
                                <td class="text-end fw-bold"><?= (int) $pl['runs_scored'] ?></td>
                                <td class="text-end"><?= e((string) $pl['highest_score_text']) ?></td>
                                <td class="text-end"><?= number_format((float) $pl['batting_average'], 2) ?></td>
                                <td class="text-end"><?= number_format((float) $pl['strike_rate'], 1) ?></td>
                                <td class="text-end small"><?= (int) $pl['fours_hit'] ?>/<?= (int) $pl['sixes_hit'] ?></td>
                                <td class="text-end text-muted"><?= e((string) $pl['overs_bowled_text']) ?></td>
                                <td class="text-end fw-bold"><?= (int) $pl['wickets_credited'] ?></td>
                                <td class="text-end small"><?= e((string) $pl['best_figures_text']) ?></td>
                                <td class="text-end"><?= number_format((float) $pl['economy'], 2) ?></td>
                                <td class="text-end"><?= (int) $pl['catches_taken'] ?></td>
                                <td class="text-end fw-semibold" style="color: var(--hk-secondary);"><?= number_format((float) $pl['mvp_points'], 1) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </section>
<?php endif; ?>
