# Changelog

## [0.13.0-phase13] — 2026-12-20
### Added
- Complete Hostinger Shared Hosting deployment & operations guide (`docs/HOSTINGER_DEPLOYMENT.md`) covering DB setup, HTTPS, document root, migrations, permissions, cron housekeeping, error handling, backup, restore, rollback, and go-live checklist.
- Reproducible staging performance & contention simulation script (`tests/Performance/simulate_load.php`) testing 10 simultaneous live matches, multi-scorer `409` contention, cold vs cached public polling, and 240-ball scorecard rebuild.
- Comprehensive production readiness matrix and security audit summary in `docs/TESTING_REPORT.md`.

### Fixed
- `app/Services/PushNotificationService.php`: switched `getenv('VAPID_PUBLIC_KEY')` to `env('VAPID_PUBLIC_KEY', '')` (with fallback) so Hostinger `config/env.php` settings are respected.
- `config/env.example.php`: added empty `VAPID_PUBLIC_KEY` and `VAPID_PRIVATE_KEY` placeholders matching `.env.example`.
- `config/app.php`: updated version string from `0.0.1-phase0` to `0.11.0-phase11` to match implemented code scope.

### Fixed (Integrity & Regression Audit)
- `tests/Performance/simulate_load.php`: fixed calls from non-existent `getMatchCenter()`/`listLiveMatches()` to actual `PublicCricketService::getLiveMatchCenter()` and `getLiveMatches()`, and passed `'live'` to `TournamentService::publish()`.
- `docs/HOSTINGER_DEPLOYMENT.md`: specified running **only** `database/seeds/003_phase3_roles_and_permissions.sql` in production (never `002_dev_sample_data.sql`) and replaced phantom `bin/cleanup_sessions.php` cron command with direct `mysql` CLI cleanup.

### Noted
- Phase 12 (YouTube Integration & OBS Overlay) is **not yet implemented** (only `streaming_links` table exists in Migration `004`).

## [0.11.0-phase11] — 2026-12-20
### Added
- Web App Manifest (`/public/manifest.webmanifest`) with stable `id`, `start_url`, `scope`, `display: "standalone"`, `theme_color`/`background_color` (`#0B1F4D`), separate `any` and `maskable` icons, and shortcuts for `/live`, `/series`, and `/scoring`.
- Vector and real binary PNG app icons under `/public/assets/icons/`: `icon.svg`, `icon-192.png`, `icon-512.png`, `icon-maskable-512.png` (safe-zone padded), and `apple-touch-icon.png` (`180x180`).
- Standalone offline fallback page (`/public/offline.html`) with automatic reload on reconnection.
- Hardened Service Worker (`/public/sw.js`) pre-caching strictly versioned static assets and `/offline.html`, bypassing all `/api/*`, non-GET, and authenticated/private routes, supporting same-origin `notificationclick`, `SKIP_WAITING`, and `CLEAR_ALL_CACHES` on sign-out, plus Apache MIME/header rules in `/public/.htaccess`.
- Authoritative offline batch sync (`ScoringEngine::sortOfflineQueueEvents()` and `ScoringEngine::syncOfflineBatch()`) exposed at `POST /api/v1/scoring/{uuid}/sync` enforcing deterministic ordering, `event_uuid` idempotency, and immediate halt-on-conflict (`409`).
- Web Push subscription persistence (`App\Services\PushNotificationService` and `App\Controllers\Api\V1\PushApiController`) reusing existing `push_subscriptions` table (Migration `002`) with HTTPS endpoint validation and SHA-256 `endpoint_hash`.
- DOM-safe Vanilla JS IndexedDB offline scoring queue (`public/assets/js/offline_scoring.js`) storing zero passwords, cookies, or CSRF tokens, plus `public/assets/js/pwa.js` handling SW registration, `beforeinstallprompt`, iOS Safari install guide, offline banner, logout cache clear, and optional push toggle.
- Automated tests: `tests/Unit/PwaOfflineSyncTest.php` and `tests/Integration/pwa_offline_sync_test.php`.

### Changed
- Updated `public/assets/js/scoring.js` and `app/Views/scoring/panel.php` to submit deliveries via fetch API with seamless IndexedDB offline fallback on disconnect/network failure and render `#hkOfflineQueueBar`.
- Updated `app/Views/layouts/main.php`, `app/Views/layouts/dashboard.php`, `app/Views/partials/header.php`, `app/Views/public/match_center.php`, and `public/assets/css/theme.css` with PWA meta tags, Install App button, push toggle, and offline/conflict styling.
- Documented optional empty `VAPID_PUBLIC_KEY` and `VAPID_PRIVATE_KEY` entries in `.env.example`.

### Fixed (Project Integrity & Regression Audit)
- Enforced required numeric `expected_state_version` in `ScoringEngine::syncOfflineBatch()` (`422` if omitted) so offline clients cannot bypass optimistic concurrency checks; added regression test in `tests/Integration/pwa_offline_sync_test.php`.
- Verified active `organization_members` and `organizations` status inside `PushApiController::subscribe()` before persisting `organization_id` to `push_subscriptions`.
- Added queue-head ordering guard in `public/assets/js/scoring.js` so rapid reconnects route new deliveries into IndexedDB behind any unsynced queued events instead of jumping ahead and causing self-conflicts.
- Guarded `#hkPushToggleBtn` behind authenticated session check in `app/Views/public/match_center.php` so public anonymous visitors emit zero `401` requests to `/api/v1/push/status`.
- Tightened `push` and `notificationclick` redirect URL validation in `public/sw.js` to block protocol-relative (`//`) and backslash (`\`) paths.

## [0.10.0-phase10] — 2026-12-20
### Added
- Lightweight atomic file cache `App\Services\PublicCache` under `storage/cache/public` (SHA-256 keys, TTL expiry, tmp+rename atomic writes).
- Strictly read-only, privacy-filtered `App\Repositories\PublicCricketRepository` exposing only active organizations, public tournaments (`registration`/`live`/`completed`), and public matches with zero PII columns selected (`email`, `phone`, `manager_phone`, `password_hash`, `settings_json` omitted).
- `App\Services\PublicCricketService` reusing Phase 8/9 calculators (`ScorecardRebuilder`, `PartnershipCalculator`, `OverSummaryCalculator`, `PointsAndNrrCalculator`, `LeaderboardCalculator`) with required run rate, ball-by-ball commentary generation, poll cadence selector, recursive private-key stripping, safe relative media path validation, and validated Contact inquiry logging.
- `App\Controllers\Web\PublicSiteController` and `App\Controllers\Api\V1\PublicApiController` serving all 14 non-colliding public pages (`/`, `/live`, `/upcoming`, `/results`, `/series`, `/series/{uuid}`, `/series/{uuid}/fixtures`, `/series/{uuid}/points-table`, `/team/{uuid}`, `/player/{uuid}`, `/match/{uuid}`, `/match/{uuid}/scorecard`, `/about`, `/contact`) and read-only HTTP-cached polling endpoints (`/api/v1/public/live`, `/api/v1/public/match/{uuid}`).
- Responsive views under `app/Views/public/` plus redesigned `app/Views/home/index.php`, updated shared navigation (`partials/header.php`) and footer (`partials/footer.php`).
- DOM-safe Vanilla JS AJAX live polling client (`public/assets/js/public_live.js`) using `createElement()`/`textContent` only, Page Visibility pause, and auto-stop on terminal match status, plus Phase 10 responsive CSS in `public/assets/css/theme.css`.
- Automated tests: `tests/Unit/PublicCricketServiceTest.php` and `tests/Integration/public_website_isolation_test.php`.

### Changed
- Delegated `HomeController::index()` to `PublicSiteController::home()`.

## [0.9.0-phase9] — 2026-12-20
### Added
- Zero-DB domain calculators under `app/Services/Stats/`: `PartnershipCalculator`, `OverSummaryCalculator`, `PointsAndNrrCalculator` (tournament-configurable points, integer-ball NRR, all-out full quota toggle, tie, no-result exclusion, Super Over exclusion, qualification flags), and `LeaderboardCalculator` (all 10 leaderboards + MVP award suggestions).
- Tenant-scoped `App\Repositories\StatisticsRepository` and reproducible `App\Services\StatisticsService` reusing existing `tournaments`, `points_table`, `player_match_statistics`, `tournament_awards`, `ball_events`, and `ball_dismissals` tables (zero new migrations).
- Administrative transactional recalculation tool (`StatisticsService::recalculateTournament()`) rebuilding `player_match_statistics` and `points_table` strictly from verified ball-level events with audit logging.
- `StatisticsController`, `StatisticsApiController`, 7 web routes (`/matches/{uuid}/scorecard`, `/points-table*`, `/statistics`, `/awards*`), and 8 REST API v1 routes under `/api/v1/`.
- Responsive views: `app/Views/statistics/scorecard.php`, `app/Views/statistics/points_table.php`, `app/Views/statistics/index.php`, `app/Views/awards/index.php`, and Phase 9 CSS rules in `public/assets/css/theme.css`.
- Automated tests: `tests/Unit/StatisticsCalculatorsTest.php` and `tests/Integration/statistics_recalculation_test.php`.

### Changed
- Updated `DashboardService` sidebar links (`Points Table` -> `/points-table`, `Statistics` -> `/statistics`, `Awards` -> `/awards`).
- Added `Full Scorecard` link on `app/Views/matches/show.php` and `Points Table`, `Stats`, `Awards` links on `app/Views/tournaments/show.php`.

## [0.8.0-phase8] — 2026-12-20

### Added
- Scoring architecture and complete test specification in `docs/SCORING_RULES.md`.
- Migration `009_phase8_scoring_lock.sql` and rollback adding `controller_user_id`, `controller_locked_at_utc`, `wickets_cap`, index, and FK to `innings_state`.
- Dedicated zero-DB domain calculators under `app/Services/Scoring/`: `DeliveryValidator`, `RunAndExtraCalculator`, `WicketValidator` (all 12 dismissal types, Free Hit/No Ball/Wide rules, `retired_hurt` handling), `StrikeAndOverCalculator` (integer legal balls only), `MatchResultCalculator` (runs/wickets/tie/Super Over), and deterministic event-sourcing `ScorecardRebuilder`.
- `App\Repositories\ScoringRepository` (`FOR UPDATE` row lock, idempotency lookup, revision history, `player_match_statistics` sync, `match_event_outbox` append) and transactional `App\Services\ScoringEngine` (exclusive controller lock, `state_version` optimistic concurrency, non-destructive undo/edit, Super Over initialization, automatic innings/match completion).
- `ScoringController`, `ScoringApiController`, 9 web routes under `/scoring*`, and 9 REST API v1 routes under `/api/v1/scoring*` enforcing `scoring.assist`, `scoring.live`, and `scoring.correct` RBAC.
- Mobile-first live scorer UI (`app/Views/scoring/index.php`, `app/Views/scoring/panel.php`), DOM-safe `public/assets/js/scoring.js` (client UUID `idempotency_key`, double-tap lock, wicket drawer), and scoring keypad styles in `public/assets/css/theme.css`.
- Comprehensive tests: `tests/Unit/ScoringEngineTest.php` (17 scenarios) and `tests/Integration/scoring_engine_test.php` (full transaction, idempotency, locking, undo, edit, cross-tenant, and chase completion flow).

### Changed
- Updated `DashboardService` sidebar/quick action `Live Scoring` link to `/scoring` and added `Live Scorer` button to `app/Views/matches/show.php`.

### Known Notes
- `ScoringEngine::correctBall()` currently scopes corrections to runs/extras (wicket changes use Undo + re-score) and appends the replacement event at `max(event_seq) + 1`; future enhancement can preserve original chronological replay slot via sequence shifting if correcting an earlier ball before a Free Hit.

## [0.7.0-phase7] — 2026-12-20

### Added
- Migration `008_phase7_match_fixture_extensions.sql` and rollback adding `match_manager` official role plus `fixture_round`, `fixture_key` (`UNIQUE` per org/tournament), and `status_notes` on `matches`.
- `App\Repositories\VenueRepository`, `App\Repositories\MatchRepository`, `App\Services\VenueService`, `App\Services\MatchService`, and pure deterministic `App\Services\FixtureGenerator`.
- League (single/double Round-Robin via Circle Method) and Knockout fixture generation with proper odd-team / non-power-of-two BYE tracking stored in `tournaments.rules_json['fixture_metadata']`, duplicate prevention by both `fixture_key` and team pair, and protection of completed/live/abandoned matches.
- Match CRUD, tournament-team & org-venue validation, rescheduling, cancellation/postponement, all 7 match statuses (`scheduled`, `toss`, `live`, `innings_break`, `completed`, `abandoned`, `postponed`), Toss & Batting First setup (syncing pending innings), officials assignment (`primary_scorer`, `assistant_scorer`, umpires, referee, `match_manager`), and Playing XI + Substitutes management (locked once completed/abandoned).
- `VenueController`, `MatchController`, `MatchFixtureApiController`, web/API routes, DOM-safe `public/assets/js/matches.js`, responsive calendar CSS in `public/assets/css/theme.css`, and 7 views (`venues/{index,form}.php`, `matches/{index,form,show}.php`, `fixtures/{index,calendar}.php`).
- Automated tests: `tests/Unit/FixtureGeneratorTest.php` and `tests/Integration/match_fixture_management_test.php`.

### Changed
- Updated `DashboardService` sidebar links (`Venues` -> `/venues`, `Fixtures` -> `/fixtures`, `Matches` -> `/matches`) and quick actions (`Schedule Match`, `Generate Fixtures`).

## [0.6.0-phase6] — 2026-12-20
### Added
- Migration `007_phase6_player_city.sql` and rollback adding nullable `players.city` column (zero duplicate tables).
- `App\Services\MediaUploadHelper` providing shared hardened PNG/JPEG/WebP image upload validation (`finfo`, `getimagesize`, randomized filename, `realpath` confinement, SVG/HTML/PHP blocked).
- `App\Repositories\TeamRepository`, `App\Repositories\PlayerRepository`, `App\Services\TeamService`, and `App\Services\PlayerService`.
- Full Team & Squad CRUD (logo upload, archive-when-referenced, tournament registration, atomic Captain/Vice-Captain assignment, historical-safe squad removal that never alters `match_players` Playing XI).
- Full Player Registry CRUD (photo upload, duplicate identity protection by phone or name+city, live aggregated career stats from `player_match_statistics`, membership history, validated CSV bulk importer with formula prefix neutralization).
- `TeamController`, `PlayerController`, `TeamPlayerApiController`, web/API routes, and 6 responsive views (`teams/{index,form,show}.php`, `players/{index,form,show}.php`).
- Automated tests: `tests/Unit/TeamPlayerServiceTest.php` and `tests/Integration/team_player_management_test.php`.

### Changed
- Updated `DashboardService::buildSidebarMenu()` so `Teams` and `Players` route directly to `/teams` and `/players`.

## [0.5.0-phase5] — 2026-12-20
### Added
- `App\Repositories\TournamentRepository` and `App\Services\TournamentService` reusing existing Phase 1 tables (`tournaments`, `tournament_stages`, `tournament_groups`, `tournament_teams`, `teams`, `media_files`) with zero duplicate tables.
- Support for all 5 tournament formats (`league`, `knockout`, `group_knockout`, `ipl_playoffs`, `custom`), all 8 stage presets (`League Stage`, `Group Stage`, `Round of 32`, `Round of 16`, `Quarter Final`, `Semi Final`, `Final`, `Custom Stage`), group CRUD, qualification rules, and tenant-scoped team-to-group assignment.
- Full metadata inside `tournaments.rules_json`: `registration_deadline`, `entry_fee`, `entry_fee_currency`, `prize_config`, `custom_rules`, `logo_path`/`logo_media_id`, and per-group `group_qualification`.
- Hardened MIME-validated tournament logo and banner uploads saved under `public/uploads/tournament-logos/` and `public/uploads/tournament-banners/`.
- `TournamentController`, `TournamentApiController`, web/API routes, and responsive views `tournaments/{index,form,show}.php`.
- Automated tests: `tests/Unit/TournamentServiceTest.php` and `tests/Integration/tournament_management_test.php`.

### Changed
- Updated `DashboardService` sidebar link and quick action to route directly to `/tournaments` and `/tournaments/create`.
- Added tournament thumbnail, logo, and banner styling to `public/assets/css/theme.css`.

## [0.4.0-phase4] — 2026-12-20
### Added
- `App\Repositories\DashboardRepository` with strictly tenant-scoped overview counts, searchable/filterable/paginated match directory (unique `:q1..:q4` PDO placeholders), recent activities, and upcoming module record counts.
- `App\Services\DashboardService` as the single source of truth for the permission-filtered 15-item sidebar, quick actions, overview payload, sanitized org summary, `audit.view`-gated activity feed, search clamping, and status filter allow-list.
- `App\Controllers\Web\DashboardController` (`GET /dashboard`, `GET /dashboard/module/{module}`) and `App\Controllers\Api\V1\DashboardApiController` (`GET /api/v1/dashboard`).
- Responsive dashboard layout (`app/Views/layouts/dashboard.php`) with desktop fixed sidebar + Bootstrap 5 Offcanvas mobile drawer, reusable partials (`sidebar.php`, `stat-card.php`), `dashboard/index.php`, and honest `dashboard/module.php` shells backed by live DB counts.
- Dashboard CSS design tokens/rules in `public/assets/css/theme.css` and safe DOM-only Vanilla JS controller in `public/assets/js/dashboard.js` (zero `innerHTML`).
- Automated tests: `tests/Unit/DashboardServiceTest.php` and `tests/Integration/dashboard_isolation_test.php`.

### Changed
- Registered Phase 4 routes in `routes/web.php` and `routes/api.php` behind existing `AuthMiddleware`, `TenantMiddleware`, and `PermissionMiddleware('org.profile.view')` without modifying authentication or tenant architecture.
- Added a `Dashboard` navigation link in `app/Views/partials/header.php` when an organization is active.

## [0.3.0-phase3] — 2026-12-20
### Added
- Migration `006_phase3_tenant_and_roles.sql` and rollback: `organization_invitations` table with SHA-256 hashed single-use invite tokens.
- Seed `003_phase3_roles_and_permissions.sql`: full 9-role RBAC catalog (`super_admin`, `org_owner`, `org_admin`, `tournament_mgr`, `match_mgr`, `scorer`, `assistant_scorer`, `team_mgr`, `player`) with strict platform vs organization permission separation.
- `App\Middleware\PlatformAdminMiddleware` verifying `users.is_super_admin === 1` directly from MySQL.
- `App\Repositories\OrganizationRepository` enforcing explicit `organization_id` scoping on all tenant queries.
- `App\Services\TenantAuthorizationGuard` and `App\Services\OrganizationService` (org creation, switching, profile/settings, hardened logo upload, invitations, role assignment, member removal, status control, audit logging).
- `public/uploads/.htaccess` disabling script execution in upload directories.
- Web `OrganizationController`, API v1 `OrganizationApiController`, and responsive views: `organizations/{index,create,settings,members,accept-invitation}.php` and `platform/dashboard.php`.
- Automated cross-tenant isolation tests: `tests/Unit/TenantIsolationTest.php` and `tests/Integration/tenant_isolation_test.php`.

### Changed
- Hardened `App\Core\TenantContext`, `App\Middleware\TenantMiddleware`, and `App\Middleware\PermissionMiddleware` so platform permissions and organization permissions never bleed across boundaries and `organization_id` is never read from client input.
- Updated `app/Views/partials/header.php` with Organizations, Settings, Members, and Platform Admin navigation.

## [0.2.0-phase2] — 2026-12-20
- Identity-only authentication system, Migration `005`, DB sessions, email verification, password reset, login history, and 6 responsive auth pages.

## [0.1.0-phase1] — 2026-12-20
- Normalized 37-table relational schema (`002`–`004`), rollbacks, dev seed, integrity script, and `DATABASE_SCHEMA.md`.

## [0.0.1-phase0] — 2026-12-20
- Core PHP 8.2+ foundation, `.htaccess` protection, `ErrorHandler`, `Logger`, `Response`, `Router`, `Validator`, layout partials, `bin/migrate.php`, and docs.
