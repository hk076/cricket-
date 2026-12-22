<?php
/**
 * Printable A4 Official Match Sheet (Playing XI, Toss, Officials & Signatures)
 * @var array<string, mixed> $match
 */
$teamAId = (int) $match['team_a_id'];
$teamBId = (int) $match['team_b_id'];
$playersA = array_values(array_filter($match['players'] ?? [], static fn (array $p): bool => (int) $p['team_id'] === $teamAId));
$playersB = array_values(array_filter($match['players'] ?? [], static fn (array $p): bool => (int) $p['team_id'] === $teamBId));
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Official Match Sheet — <?= e((string) $match['team_a_name']) ?> vs <?= e((string) $match['team_b_name']) ?></title>
    <style>
        body { font-family: system-ui, Arial, sans-serif; color: #0f172a; margin: 24px; }
        .hdr { border-bottom: 3px solid #0a1628; padding-bottom: 12px; margin-bottom: 16px; display: flex; justify-content: space-between; align-items: flex-end; }
        h1 { margin: 0; font-size: 20px; }
        .meta { font-size: 12px; color: #475569; margin-top: 4px; }
        .grid { display: grid; grid-template-columns: 1fr 1fr; gap: 20px; margin-bottom: 20px; }
        table { width: 100%; border-collapse: collapse; font-size: 12px; }
        th, td { border: 1px solid #cbd5e1; padding: 6px 8px; text-align: left; }
        th { background: #f1f5f9; }
        .sig { display: grid; grid-template-columns: repeat(3, 1fr); gap: 24px; margin-top: 40px; text-align: center; font-size: 12px; }
        .sig div { border-top: 1px solid #334155; padding-top: 6px; }
        @media print { .no-print { display: none; } }
    </style>
</head>
<body>
    <div class="no-print" style="margin-bottom:14px;">
        <button onclick="window.print()" style="padding:8px 16px;font-weight:700;cursor:pointer;">Print / Save PDF</button>
    </div>
    <div class="hdr">
        <div>
            <h1><?= e((string) $match['tournament_name']) ?> &mdash; Official Match Sheet</h1>
            <div class="meta">
                <?= e((string) $match['organization_name']) ?> &middot; Match #<?= (int) ($match['match_number'] ?? 0) ?> &middot;
                <?= (int) $match['overs_per_innings'] ?> Overs (<?= e(ucfirst((string) ($match['ball_type'] ?? 'tennis'))) ?>) &middot;
                Venue: <?= e((string) ($match['venue_name'] ?: 'TBD')) ?>
            </div>
        </div>
        <div class="meta" style="text-align:right;">
            <strong>Date/UTC:</strong> <?= e(substr((string) ($match['scheduled_at_utc'] ?? 'TBD'), 0, 16)) ?><br>
            <strong>Toss:</strong> <?= !empty($match['toss_winner_name']) ? e((string) $match['toss_winner_name']) . ' (' . e((string) $match['toss_decision']) . ')' : '_________________' ?>
        </div>
    </div>

    <div class="grid">
        <div>
            <h2 style="font-size:14px;margin-bottom:6px;"><?= e((string) $match['team_a_name']) ?> (<?= e((string) $match['team_a_short']) ?>)</h2>
            <table>
                <thead><tr><th>#</th><th>Player Name</th><th>Role / Tag</th><th>Sig.</th></tr></thead>
                <tbody>
                    <?php for ($i = 0; $i < max(11, count($playersA)); $i++): $pl = $playersA[$i] ?? null; ?>
                        <tr>
                            <td><?= $i + 1 ?></td>
                            <td><?= $pl ? e((string) $pl['full_name']) : '' ?></td>
                            <td><?php if ($pl): ?><?= !empty($pl['is_captain']) ? '(C) ' : '' ?><?= !empty($pl['is_wicket_keeper']) ? '(WK) ' : '' ?><?= e(ucwords(str_replace('_', ' ', (string) ($pl['player_role'] ?? '')))) ?><?php endif; ?></td>
                            <td></td>
                        </tr>
                    <?php endfor; ?>
                </tbody>
            </table>
        </div>
        <div>
            <h2 style="font-size:14px;margin-bottom:6px;"><?= e((string) $match['team_b_name']) ?> (<?= e((string) $match['team_b_short']) ?>)</h2>
            <table>
                <thead><tr><th>#</th><th>Player Name</th><th>Role / Tag</th><th>Sig.</th></tr></thead>
                <tbody>
                    <?php for ($i = 0; $i < max(11, count($playersB)); $i++): $pl = $playersB[$i] ?? null; ?>
                        <tr>
                            <td><?= $i + 1 ?></td>
                            <td><?= $pl ? e((string) $pl['full_name']) : '' ?></td>
                            <td><?php if ($pl): ?><?= !empty($pl['is_captain']) ? '(C) ' : '' ?><?= !empty($pl['is_wicket_keeper']) ? '(WK) ' : '' ?><?= e(ucwords(str_replace('_', ' ', (string) ($pl['player_role'] ?? '')))) ?><?php endif; ?></td>
                            <td></td>
                        </tr>
                    <?php endfor; ?>
                </tbody>
            </table>
        </div>
    </div>

    <h2 style="font-size:14px;margin-bottom:6px;">Match Officials &amp; Scorers</h2>
    <table>
        <thead><tr><th>Role</th><th>Name</th><th>Phone</th></tr></thead>
        <tbody>
            <?php if (empty($match['officials'])): ?>
                <tr><td>On-Field Umpire 1</td><td></td><td></td></tr>
                <tr><td>On-Field Umpire 2</td><td></td><td></td></tr>
                <tr><td>Official Scorer</td><td></td><td></td></tr>
            <?php else: foreach ($match['officials'] as $o): ?>
                <tr><td><?= e(ucwords(str_replace('_', ' ', (string) $o['official_role']))) ?></td><td><?= e((string) $o['official_name']) ?></td><td><?= e((string) ($o['phone'] ?? '')) ?></td></tr>
            <?php endforeach; endif; ?>
        </tbody>
    </table>

    <div class="sig">
        <div>Captain A Signature</div>
        <div>Captain B Signature</div>
        <div>Match Referee / Umpire</div>
    </div>
</body>
</html>
