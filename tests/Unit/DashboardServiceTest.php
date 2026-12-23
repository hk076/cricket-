<?php

declare(strict_types=1);

use App\Core\TenantContext;
use App\Services\DashboardService;

$service = new DashboardService();

// Helper to extract sidebar item keys
$keysOf = static fn (array $menu): array => array_map(static fn (array $item): string => $item['key'], $menu);

// 1. Organization Owner sees ALL 15 sidebar items
TenantContext::set(
    1,
    101,
    'org_owner',
    false,
    [
        'org.profile.view', 'org.settings.manage', 'org.logo.manage',
        'org.members.view', 'org.members.invite', 'org.members.manage',
        'tournaments.view', 'tournaments.manage', 'teams.manage',
        'matches.manage', 'scoring.live', 'scoring.assist', 'scoring.correct',
        'overlay.tokens.manage', 'audit.view',
    ],
    'uuid-org-a',
    'Org A'
);
$ownerKeys = $keysOf($service->buildSidebarMenu());
assertSame(23, count($ownerKeys), 'Organization Owner sees all 23 sidebar menu items (incl. Setup Guide)');
assertTrue(in_array('setup', $ownerKeys, true), 'Owner sees Setup Guide');
assertTrue(in_array('auction', $ownerKeys, true), 'Owner sees Live Auction Room');
assertTrue(in_array('officials', $ownerKeys, true), 'Owner sees Officials & Clashes');
assertTrue(in_array('polls', $ownerKeys, true), 'Owner sees Fan Polls');
assertTrue(in_array('app-settings', $ownerKeys, true), 'Owner sees Mobile App & APK');
assertTrue(in_array('live-scoring', $ownerKeys, true), 'Owner sees Live Scoring');
assertTrue(in_array('streaming', $ownerKeys, true), 'Owner sees Streaming');
assertTrue(in_array('scorers', $ownerKeys, true), 'Owner sees Scorers');

// 2. Scorer sees Live Scoring, hides Streaming & Scorers
TenantContext::set(
    2,
    101,
    'scorer',
    false,
    ['org.profile.view', 'tournaments.view', 'scoring.live', 'scoring.assist', 'scoring.correct'],
    'uuid-org-a',
    'Org A'
);
$scorerKeys = $keysOf($service->buildSidebarMenu());
assertSame(14, count($scorerKeys), 'Scorer sees 14 permission-allowed sidebar items');
assertTrue(in_array('live-scoring', $scorerKeys, true), 'Scorer sees Live Scoring');
assertTrue(!in_array('streaming', $scorerKeys, true), 'Scorer does NOT see Streaming');
assertTrue(!in_array('scorers', $scorerKeys, true), 'Scorer does NOT see Scorers');

// 3. Assistant Scorer sees Live Scoring, hides Streaming & Scorers
TenantContext::set(
    3,
    101,
    'assistant_scorer',
    false,
    ['org.profile.view', 'tournaments.view', 'scoring.assist'],
    'uuid-org-a',
    'Org A'
);
$assistantKeys = $keysOf($service->buildSidebarMenu());
assertTrue(in_array('live-scoring', $assistantKeys, true), 'Assistant Scorer sees Live Scoring');
assertTrue(!in_array('streaming', $assistantKeys, true), 'Assistant Scorer does NOT see Streaming');
assertTrue(!in_array('scorers', $assistantKeys, true), 'Assistant Scorer does NOT see Scorers');

// 4. Team Manager sees Teams/Players, hides Live Scoring, Streaming, Scorers
TenantContext::set(
    4,
    101,
    'team_mgr',
    false,
    ['org.profile.view', 'tournaments.view', 'teams.manage'],
    'uuid-org-a',
    'Org A'
);
$teamMgrKeys = $keysOf($service->buildSidebarMenu());
assertSame(14, count($teamMgrKeys), 'Team Manager sees 14 permission-allowed sidebar items');
assertTrue(in_array('teams', $teamMgrKeys, true), 'Team Manager sees Teams');
assertTrue(!in_array('live-scoring', $teamMgrKeys, true), 'Team Manager does NOT see Live Scoring');
assertTrue(!in_array('streaming', $teamMgrKeys, true), 'Team Manager does NOT see Streaming');
assertTrue(!in_array('scorers', $teamMgrKeys, true), 'Team Manager does NOT see Scorers');

// 5. Player sees minimal read-only menu & is blocked from unauthorized modules
TenantContext::set(
    5,
    101,
    'player',
    false,
    ['org.profile.view', 'tournaments.view'],
    'uuid-org-a',
    'Org A'
);
$playerKeys = $keysOf($service->buildSidebarMenu());
assertSame(13, count($playerKeys), 'Player sees 13 read-only sidebar items');
assertTrue(!in_array('live-scoring', $playerKeys, true), 'Player does NOT see Live Scoring');
$forbiddenModule = $service->getModuleShellData(101, 'streaming');
assertTrue(is_array($forbiddenModule) && $forbiddenModule['forbidden'] === true, 'Player blocked from Streaming module shell');
assertSame(null, $service->getModuleShellData(101, 'non-existent-module'), 'Unknown module key returns null (404)');

// 6. Search sanitization & status filter allow-list
assertSame('Runija', DashboardService::sanitizeSearch('   Runija   '), 'sanitizeSearch trims whitespace');
assertSame(80, mb_strlen(DashboardService::sanitizeSearch(str_repeat('A', 120))), 'sanitizeSearch clamps length to 80 chars');
assertTrue(array_key_exists('live', DashboardService::ALLOWED_MATCH_STATUS_FILTERS), 'Filter allow-list includes live');
assertTrue(array_key_exists('upcoming', DashboardService::ALLOWED_MATCH_STATUS_FILTERS), 'Filter allow-list includes upcoming');
assertTrue(array_key_exists('completed', DashboardService::ALLOWED_MATCH_STATUS_FILTERS), 'Filter allow-list includes completed');
assertTrue(!array_key_exists('sql_injection', DashboardService::ALLOWED_MATCH_STATUS_FILTERS), 'Filter allow-list rejects unknown values');

// 7. Quick Actions adapt to role permissions
$playerActions = array_column($service->buildQuickActions(), 'label');
assertTrue(!in_array('Invite Member / Scorer', $playerActions, true), 'Player does NOT see Invite quick action');
assertTrue(!in_array('Organization Settings', $playerActions, true), 'Player does NOT see Settings quick action');
assertTrue(in_array('Switch Organization', $playerActions, true), 'Player sees Switch Organization quick action');

// 8. Missing tenant context hides all organization sidebar links
TenantContext::clear();
assertSame(0, count($service->buildSidebarMenu()), 'Unauthenticated / missing tenant context yields empty sidebar');
