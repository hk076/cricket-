# Database Schema Documentation (Phase 1)

**Project:** Cricket Tournament Management Platform — HK COMPUTERS – RUNIJA  
**Engine:** MySQL 8.0+ / MariaDB 10.6+ (`InnoDB`, `utf8mb4_unicode_ci`)  
**Primary Keys:** `BIGINT UNSIGNED AUTO_INCREMENT`  
**Public Identifiers:** `uuid CHAR(36) NOT NULL` with unique index on all public/domain entities  
**Timestamps:** Stored strictly in **UTC** (`DATETIME`)  
**Database Strategy:** Single shared multi-tenant database with strict tenant isolation at BOTH the application layer and the MySQL foreign-key layer.

## Migration Files & Rollbacks

| Order | Migration | Rollback | Scope |
|---|---|---|---|
| 1 | `001_initial_core_schema.sql` | `001_initial_core_schema.rollback.sql` | `schema_migrations`, `organizations`, `users`, `roles`, `permissions`, `role_permissions`, `organization_members`, `subscription_plans`, `organization_subscriptions`, `audit_logs`, `rate_limits` |
| 2 | `002_phase1_core_extensions.sql` | `002_phase1_core_extensions.rollback.sql` | Adds `uuid` to Phase 0 core tables + `user_sessions`, `password_resets`, `media_files`, `payments`, `notifications`, `push_subscriptions`, `system_settings` |
| 3 | `003_phase1_tournament_and_team_schema.sql` | `003_phase1_tournament_and_team_schema.rollback.sql` | `venues`, `tournaments`, `tournament_stages`, `tournament_groups`, `teams`, `players`, `tournament_teams`, `team_players` |
| 4 | `004_phase1_match_and_scoring_schema.sql` | `004_phase1_match_and_scoring_schema.rollback.sql` | `matches`, `match_players`, `match_officials`, `match_innings`, `ball_events`, `ball_dismissals`, `innings_state`, `scoring_revisions`, `points_table`, `player_match_statistics`, `tournament_awards`, `streaming_links`, `match_event_outbox` |

> **Compatibility Note:** Existing Phase 0 table names `organization_members` (Organization Users) and `organization_subscriptions` (Subscriptions) are intentionally preserved for backward compatibility with `TenantMiddleware`.

## Cross-Tenant & Cross-Tournament Integrity Rules

1. **Same-Organization Enforcement:** Every tenant-owned table includes `organization_id BIGINT UNSIGNED NOT NULL`. Parent tables define `UNIQUE (organization_id, id)` and children enforce composite foreign keys `FOREIGN KEY (organization_id, <parent_id>) REFERENCES <parent>(organization_id, id)`.
2. **Tournament Team Integrity:** `tournament_teams` enforces `(organization_id, tournament_id)` → `tournaments` and `(organization_id, team_id)` → `teams`. MySQL rejects assigning a team from Organization B to Organization A's tournament.
3. **Match Team Integrity:** `matches.team_a_id`, `team_b_id`, `toss_winner_team_id`, and `winner_team_id` reference `tournament_teams (organization_id, tournament_id, team_id)`. MySQL rejects pairing teams from unrelated tournaments or organizations, and `CHECK (team_a_id <> team_b_id)` prevents self-matches.
4. **Innings & Ball Integrity:** `match_innings` references `matches (organization_id, tournament_id, id)` and `tournament_teams`. `ball_events` references `match_innings (organization_id, match_id, id)`. `ball_dismissals` and `scoring_revisions` reference `ball_events (organization_id, match_id, innings_id, id)`.
5. **NULL-Safe Uniqueness:** Optional-scope tables (`system_settings`, `team_players`, `points_table`) use stored generated scope columns (`COALESCE(..., 0)`) inside unique constraints so MySQL enforces uniqueness even when nullable scope columns are `NULL`.
6. **Integer Legal Balls Only:** Overs are never stored as decimals (`max_legal_balls_per_innings`, `max_legal_balls`, `legal_ball_number`, `legal_balls`, `legal_balls_faced`, `legal_balls_bowled` are all `INT UNSIGNED`).

## Complete 37-Table Catalog

### A. Identity, Multi-Tenancy, Security & Platform Core

| # | Table | Tenant Rule | Key Fields | Key Unique Constraints & Indexes | Key Foreign Keys |
|---|---|---|---|---|---|
| 1 | `organizations` | Root tenant | `id`, `uuid`, `name`, `slug`, `email`, `phone`, `logo_path`, `timezone`, `status`, `settings_json`, timestamps | `UQ(uuid)`, `UQ(slug)`, `IDX(status)` | — |
| 2 | `users` | Global identity | `id`, `uuid`, `full_name`, `email`, `phone`, `password_hash`, `is_super_admin`, `status`, `last_login_at`, `last_login_ip`, timestamps | `UQ(uuid)`, `UQ(email)`, `IDX(status)` | — |
| 3 | `organization_members` *(Organization Users)* | Tenant-owned | `id`, `uuid`, `organization_id`, `user_id`, `role_id`, `status`, `invited_by_user_id`, `joined_at`, timestamps | `UQ(uuid)`, `UQ(organization_id, user_id)`, `UQ(organization_id, id)` | `organizations`, `users`, `roles`, `users(inviter)` |
| 4 | `roles` | Global catalog | `id`, `slug`, `name`, `scope`, `description`, `is_system`, `created_at` | `UQ(slug)` | — |
| 5 | `permissions` | Global catalog | `id`, `slug`, `name`, `module`, `created_at` | `UQ(slug)`, `IDX(module)` | — |
| 6 | `role_permissions` | Global catalog | `role_id`, `permission_id` | `PK(role_id, permission_id)` | `roles`, `permissions` |
| 7 | `user_sessions` | User-scoped (+ active org) | `id`, `uuid`, `user_id`, `active_organization_id`, `session_token_hash`, `ip_address`, `user_agent`, `device_label`, `last_activity_at`, `expires_at`, `revoked_at` | `UQ(uuid)`, `UQ(session_token_hash)`, `IDX(user_id, revoked_at, expires_at)` | `users`, `organizations` |
| 8 | `password_resets` | User-scoped | `id`, `user_id`, `email`, `token_hash`, `expires_at`, `used_at`, `requested_ip`, `created_at` | `UQ(token_hash)`, `IDX(email)`, `IDX(expires_at)` | `users` |
| 29 | `notifications` | Optional org + user | `id`, `uuid`, `organization_id`, `user_id`, `type`, `title`, `body`, `data_json`, `read_at`, `created_at` | `UQ(uuid)`, `IDX(user_id, read_at, created_at)`, `IDX(organization_id, created_at)` | `organizations`, `users` |
| 30 | `push_subscriptions` | Optional org + user | `id`, `uuid`, `organization_id`, `user_id`, `endpoint_hash`, `endpoint_url`, `public_key`, `auth_token`, `device_label`, `is_active`, `last_used_at` | `UQ(uuid)`, `UQ(endpoint_hash)`, `IDX(user_id, is_active)` | `organizations`, `users` |
| 31 | `audit_logs` | Optional org | `id`, `organization_id`, `user_id`, `action`, `entity_type`, `entity_id`, `old_values_json`, `new_values_json`, `ip_address`, `user_agent`, `created_at` | `IDX(organization_id, created_at)`, `IDX(entity_type, entity_id)`, `IDX(user_id)` | `organizations`, `users` |
| 32 | `subscription_plans` | Global catalog | `id`, `uuid`, `code`, `name`, `max_tournaments`, `max_teams_per_tournament`, `max_concurrent_live_matches`, `price_cents`, `currency`, `billing_interval`, `features_json`, `is_active` | `UQ(uuid)`, `UQ(code)` | — |
| 33 | `organization_subscriptions` *(Subscriptions)* | Tenant-owned | `id`, `uuid`, `organization_id`, `plan_id`, `status`, `starts_at`, `ends_at`, timestamps | `UQ(uuid)`, `UQ(organization_id, id)`, `IDX(organization_id, status)` | `organizations`, `subscription_plans` |
| 34 | `payments` | Tenant-owned | `id`, `uuid`, `organization_id`, `subscription_id`, `provider`, `provider_payment_id`, `amount_minor`, `currency`, `status`, `payment_method`, `paid_at`, `metadata_json` | `UQ(uuid)`, `UQ(provider, provider_payment_id)`, `IDX(organization_id, status, created_at)` | `organizations`, composite `organization_subscriptions` |
| 35 | `system_settings` | Platform or org | `id`, `organization_id`, `org_scope_id` (generated), `setting_group`, `setting_key`, `setting_value`, `value_type`, `is_public`, `updated_by_user_id` | `UQ(org_scope_id, setting_group, setting_key)` | `organizations`, `users` |
| 36 | `media_files` | Optional org | `id`, `uuid`, `organization_id`, `uploaded_by_user_id`, `purpose`, `storage_disk`, `storage_path`, `original_filename`, `mime_type`, `file_size_bytes`, `sha256_checksum`, `visibility` | `UQ(uuid)`, `UQ(organization_id, id)`, `IDX(organization_id, purpose)` | `organizations`, `users` |

*(Plus Phase 0 infrastructure tables: `schema_migrations`, `rate_limits`.)*

### B. Tournaments, Venues, Teams & Players

| # | Table | Tenant Rule | Key Fields | Key Unique Constraints & Indexes | Key Foreign Keys |
|---|---|---|---|---|---|
| 9 | `tournaments` | Tenant-owned | `id`, `uuid`, `organization_id`, `name`, `slug`, `short_name`, `season_label`, `format`, `ball_type`, `overs_per_innings`, `balls_per_over`, `max_teams`, `wide_runs`, `no_ball_runs`, `free_hit_on_no_ball`, `super_over_enabled`, `points_*`, `nrr_all_out_full_quota`, `rules_json`, `visibility`, `status`, `start_date`, `end_date`, `banner_media_id` | `UQ(uuid)`, `UQ(organization_id, id)`, `UQ(organization_id, slug)`, `IDX(visibility, status, start_date)` | `organizations`, composite `media_files`, `users` |
| 10 | `tournament_stages` | Tenant + Tournament | `id`, `uuid`, `organization_id`, `tournament_id`, `name`, `stage_type`, `stage_order`, `advancing_teams_count`, `status` | `UQ(uuid)`, `UQ(organization_id, id)`, `UQ(organization_id, tournament_id, id)`, `UQ(organization_id, tournament_id, stage_order)` | composite `tournaments` |
| 11 | `tournament_groups` | Tenant + Tournament | `id`, `uuid`, `organization_id`, `tournament_id`, `stage_id`, `name`, `sort_order` | `UQ(uuid)`, `UQ(organization_id, id)`, `UQ(organization_id, tournament_id, id)`, `UQ(organization_id, tournament_id, name)` | composite `tournaments`, composite `tournament_stages` |
| 12 | `tournament_teams` | Tenant + Tournament | `id`, `uuid`, `organization_id`, `tournament_id`, `team_id`, `group_id`, `seed_number`, `status` | `UQ(uuid)`, `UQ(organization_id, tournament_id, team_id)` | composite `tournaments`, composite `teams`, composite `tournament_groups` |
| 13 | `venues` | Tenant-owned | `id`, `uuid`, `organization_id`, `name`, `city`, `state`, `country`, `address`, `pitch_type`, `capacity`, `latitude`, `longitude`, `photo_media_id`, `status` | `UQ(uuid)`, `UQ(organization_id, id)`, `IDX(organization_id, name)` | `organizations`, composite `media_files` |
| 14 | `teams` | Tenant-owned | `id`, `uuid`, `organization_id`, `name`, `short_name`, `city`, `primary_color`, `logo_media_id`, `manager_name`, `manager_phone`, `status` | `UQ(uuid)`, `UQ(organization_id, id)`, `UQ(organization_id, name)` | `organizations`, composite `media_files` |
| 15 | `players` | Tenant-owned | `id`, `uuid`, `organization_id`, `full_name`, `display_name`, `date_of_birth`, `jersey_number`, `batting_style`, `bowling_style`, `player_role`, `phone`, `email`, `photo_media_id`, `status` | `UQ(uuid)`, `UQ(organization_id, id)`, `IDX(organization_id, full_name)` | `organizations`, composite `media_files` |
| 16 | `team_players` | Tenant + Team (+ optional Tournament) | `id`, `uuid`, `organization_id`, `tournament_id`, `tournament_scope_id` (generated), `team_id`, `player_id`, `is_captain`, `is_vice_captain`, `is_wicket_keeper`, `jersey_number`, `status` | `UQ(uuid)`, `UQ(organization_id, tournament_scope_id, team_id, player_id)` | composite `teams`, composite `players`, composite `tournament_teams` |

### C. Matches, Ball-by-Ball Scoring, Statistics, Streaming & Outbox

| # | Table | Tenant Rule | Key Fields | Key Unique Constraints & Indexes | Key Foreign Keys |
|---|---|---|---|---|---|
| 17 | `matches` | Tenant + Tournament | `id`, `uuid`, `organization_id`, `tournament_id`, `stage_id`, `group_id`, `venue_id`, `match_number`, `title`, `team_a_id`, `team_b_id`, `scheduled_at_utc`, `overs_per_innings`, `balls_per_over`, `max_legal_balls_per_innings`, `toss_winner_team_id`, `toss_decision`, `status`, `winner_team_id`, `win_margin_runs`, `win_margin_wickets`, `result_summary`, `visibility`, `started_at_utc`, `completed_at_utc` | `UQ(uuid)`, `UQ(organization_id, id)`, `UQ(organization_id, tournament_id, id)`, `IDX(organization_id, tournament_id, status)`, `IDX(status, scheduled_at_utc)` | composite `tournaments`, `tournament_stages`, `tournament_groups`, `venues`, `tournament_teams` (team A/B, toss, winner) |
| 18 | `match_players` | Tenant + Match | `id`, `uuid`, `organization_id`, `tournament_id`, `match_id`, `team_id`, `player_id`, `batting_order`, `is_playing_xi`, `is_captain`, `is_vice_captain`, `is_wicket_keeper`, `is_substitute` | `UQ(uuid)`, `UQ(organization_id, match_id, team_id, player_id)` | composite `matches`, `tournament_teams`, `players` |
| 19 | `match_officials` | Tenant + Match | `id`, `uuid`, `organization_id`, `match_id`, `user_id`, `official_role`, `official_name`, `phone` | `UQ(uuid)`, `IDX(organization_id, match_id, official_role)` | composite `matches`, `users` |
| 20 | `match_innings` | Tenant + Match | `id`, `uuid`, `organization_id`, `tournament_id`, `match_id`, `innings_number`, `is_super_over`, `batting_team_id`, `bowling_team_id`, `max_legal_balls`, `target_runs`, `status`, `started_at_utc`, `completed_at_utc` | `UQ(uuid)`, `UQ(organization_id, id)`, `UQ(organization_id, match_id, id)`, `UQ(organization_id, match_id, innings_number)` | composite `matches`, composite `tournament_teams` (batting & bowling) |
| 21 | `ball_events` | Tenant + Innings (**Source of Truth**) | `id`, `uuid`, `organization_id`, `match_id`, `innings_id`, `event_seq`, `idempotency_key`, `legal_ball_number`, `over_number`, `ball_in_over`, `striker_player_id`, `non_striker_player_id`, `bowler_player_id`, `is_legal_delivery`, `is_free_hit`, `runs_batter`, `runs_extra`, `runs_penalty`, `total_runs`, `extra_type`, `is_boundary_four`, `is_boundary_six`, `commentary_text`, `is_reversed`, `reversed_by_event_id`, `recorded_by_user_id`, `recorded_at_utc` | `UQ(uuid)`, `UQ(organization_id, idempotency_key)`, `UQ(organization_id, innings_id, event_seq)`, `UQ(organization_id, match_id, innings_id, id)`, `IDX(organization_id, innings_id, is_reversed, event_seq)` | composite `match_innings`, composite `players` (striker/non-striker/bowler), self `ball_events`, `users` |
| 22 | `ball_dismissals` | Tenant + Ball Event | `id`, `uuid`, `organization_id`, `match_id`, `innings_id`, `ball_event_id`, `dismissed_player_id`, `dismissal_type`, `bowler_credited`, `bowler_player_id`, `fielder_player_id`, `assistant_fielder_player_id`, `notes` | `UQ(uuid)`, `UQ(organization_id, ball_event_id, dismissed_player_id)` | composite `ball_events`, composite `players` |
| 23 | `innings_state` | Tenant + Innings (**Rebuildable + Lock**) | `innings_id` (PK), `organization_id`, `match_id`, `state_version`, `last_event_seq`, `total_runs`, `wickets_lost`, `legal_balls`, `extras_total`, `wides`, `no_balls`, `byes`, `leg_byes`, `penalties`, `fours`, `sixes`, `striker_player_id`, `non_striker_player_id`, `current_bowler_player_id`, `free_hit_pending` | `PK(innings_id)`, `IDX(organization_id, match_id)` | composite `match_innings`, composite `players` |
| 24 | `scoring_revisions` | Tenant + Innings | `id`, `uuid`, `organization_id`, `match_id`, `innings_id`, `original_ball_event_id`, `replacement_ball_event_id`, `revision_type`, `reason`, `previous_snapshot_json`, `new_snapshot_json`, `revised_by_user_id`, `created_at` | `UQ(uuid)`, `IDX(organization_id, innings_id, created_at)` | composite `match_innings`, composite `ball_events` (orig & repl), `users` |
| 25 | `points_table` | Tenant + Tournament | `id`, `uuid`, `organization_id`, `tournament_id`, `group_id`, `group_scope_id` (generated), `team_id`, `played`, `won`, `lost`, `tied`, `no_result`, `points`, `runs_scored`, `legal_balls_faced`, `runs_conceded`, `legal_balls_bowled`, `nrr` | `UQ(uuid)`, `UQ(organization_id, tournament_id, group_scope_id, team_id)`, `IDX(organization_id, tournament_id, group_id, points, nrr)` | composite `tournament_teams`, composite `tournament_groups` |
| 26 | `player_match_statistics` | Tenant + Innings | `id`, `uuid`, `organization_id`, `tournament_id`, `match_id`, `innings_id`, `team_id`, `player_id`, batting/bowling/fielding integer metrics | `UQ(uuid)`, `UQ(organization_id, innings_id, player_id)`, `IDX(organization_id, tournament_id, player_id)` | composite `matches`, `match_innings`, `tournament_teams`, `players` |
| 27 | `tournament_awards` | Tenant + Tournament | `id`, `uuid`, `organization_id`, `tournament_id`, `match_id`, `player_id`, `team_id`, `award_type`, `award_title`, `metric_value`, `notes`, `awarded_at_utc` | `UQ(uuid)`, `IDX(organization_id, tournament_id, award_type)` | composite `tournaments`, `matches`, `players`, `tournament_teams` |
| 28 | `streaming_links` | Tenant + Match | `id`, `uuid`, `organization_id`, `match_id`, `platform`, `label`, `stream_url`, `overlay_token_hash`, `is_primary`, `is_active`, `expires_at_utc`, `created_by_user_id` | `UQ(uuid)`, `UQ(overlay_token_hash)`, `IDX(organization_id, match_id, is_active)` | composite `matches`, `users` |
| 37 | `match_event_outbox` | Tenant + Match | `id`, `uuid`, `organization_id`, `match_id`, `innings_id`, `ball_event_id`, `event_type`, `payload_json`, `status`, `attempts`, `last_error`, `available_at_utc`, `processed_at_utc` | `UQ(uuid)`, `IDX(status, available_at_utc, id)`, `IDX(organization_id, match_id, created_at)` | composite `matches`, `match_innings`, `ball_events` |

## Execution Order (Disposable Test Database / Local MySQL 8+)

```bash
php bin/migrate.php
mysql -u <USER> -p <DB> < database/seeds/001_dev_roles_and_permissions.sql
# Optional DEV ONLY:
mysql -u <USER> -p <DB> < database/seeds/002_dev_sample_data.sql
# Integrity check:
mysql -u <USER> -p <DB> < database/tests/verify_phase1_integrity.sql
```

## Phase 2 Auth Extensions (`005_phase2_auth_extensions.sql`)

| Addition | Purpose |
|---|---|
| `users.email_verified_at` | UTC timestamp when user verified their email address (`NULL` until verified). |
| `email_verifications` | Single-use SHA-256 hashed email verification tokens (`token_hash`, `expires_at`, `verified_at`, FK `users`). |
| `login_history` | Audit table recording both successful and failed sign-in attempts (`user_id`, `email_attempted`, `succeeded`, `failure_reason`, `ip_address`, `user_agent`, `created_at`). |

Rollback: `database/rollbacks/005_phase2_auth_extensions.rollback.sql` (disposable DB / backup required).

## Phase 3 Multi-Tenant Extensions (`006_phase3_tenant_and_roles.sql`)

| Addition | Purpose |
|---|---|
| `organization_invitations` | Single-use SHA-256 hashed invitation tokens scoped by `organization_id` and organization-scoped `role_id`. |

Role catalog seed: `database/seeds/003_phase3_roles_and_permissions.sql` (all 9 roles with strict separation of `module = 'platform'` vs organization permissions).  
Rollback: `database/rollbacks/006_phase3_tenant_and_roles.rollback.sql`.

## Phase 6 Team & Player Extensions (`007_phase6_player_city.sql`)

| Addition | Purpose |
|---|---|
| `players.city` | Nullable `VARCHAR(100)` column storing player city/village after `phone`. |

Rollback: `database/rollbacks/007_phase6_player_city.rollback.sql`.

## Phase 7 Match & Fixture Extensions (`008_phase7_match_fixture_extensions.sql`)

| Addition | Purpose |
|---|---|
| `match_officials.official_role` | Adds `match_manager` ENUM value so Match Managers are assigned in the same normalized table as scorers and umpires. |
| `matches.fixture_round` | Nullable `SMALLINT UNSIGNED` storing round number for league and knockout schedules. |
| `matches.fixture_key` | Nullable `VARCHAR(120)` deterministic key with `UNIQUE KEY uq_matches_fixture_key (organization_id, tournament_id, fixture_key)` preventing duplicate generated fixtures at the DB level. |
| `matches.status_notes` | Nullable `VARCHAR(255)` recording reschedule, postponement, or cancellation notes. |

Rollback: `database/rollbacks/008_phase7_match_fixture_extensions.rollback.sql`.

## Phase 8 Live Scoring Engine Lock Extensions (`009_phase8_scoring_lock.sql`)

| Addition | Purpose |
|---|---|
| `innings_state.controller_user_id` | Nullable `BIGINT UNSIGNED` FK to `users(id)` (`ON DELETE SET NULL`) enforcing exclusive single-controller live scoring per innings. |
| `innings_state.controller_locked_at_utc` | Nullable `DATETIME` UTC timestamp recording when the active controller acquired or refreshed the lock. |
| `innings_state.wickets_cap` | `TINYINT UNSIGNED NOT NULL DEFAULT 10` (`2` for Super Over innings, `10` for standard innings). |
| `idx_innings_state_controller` | Index on `innings_state(controller_user_id)` supporting lock lookup and FK integrity. |

Rollback: `database/rollbacks/009_phase8_scoring_lock.rollback.sql`.

