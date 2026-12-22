<?php
/**
 * Scorers & Officials Management Hub
 * @var array<int, array<string, mixed>> $scorers
 * @var array<int, array<string, mixed>> $assignments
 * @var bool $canManage
 */
?>
<div class="d-flex flex-column flex-md-row align-items-md-center justify-content-between gap-2 mb-4">
    <div>
        <div class="small text-uppercase fw-semibold hk-brand-accent mb-1">Match Officials</div>
        <h1 class="h4 fw-bold mb-1" style="color: var(--hk-primary);">Scorers &amp; Assignments</h1>
        <p class="small text-muted mb-0">View active Official Scorers, Assistant Scorers, and their assigned matches across your organization.</p>
    </div>
    <div class="d-flex flex-wrap gap-2">
        <a href="/organization/members" class="btn hk-btn-accent btn-sm px-3">Invite Scorer</a>
        <a href="/scoring" class="btn hk-btn-primary btn-sm px-3">Live Scoring Console</a>
    </div>
</div>

<div class="row g-4">
    <div class="col-12 col-lg-5">
        <section class="hk-card hk-card-3d overflow-hidden h-100">
            <div class="px-3 px-md-4 py-3 border-bottom" style="background:#f8fafd;">
                <h2 class="h6 fw-bold mb-0" style="color: var(--hk-primary);">Eligible Scorers (<?= count($scorers) ?>)</h2>
            </div>
            <?php if ($scorers === []): ?>
                <div class="p-4 text-center small text-muted">No active scorers found. Invite members with the Scorer or Assistant Scorer role.</div>
            <?php else: ?>
                <div class="list-group list-group-flush">
                    <?php foreach ($scorers as $s): ?>
                        <div class="list-group-item d-flex justify-content-between align-items-center gap-2">
                            <div class="min-w-0">
                                <div class="fw-semibold small text-truncate" style="color: var(--hk-primary);"><?= e((string) $s['full_name']) ?></div>
                                <div class="small text-muted text-truncate"><?= e((string) $s['email']) ?></div>
                            </div>
                            <div class="text-end flex-shrink-0">
                                <span class="hk-status-pill hk-status-upcoming"><?= e((string) $s['role_name']) ?></span>
                                <div class="text-muted" style="font-size:0.72rem;"><?= (int) $s['assigned_matches'] ?> assigned</div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </section>
    </div>

    <div class="col-12 col-lg-7">
        <section class="hk-card hk-card-3d overflow-hidden h-100">
            <div class="px-3 px-md-4 py-3 border-bottom" style="background:#f8fafd;">
                <h2 class="h6 fw-bold mb-0" style="color: var(--hk-primary);">Match Scorer Roster</h2>
            </div>
            <?php if ($assignments === []): ?>
                <div class="p-4 text-center small text-muted">No matches scheduled yet.</div>
            <?php else: ?>
                <div class="table-responsive">
                    <table class="table table-sm hk-table mb-0 align-middle">
                        <thead>
                            <tr>
                                <th>Match</th>
                                <th>Status</th>
                                <th>Assigned Scorer</th>
                                <th class="text-end">Manage</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($assignments as $a): ?>
                                <tr>
                                    <td class="small">
                                        <div class="fw-semibold" style="color: var(--hk-primary);">
                                            <?= $a['match_number'] !== null ? 'M' . (int) $a['match_number'] . ': ' : '' ?><?= e((string) $a['team_a_short']) ?> vs <?= e((string) $a['team_b_short']) ?>
                                        </div>
                                        <div class="text-muted" style="font-size:0.72rem;"><?= e((string) $a['tournament_name']) ?></div>
                                    </td>
                                    <td><span class="hk-status-pill hk-status-other"><?= e(ucwords(str_replace('_', ' ', (string) $a['status']))) ?></span></td>
                                    <td class="small">
                                        <?php if (!empty($a['official_name'])): ?>
                                            <span class="fw-semibold"><?= e((string) $a['official_name']) ?></span>
                                            <div class="text-muted" style="font-size:0.7rem;"><?= e(ucwords(str_replace('_', ' ', (string) $a['official_role']))) ?></div>
                                        <?php else: ?>
                                            <span class="text-muted">Unassigned</span>
                                        <?php endif; ?>
                                    </td>
                                    <td class="text-end">
                                        <a href="/matches/<?= e((string) $a['match_uuid']) ?>" class="btn btn-outline-primary btn-sm py-0 px-2"><?= $canManage ? 'Assign' : 'View' ?></a>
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
