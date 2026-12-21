<?php
/**
 * Phase 10 — Public Tournament Points Table & NRR Page
 * @var array<string, mixed> $tournament
 * @var array<int, array<string, mixed>> $standings
 */
$tUuid = (string) $tournament['uuid'];
$byGroup = [];
foreach ($standings as $row) {
    $g = trim((string) ($row['group_name'] ?? '')) ?: 'Standings';
    $byGroup[$g][] = $row;
}
?>
<div class="d-flex flex-column flex-md-row align-items-md-center justify-content-between gap-2 mb-4">
    <div>
        <div class="small text-muted mb-1"><a href="/series/<?= e($tUuid) ?>" class="text-decoration-none">&larr; <?= e((string) $tournament['name']) ?></a></div>
        <h1 class="h3 fw-bold mb-0" style="color: var(--hk-primary);">Points Table &amp; NRR</h1>
        <div class="small text-muted mt-1">
            Win: <strong><?= (float) $tournament['points_win'] ?></strong> pts &middot;
            Tie: <strong><?= (float) $tournament['points_tie'] ?></strong> &middot;
            NR: <strong><?= (float) $tournament['points_no_result'] ?></strong> &middot;
            Loss: <strong><?= (float) $tournament['points_loss'] ?></strong>
        </div>
    </div>
    <a href="/series/<?= e($tUuid) ?>/fixtures" class="btn hk-btn-primary btn-sm">Fixtures</a>
</div>

<?php if ($standings === []): ?>
    <div class="hk-card hk-empty-state">
        <h2 class="h6 fw-bold">No standings available yet</h2>
        <p class="small text-muted mb-0">Points and Net Run Rate populate automatically from verified match results.</p>
    </div>
<?php else: ?>
    <?php foreach ($byGroup as $groupName => $rows): ?>
        <section class="hk-card overflow-hidden mb-4">
            <div class="px-3 px-md-4 py-2 text-white fw-bold small" style="background: var(--hk-primary);">
                <?= e($groupName) ?>
            </div>
            <div class="table-responsive">
                <table class="table table-hover hk-table mb-0 align-middle">
                    <thead>
                        <tr>
                            <th>Pos</th>
                            <th>Team</th>
                            <th class="text-end">P</th>
                            <th class="text-end">W</th>
                            <th class="text-end">L</th>
                            <th class="text-end">T</th>
                            <th class="text-end">NR</th>
                            <th class="text-end">Pts</th>
                            <th class="text-end">NRR</th>
                            <th class="text-end">For</th>
                            <th class="text-end">Against</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($rows as $row): ?>
                            <tr>
                                <td class="small fw-semibold"><?= (int) $row['position'] ?></td>
                                <td>
                                    <a href="/team/<?= e((string) $row['team_uuid']) ?>" class="fw-semibold text-decoration-none" style="color: var(--hk-primary);">
                                        <?= e((string) $row['team_name']) ?>
                                    </a>
                                    <?php if (!empty($row['is_qualified'])): ?>
                                        <span class="badge bg-success ms-1">Q</span>
                                    <?php endif; ?>
                                </td>
                                <td class="text-end"><?= (int) $row['played'] ?></td>
                                <td class="text-end"><?= (int) $row['won'] ?></td>
                                <td class="text-end"><?= (int) $row['lost'] ?></td>
                                <td class="text-end"><?= (int) $row['tied'] ?></td>
                                <td class="text-end"><?= (int) $row['no_result'] ?></td>
                                <td class="text-end fw-bold" style="color: var(--hk-primary);"><?= (float) $row['points'] ?></td>
                                <td class="text-end fw-semibold <?= ((float) $row['nrr']) >= 0 ? 'text-success' : 'text-danger' ?>"><?= e((string) $row['nrr_formatted']) ?></td>
                                <td class="text-end small text-muted"><?= (int) $row['runs_scored'] ?>/<?= e((string) $row['overs_faced_text']) ?></td>
                                <td class="text-end small text-muted"><?= (int) $row['runs_conceded'] ?>/<?= e((string) $row['overs_bowled_text']) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </section>
    <?php endforeach; ?>
<?php endif; ?>
