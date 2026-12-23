<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\TenantContext;
use App\Repositories\DashboardRepository;
use App\Repositories\OrganizationRepository;

/**
 * Single Source of Truth for Organizer Dashboard Business Logic &
 * Permission-Based Sidebar Navigation.
 */
final class DashboardService
{
    public const ALLOWED_MATCH_STATUS_FILTERS = [
        'all'       => [],
        'upcoming'  => ['scheduled', 'toss'],
        'live'      => ['live', 'innings_break', 'super_over'],
        'completed' => ['completed', 'tied', 'no_result', 'abandoned'],
    ];

    /** @var array<string, array{title: string, phase: string, description: string, permissions: string[]}> */
    public const MODULE_CATALOG = [
        'tournaments'  => ['title' => 'Tournaments',  'phase' => 'Live', 'description' => 'Create and manage multi-format cricket tournaments (32+ teams, stages, groups, and rules).', 'permissions' => ['tournaments.view']],
        'teams'        => ['title' => 'Teams',        'phase' => 'Live', 'description' => 'Manage reusable teams, branding, managers, and tournament entries.', 'permissions' => ['teams.manage', 'tournaments.view']],
        'players'      => ['title' => 'Players',      'phase' => 'Live', 'description' => 'Manage player registry, batting/bowling styles, and squads.', 'permissions' => ['teams.manage', 'tournaments.view']],
        'venues'       => ['title' => 'Venues',       'phase' => 'Live', 'description' => 'Configure cricket grounds, pitch metadata, and venue capacity.', 'permissions' => ['tournaments.manage', 'tournaments.view']],
        'fixtures'     => ['title' => 'Fixtures',     'phase' => 'Live', 'description' => 'Generate and schedule group, league, playoff, and knockout fixtures.', 'permissions' => ['matches.manage', 'tournaments.view']],
        'matches'      => ['title' => 'Matches',      'phase' => 'Live', 'description' => 'Manage toss, playing XI, match officials, and match status.', 'permissions' => ['matches.manage', 'tournaments.view']],
        'live-scoring' => ['title' => 'Live Scoring', 'phase' => 'Live', 'description' => 'Mobile-first ball-by-ball scorer powered by the dedicated ScoringEngine.', 'permissions' => ['scoring.live', 'scoring.assist']],
        'points-table' => ['title' => 'Points Table', 'phase' => 'Live', 'description' => 'Automatic standings and Net Run Rate computed from integer legal balls.', 'permissions' => ['tournaments.view']],
        'statistics'   => ['title' => 'Statistics',   'phase' => 'Live', 'description' => 'Batting, bowling, and fielding leaderboards rebuilt from ball_events.', 'permissions' => ['tournaments.view']],
        'awards'       => ['title' => 'Awards',       'phase' => 'Live', 'description' => 'Manage Player of the Match, MVP, and tournament awards.', 'permissions' => ['tournaments.view']],
        'streaming'    => ['title' => 'Streaming',    'phase' => 'Live', 'description' => 'Manage YouTube Live embeds and restricted OBS overlay tokens.', 'permissions' => ['overlay.tokens.manage', 'matches.manage']],
        'scorers'      => ['title' => 'Scorers',      'phase' => 'Live', 'description' => 'Assign Official Scorers and Assistant Scorers to organization matches.', 'permissions' => ['org.members.view']],
        'reports'      => ['title' => 'Reports',      'phase' => 'Live', 'description' => 'Exportable score summaries, attendance, and organization audit reports.', 'permissions' => ['audit.view', 'tournaments.view']],
    ];

    private DashboardRepository $repo;
    private OrganizationRepository $orgs;

    public function __construct(?DashboardRepository $repo = null, ?OrganizationRepository $orgs = null)
    {
        $this->repo = $repo ?? new DashboardRepository();
        $this->orgs = $orgs ?? new OrganizationRepository();
    }

    /**
     * Build the full 15-item sidebar filtered strictly by active organization permissions.
     *
     * @return array<int, array{key: string, label: string, href: string, icon: string}>
     */
    public function buildSidebarMenu(): array
    {
        $items = [
            ['key' => 'dashboard',    'label' => 'Dashboard',             'href' => '/dashboard',                  'icon' => 'grid',     'perms' => ['org.profile.view']],
            ['key' => 'setup',        'label' => 'Setup Guide / गाइड',     'href' => '/dashboard/setup',            'icon' => 'check',    'perms' => ['tournaments.manage', 'matches.manage']],
            ['key' => 'tournaments',  'label' => 'Tournaments',           'href' => '/tournaments',                  'icon' => 'trophy', 'perms' => ['tournaments.view']],
            ['key' => 'teams',        'label' => 'Teams',                 'href' => '/teams',                        'icon' => 'shield', 'perms' => ['teams.manage', 'tournaments.view']],
            ['key' => 'players',      'label' => 'Players',               'href' => '/players',                      'icon' => 'users',  'perms' => ['teams.manage', 'tournaments.view']],
            ['key' => 'venues',       'label' => 'Venues',                'href' => '/venues',                       'icon' => 'pin',    'perms' => ['tournaments.manage', 'tournaments.view']],
            ['key' => 'fixtures',     'label' => 'Fixtures',              'href' => '/fixtures',                     'icon' => 'cal',    'perms' => ['matches.manage', 'tournaments.view']],
            ['key' => 'matches',      'label' => 'Matches',               'href' => '/matches',                      'icon' => 'play',   'perms' => ['matches.manage', 'tournaments.view']],
            ['key' => 'live-scoring', 'label' => 'Live Scoring',          'href' => '/scoring',                      'icon' => 'bolt',   'perms' => ['scoring.live', 'scoring.assist']],
            ['key' => 'points-table', 'label' => 'Points Table',          'href' => '/points-table',               'icon' => 'list',   'perms' => ['tournaments.view']],
            ['key' => 'statistics',   'label' => 'Statistics',            'href' => '/statistics',                 'icon' => 'chart',  'perms' => ['tournaments.view']],
            ['key' => 'awards',       'label' => 'Awards',                'href' => '/awards',                     'icon' => 'award',  'perms' => ['tournaments.view']],
            ['key' => 'streaming',     'label' => 'Streaming & OBS',       'href' => '/streaming',                    'icon' => 'video',  'perms' => ['overlay.tokens.manage', 'matches.manage']],
            ['key' => 'director',      'label' => 'OBS Director & Clips',  'href' => '/director',                     'icon' => 'play',   'perms' => ['matches.manage']],
            ['key' => 'registrations', 'label' => 'Team Reg & QR',         'href' => '/registrations',                'icon' => 'users',  'perms' => ['teams.manage', 'tournaments.manage']],
            ['key' => 'finances',      'label' => 'Fees & Sponsors',       'href' => '/finances',                     'icon' => 'award',  'perms' => ['tournaments.view']],
            ['key' => 'auction',       'label' => 'Live Auction Room',     'href' => '/auction',                      'icon' => 'trophy', 'perms' => ['tournaments.manage']],
            ['key' => 'officials',     'label' => 'Officials & Clashes',   'href' => '/officials',                    'icon' => 'cal',    'perms' => ['matches.manage']],
            ['key' => 'polls',         'label' => 'Fan Polls',             'href' => '/polls',                        'icon' => 'chart',  'perms' => ['matches.manage']],
            ['key' => 'app-settings',  'label' => 'Mobile App & APK',      'href' => '/app-settings',                 'icon' => 'bolt',   'perms' => ['org.settings.manage']],
            ['key' => 'scorers',       'label' => 'Scorers',               'href' => '/scorers',                      'icon' => 'check',  'perms' => ['org.members.view']],
            ['key' => 'reports',       'label' => 'Reports & Exports',     'href' => '/reports',                      'icon' => 'file',   'perms' => ['audit.view', 'tournaments.view']],
            ['key' => 'settings',      'label' => 'Organization Settings', 'href' => '/organization/settings',      'icon' => 'gear',   'perms' => ['org.settings.manage', 'org.profile.view']],
        ];

        $visible = [];
        foreach ($items as $item) {
            if (self::hasAnyPermission($item['perms'])) {
                $visible[] = [
                    'key'   => $item['key'],
                    'label' => $item['label'],
                    'href'  => $item['href'],
                    'icon'  => $item['icon'],
                ];
            }
        }
        return $visible;
    }

    /**
     * Build permission-aware quick actions for the verified organization.
     *
     * @return array<int, array{label: string, href: string, style: string}>
     */
    public function buildQuickActions(): array
    {
        $actions = [];
        if (TenantContext::hasPermission('tournaments.manage')) {
            $actions[] = ['label' => 'Create Tournament', 'href' => '/tournaments/create', 'style' => 'accent'];
            $actions[] = ['label' => 'Tournaments', 'href' => '/tournaments', 'style' => 'outline'];
        }
        if (TenantContext::hasPermission('matches.manage')) {
            $actions[] = ['label' => 'Schedule Match', 'href' => '/matches/create', 'style' => 'primary'];
            $actions[] = ['label' => 'Generate Fixtures', 'href' => '/fixtures', 'style' => 'outline'];
        }
        if (TenantContext::hasPermission('org.members.invite')) {
            $actions[] = ['label' => 'Invite Member / Scorer', 'href' => '/organization/members', 'style' => 'primary'];
        }
        if (TenantContext::hasPermission('org.settings.manage')) {
            $actions[] = ['label' => 'Organization Settings', 'href' => '/organization/settings', 'style' => 'outline'];
        }
        if (TenantContext::hasPermission('scoring.live')) {
            $actions[] = ['label' => 'Live Scoring', 'href' => '/scoring', 'style' => 'outline'];
        }
        $actions[] = ['label' => 'Switch Organization', 'href' => '/organizations', 'style' => 'outline'];
        return $actions;
    }

    /**
     * Assemble the complete tenant-scoped dashboard payload.
     *
     * @return array<string, mixed>
     */
    public function getOverview(
        int $organizationId,
        string $search = '',
        string $filter = 'all',
        int $page = 1,
        int $perPage = 10
    ): array {
        $cleanSearch = self::sanitizeSearch($search);
        $safeFilter = array_key_exists($filter, self::ALLOWED_MATCH_STATUS_FILTERS) ? $filter : 'all';
        $safePage = max(1, $page);
        $safePerPage = max(1, min(50, $perPage));

        $counts = $this->repo->getOverviewCounts($organizationId);
        $upcoming = $this->repo->getMatches($organizationId, ['scheduled', 'toss'], '', 1, 5, 'ASC');
        $live = $this->repo->getMatches($organizationId, ['live', 'innings_break', 'super_over'], '', 1, 5, 'ASC');
        $recentResults = $this->repo->getMatches($organizationId, ['completed', 'tied', 'no_result'], '', 1, 5, 'DESC');

        $filteredStatuses = self::ALLOWED_MATCH_STATUS_FILTERS[$safeFilter];
        $filteredDir = $safeFilter === 'completed' ? 'DESC' : 'ASC';
        $directory = $this->repo->getMatches($organizationId, $filteredStatuses, $cleanSearch, $safePage, $safePerPage, $filteredDir);
        $totalPages = max(1, (int) ceil($directory['total'] / $safePerPage));

        $orgRow = $this->orgs->findByIdScoped($organizationId);
        $orgSummary = is_array($orgRow) ? [
            'uuid'      => $orgRow['uuid'] ?? '',
            'name'      => $orgRow['name'] ?? '',
            'slug'      => $orgRow['slug'] ?? '',
            'logo_path' => $orgRow['logo_path'] ?? null,
            'timezone'  => $orgRow['timezone'] ?? 'UTC',
            'status'    => $orgRow['status'] ?? 'active',
        ] : null;

        $canViewAudit = TenantContext::hasPermission('audit.view');
        $activities = [];
        if ($canViewAudit) {
            foreach ($this->repo->getRecentActivities($organizationId, 10) as $row) {
                $activities[] = [
                    'action'      => (string) ($row['action'] ?? ''),
                    'entity_type' => (string) ($row['entity_type'] ?? ''),
                    'actor_name'  => (string) ($row['actor_name'] ?? 'System'),
                    'created_at'  => (string) ($row['created_at'] ?? ''),
                ];
            }
        }

        return [
            'organization'      => $orgSummary,
            'counts'            => $counts,
            'upcoming_matches'  => $upcoming['items'],
            'live_matches'      => $live['items'],
            'recent_results'    => $recentResults['items'],
            'can_view_audit'    => $canViewAudit,
            'recent_activities' => $activities,
            'match_directory'   => [
                'items'       => $directory['items'],
                'total'       => $directory['total'],
                'page'        => $safePage,
                'per_page'    => $safePerPage,
                'total_pages' => $totalPages,
                'filter'      => $safeFilter,
                'search'      => $cleanSearch,
            ],
            'quick_actions'     => $this->buildQuickActions(),
        ];
    }

    /** @return array<string, mixed>|null */
    public function getModuleShellData(int $organizationId, string $moduleKey): ?array
    {
        if (!isset(self::MODULE_CATALOG[$moduleKey])) {
            return null;
        }
        $meta = self::MODULE_CATALOG[$moduleKey];
        if (!self::hasAnyPermission($meta['permissions'])) {
            return ['forbidden' => true] + $meta;
        }

        return [
            'forbidden'    => false,
            'key'          => $moduleKey,
            'title'        => $meta['title'],
            'phase'        => $meta['phase'],
            'description'  => $meta['description'],
            'record_count' => $this->repo->getModuleRecordCount($organizationId, $moduleKey),
        ];
    }

    public static function sanitizeSearch(string $search): string
    {
        return mb_substr(trim($search), 0, 80);
    }

    /** @param string[] $permissions */
    public static function hasAnyPermission(array $permissions): bool
    {
        foreach ($permissions as $perm) {
            if (TenantContext::hasPermission($perm)) {
                return true;
            }
        }
        return false;
    }
}
