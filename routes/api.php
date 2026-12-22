<?php

declare(strict_types=1);

/**
 * API v1 Route Definitions (/api/v1/*)
 * All routes return standardized JSON envelopes via App\Core\Response::json().
 *
 * @var \App\Core\Router $router
 */

use App\Controllers\Api\V1\AuthApiController;
use App\Controllers\Api\V1\DashboardApiController;
use App\Controllers\Api\V1\HealthController;
use App\Controllers\Api\V1\MatchFixtureApiController;
use App\Controllers\Api\V1\OrganizationApiController;
use App\Controllers\Api\V1\PublicApiController;
use App\Controllers\Api\V1\PushApiController;
use App\Controllers\Api\V1\ScoringApiController;
use App\Controllers\Api\V1\StatisticsApiController;
use App\Controllers\Api\V1\TeamPlayerApiController;
use App\Controllers\Api\V1\TournamentApiController;
use App\Core\Config;
use App\Middleware\AuthMiddleware;
use App\Middleware\CsrfMiddleware;
use App\Middleware\PermissionMiddleware;
use App\Middleware\PlatformAdminMiddleware;
use App\Middleware\RateLimitMiddleware;
use App\Middleware\TenantMiddleware;

$loginMax    = (int) Config::get('security.auth.login_max_attempts', 10);
$loginWindow = (int) Config::get('security.auth.login_window_sec', 300);

$csrf     = new CsrfMiddleware();
$auth     = new AuthMiddleware();
$tenant   = new TenantMiddleware();
$platform = new PlatformAdminMiddleware();

// Public read-only health check
$router->get('/api/v1/health', [HealthController::class, 'show'], [
    new RateLimitMiddleware(60, 60, 'health'),
]);

// Phase 10: Public Read-Only Live Cricket Polling API (ZERO mutation or scoring routes)
$router->get('/api/v1/public/live', [PublicApiController::class, 'liveMatches'], [
    new RateLimitMiddleware(60, 60, 'public_live_list'),
]);
$router->get('/api/v1/public/match/{uuid}', [PublicApiController::class, 'matchCenter'], [
    new RateLimitMiddleware(90, 60, 'public_match_live'),
]);
$router->get('/api/v1/public/auction/{token}', [\App\Controllers\Web\Phase15Controller::class, 'auctionProjectorApi'], [
    new RateLimitMiddleware(90, 60, 'public_auction_live'),
]);
$router->post('/api/v1/public/sponsors/{uuid}/event', [\App\Controllers\Web\Phase15Controller::class, 'sponsorEventApi'], [
    new RateLimitMiddleware(120, 60, 'public_sponsor_event'),
]);
$router->get('/api/v1/public/match/{uuid}/pro', [\App\Controllers\Web\Phase16Controller::class, 'matchProApi'], [
    new RateLimitMiddleware(90, 60, 'public_match_pro'),
]);

// Phase 2: Identity-Only Authentication API
$router->get('/api/v1/auth/csrf', [AuthApiController::class, 'csrf'], [
    new RateLimitMiddleware(60, 60, 'auth_csrf'),
]);
$router->post('/api/v1/auth/register', [AuthApiController::class, 'register'], [
    new RateLimitMiddleware(20, 300, 'api_register'),
    $csrf,
]);
$router->post('/api/v1/auth/login', [AuthApiController::class, 'login'], [
    new RateLimitMiddleware($loginMax, $loginWindow, 'api_login'),
    $csrf,
]);
$router->post('/api/v1/auth/logout', [AuthApiController::class, 'logout'], [$auth, $csrf]);
$router->get('/api/v1/auth/me', [AuthApiController::class, 'me'], [$auth]);
$router->post('/api/v1/auth/forgot-password', [AuthApiController::class, 'forgotPassword'], [
    new RateLimitMiddleware(10, 300, 'api_forgot_pw'),
    $csrf,
]);
$router->post('/api/v1/auth/reset-password', [AuthApiController::class, 'resetPassword'], [
    new RateLimitMiddleware(15, 300, 'api_reset_pw'),
    $csrf,
]);
$router->post('/api/v1/auth/verify-email', [AuthApiController::class, 'verifyEmail'], [
    new RateLimitMiddleware(20, 300, 'api_verify_email'),
    $csrf,
]);
$router->put('/api/v1/auth/profile', [AuthApiController::class, 'updateProfile'], [$auth, $csrf]);
$router->post('/api/v1/auth/change-password', [AuthApiController::class, 'changePassword'], [$auth, $csrf]);
$router->get('/api/v1/auth/sessions', [AuthApiController::class, 'sessions'], [$auth]);
$router->get('/api/v1/auth/login-history', [AuthApiController::class, 'loginHistory'], [$auth]);

// Phase 3: Multi-Tenant Organizations (Auth only — returns caller's memberships)
$router->get('/api/v1/organizations', [OrganizationApiController::class, 'listMine'], [$auth]);
$router->post('/api/v1/organizations', [OrganizationApiController::class, 'create'], [$auth, $csrf]);
$router->post('/api/v1/organizations/switch', [OrganizationApiController::class, 'switchOrg'], [$auth, $csrf]);

// Phase 3: Active Tenant Context Endpoints (NEVER trust client organization_id)
$router->get('/api/v1/organization', [OrganizationApiController::class, 'showCurrent'], [
    $auth, $tenant, new PermissionMiddleware('org.profile.view'),
]);
$router->put('/api/v1/organization', [OrganizationApiController::class, 'updateCurrent'], [
    $auth, $tenant, new PermissionMiddleware('org.settings.manage'), $csrf,
]);
$router->get('/api/v1/organization/members', [OrganizationApiController::class, 'members'], [
    $auth, $tenant, new PermissionMiddleware('org.members.view'),
]);
$router->post('/api/v1/organization/invitations', [OrganizationApiController::class, 'invite'], [
    $auth, $tenant, new PermissionMiddleware('org.members.invite'), $csrf,
]);
$router->post('/api/v1/organization/members/{memberUuid}/role', [OrganizationApiController::class, 'assignRole'], [
    $auth, $tenant, new PermissionMiddleware('org.members.manage'), $csrf,
]);
$router->delete('/api/v1/organization/members/{memberUuid}', [OrganizationApiController::class, 'removeMember'], [
    $auth, $tenant, new PermissionMiddleware('org.members.manage'), $csrf,
]);

// Phase 3: Platform Super Admin API (strictly separated from tenant permissions)
$router->get('/api/v1/platform/organizations', [OrganizationApiController::class, 'platformList'], [
    $auth, $platform, new PermissionMiddleware('platform.organizations.manage'),
]);
$router->post('/api/v1/platform/organizations/{orgUuid}/status', [OrganizationApiController::class, 'platformUpdateStatus'], [
    $auth, $platform, new PermissionMiddleware('platform.organizations.status'), $csrf,
]);

// Phase 4: Organizer Dashboard API (Auth + TenantMiddleware + org.profile.view)
$router->get('/api/v1/dashboard', [DashboardApiController::class, 'overview'], [
    $auth, $tenant, new PermissionMiddleware('org.profile.view'),
]);

// Phase 5: Tournament Management API (Auth + TenantMiddleware + Tournaments Permissions)
$router->get('/api/v1/tournaments', [TournamentApiController::class, 'index'], [
    $auth, $tenant, new PermissionMiddleware('tournaments.view'),
]);
$router->post('/api/v1/tournaments', [TournamentApiController::class, 'store'], [
    $auth, $tenant, new PermissionMiddleware('tournaments.manage'), $csrf,
]);
$router->get('/api/v1/tournaments/{uuid}', [TournamentApiController::class, 'show'], [
    $auth, $tenant, new PermissionMiddleware('tournaments.view'),
]);
$router->put('/api/v1/tournaments/{uuid}', [TournamentApiController::class, 'update'], [
    $auth, $tenant, new PermissionMiddleware('tournaments.manage'), $csrf,
]);
$router->post('/api/v1/tournaments/{uuid}/publish', [TournamentApiController::class, 'publish'], [
    $auth, $tenant, new PermissionMiddleware('tournaments.manage'), $csrf,
]);
$router->post('/api/v1/tournaments/{uuid}/archive', [TournamentApiController::class, 'archive'], [
    $auth, $tenant, new PermissionMiddleware('tournaments.manage'), $csrf,
]);
$router->post('/api/v1/tournaments/{uuid}/stages', [TournamentApiController::class, 'addStage'], [
    $auth, $tenant, new PermissionMiddleware('tournaments.manage'), $csrf,
]);
$router->post('/api/v1/tournaments/{uuid}/groups', [TournamentApiController::class, 'createGroup'], [
    $auth, $tenant, new PermissionMiddleware('tournaments.manage'), $csrf,
]);
$router->put('/api/v1/tournaments/{uuid}/groups/{groupUuid}', [TournamentApiController::class, 'updateGroup'], [
    $auth, $tenant, new PermissionMiddleware('tournaments.manage'), $csrf,
]);
$router->post('/api/v1/tournaments/{uuid}/groups/{groupUuid}/teams', [TournamentApiController::class, 'assignTeamToGroup'], [
    $auth, $tenant, new PermissionMiddleware('tournaments.manage'), $csrf,
]);

// Phase 6: Team & Player REST API
$router->get('/api/v1/teams', [TeamPlayerApiController::class, 'listTeams'], [
    $auth, $tenant, new PermissionMiddleware('tournaments.view'),
]);
$router->post('/api/v1/teams', [TeamPlayerApiController::class, 'createTeam'], [
    $auth, $tenant, new PermissionMiddleware('teams.manage'), $csrf,
]);
$router->get('/api/v1/teams/{uuid}', [TeamPlayerApiController::class, 'showTeam'], [
    $auth, $tenant, new PermissionMiddleware('tournaments.view'),
]);
$router->put('/api/v1/teams/{uuid}', [TeamPlayerApiController::class, 'updateTeam'], [
    $auth, $tenant, new PermissionMiddleware('teams.manage'), $csrf,
]);
$router->delete('/api/v1/teams/{uuid}', [TeamPlayerApiController::class, 'deleteTeam'], [
    $auth, $tenant, new PermissionMiddleware('teams.manage'), $csrf,
]);
$router->post('/api/v1/teams/{uuid}/squad', [TeamPlayerApiController::class, 'addSquadPlayer'], [
    $auth, $tenant, new PermissionMiddleware('teams.manage'), $csrf,
]);
$router->post('/api/v1/teams/{uuid}/leadership', [TeamPlayerApiController::class, 'setLeadership'], [
    $auth, $tenant, new PermissionMiddleware('teams.manage'), $csrf,
]);

$router->get('/api/v1/players', [TeamPlayerApiController::class, 'listPlayers'], [
    $auth, $tenant, new PermissionMiddleware('tournaments.view'),
]);
$router->post('/api/v1/players', [TeamPlayerApiController::class, 'createPlayer'], [
    $auth, $tenant, new PermissionMiddleware('teams.manage'), $csrf,
]);
$router->get('/api/v1/players/{uuid}', [TeamPlayerApiController::class, 'showPlayer'], [
    $auth, $tenant, new PermissionMiddleware('tournaments.view'),
]);
$router->put('/api/v1/players/{uuid}', [TeamPlayerApiController::class, 'updatePlayer'], [
    $auth, $tenant, new PermissionMiddleware('teams.manage'), $csrf,
]);

// Phase 7: Venues, Matches & Fixtures REST API
$router->get('/api/v1/venues', [MatchFixtureApiController::class, 'listVenues'], [
    $auth, $tenant, new PermissionMiddleware('tournaments.view'),
]);
$router->post('/api/v1/venues', [MatchFixtureApiController::class, 'createVenue'], [
    $auth, $tenant, new PermissionMiddleware('tournaments.manage'), $csrf,
]);
$router->put('/api/v1/venues/{uuid}', [MatchFixtureApiController::class, 'updateVenue'], [
    $auth, $tenant, new PermissionMiddleware('tournaments.manage'), $csrf,
]);
$router->delete('/api/v1/venues/{uuid}', [MatchFixtureApiController::class, 'deleteVenue'], [
    $auth, $tenant, new PermissionMiddleware('tournaments.manage'), $csrf,
]);

$router->get('/api/v1/fixtures/calendar', [MatchFixtureApiController::class, 'calendar'], [
    $auth, $tenant, new PermissionMiddleware('tournaments.view'),
]);
$router->post('/api/v1/fixtures/generate', [MatchFixtureApiController::class, 'generateFixtures'], [
    $auth, $tenant, new PermissionMiddleware('matches.manage'), $csrf,
]);

$router->get('/api/v1/matches', [MatchFixtureApiController::class, 'listMatches'], [
    $auth, $tenant, new PermissionMiddleware('tournaments.view'),
]);
$router->post('/api/v1/matches', [MatchFixtureApiController::class, 'createMatch'], [
    $auth, $tenant, new PermissionMiddleware('matches.manage'), $csrf,
]);
$router->get('/api/v1/matches/{uuid}', [MatchFixtureApiController::class, 'showMatch'], [
    $auth, $tenant, new PermissionMiddleware('tournaments.view'),
]);
$router->put('/api/v1/matches/{uuid}', [MatchFixtureApiController::class, 'updateMatch'], [
    $auth, $tenant, new PermissionMiddleware('matches.manage'), $csrf,
]);
$router->post('/api/v1/matches/{uuid}/status', [MatchFixtureApiController::class, 'updateStatus'], [
    $auth, $tenant, new PermissionMiddleware('matches.manage'), $csrf,
]);
$router->post('/api/v1/matches/{uuid}/toss', [MatchFixtureApiController::class, 'saveToss'], [
    $auth, $tenant, new PermissionMiddleware('matches.manage'), $csrf,
]);
$router->post('/api/v1/matches/{uuid}/officials', [MatchFixtureApiController::class, 'assignOfficial'], [
    $auth, $tenant, new PermissionMiddleware('matches.manage'), $csrf,
]);
$router->post('/api/v1/matches/{uuid}/playing-xi', [MatchFixtureApiController::class, 'savePlayingXi'], [
    $auth, $tenant, new PermissionMiddleware('matches.manage'), $csrf,
]);

// Phase 8: Live Cricket Scoring API v1
$router->get('/api/v1/scoring/{uuid}', [ScoringApiController::class, 'state'], [
    $auth, $tenant, new PermissionMiddleware('scoring.assist'),
]);
$router->post('/api/v1/scoring/{uuid}/start-innings', [ScoringApiController::class, 'startInnings'], [
    $auth, $tenant, new PermissionMiddleware('scoring.live'), $csrf,
]);
$router->post('/api/v1/scoring/{uuid}/take-over', [ScoringApiController::class, 'takeOver'], [
    $auth, $tenant, new PermissionMiddleware('scoring.correct'), $csrf,
]);
$router->post('/api/v1/scoring/{uuid}/ball', [ScoringApiController::class, 'recordBall'], [
    $auth, $tenant, new PermissionMiddleware('scoring.live'), $csrf,
]);
$router->post('/api/v1/scoring/{uuid}/undo', [ScoringApiController::class, 'undo'], [
    $auth, $tenant, new PermissionMiddleware('scoring.correct'), $csrf,
]);
$router->post('/api/v1/scoring/{uuid}/correct', [ScoringApiController::class, 'correctBall'], [
    $auth, $tenant, new PermissionMiddleware('scoring.correct'), $csrf,
]);
$router->post('/api/v1/scoring/{uuid}/players', [ScoringApiController::class, 'updatePlayers'], [
    $auth, $tenant, new PermissionMiddleware('scoring.live'), $csrf,
]);
$router->post('/api/v1/scoring/{uuid}/end-innings', [ScoringApiController::class, 'endInnings'], [
    $auth, $tenant, new PermissionMiddleware('scoring.live'), $csrf,
]);
$router->post('/api/v1/scoring/{uuid}/super-over', [ScoringApiController::class, 'startSuperOver'], [
    $auth, $tenant, new PermissionMiddleware('scoring.live'), $csrf,
]);
$router->post('/api/v1/scoring/{uuid}/sync', [ScoringApiController::class, 'syncOffline'], [
    $auth, $tenant, new PermissionMiddleware('scoring.live'), $csrf,
]);

// Phase 11: Web Push Notification Subscriptions API v1 (authenticated, CSRF protected)
$router->get('/api/v1/push/status', [PushApiController::class, 'status'], [$auth]);
$router->post('/api/v1/push/subscribe', [PushApiController::class, 'subscribe'], [
    $auth, new RateLimitMiddleware(20, 300, 'push_subscribe'), $csrf,
]);
$router->post('/api/v1/push/unsubscribe', [PushApiController::class, 'unsubscribe'], [
    $auth, new RateLimitMiddleware(20, 300, 'push_unsubscribe'), $csrf,
]);

// Phase 9: Scorecards, Points Table, NRR, Leaderboards & Awards API v1
$router->get('/api/v1/matches/{uuid}/scorecard', [StatisticsApiController::class, 'matchScorecard'], [
    $auth, $tenant, new PermissionMiddleware('tournaments.view'),
]);
$router->get('/api/v1/tournaments/{uuid}/points-table', [StatisticsApiController::class, 'pointsTable'], [
    $auth, $tenant, new PermissionMiddleware('tournaments.view'),
]);
$router->get('/api/v1/tournaments/{uuid}/statistics', [StatisticsApiController::class, 'statistics'], [
    $auth, $tenant, new PermissionMiddleware('tournaments.view'),
]);
$router->get('/api/v1/tournaments/{uuid}/leaderboards', [StatisticsApiController::class, 'leaderboards'], [
    $auth, $tenant, new PermissionMiddleware('tournaments.view'),
]);
$router->post('/api/v1/tournaments/{uuid}/recalculate', [StatisticsApiController::class, 'recalculate'], [
    $auth, $tenant, new PermissionMiddleware('tournaments.manage'), $csrf,
]);
$router->get('/api/v1/tournaments/{uuid}/awards', [StatisticsApiController::class, 'listAwards'], [
    $auth, $tenant, new PermissionMiddleware('tournaments.view'),
]);
$router->post('/api/v1/tournaments/{uuid}/awards', [StatisticsApiController::class, 'createAward'], [
    $auth, $tenant, new PermissionMiddleware('tournaments.manage'), $csrf,
]);
$router->delete('/api/v1/tournaments/{uuid}/awards/{awardUuid}', [StatisticsApiController::class, 'deleteAward'], [
    $auth, $tenant, new PermissionMiddleware('tournaments.manage'), $csrf,
]);

// Phase 12: Streaming Links & OBS 3D Overlay API v1
$router->get('/api/v1/streaming', [\App\Controllers\Api\V1\StreamingApiController::class, 'index'], [
    $auth, $tenant, new PermissionMiddleware('matches.manage'),
]);
$router->post('/api/v1/streaming', [\App\Controllers\Api\V1\StreamingApiController::class, 'store'], [
    $auth, $tenant, new PermissionMiddleware('matches.manage'), $csrf,
]);
$router->post('/api/v1/streaming/{uuid}/toggle', [\App\Controllers\Api\V1\StreamingApiController::class, 'toggle'], [
    $auth, $tenant, new PermissionMiddleware('matches.manage'), $csrf,
]);
$router->delete('/api/v1/streaming/{uuid}', [\App\Controllers\Api\V1\StreamingApiController::class, 'delete'], [
    $auth, $tenant, new PermissionMiddleware('matches.manage'), $csrf,
]);
$router->get('/api/v1/overlay/{token}', [\App\Controllers\Api\V1\StreamingApiController::class, 'overlayFeed'], [
    new RateLimitMiddleware(120, 60, 'obs_overlay_feed'),
]);
