<?php
/**
 * Admin — Umpires, Scorers & Automatic Ground/Slot Clash Checker
 * @var array<int, array<string, mixed>> $assignments
 * @var array<int, array<string, mixed>> $clashes
 * @var array<int, bool> $conflictIds
 * @var array<int, array<string, mixed>> $matches
 */
$csrf = \App\Core\Session::csrfToken();
?>
<div class="mb-4">
    <div class="small text-uppercase fw-bold hk-brand-accent">Ground Logistics</div>
    <h1 class="h4 fw-bold mb-1" style="color: var(--hk-primary);">Umpire &amp; Ground Clash Checker</h1>
    <p class="small text-muted mb-0">Assign umpires, referees, and scorers — double-booked officials or overlapping grounds trigger automatic alerts.</p>
</div>

<?php if ($clashes !== []): ?>
    <div class="alert alert-danger mb-4" role="alert">
        <div class="fw-bold mb-1">&#9888; <?= count($clashes) ?> Scheduling Clash(es) Detected!</div>
        <ul class="small mb-0 ps-3">
            <?php foreach ($clashes as $cl): ?>
                <li><?= e((string) $cl['message']) ?></li>
            <?php endforeach; ?>
        </ul>
    </div>
<?php endif; ?>

<div class="row g-4">
    <div class="col-12 col-lg-4">
        <form method="post" action="/officials" class="hk-card p-4 d-flex flex-column gap-2">
            <input type="hidden" name="_csrf_token" value="<?= e($csrf) ?>">
            <h2 class="h6 fw-bold mb-2">Assign Official</h2>
            <select name="match_uuid" class="form-select form-select-sm" required>
                <option value="">Select Match</option>
                <?php foreach ($matches as $m): ?>
                    <option value="<?= e((string) $m['uuid']) ?>"><?= e((string) $m['team_a_short'] . ' vs ' . $m['team_b_short']) ?><?= !empty($m['match_number']) ? ' (M' . (int) $m['match_number'] . ')' : '' ?></option>
                <?php endforeach; ?>
            </select>
            <input type="text" name="official_name" class="form-control form-control-sm" placeholder="Umpire / Scorer Name" required>
            <select name="official_role" class="form-select form-select-sm">
                <option value="umpire_1">On-Field Umpire 1</option>
                <option value="umpire_2">On-Field Umpire 2</option>
                <option value="third_umpire">Third Umpire</option>
                <option value="match_referee">Match Referee</option>
                <option value="scorer">Official Scorer</option>
            </select>
            <input type="text" name="venue_name" class="form-control form-control-sm" placeholder="Ground / Venue Name">
            <label class="small text-muted mb-0">Slot Start (UTC / Local)</label>
            <input type="datetime-local" name="slot_start" class="form-control form-control-sm" required>
            <label class="small text-muted mb-0">Slot End</label>
            <input type="datetime-local" name="slot_end" class="form-control form-control-sm" required>
            <button type="submit" class="btn hk-btn-primary btn-sm mt-2">Assign &amp; Check Clashes</button>
        </form>
    </div>

    <div class="col-12 col-lg-8">
        <section class="hk-card overflow-hidden">
            <div class="px-4 py-3 border-bottom bg-light fw-bold small">Scheduled Assignments (<?= count($assignments) ?>)</div>
            <?php if ($assignments === []): ?>
                <div class="p-4 text-center small text-muted">No official assignments yet.</div>
            <?php else: ?>
                <div class="table-responsive">
                    <table class="table table-sm mb-0 small align-middle">
                        <thead><tr><th>Official</th><th>Match &amp; Ground</th><th>Slot</th><th>Status</th><th class="text-end">Action</th></tr></thead>
                        <tbody>
                            <?php foreach ($assignments as $as): $isClash = !empty($conflictIds[(int) $as['id']]); ?>
                                <tr class="<?= $isClash ? 'table-danger' : '' ?>">
                                    <td><div class="fw-bold"><?= e((string) $as['official_name']) ?></div><div class="text-muted"><?= e(ucwords(str_replace('_', ' ', (string) $as['official_role']))) ?></div></td>
                                    <td><div><?= e((string) $as['team_a_short']) ?> vs <?= e((string) $as['team_b_short']) ?></div><div class="text-muted"><?= e((string) ($as['venue_name'] ?: '—')) ?></div></td>
                                    <td class="hk-mono"><?= e(substr((string) $as['slot_start_utc'], 0, 16)) ?><br><?= e(substr((string) $as['slot_end_utc'], 0, 16)) ?></td>
                                    <td><?= $isClash ? '<span class="badge bg-danger">CLASH!</span>' : '<span class="badge bg-success-subtle text-success">OK</span>' ?></td>
                                    <td class="text-end">
                                        <form method="post" action="/officials/<?= e((string) $as['uuid']) ?>/delete" class="m-0">
                                            <input type="hidden" name="_csrf_token" value="<?= e($csrf) ?>">
                                            <button type="submit" class="btn btn-outline-danger btn-sm py-0 px-2">Remove</button>
                                        </form>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </section>
    </div>
</div>
