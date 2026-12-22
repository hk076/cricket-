<?php

declare(strict_types=1);

/**
 * Web Route Definitions
 *
 * @var \App\Core\Router $router
 */

use App\Controllers\Web\AuthController;
use App\Controllers\Web\DashboardController;
use App\Controllers\Web\HomeController;
use App\Controllers\Web\MatchController;
use App\Controllers\Web\OrganizationController;
use App\Controllers\Web\PlayerController;
use App\Controllers\Web\PublicSiteController;
use App\Controllers\Web\ScoringController;
use App\Controllers\Web\StatisticsController;
use App\Controllers\Web\TeamController;
use App\Controllers\Web\TournamentController;
use App\Controllers\Web\VenueController;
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

// Phase 10: Public Cricket Website (non-colliding public routes; zero private organizer data)
$router->get('/', [HomeController::class, 'index']);
$router->get('/live', [PublicSiteController::class, 'liveMatches']);
$router->get('/upcoming', [PublicSiteController::class, 'upcomingMatches']);
$router->get('/results', [PublicSiteController::class, 'completedMatches']);
$router->get('/series', [PublicSiteController::class, 'tournaments']);
$router->get('/series/{uuid}', [PublicSiteController::class, 'tournamentDetail']);
$router->get('/series/{uuid}/fixtures', [PublicSiteController::class, 'tournamentFixtures']);
$router->get('/series/{uuid}/points-table', [PublicSiteController::class, 'tournamentPointsTable']);
$router->get('/team/{uuid}', [PublicSiteController::class, 'teamProfile']);
$router->get('/player/{uuid}', [PublicSiteController::class, 'playerProfile']);
$router->get('/match/{uuid}', [PublicSiteController::class, 'matchCenter']);
$router->get('/match/{uuid}/scorecard', [PublicSiteController::class, 'matchScorecard']);
$router->get('/about', [PublicSiteController::class, 'about']);
$router->get('/contact', [PublicSiteController::class, 'showContact']);
$router->post('/contact', [PublicSiteController::class, 'submitContact'], [
    new RateLimitMiddleware(10, 300, 'public_contact'),
    $csrf,
]);

// Phase 2: Authentication pages (identity only — zero org permissions)
$router->get('/register', [AuthController::class, 'showRegister']);
$router->post('/register', [AuthController::class, 'register'], [
    new RateLimitMiddleware(20, 300, 'web_register'),
    $csrf,
]);

$router->get('/login', [AuthController::class, 'showLogin']);
$router->post('/login', [AuthController::class, 'login'], [
    new RateLimitMiddleware($loginMax, $loginWindow, 'web_login'),
    $csrf,
]);

$router->post('/logout', [AuthController::class, 'logout'], [$auth, $csrf]);

$router->get('/forgot-password', [AuthController::class, 'showForgotPassword']);
$router->post('/forgot-password', [AuthController::class, 'forgotPassword'], [
    new RateLimitMiddleware(10, 300, 'web_forgot_pw'),
    $csrf,
]);

$router->get('/reset-password', [AuthController::class, 'showResetPassword']);
$router->post('/reset-password', [AuthController::class, 'resetPassword'], [
    new RateLimitMiddleware(15, 300, 'web_reset_pw'),
    $csrf,
]);

$router->get('/verify-email', [AuthController::class, 'showVerifyEmail']);
$router->post('/verify-email/resend', [AuthController::class, 'resendVerification'], [
    $auth,
    new RateLimitMiddleware(5, 300, 'web_resend_verify'),
    $csrf,
]);

// Authenticated User Profile & Session Management
$router->get('/profile', [AuthController::class, 'showProfile'], [$auth]);
$router->post('/profile', [AuthController::class, 'updateProfile'], [$auth, $csrf]);
$router->post('/profile/password', [AuthController::class, 'changePassword'], [$auth, $csrf]);
$router->post('/profile/sessions/revoke', [AuthController::class, 'revokeSession'], [$auth, $csrf]);
$router->post('/profile/sessions/revoke-others', [AuthController::class, 'revokeOtherSessions'], [$auth, $csrf]);

// Phase 3: Multi-Tenant Organization Onboarding & Switcher (Auth only)
$router->get('/organizations', [OrganizationController::class, 'index'], [$auth]);
$router->get('/organizations/create', [OrganizationController::class, 'showCreate'], [$auth]);
$router->post('/organizations/create', [OrganizationController::class, 'create'], [$auth, $csrf]);
$router->post('/organizations/switch', [OrganizationController::class, 'switchOrg'], [$auth, $csrf]);
$router->get('/organizations/invitations/accept', [OrganizationController::class, 'showAcceptInvitation'], [$auth]);
$router->post('/organizations/invitations/accept', [OrganizationController::class, 'acceptInvitation'], [$auth, $csrf]);

// Phase 3: Tenant-Scoped Organization Administration (Auth + TenantMiddleware + Org Permissions)
$router->get('/organization/settings', [OrganizationController::class, 'showSettings'], [
    $auth, $tenant, new PermissionMiddleware('org.profile.view'),
]);
$router->post('/organization/settings', [OrganizationController::class, 'updateSettings'], [
    $auth, $tenant, new PermissionMiddleware('org.settings.manage'), $csrf,
]);
$router->post('/organization/logo', [OrganizationController::class, 'uploadLogo'], [
    $auth, $tenant, new PermissionMiddleware('org.logo.manage'), $csrf,
]);

$router->get('/organization/members', [OrganizationController::class, 'showMembers'], [
    $auth, $tenant, new PermissionMiddleware('org.members.view'),
]);
$router->post('/organization/members/invite', [OrganizationController::class, 'invite'], [
    $auth, $tenant, new PermissionMiddleware('org.members.invite'), $csrf,
]);
$router->post('/organization/members/role', [OrganizationController::class, 'assignRole'], [
    $auth, $tenant, new PermissionMiddleware('org.members.manage'), $csrf,
]);
$router->post('/organization/members/remove', [OrganizationController::class, 'removeMember'], [
    $auth, $tenant, new PermissionMiddleware('org.members.manage'), $csrf,
]);

// Phase 3: Platform Super Admin Console (Auth + PlatformAdminMiddleware ONLY)
$router->get('/platform/admin', [\App\Controllers\Web\SuperAdminController::class, 'overview'], [
    $auth, $platform, new PermissionMiddleware('platform.dashboard.view'),
]);
$router->post('/platform/admin/status', [OrganizationController::class, 'platformUpdateStatus'], [
    $auth, $platform, new PermissionMiddleware('platform.organizations.status'), $csrf,
]);

// Super Admin Console: cross-organization management (Auth + PlatformAdminMiddleware; CSRF on every POST)
$sa = \App\Controllers\Web\SuperAdminController::class;
$router->get('/platform/admin/audit', [$sa, 'audit'], [$auth, $platform]);
$router->post('/platform/admin/users/{uuid}/status', [$sa, 'userStatus'], [$auth, $platform, $csrf]);
$router->post('/platform/admin/users/{uuid}/super-admin', [$sa, 'userSuperAdmin'], [$auth, $platform, $csrf]);
$router->post('/platform/admin/users/{uuid}/role', [$sa, 'userRole'], [$auth, $platform, $csrf]);
$router->post('/platform/admin/users/{uuid}/reset-password', [$sa, 'userResetPassword'], [$auth, $platform, $csrf]);
$router->get('/platform/admin/{entity}', [$sa, 'index'], [$auth, $platform]);
$router->get('/platform/admin/{entity}/{uuid}/edit', [$sa, 'edit'], [$auth, $platform]);
$router->post('/platform/admin/{entity}/{uuid}/delete', [$sa, 'delete'], [$auth, $platform, $csrf]);
$router->post('/platform/admin/{entity}/{uuid}', [$sa, 'update'], [$auth, $platform, $csrf]);

// Phase 4: Organizer Dashboard (Auth + TenantMiddleware + Org Permissions)
$router->get('/dashboard', [DashboardController::class, 'index'], [
    $auth, $tenant, new PermissionMiddleware('org.profile.view'),
]);
$router->get('/dashboard/setup', [DashboardController::class, 'setup'], [
    $auth, $tenant, new PermissionMiddleware('org.profile.view'),
]);
$router->get('/dashboard/module/{module}', [DashboardController::class, 'module'], [
    $auth, $tenant, new PermissionMiddleware('org.profile.view'),
]);

// Phase 5: Tournament Management (Auth + TenantMiddleware + Tournaments Permissions)
$router->get('/tournaments', [TournamentController::class, 'index'], [
    $auth, $tenant, new PermissionMiddleware('tournaments.view'),
]);
$router->get('/tournaments/create', [TournamentController::class, 'showCreate'], [
    $auth, $tenant, new PermissionMiddleware('tournaments.manage'),
]);
$router->post('/tournaments', [TournamentController::class, 'store'], [
    $auth, $tenant, new PermissionMiddleware('tournaments.manage'), $csrf,
]);
$router->get('/tournaments/{uuid}', [TournamentController::class, 'show'], [
    $auth, $tenant, new PermissionMiddleware('tournaments.view'),
]);
$router->get('/tournaments/{uuid}/edit', [TournamentController::class, 'showEdit'], [
    $auth, $tenant, new PermissionMiddleware('tournaments.manage'),
]);
$router->post('/tournaments/{uuid}', [TournamentController::class, 'update'], [
    $auth, $tenant, new PermissionMiddleware('tournaments.manage'), $csrf,
]);
$router->post('/tournaments/{uuid}/media', [TournamentController::class, 'uploadMedia'], [
    $auth, $tenant, new PermissionMiddleware('tournaments.manage'), $csrf,
]);
$router->post('/tournaments/{uuid}/publish', [TournamentController::class, 'publish'], [
    $auth, $tenant, new PermissionMiddleware('tournaments.manage'), $csrf,
]);
$router->post('/tournaments/{uuid}/archive', [TournamentController::class, 'archive'], [
    $auth, $tenant, new PermissionMiddleware('tournaments.manage'), $csrf,
]);
$router->post('/tournaments/{uuid}/stages', [TournamentController::class, 'addStage'], [
    $auth, $tenant, new PermissionMiddleware('tournaments.manage'), $csrf,
]);
$router->post('/tournaments/{uuid}/stages/{stageUuid}/delete', [TournamentController::class, 'deleteStage'], [
    $auth, $tenant, new PermissionMiddleware('tournaments.manage'), $csrf,
]);
$router->post('/tournaments/{uuid}/groups', [TournamentController::class, 'createGroup'], [
    $auth, $tenant, new PermissionMiddleware('tournaments.manage'), $csrf,
]);
$router->post('/tournaments/{uuid}/groups/{groupUuid}', [TournamentController::class, 'updateGroup'], [
    $auth, $tenant, new PermissionMiddleware('tournaments.manage'), $csrf,
]);
$router->post('/tournaments/{uuid}/groups/{groupUuid}/teams', [TournamentController::class, 'assignTeamToGroup'], [
    $auth, $tenant, new PermissionMiddleware('tournaments.manage'), $csrf,
]);
$router->post('/tournaments/{uuid}/groups/{groupUuid}/teams/remove', [TournamentController::class, 'removeTeamFromGroup'], [
    $auth, $tenant, new PermissionMiddleware('tournaments.manage'), $csrf,
]);

// Phase 6: Team & Squad Management (Auth + TenantMiddleware + RBAC)
$router->get('/teams', [TeamController::class, 'index'], [
    $auth, $tenant, new PermissionMiddleware('tournaments.view'),
]);
$router->get('/teams/create', [TeamController::class, 'showCreate'], [
    $auth, $tenant, new PermissionMiddleware('teams.manage'),
]);
$router->post('/teams', [TeamController::class, 'store'], [
    $auth, $tenant, new PermissionMiddleware('teams.manage'), $csrf,
]);
$router->get('/teams/{uuid}', [TeamController::class, 'show'], [
    $auth, $tenant, new PermissionMiddleware('tournaments.view'),
]);
$router->get('/teams/{uuid}/edit', [TeamController::class, 'showEdit'], [
    $auth, $tenant, new PermissionMiddleware('teams.manage'),
]);
$router->post('/teams/{uuid}', [TeamController::class, 'update'], [
    $auth, $tenant, new PermissionMiddleware('teams.manage'), $csrf,
]);
$router->post('/teams/{uuid}/delete', [TeamController::class, 'deleteOrArchive'], [
    $auth, $tenant, new PermissionMiddleware('teams.manage'), $csrf,
]);
$router->post('/teams/{uuid}/logo', [TeamController::class, 'uploadLogo'], [
    $auth, $tenant, new PermissionMiddleware('teams.manage'), $csrf,
]);
$router->post('/teams/{uuid}/tournaments/register', [TeamController::class, 'registerTournament'], [
    $auth, $tenant, new PermissionMiddleware('teams.manage'), $csrf,
]);
$router->post('/teams/{uuid}/squad/add', [TeamController::class, 'addPlayer'], [
    $auth, $tenant, new PermissionMiddleware('teams.manage'), $csrf,
]);
$router->post('/teams/{uuid}/squad/remove', [TeamController::class, 'removePlayer'], [
    $auth, $tenant, new PermissionMiddleware('teams.manage'), $csrf,
]);
$router->post('/teams/{uuid}/squad/leadership', [TeamController::class, 'setLeadership'], [
    $auth, $tenant, new PermissionMiddleware('teams.manage'), $csrf,
]);
$router->post('/teams/{uuid}/squad/import-csv', [TeamController::class, 'importPlayersCsv'], [
    $auth, $tenant, new PermissionMiddleware('teams.manage'), $csrf,
]);

// Phase 6: Player Registry Management (Auth + TenantMiddleware + RBAC)
$router->get('/players', [PlayerController::class, 'index'], [
    $auth, $tenant, new PermissionMiddleware('tournaments.view'),
]);
$router->get('/players/create', [PlayerController::class, 'showCreate'], [
    $auth, $tenant, new PermissionMiddleware('teams.manage'),
]);
$router->post('/players/import-csv', [PlayerController::class, 'importCsv'], [
    $auth, $tenant, new PermissionMiddleware('teams.manage'), $csrf,
]);
$router->post('/players', [PlayerController::class, 'store'], [
    $auth, $tenant, new PermissionMiddleware('teams.manage'), $csrf,
]);
$router->get('/players/{uuid}', [PlayerController::class, 'show'], [
    $auth, $tenant, new PermissionMiddleware('tournaments.view'),
]);
$router->get('/players/{uuid}/edit', [PlayerController::class, 'showEdit'], [
    $auth, $tenant, new PermissionMiddleware('teams.manage'),
]);
$router->post('/players/{uuid}', [PlayerController::class, 'update'], [
    $auth, $tenant, new PermissionMiddleware('teams.manage'), $csrf,
]);
$router->post('/players/{uuid}/photo', [PlayerController::class, 'uploadPhoto'], [
    $auth, $tenant, new PermissionMiddleware('teams.manage'), $csrf,
]);
$router->post('/players/{uuid}/photo/remove', [PlayerController::class, 'removePhoto'], [
    $auth, $tenant, new PermissionMiddleware('teams.manage'), $csrf,
]);

// Phase 7: Venue Management (Auth + TenantMiddleware + RBAC)
$router->get('/venues', [VenueController::class, 'index'], [
    $auth, $tenant, new PermissionMiddleware('tournaments.view'),
]);
$router->get('/venues/create', [VenueController::class, 'showCreate'], [
    $auth, $tenant, new PermissionMiddleware('tournaments.manage'),
]);
$router->post('/venues', [VenueController::class, 'store'], [
    $auth, $tenant, new PermissionMiddleware('tournaments.manage'), $csrf,
]);
$router->get('/venues/{uuid}/edit', [VenueController::class, 'showEdit'], [
    $auth, $tenant, new PermissionMiddleware('tournaments.manage'),
]);
$router->post('/venues/{uuid}', [VenueController::class, 'update'], [
    $auth, $tenant, new PermissionMiddleware('tournaments.manage'), $csrf,
]);
$router->post('/venues/{uuid}/delete', [VenueController::class, 'deleteOrArchive'], [
    $auth, $tenant, new PermissionMiddleware('tournaments.manage'), $csrf,
]);

// Phase 7: Fixtures & Calendar (Auth + TenantMiddleware + RBAC)
$router->get('/fixtures', [MatchController::class, 'fixtures'], [
    $auth, $tenant, new PermissionMiddleware('tournaments.view'),
]);
$router->get('/fixtures/calendar', [MatchController::class, 'calendar'], [
    $auth, $tenant, new PermissionMiddleware('tournaments.view'),
]);
$router->post('/fixtures/generate', [MatchController::class, 'generateFixtures'], [
    $auth, $tenant, new PermissionMiddleware('matches.manage'), $csrf,
]);

// Phase 7: Match Management & Match Setup (Auth + TenantMiddleware + RBAC)
$router->get('/matches', [MatchController::class, 'index'], [
    $auth, $tenant, new PermissionMiddleware('tournaments.view'),
]);
$router->get('/matches/create', [MatchController::class, 'showCreate'], [
    $auth, $tenant, new PermissionMiddleware('matches.manage'),
]);
$router->post('/matches', [MatchController::class, 'store'], [
    $auth, $tenant, new PermissionMiddleware('matches.manage'), $csrf,
]);
$router->get('/matches/{uuid}', [MatchController::class, 'show'], [
    $auth, $tenant, new PermissionMiddleware('tournaments.view'),
]);
$router->get('/matches/{uuid}/edit', [MatchController::class, 'showEdit'], [
    $auth, $tenant, new PermissionMiddleware('matches.manage'),
]);
$router->post('/matches/{uuid}', [MatchController::class, 'update'], [
    $auth, $tenant, new PermissionMiddleware('matches.manage'), $csrf,
]);
$router->post('/matches/{uuid}/status', [MatchController::class, 'updateStatus'], [
    $auth, $tenant, new PermissionMiddleware('matches.manage'), $csrf,
]);
$router->post('/matches/{uuid}/reschedule', [MatchController::class, 'reschedule'], [
    $auth, $tenant, new PermissionMiddleware('matches.manage'), $csrf,
]);
$router->post('/matches/{uuid}/cancel', [MatchController::class, 'cancel'], [
    $auth, $tenant, new PermissionMiddleware('matches.manage'), $csrf,
]);
$router->post('/matches/{uuid}/toss', [MatchController::class, 'saveToss'], [
    $auth, $tenant, new PermissionMiddleware('matches.manage'), $csrf,
]);
$router->post('/matches/{uuid}/officials', [MatchController::class, 'assignOfficial'], [
    $auth, $tenant, new PermissionMiddleware('matches.manage'), $csrf,
]);
$router->post('/matches/{uuid}/officials/{officialUuid}/remove', [MatchController::class, 'removeOfficial'], [
    $auth, $tenant, new PermissionMiddleware('matches.manage'), $csrf,
]);
$router->post('/matches/{uuid}/playing-xi', [MatchController::class, 'savePlayingXi'], [
    $auth, $tenant, new PermissionMiddleware('matches.manage'), $csrf,
]);

// Phase 8: Professional Live Cricket Scoring Engine (Strict RBAC Separation)
$router->get('/scoring', [ScoringController::class, 'index'], [
    $auth, $tenant, new PermissionMiddleware('scoring.assist'),
]);
$router->get('/scoring/{uuid}', [ScoringController::class, 'panel'], [
    $auth, $tenant, new PermissionMiddleware('scoring.assist'),
]);
$router->post('/scoring/{uuid}/start-innings', [ScoringController::class, 'startInnings'], [
    $auth, $tenant, new PermissionMiddleware('scoring.live'), $csrf,
]);
$router->post('/scoring/{uuid}/take-over', [ScoringController::class, 'takeOver'], [
    $auth, $tenant, new PermissionMiddleware('scoring.correct'), $csrf,
]);
$router->post('/scoring/{uuid}/ball', [ScoringController::class, 'recordBall'], [
    $auth, $tenant, new PermissionMiddleware('scoring.live'), $csrf,
]);
$router->post('/scoring/{uuid}/undo', [ScoringController::class, 'undo'], [
    $auth, $tenant, new PermissionMiddleware('scoring.correct'), $csrf,
]);
$router->post('/scoring/{uuid}/players', [ScoringController::class, 'updatePlayers'], [
    $auth, $tenant, new PermissionMiddleware('scoring.live'), $csrf,
]);
$router->post('/scoring/{uuid}/end-innings', [ScoringController::class, 'endInnings'], [
    $auth, $tenant, new PermissionMiddleware('scoring.live'), $csrf,
]);
$router->post('/scoring/{uuid}/super-over', [ScoringController::class, 'startSuperOver'], [
    $auth, $tenant, new PermissionMiddleware('scoring.live'), $csrf,
]);

// Phase 9: Scorecards, Points Table, NRR, Leaderboards & Awards
$router->get('/matches/{uuid}/scorecard', [StatisticsController::class, 'matchScorecard'], [
    $auth, $tenant, new PermissionMiddleware('tournaments.view'),
]);
$router->get('/points-table', [StatisticsController::class, 'pointsTable'], [
    $auth, $tenant, new PermissionMiddleware('tournaments.view'),
]);
$router->post('/points-table/recalculate', [StatisticsController::class, 'recalculate'], [
    $auth, $tenant, new PermissionMiddleware('tournaments.manage'), $csrf,
]);
$router->get('/statistics', [StatisticsController::class, 'statistics'], [
    $auth, $tenant, new PermissionMiddleware('tournaments.view'),
]);
$router->get('/awards', [StatisticsController::class, 'awards'], [
    $auth, $tenant, new PermissionMiddleware('tournaments.view'),
]);
$router->post('/awards', [StatisticsController::class, 'storeAward'], [
    $auth, $tenant, new PermissionMiddleware('tournaments.manage'), $csrf,
]);
$router->post('/awards/{awardUuid}/delete', [StatisticsController::class, 'deleteAward'], [
    $auth, $tenant, new PermissionMiddleware('tournaments.manage'), $csrf,
]);

// Phase 12: 3D Cricket Stadium Interactive Experience (Public HTML + PHP + Canvas 3D)
$router->get('/3d-stadium', [\App\Controllers\Web\PublicSiteController::class, 'stadium3d']);

// Phase 12: YouTube Live Streaming & 3D OBS Broadcast Overlays
$router->get('/streaming', [\App\Controllers\Web\StreamingController::class, 'index'], [
    $auth, $tenant, new PermissionMiddleware('matches.manage'),
]);
$router->post('/streaming', [\App\Controllers\Web\StreamingController::class, 'store'], [
    $auth, $tenant, new PermissionMiddleware('matches.manage'), $csrf,
]);
$router->post('/streaming/{uuid}/toggle', [\App\Controllers\Web\StreamingController::class, 'toggle'], [
    $auth, $tenant, new PermissionMiddleware('matches.manage'), $csrf,
]);
$router->post('/streaming/{uuid}/rotate-token', [\App\Controllers\Web\StreamingController::class, 'rotateToken'], [
    $auth, $tenant, new PermissionMiddleware('matches.manage'), $csrf,
]);
$router->post('/streaming/{uuid}/delete', [\App\Controllers\Web\StreamingController::class, 'delete'], [
    $auth, $tenant, new PermissionMiddleware('matches.manage'), $csrf,
]);

// Public Standalone Token-Authenticated 3D OBS Browser Source Overlay
$router->get('/overlay/{token}', [\App\Controllers\Web\StreamingController::class, 'obsOverlay'], [
    new RateLimitMiddleware(60, 60, 'obs_overlay_view'),
]);

// Completed Organizer Modules: Scorers Hub & Reports/CSV Exports
$router->get('/scorers', [\App\Controllers\Web\OperationsController::class, 'scorers'], [
    $auth, $tenant, new PermissionMiddleware('org.members.view'),
]);
$router->get('/reports', [\App\Controllers\Web\OperationsController::class, 'reports'], [
    $auth, $tenant, new PermissionMiddleware('tournaments.view'),
]);
$router->get('/reports/export/{type}', [\App\Controllers\Web\OperationsController::class, 'exportCsv'], [
    $auth, $tenant, new PermissionMiddleware('tournaments.view'),
]);

// Dedicated Admin & Organizer Backend Portal Entry (separated from Public Website)
$router->get('/admin', [\App\Controllers\Web\AdminPortalController::class, 'entry']);
$router->get('/admin/login', [\App\Controllers\Web\AdminPortalController::class, 'showLogin']);

// Phase 14: Public Ground & Share Tools (zero login required)
$router->get('/download-app', [\App\Controllers\Web\PublicSiteController::class, 'downloadApp']);
$router->get('/tools/dls', [\App\Controllers\Web\AdvancedSuiteController::class, 'dlsTool']);
$router->get('/tools/poster', [\App\Controllers\Web\AdvancedSuiteController::class, 'posterTool']);
$router->get('/player/{uuid}/card', [\App\Controllers\Web\AdvancedSuiteController::class, 'playerCard']);
$router->get('/register-team/{code}', [\App\Controllers\Web\AdvancedSuiteController::class, 'publicTeamRegistrationForm']);
$router->post('/register-team/{code}', [\App\Controllers\Web\AdvancedSuiteController::class, 'submitPublicTeamRegistration'], [
    new RateLimitMiddleware(20, 300, 'public_team_reg'),
    $csrf,
]);

// Phase 14: Organizer Automation — Team Registration, Fees/Sponsors, OBS Director, Clone & Print
$router->get('/registrations', [\App\Controllers\Web\AdvancedSuiteController::class, 'registrations'], [
    $auth, $tenant, new PermissionMiddleware('teams.manage'),
]);
$router->post('/registrations/links', [\App\Controllers\Web\AdvancedSuiteController::class, 'createRegistrationLink'], [
    $auth, $tenant, new PermissionMiddleware('tournaments.manage'), $csrf,
]);
$router->post('/registrations/{uuid}/review', [\App\Controllers\Web\AdvancedSuiteController::class, 'reviewSubmission'], [
    $auth, $tenant, new PermissionMiddleware('teams.manage'), $csrf,
]);

$router->get('/finances', [\App\Controllers\Web\AdvancedSuiteController::class, 'finances'], [
    $auth, $tenant, new PermissionMiddleware('tournaments.view'),
]);
$router->post('/finances/entries', [\App\Controllers\Web\AdvancedSuiteController::class, 'storeFinance'], [
    $auth, $tenant, new PermissionMiddleware('tournaments.manage'), $csrf,
]);
$router->post('/finances/sponsors', [\App\Controllers\Web\AdvancedSuiteController::class, 'storeSponsor'], [
    $auth, $tenant, new PermissionMiddleware('tournaments.manage'), $csrf,
]);
$router->post('/finances/sponsors/{uuid}/delete', [\App\Controllers\Web\AdvancedSuiteController::class, 'deleteSponsor'], [
    $auth, $tenant, new PermissionMiddleware('tournaments.manage'), $csrf,
]);

$router->get('/director', [\App\Controllers\Web\AdvancedSuiteController::class, 'director'], [
    $auth, $tenant, new PermissionMiddleware('matches.manage'),
]);
$router->post('/director/slate', [\App\Controllers\Web\AdvancedSuiteController::class, 'updateDirectorSlate'], [
    $auth, $tenant, new PermissionMiddleware('matches.manage'), $csrf,
]);
$router->post('/director/highlights', [\App\Controllers\Web\AdvancedSuiteController::class, 'addHighlight'], [
    $auth, $tenant, new PermissionMiddleware('matches.manage'), $csrf,
]);

$router->post('/tournaments/{uuid}/clone', [\App\Controllers\Web\AdvancedSuiteController::class, 'cloneTournament'], [
    $auth, $tenant, new PermissionMiddleware('tournaments.manage'), $csrf,
]);
$router->get('/matches/{uuid}/print', [\App\Controllers\Web\AdvancedSuiteController::class, 'printMatchSheet'], [
    $auth, $tenant, new PermissionMiddleware('tournaments.view'),
]);

// Phase 15: Pro Cricket Suite — Public Tools & Big-Screen Views
$router->get('/quick-match', [\App\Controllers\Web\Phase15Controller::class, 'quickMatch']);
$router->get('/tools/toss', [\App\Controllers\Web\Phase15Controller::class, 'coinToss']);
$router->get('/certificate', [\App\Controllers\Web\Phase15Controller::class, 'certificate']);
$router->get('/compare', [\App\Controllers\Web\Phase15Controller::class, 'compare']);
$router->get('/series/{uuid}/bracket', [\App\Controllers\Web\Phase15Controller::class, 'tournamentBracket']);
$router->get('/match/{uuid}/tv', [\App\Controllers\Web\Phase15Controller::class, 'tvScoreboard']);
$router->get('/auction/{token}', [\App\Controllers\Web\Phase15Controller::class, 'auctionProjector']);
$router->post('/polls/{uuid}/vote', [\App\Controllers\Web\Phase15Controller::class, 'votePoll'], [
    new RateLimitMiddleware(40, 60, 'public_poll_vote'),
    $csrf,
]);

// Phase 15: Organizer Pro Modules — Auction Room, Officials Clash Checker, Fan Polls & APK Settings
$router->get('/auction', [\App\Controllers\Web\Phase15Controller::class, 'auctionAdmin'], [
    $auth, $tenant, new PermissionMiddleware('tournaments.manage'),
]);
$router->post('/auction', [\App\Controllers\Web\Phase15Controller::class, 'createAuction'], [
    $auth, $tenant, new PermissionMiddleware('tournaments.manage'), $csrf,
]);
$router->post('/auction/{uuid}/teams', [\App\Controllers\Web\Phase15Controller::class, 'addAuctionTeam'], [
    $auth, $tenant, new PermissionMiddleware('tournaments.manage'), $csrf,
]);
$router->post('/auction/{uuid}/players', [\App\Controllers\Web\Phase15Controller::class, 'addAuctionPlayer'], [
    $auth, $tenant, new PermissionMiddleware('tournaments.manage'), $csrf,
]);
$router->post('/auction/{uuid}/players/{playerId}/photo', [\App\Controllers\Web\Phase15Controller::class, 'uploadAuctionPlayerPhoto'], [
    $auth, $tenant, new PermissionMiddleware('tournaments.manage'), $csrf,
]);
$router->post('/auction/{uuid}/action', [\App\Controllers\Web\Phase15Controller::class, 'auctionAction'], [
    $auth, $tenant, new PermissionMiddleware('tournaments.manage'), $csrf,
]);

$router->get('/officials', [\App\Controllers\Web\Phase15Controller::class, 'officialsAdmin'], [
    $auth, $tenant, new PermissionMiddleware('matches.manage'),
]);
$router->post('/officials', [\App\Controllers\Web\Phase15Controller::class, 'storeOfficialAssignment'], [
    $auth, $tenant, new PermissionMiddleware('matches.manage'), $csrf,
]);
$router->post('/officials/{uuid}/delete', [\App\Controllers\Web\Phase15Controller::class, 'deleteOfficialAssignment'], [
    $auth, $tenant, new PermissionMiddleware('matches.manage'), $csrf,
]);

$router->get('/polls', [\App\Controllers\Web\Phase15Controller::class, 'pollsAdmin'], [
    $auth, $tenant, new PermissionMiddleware('matches.manage'),
]);
$router->post('/polls', [\App\Controllers\Web\Phase15Controller::class, 'storePoll'], [
    $auth, $tenant, new PermissionMiddleware('matches.manage'), $csrf,
]);
$router->post('/polls/{uuid}/toggle', [\App\Controllers\Web\Phase15Controller::class, 'togglePoll'], [
    $auth, $tenant, new PermissionMiddleware('matches.manage'), $csrf,
]);
$router->post('/polls/{uuid}/delete', [\App\Controllers\Web\Phase15Controller::class, 'deletePoll'], [
    $auth, $tenant, new PermissionMiddleware('matches.manage'), $csrf,
]);

$router->get('/app-settings', [\App\Controllers\Web\Phase15Controller::class, 'appSettingsAdmin'], [
    $auth, $tenant, new PermissionMiddleware('org.settings.manage'),
]);
$router->post('/app-settings', [\App\Controllers\Web\Phase15Controller::class, 'saveAppSettings'], [
    $auth, $tenant, new PermissionMiddleware('org.settings.manage'), $csrf,
]);

// Phase 16: IPL Pro Engine — MVP Leaderboard, DRS, Impact Player, Over-Rate, DLS Apply, Shot Tagging & Sponsor Logo
$router->get('/mvp', [\App\Controllers\Web\Phase16Controller::class, 'mvpLeaderboard']);
$router->post('/matches/{uuid}/drs', [\App\Controllers\Web\Phase16Controller::class, 'recordDrs'], [
    $auth, $tenant, new PermissionMiddleware('scoring.live'), $csrf,
]);
$router->post('/matches/{uuid}/substitute', [\App\Controllers\Web\Phase16Controller::class, 'recordSubstitution'], [
    $auth, $tenant, new PermissionMiddleware('scoring.live'), $csrf,
]);
$router->post('/matches/{uuid}/pro-control', [\App\Controllers\Web\Phase16Controller::class, 'proControl'], [
    $auth, $tenant, new PermissionMiddleware('scoring.live'), $csrf,
]);
$router->post('/matches/{uuid}/apply-dls', [\App\Controllers\Web\Phase16Controller::class, 'applyDls'], [
    $auth, $tenant, new PermissionMiddleware('scoring.live'), $csrf,
]);
$router->post('/scoring/{uuid}/tag-shot', [\App\Controllers\Web\Phase16Controller::class, 'tagLatestBall'], [
    $auth, $tenant, new PermissionMiddleware('scoring.live'), $csrf,
]);
$router->post('/finances/sponsors/{uuid}/logo', [\App\Controllers\Web\Phase16Controller::class, 'uploadSponsorLogo'], [
    $auth, $tenant, new PermissionMiddleware('tournaments.manage'), $csrf,
]);

