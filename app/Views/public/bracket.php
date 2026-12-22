<?php
/**
 * Phase 15 — Visual Knockout Bracket Tree
 * @var array<string, mixed> $tournament
 * @var array{quarter_finals: array<int, array<string, mixed>>, semi_finals: array<int, array<string, mixed>>, finals: array<int, array<string, mixed>>, league: array<int, array<string, mixed>>} $bracket
 */
$tUuid = (string) $tournament['uuid'];
$renderNode = static function (array $m, bool $isFinal = false): string {
    $cls = 'hk-bracket-node' . ($isFinal ? ' hk-bracket-node-final' : '');
    return '<a href="/match/' . e((string) $m['uuid']) . '" class="' . $cls . ' d-block">'
        . '<div class="d-flex justify-content-between small text-muted mb-1">'
        . '<span>' . e((string) ($m['stage_name'] ?: ('Match ' . ($m['match_number'] ?? '')))) . '</span>'
        . '<span class="fw-semibold">' . e(strtoupper((string) $m['status'])) . '</span></div>'
        . '<div class="fw-bold">' . e((string) $m['team_a_name']) . '</div>'
        . '<div class="small hk-brand-accent fw-bold">vs</div>'
        . '<div class="fw-bold">' . e((string) $m['team_b_name']) . '</div>'
        . (!empty($m['result_summary']) ? '<div class="small text-success mt-1 fw-semibold">' . e((string) $m['result_summary']) . '</div>' : '')
        . '</a>';
};
?>
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
    <div>
        <div class="small text-uppercase fw-bold hk-brand-accent">Road to the Final</div>
        <h1 class="h4 fw-bold mb-0" style="color: var(--hk-primary);"><?= e((string) $tournament['name']) ?> &mdash; Bracket</h1>
    </div>
    <div class="d-flex gap-2">
        <a href="/series/<?= e($tUuid) ?>" class="btn btn-outline-secondary btn-sm">Series Overview</a>
        <a href="/series/<?= e($tUuid) ?>/points-table" class="btn hk-btn-secondary btn-sm">Points Table</a>
    </div>
</div>

<section class="hk-card p-3 p-md-4 mb-4">
    <div class="hk-bracket-grid">
        <div class="hk-bracket-col">
            <div class="small text-uppercase fw-bold text-muted text-center">Quarter-Finals / Playoffs</div>
            <?php if ($bracket['quarter_finals'] === []): ?>
                <div class="hk-bracket-node text-center text-muted small">Quarter-Finals / Eliminator not scheduled yet.</div>
            <?php else: foreach ($bracket['quarter_finals'] as $m): ?>
                <?= $renderNode($m) ?>
            <?php endforeach; endif; ?>
        </div>

        <div class="hk-bracket-col">
            <div class="small text-uppercase fw-bold text-muted text-center">Semi-Finals</div>
            <?php if ($bracket['semi_finals'] === []): ?>
                <div class="hk-bracket-node text-center text-muted small">Semi-Final slots awaiting qualifiers.</div>
            <?php else: foreach ($bracket['semi_finals'] as $m): ?>
                <?= $renderNode($m) ?>
            <?php endforeach; endif; ?>
        </div>

        <div class="hk-bracket-col">
            <div class="small text-uppercase fw-bold text-warning-emphasis text-center">&#127942; Grand Final</div>
            <?php if ($bracket['finals'] === []): ?>
                <div class="hk-bracket-node hk-bracket-node-final text-center text-muted small">Grand Final winner will be crowned here!</div>
            <?php else: foreach ($bracket['finals'] as $m): ?>
                <?= $renderNode($m, true) ?>
            <?php endforeach; endif; ?>
        </div>
    </div>
</section>

<?php if ($bracket['league'] !== []): ?>
    <section class="hk-card p-3 p-md-4">
        <h2 class="h6 fw-bold mb-3">League / Group Matches (<?= count($bracket['league']) ?>)</h2>
        <div class="row g-2">
            <?php foreach ($bracket['league'] as $m): ?>
                <div class="col-12 col-md-6 col-lg-4"><?= $renderNode($m) ?></div>
            <?php endforeach; ?>
        </div>
    </section>
<?php endif; ?>
