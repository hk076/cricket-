<?php
/**
 * Phase 4 — Organizer Dashboard Overview View
 * All metrics strictly reflect the authenticated organization's database.
 *
 * @var array<string, mixed> $overview
 */
$org = is_array($overview['organization'] ?? null) ? $overview['organization'] : [];
$counts = is_array($overview['counts'] ?? null) ? $overview['counts'] : [];
$upcomingMatches = is_array($overview['upcoming_matches'] ?? null) ? $overview['upcoming_matches'] : [];
$liveMatches = is_array($overview['live_matches'] ?? null) ? $overview['live_matches'] : [];
$recentResults = is_array($overview['recent_results'] ?? null) ? $overview['recent_results'] : [];
$canViewAudit = !empty($overview['can_view_audit']);
$recentActivities = is_array($overview['recent_activities'] ?? null) ? $overview['recent_activities'] : [];
$directory = is_array($overview['match_directory'] ?? null) ? $overview['match_directory'] : [];
$dirItems = is_array($directory['items'] ?? null) ? $directory['items'] : [];
$dirPage = (int) ($directory['page'] ?? 1);
$dirPerPage = (int) ($directory['per_page'] ?? 10);
$dirTotal = (int) ($directory['total'] ?? 0);
$dirTotalPages = (int) ($directory['total_pages'] ?? 1);
$dirFilter = (string) ($directory['filter'] ?? 'all');
$dirSearch = (string) ($directory['search'] ?? '');
$quickActions = is_array($overview['quick_actions'] ?? null) ? $overview['quick_actions'] : [];

$statusBadgeClass = static function (string $status): string {
    if (in_array($status, ['live', 'innings_break', 'super_over'], true)) {
        return 'hk-status-pill hk-status-live';
    }
    if (in_array($status, ['scheduled', 'toss'], true)) {
        return 'hk-status-pill hk-status-upcoming';
    }
    if (in_array($status, ['completed', 'tied', 'no_result'], true)) {
        return 'hk-status-pill hk-status-completed';
    }
    return 'hk-status-pill hk-status-other';
};

$formatUtc = static function (?string $dt): string {
    if (!$dt) {
        return 'TBD';
    }
    return utc_to_local($dt);
};
?>

<!-- Overview Hero & Quick Actions -->
<section class="hk-hero p-3 p-md-4 mb-4">
    <div class="d-flex flex-column flex-md-row align-items-md-center justify-content-between gap-3">
        <div>
            <div class="small text-white-50 text-uppercase fw-semibold">Organizer Overview</div>
            <h1 class="h3 fw-bold mb-1"><?= e((string) ($org['name'] ?? 'Organization Dashboard')) ?></h1>
            <p class="mb-0 small text-white-75">
                Live organization metrics scoped strictly to your verified tenant workspace.
                Timezone: <?= e((string) ($org['timezone'] ?? 'UTC')) ?>
            </p>
        </div>
        <div class="d-flex flex-wrap gap-2">
            <?php foreach ($quickActions as $action): ?>
                <?php
                    $btnClass = match ((string) ($action['style'] ?? 'outline')) {
                        'accent'  => 'btn hk-btn-accent btn-sm px-3',
                        'primary' => 'btn btn-light btn-sm px-3 fw-semibold',
                        default   => 'btn btn-outline-light btn-sm px-3',
                    };
                ?>
                <a href="<?= e((string) ($action['href'] ?? '/dashboard')) ?>" class="<?= $btnClass ?>">
                    <?= e((string) ($action['label'] ?? '')) ?>
                </a>
            <?php endforeach; ?>
        </div>
    </div>
</section>

<?php if (!empty($guide)): ?>
    <?php $guideCompact = ($guide['next'] ?? null) === null || (int) $guide['done'] >= 3; ?>
    <?php require APP_PATH . '/Views/partials/setup-guide.php'; ?>
<?php endif; ?>

<!-- KPI Stat Cards -->
<section class="row g-3 mb-4" aria-label="Organization metrics">
    <?php
        $statCards = [
            ['key' => 'total_tournaments',  'label' => 'Total Tournaments',  'value' => (int) ($counts['total_tournaments'] ?? 0),  'sub' => 'All organization events', 'variant' => 'default'],
            ['key' => 'active_tournaments', 'label' => 'Active Tournaments', 'value' => (int) ($counts['active_tournaments'] ?? 0), 'sub' => 'Registration or live',    'variant' => 'accent'],
            ['key' => 'upcoming_matches',   'label' => 'Upcoming Matches',   'value' => (int) ($counts['upcoming_matches'] ?? 0),   'sub' => 'Scheduled or toss',       'variant' => 'default'],
            ['key' => 'live_matches',       'label' => 'Live Matches',       'value' => (int) ($counts['live_matches'] ?? 0),       'sub' => 'In progress right now',   'variant' => 'live'],
            ['key' => 'total_teams',        'label' => 'Total Teams',        'value' => (int) ($counts['total_teams'] ?? 0),        'sub' => 'Active squads',           'variant' => 'default'],
            ['key' => 'total_players',      'label' => 'Total Players',      'value' => (int) ($counts['total_players'] ?? 0),      'sub' => 'Registered players',      'variant' => 'accent'],
        ];
        foreach ($statCards as $card) {
            $statKey = $card['key'];
            $statLabel = $card['label'];
            $statValue = $card['value'];
            $statSub = $card['sub'];
            $statVariant = $card['variant'];
            require APP_PATH . '/Views/partials/stat-card.php';
        }
    ?>
</section>

<!-- Live, Upcoming & Recent Results Panels -->
<section class="row g-3 mb-4">
    <!-- Live Matches -->
    <div class="col-12 col-xl-4">
        <div class="hk-card p-3 h-100">
            <div class="d-flex justify-content-between align-items-center mb-3">
                <h2 class="h6 fw-bold mb-0">Live Matches</h2>
                <span class="hk-status-pill hk-status-live"><?= count($liveMatches) ?> Live</span>
            </div>
            <?php if ($liveMatches === []): ?>
                <div class="hk-empty-state">
                    <div class="fw-semibold mb-1">No live matches right now</div>
                    <div class="small">Matches currently in play will appear here automatically.</div>
                </div>
            <?php else: ?>
                <div class="list-group list-group-flush">
                    <?php foreach ($liveMatches as $m): ?>
                        <div class="list-group-item px-0">
                            <div class="d-flex justify-content-between align-items-start gap-2">
                                <div class="fw-semibold small"><?= e((string) ($m['team_a_name'] ?? 'Team A')) ?> vs <?= e((string) ($m['team_b_name'] ?? 'Team B')) ?></div>
                                <span class="<?= $statusBadgeClass((string) ($m['status'] ?? '')) ?>"><?= e(str_replace('_', ' ', (string) ($m['status'] ?? ''))) ?></span>
                            </div>
                            <div class="small text-muted"><?= e((string) ($m['tournament_name'] ?? '')) ?> &middot; <?= e((string) ($m['venue_name'] ?? 'Venue TBD')) ?></div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <!-- Upcoming Matches -->
    <div class="col-12 col-xl-4">
        <div class="hk-card p-3 h-100">
            <div class="d-flex justify-content-between align-items-center mb-3">
                <h2 class="h6 fw-bold mb-0">Upcoming Matches</h2>
                <span class="hk-status-pill hk-status-upcoming"><?= (int) ($counts['upcoming_matches'] ?? 0) ?> Total</span>
            </div>
            <?php if ($upcomingMatches === []): ?>
                <div class="hk-empty-state">
                    <div class="fw-semibold mb-1">No upcoming fixtures</div>
                    <div class="small">Scheduled matches for your organization will appear here.</div>
                </div>
            <?php else: ?>
                <div class="list-group list-group-flush">
                    <?php foreach ($upcomingMatches as $m): ?>
                        <div class="list-group-item px-0">
                            <div class="d-flex justify-content-between align-items-start gap-2">
                                <div class="fw-semibold small"><?= e((string) ($m['team_a_name'] ?? 'Team A')) ?> vs <?= e((string) ($m['team_b_name'] ?? 'Team B')) ?></div>
                                <span class="<?= $statusBadgeClass((string) ($m['status'] ?? '')) ?>"><?= e(str_replace('_', ' ', (string) ($m['status'] ?? ''))) ?></span>
                            </div>
                            <div class="small text-muted"><?= e((string) ($m['tournament_name'] ?? '')) ?> &middot; <?= e($formatUtc($m['scheduled_at_utc'] ?? null)) ?></div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <!-- Recent Match Results -->
    <div class="col-12 col-xl-4">
        <div class="hk-card p-3 h-100">
            <div class="d-flex justify-content-between align-items-center mb-3">
                <h2 class="h6 fw-bold mb-0">Recent Match Results</h2>
                <span class="hk-status-pill hk-status-completed">Completed</span>
            </div>
            <?php if ($recentResults === []): ?>
                <div class="hk-empty-state">
                    <div class="fw-semibold mb-1">No completed results yet</div>
                    <div class="small">Finished match outcomes will be summarized here.</div>
                </div>
            <?php else: ?>
                <div class="list-group list-group-flush">
                    <?php foreach ($recentResults as $m): ?>
                        <div class="list-group-item px-0">
                            <div class="d-flex justify-content-between align-items-start gap-2">
                                <div class="fw-semibold small"><?= e((string) ($m['team_a_name'] ?? 'Team A')) ?> vs <?= e((string) ($m['team_b_name'] ?? 'Team B')) ?></div>
                                <span class="<?= $statusBadgeClass((string) ($m['status'] ?? '')) ?>"><?= e(str_replace('_', ' ', (string) ($m['status'] ?? ''))) ?></span>
                            </div>
                            <div class="small text-muted"><?= e((string) ($m['result_summary'] ?? 'Result recorded')) ?></div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
    </div>
</section>

<!-- Searchable, Filterable & Paginated Match Directory -->
<section class="hk-card p-3 p-md-4 mb-4">
    <div class="d-flex flex-column flex-md-row align-items-md-center justify-content-between gap-2 mb-3">
        <div>
            <h2 class="h5 fw-bold mb-0">Match Directory</h2>
            <p class="small text-muted mb-0">Search by team, tournament, or match title and filter by match status.</p>
        </div>
        <div class="small text-muted" id="hkMatchMeta">
            Showing page <?= $dirPage ?> of <?= $dirTotalPages ?> (<?= $dirTotal ?> total matches)
        </div>
    </div>

    <form id="hkMatchDirectoryForm"
          method="get"
          action="/dashboard"
          class="row g-2 mb-3"
          data-page="<?= $dirPage ?>"
          data-per-page="<?= $dirPerPage ?>">
        <div class="col-12 col-md-6 col-lg-5">
            <label for="hkMatchSearch" class="visually-hidden">Search matches</label>
            <input type="search"
                   id="hkMatchSearch"
                   name="search"
                   value="<?= e($dirSearch) ?>"
                   maxlength="80"
                   class="form-control form-control-sm"
                   placeholder="Search tournament, team, or match title...">
        </div>
        <div class="col-8 col-md-3 col-lg-3">
            <label for="hkMatchFilter" class="visually-hidden">Filter by status</label>
            <select id="hkMatchFilter" name="filter" class="form-select form-select-sm">
                <option value="all"<?= $dirFilter === 'all' ? ' selected' : '' ?>>All Statuses</option>
                <option value="upcoming"<?= $dirFilter === 'upcoming' ? ' selected' : '' ?>>Upcoming</option>
                <option value="live"<?= $dirFilter === 'live' ? ' selected' : '' ?>>Live</option>
                <option value="completed"<?= $dirFilter === 'completed' ? ' selected' : '' ?>>Completed</option>
            </select>
        </div>
        <div class="col-4 col-md-3 col-lg-4 d-flex gap-2">
            <button type="submit" class="btn hk-btn-primary btn-sm px-3">Filter</button>
            <button type="button" id="hkMatchReset" class="btn btn-outline-secondary btn-sm">Reset</button>
        </div>
    </form>

    <!-- Loading State -->
    <div id="hkMatchLoading" class="text-center py-4 d-none" role="status" aria-live="polite">
        <div class="spinner-border spinner-border-sm text-primary me-2" aria-hidden="true"></div>
        <span class="small text-muted">Loading organization matches...</span>
    </div>

    <!-- Error State -->
    <div id="hkMatchError" class="alert alert-danger py-2 small d-none" role="alert">
        <span id="hkMatchErrorText">Unable to load matches right now.</span>
    </div>

    <!-- Empty State -->
    <div id="hkMatchEmpty" class="hk-empty-state<?= $dirItems === [] ? '' : ' d-none' ?>">
        <div class="fw-semibold mb-1">No matches found</div>
        <div class="small">Adjust your search or status filter, or schedule fixtures in an upcoming phase.</div>
    </div>

    <!-- Data Table -->
    <div id="hkMatchTableWrap" class="table-responsive<?= $dirItems === [] ? ' d-none' : '' ?>">
        <table class="table table-hover align-middle hk-table mb-0">
            <thead>
                <tr>
                    <th>Match</th>
                    <th>Tournament</th>
                    <th>Venue</th>
                    <th>Schedule (<?= e(app_tz_label()) ?>)</th>
                    <th>Status</th>
                    <th>Result</th>
                </tr>
            </thead>
            <tbody id="hkMatchTableBody">
                <?php foreach ($dirItems as $m): ?>
                    <?php
                        $vsLabel = ((string) ($m['team_a_name'] ?? 'Team A')) . ' vs ' . ((string) ($m['team_b_name'] ?? 'Team B'));
                        $displayTitle = !empty($m['title']) ? (string) $m['title'] : $vsLabel;
                    ?>
                    <tr>
                        <td>
                            <div class="fw-semibold"><?= e($displayTitle) ?></div>
                            <div class="small text-muted">
                                <?php if (!empty($m['match_number'])): ?>Match #<?= (int) $m['match_number'] ?> &middot; <?php endif; ?>
                                <?= e($vsLabel) ?>
                            </div>
                        </td>
                        <td class="text-nowrap"><?= e((string) ($m['tournament_name'] ?? '—')) ?></td>
                        <td><?= e((string) ($m['venue_name'] ?? 'TBD')) ?></td>
                        <td class="small text-nowrap"><?= e($formatUtc($m['completed_at_utc'] ?? $m['scheduled_at_utc'] ?? null)) ?></td>
                        <td>
                            <span class="<?= $statusBadgeClass((string) ($m['status'] ?? '')) ?>">
                                <?= e(str_replace('_', ' ', (string) ($m['status'] ?? ''))) ?>
                            </span>
                        </td>
                        <td class="small text-muted"><?= e((string) ($m['result_summary'] ?? '—')) ?></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>

    <nav class="mt-3" aria-label="Match directory pagination">
        <ul class="pagination pagination-sm justify-content-end mb-0" id="hkMatchPagination">
            <?php if ($dirTotalPages > 1): ?>
                <?php
                    $baseQuery = ['filter' => $dirFilter];
                    if ($dirSearch !== '') {
                        $baseQuery['search'] = $dirSearch;
                    }
                    $prevQuery = http_build_query($baseQuery + ['page' => max(1, $dirPage - 1)]);
                    $nextQuery = http_build_query($baseQuery + ['page' => min($dirTotalPages, $dirPage + 1)]);
                ?>
                <li class="page-item<?= $dirPage <= 1 ? ' disabled' : '' ?>">
                    <a class="page-link" href="/dashboard?<?= e($prevQuery) ?>">Prev</a>
                </li>
                <?php for ($p = max(1, $dirPage - 2); $p <= min($dirTotalPages, $dirPage + 2); $p++): ?>
                    <li class="page-item<?= $p === $dirPage ? ' active' : '' ?>">
                        <a class="page-link" href="/dashboard?<?= e(http_build_query($baseQuery + ['page' => $p])) ?>"><?= $p ?></a>
                    </li>
                <?php endfor; ?>
                <li class="page-item<?= $dirPage >= $dirTotalPages ? ' disabled' : '' ?>">
                    <a class="page-link" href="/dashboard?<?= e($nextQuery) ?>">Next</a>
                </li>
            <?php endif; ?>
        </ul>
    </nav>
</section>

<!-- Recent Activities (Audit-Permission Gated) -->
<?php if ($canViewAudit): ?>
<section class="hk-card p-3 p-md-4">
    <div class="d-flex justify-content-between align-items-center mb-3">
        <h2 class="h5 fw-bold mb-0">Recent Activities</h2>
        <span class="small text-muted">Latest 10 organization events</span>
    </div>
    <?php if ($recentActivities === []): ?>
        <div class="hk-empty-state">
            <div class="fw-semibold mb-1">No recent activity recorded</div>
            <div class="small">Administrative actions in your organization will be logged here.</div>
        </div>
    <?php else: ?>
        <div class="table-responsive">
            <table class="table table-sm table-hover align-middle hk-table mb-0">
                <thead>
                    <tr>
                        <th>Action</th>
                        <th>Entity</th>
                        <th>Actor</th>
                        <th>Timestamp (<?= e(app_tz_label()) ?>)</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($recentActivities as $act): ?>
                        <tr>
                            <td class="fw-semibold small"><?= e((string) ($act['action'] ?? '')) ?></td>
                            <td class="small text-muted"><?= e((string) ($act['entity_type'] ?? '')) ?></td>
                            <td class="small"><?= e((string) ($act['actor_name'] ?? 'System')) ?></td>
                            <td class="small text-muted text-nowrap"><?= e($formatUtc($act['created_at'] ?? null)) ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>
<?php endif; ?>
