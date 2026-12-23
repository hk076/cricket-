<?php
/**
 * Phase 6 — Team Profile, Logo Upload, Squad Management & Tournament Registration
 * @var array<string, mixed> $team
 * @var array<int, array<string, mixed>> $activeSquad
 * @var array<int, array<string, mixed>> $historySquad
 * @var array<int, array<string, mixed>> $allPlayers
 * @var array<int, array<string, mixed>> $registeredTournaments
 * @var array<int, array<string, mixed>> $availableTournaments
 * @var bool $canManage
 * @var string[] $csvImportErrors
 */
$csrf = \App\Core\Session::csrfToken();
$tUuid = (string) $team['uuid'];
?>

<!-- Team Header -->
<section class="hk-card p-3 p-md-4 mb-4">
    <div class="d-flex flex-column flex-md-row align-items-md-center justify-content-between gap-3">
        <div class="d-flex align-items-center gap-3">
            <?php if (!empty($team['logo_path'])): ?>
                <img src="<?= e((string) $team['logo_path']) ?>" alt="<?= e((string) $team['name']) ?> logo" class="hk-tourn-logo-lg">
            <?php else: ?>
                <div class="hk-tourn-logo-lg hk-tourn-thumb-fallback fs-4" style="background-color: <?= e((string) ($team['primary_color'] ?: '#0B1F4D')) ?>;">
                    <?= e(strtoupper(mb_substr((string) $team['short_name'], 0, 3))) ?>
                </div>
            <?php endif; ?>
            <div>
                <div class="d-flex align-items-center gap-2 mb-1">
                    <span class="hk-status-pill <?= $team['status'] === 'active' ? 'hk-status-completed' : 'hk-status-other' ?>"><?= e(ucfirst((string) $team['status'])) ?></span>
                    <span class="small text-muted"><?= e((string) $team['short_name']) ?></span>
                </div>
                <h1 class="h4 fw-bold mb-0" style="color: var(--hk-primary);"><?= e((string) $team['name']) ?></h1>
                <div class="small text-muted">
                    <?= e((string) ($team['city'] ?: 'City TBD')) ?>
                    &middot; Manager: <?= e((string) ($team['manager_name'] ?: '—')) ?>
                    <?php if (!empty($team['manager_phone'])): ?> (<?= e((string) $team['manager_phone']) ?>)<?php endif; ?>
                </div>
            </div>
        </div>
        <div class="d-flex flex-wrap gap-2">
            <a href="/teams" class="btn btn-outline-secondary btn-sm">All Teams</a>
            <?php if ($canManage): ?>
                <a href="/teams/<?= e($tUuid) ?>/edit" class="btn hk-btn-primary btn-sm px-3">Edit</a>
                <form method="post" action="/teams/<?= e($tUuid) ?>/delete" class="d-inline m-0">
                    <input type="hidden" name="_csrf_token" value="<?= e($csrf) ?>">
                    <button type="submit" class="btn btn-outline-danger btn-sm">Archive / Delete</button>
                </form>
            <?php endif; ?>
        </div>
    </div>

    <?php if ($canManage): ?>
        <form method="post" action="/teams/<?= e($tUuid) ?>/logo" enctype="multipart/form-data" class="row g-2 align-items-center mt-3 pt-3 border-top">
            <input type="hidden" name="_csrf_token" value="<?= e($csrf) ?>">
            <div class="col-12 col-md-auto small fw-semibold">Update Team Logo (PNG/JPEG/WebP, max 2 MB):</div>
            <div class="col-8 col-md-4"><input type="file" name="logo" accept="image/png,image/jpeg,image/webp" required class="form-control form-control-sm"></div>
            <div class="col-4 col-md-auto"><button type="submit" class="btn hk-btn-primary btn-sm">Upload Logo</button></div>
        </form>
    <?php endif; ?>
</section>

<!-- Squad Management -->
<section id="squad" class="hk-card p-3 p-md-4 mb-4">
    <div class="d-flex flex-column flex-md-row align-items-md-center justify-content-between gap-2 mb-3">
        <div>
            <h2 class="h5 fw-bold mb-0">Team Squad (<?= count($activeSquad) ?> active)</h2>
            <p class="small text-muted mb-0">Removing a player preserves historical membership and never modifies completed match Playing XI.</p>
        </div>
    </div>

    <?php if (!empty($csvImportErrors)): ?>
        <div class="alert alert-warning small">
            <strong>CSV Import Warnings:</strong>
            <ul class="mb-0 mt-1">
                <?php foreach ($csvImportErrors as $eLine): ?>
                    <li><?= e((string) $eLine) ?></li>
                <?php endforeach; ?>
            </ul>
        </div>
    <?php endif; ?>

    <?php if ($canManage): ?>
        <div class="row g-3 mb-4 pb-3 border-bottom">
            <div class="col-12 col-lg-7">
                <form method="post" action="/teams/<?= e($tUuid) ?>/squad/add" class="row g-2 align-items-end">
                    <input type="hidden" name="_csrf_token" value="<?= e($csrf) ?>">
                    <div class="col-12 col-md-6">
                        <label for="addPlayerSelect" class="form-label small fw-semibold">Add Existing Player</label>
                        <select id="addPlayerSelect" name="player_uuid" class="form-select form-select-sm" required>
                            <option value="">Choose player...</option>
                            <?php foreach ($allPlayers as $ap): ?>
                                <option value="<?= e((string) $ap['uuid']) ?>"><?= e((string) $ap['full_name']) ?> (<?= e(ucwords(str_replace('_', ' ', (string) $ap['player_role']))) ?>)</option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-4 col-md-2">
                        <label for="addJersey" class="form-label small fw-semibold">Jersey #</label>
                        <input type="number" id="addJersey" name="jersey_number" min="0" max="999" class="form-control form-control-sm">
                    </div>
                    <div class="col-4 col-md-2">
                        <div class="form-check mb-1">
                            <input class="form-check-input" type="checkbox" id="addWk" name="is_wicket_keeper" value="1">
                            <label class="form-check-label small" for="addWk">WK</label>
                        </div>
                    </div>
                    <div class="col-4 col-md-2">
                        <button type="submit" class="btn hk-btn-primary btn-sm w-100">Add</button>
                    </div>
                </form>
            </div>
            <div class="col-12 col-lg-5">
                <form method="post" action="/teams/<?= e($tUuid) ?>/squad/import-csv" enctype="multipart/form-data" class="row g-2 align-items-end">
                    <input type="hidden" name="_csrf_token" value="<?= e($csrf) ?>">
                    <div class="col-8">
                        <label for="squadCsv" class="form-label small fw-semibold">Import Squad CSV (<code>full_name</code> header)</label>
                        <input type="file" id="squadCsv" name="csv_file" accept=".csv,text/csv" required class="form-control form-control-sm">
                    </div>
                    <div class="col-4">
                        <button type="submit" class="btn hk-btn-accent btn-sm w-100">Import</button>
                    </div>
                </form>
            </div>
        </div>
    <?php endif; ?>

    <?php if ($activeSquad === []): ?>
        <div class="hk-empty-state py-3"><div class="small">No active players in this squad yet. Add players or import a CSV above.</div></div>
    <?php else: ?>
        <div class="table-responsive">
            <table class="table table-hover align-middle hk-table mb-0">
                <thead>
                    <tr>
                        <th>Player</th>
                        <th>Role</th>
                        <th>Jersey</th>
                        <th>Style</th>
                        <th>Leadership</th>
                        <?php if ($canManage): ?><th class="text-end">Actions</th><?php endif; ?>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($activeSquad as $m): ?>
                        <tr>
                            <td>
                                <a href="/players/<?= e((string) $m['player_uuid']) ?>" class="fw-semibold text-decoration-none" style="color: var(--hk-primary);">
                                    <?= e((string) $m['full_name']) ?>
                                </a>
                                <?php if (!empty($m['city'])): ?><div class="small text-muted"><?= e((string) $m['city']) ?></div><?php endif; ?>
                            </td>
                            <td class="small"><?= e(ucwords(str_replace('_', ' ', (string) $m['player_role']))) ?><?= !empty($m['is_wicket_keeper']) ? ' (WK)' : '' ?></td>
                            <td class="small"><?= $m['jersey_number'] !== null ? '#' . (int) $m['jersey_number'] : '—' ?></td>
                            <td class="small text-muted"><?= e(ucwords(str_replace('_', ' ', (string) $m['batting_style']))) ?><?= !empty($m['bowling_style']) ? ' / ' . e((string) $m['bowling_style']) : '' ?></td>
                            <td>
                                <?php if (!empty($m['is_captain'])): ?><span class="hk-status-pill hk-status-live">Captain</span><?php endif; ?>
                                <?php if (!empty($m['is_vice_captain'])): ?><span class="hk-status-pill hk-status-upcoming">Vice Captain</span><?php endif; ?>
                                <?php if (empty($m['is_captain']) && empty($m['is_vice_captain'])): ?><span class="small text-muted">Member</span><?php endif; ?>
                            </td>
                            <?php if ($canManage): ?>
                                <td class="text-end text-nowrap">
                                    <?php if (empty($m['is_captain'])): ?>
                                        <form method="post" action="/teams/<?= e($tUuid) ?>/squad/leadership" class="d-inline m-0">
                                            <input type="hidden" name="_csrf_token" value="<?= e($csrf) ?>">
                                            <input type="hidden" name="player_uuid" value="<?= e((string) $m['player_uuid']) ?>">
                                            <input type="hidden" name="role" value="captain">
                                            <button type="submit" class="btn btn-outline-primary btn-sm">Set C</button>
                                        </form>
                                    <?php endif; ?>
                                    <?php if (empty($m['is_vice_captain'])): ?>
                                        <form method="post" action="/teams/<?= e($tUuid) ?>/squad/leadership" class="d-inline m-0">
                                            <input type="hidden" name="_csrf_token" value="<?= e($csrf) ?>">
                                            <input type="hidden" name="player_uuid" value="<?= e((string) $m['player_uuid']) ?>">
                                            <input type="hidden" name="role" value="vice_captain">
                                            <button type="submit" class="btn btn-outline-secondary btn-sm">Set VC</button>
                                        </form>
                                    <?php endif; ?>
                                    <form method="post" action="/teams/<?= e($tUuid) ?>/squad/remove" class="d-inline m-0">
                                        <input type="hidden" name="_csrf_token" value="<?= e($csrf) ?>">
                                        <input type="hidden" name="player_uuid" value="<?= e((string) $m['player_uuid']) ?>">
                                        <button type="submit" class="btn btn-outline-danger btn-sm">Release</button>
                                    </form>
                                </td>
                            <?php endif; ?>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>

    <?php if ($historySquad !== []): ?>
        <details class="mt-3 pt-2 border-top small">
            <summary class="fw-semibold text-muted" style="cursor: pointer;">Historical / Released Squad Members (<?= count($historySquad) ?>)</summary>
            <ul class="list-group list-group-flush mt-2">
                <?php foreach ($historySquad as $hm): ?>
                    <li class="list-group-item px-0 py-1 d-flex justify-content-between">
                        <a href="/players/<?= e((string) $hm['player_uuid']) ?>" class="text-decoration-none"><?= e((string) $hm['full_name']) ?></a>
                        <span class="hk-status-pill hk-status-other"><?= e(ucfirst((string) $hm['membership_status'])) ?></span>
                    </li>
                <?php endforeach; ?>
            </ul>
        </details>
    <?php endif; ?>
</section>

<!-- Tournament Registration -->
<section id="tournaments" class="hk-card p-3 p-md-4">
    <h2 class="h5 fw-bold mb-1">Tournament Registrations</h2>
    <p class="small text-muted mb-3">Register this team into any active organization tournament.</p>

    <?php if ($canManage && $availableTournaments !== []): ?>
        <form method="post" action="/teams/<?= e($tUuid) ?>/tournaments/register" class="row g-2 mb-3 pb-3 border-bottom align-items-end">
            <input type="hidden" name="_csrf_token" value="<?= e($csrf) ?>">
            <div class="col-8 col-md-6">
                <label for="regTourn" class="form-label small fw-semibold">Select Tournament</label>
                <select id="regTourn" name="tournament_uuid" class="form-select form-select-sm" required>
                    <option value="">Choose tournament...</option>
                    <?php foreach ($availableTournaments as $at): ?>
                        <option value="<?= e((string) $at['uuid']) ?>"><?= e((string) $at['name']) ?> (<?= e(ucfirst((string) $at['status'])) ?>)</option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-4 col-md-auto">
                <button type="submit" class="btn hk-btn-accent btn-sm px-3">Register Team</button>
            </div>
        </form>
    <?php elseif ($canManage && $registeredTournaments !== []): ?>
        <p class="small text-muted mb-3 pb-3 border-bottom">This team is already registered in every open tournament.</p>
    <?php endif; ?>

    <?php if ($registeredTournaments === []): ?>
        <div class="hk-empty-state py-3"><div class="small">This team is not registered in any tournament yet.</div></div>
    <?php else: ?>
        <div class="table-responsive">
            <table class="table table-sm hk-table mb-0">
                <thead>
                    <tr>
                        <th>Tournament</th>
                        <th>Group</th>
                        <th>Tournament Status</th>
                        <th>Registration</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($registeredTournaments as $rt): ?>
                        <tr>
                            <td><a href="/tournaments/<?= e((string) $rt['tournament_uuid']) ?>" class="fw-semibold text-decoration-none" style="color: var(--hk-primary);"><?= e((string) $rt['tournament_name']) ?></a></td>
                            <td class="small"><?= e((string) ($rt['group_name'] ?: 'Unassigned')) ?></td>
                            <td><span class="hk-status-pill hk-status-other"><?= e(ucfirst((string) $rt['tournament_status'])) ?></span></td>
                            <td><span class="hk-status-pill hk-status-completed"><?= e(ucfirst((string) $rt['reg_status'])) ?></span></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>
