# API Documentation (`/api/v1/`)

All API responses return a standardized JSON envelope (`success`, `message`, `data`, `errors`, `meta`).

## Public & Authentication Endpoints (Phases 0 & 2)

- `GET /api/v1/health`
- `GET /api/v1/auth/csrf`
- `POST /api/v1/auth/register`
- `POST /api/v1/auth/login`
- `POST /api/v1/auth/logout`
- `GET /api/v1/auth/me`
- `POST /api/v1/auth/forgot-password`
- `POST /api/v1/auth/reset-password`
- `POST /api/v1/auth/verify-email`
- `PUT /api/v1/auth/profile`
- `POST /api/v1/auth/change-password`
- `GET /api/v1/auth/sessions`
- `GET /api/v1/auth/login-history`

## Phase 3: Multi-Tenant Organizations & Platform Admin API

> **Security Rule:** None of the endpoints below trust `organization_id` from URL, GET, POST, or JSON payloads. Active tenant context is resolved strictly by `TenantMiddleware` from server-verified `organization_members`.

### Caller Membership & Switcher (Auth Only)
| Method | Endpoint | Middleware | Purpose |
|---|---|---|---|
| `GET` | `/api/v1/organizations` | Auth | List only caller's verified active organizations. |
| `POST` | `/api/v1/organizations` | Auth + CSRF | Create new organization; assigns creator as `org_owner`. |
| `POST` | `/api/v1/organizations/switch` | Auth + CSRF | Switch active organization strictly after membership verification (`403` if unauthorized). |

### Active Tenant Endpoints (`TenantMiddleware` Required)
| Method | Endpoint | Permission | Purpose |
|---|---|---|---|
| `GET` | `/api/v1/organization` | `org.profile.view` | Read active organization profile & settings. |
| `PUT` | `/api/v1/organization` | `org.settings.manage` + CSRF | Update active organization profile & settings. |
| `GET` | `/api/v1/organization/members` | `org.members.view` | List members & pending invitations of active org only. |
| `POST` | `/api/v1/organization/invitations` | `org.members.invite` + CSRF | Invite user with an organization-scoped role only. |
| `POST` | `/api/v1/organization/members/{memberUuid}/role` | `org.members.manage` + CSRF | Assign org role (strictly scoped by `organization_id`). |
| `DELETE` | `/api/v1/organization/members/{memberUuid}` | `org.members.manage` + CSRF | Remove member (blocks last-owner removal & cross-tenant IDOR). |

### Platform Super Admin Endpoints (`PlatformAdminMiddleware` Required)
| Method | Endpoint | Permission | Purpose |
|---|---|---|---|
| `GET` | `/api/v1/platform/organizations` | `platform.organizations.manage` | List all platform organizations. |
| `POST` | `/api/v1/platform/organizations/{orgUuid}/status` | `platform.organizations.status` + CSRF | Update organization status (`active`/`suspended`/`pending`/`archived`). |

## Phase 4: Organizer Dashboard API

| Method | Endpoint | Middleware & Permission | Purpose |
|---|---|---|---|
| `GET` | `/api/v1/dashboard` | Auth + `TenantMiddleware` + `org.profile.view` | Returns tenant-scoped KPI counts, live/upcoming/recent matches, permission-gated recent activities (`audit.view`), permission-filtered 15-item sidebar, quick actions, and searchable/filterable/paginated match directory. |

**Query Parameters (`GET /api/v1/dashboard`):**
- `search` (optional string, trimmed & clamped to 80 chars) — matches tournament name, team names, or match title.
- `filter` (optional enum: `all` \| `upcoming` \| `live` \| `completed`, defaults to `all`).
- `page` (optional integer >= 1, defaults to `1`).
- `per_page` (optional integer `1..50`, defaults to `10`).

**Tenant Security:** Never accepts `organization_id` from query, body, or headers. Every metric and match query scopes strictly to `TenantContext::requireOrganizationId()`. Pagination metadata (`page`, `per_page`, `total`, `total_pages`) is returned in the standard `meta` object.

## Phase 5: Tournament Management API

| Method | Endpoint | Permission | Purpose |
|---|---|---|---|
| `GET` | `/api/v1/tournaments` | `tournaments.view` | Paginated, searchable, filterable tournament list (`search`, `status`, `format`, `page`, `per_page`). |
| `POST` | `/api/v1/tournaments` | `tournaments.manage` + CSRF | Create tournament as `draft` with server-side validation. |
| `GET` | `/api/v1/tournaments/{uuid}` | `tournaments.view` | Get tournament details, stages, groups, and assigned teams. |
| `PUT` | `/api/v1/tournaments/{uuid}` | `tournaments.manage` + CSRF | Update active (non-archived) tournament. |
| `POST` | `/api/v1/tournaments/{uuid}/publish` | `tournaments.manage` + CSRF | Publish tournament (`registration` or `live`, `public` visibility). |
| `POST` | `/api/v1/tournaments/{uuid}/archive` | `tournaments.manage` + CSRF | Archive tournament (`archived`, `private` visibility). |
| `POST` | `/api/v1/tournaments/{uuid}/stages` | `tournaments.manage` + CSRF | Add stage using preset or custom name. |
| `POST` | `/api/v1/tournaments/{uuid}/groups` | `tournaments.manage` + CSRF | Create group with qualification rules. |
| `PUT` | `/api/v1/tournaments/{uuid}/groups/{groupUuid}` | `tournaments.manage` + CSRF | Edit group details and qualification rules. |
| `POST` | `/api/v1/tournaments/{uuid}/groups/{groupUuid}/teams` | `tournaments.manage` + CSRF | Assign same-organization team to group. |

All tournament endpoints strictly enforce `TenantMiddleware` and reject cross-tenant access (`404`).

## Phase 6: Team & Player Management API

| Method | Endpoint | Permission | Purpose |
|---|---|---|---|
| `GET` | `/api/v1/teams` | `tournaments.view` | Paginated, searchable team list (`search`, `status`, `page`, `per_page`). |
| `POST` | `/api/v1/teams` | `teams.manage` + CSRF | Create team (blocks duplicate team names within org). |
| `GET` | `/api/v1/teams/{uuid}` | `tournaments.view` | Team profile, active + historical squad, and registered tournaments. |
| `PUT` | `/api/v1/teams/{uuid}` | `teams.manage` + CSRF | Update team details. |
| `DELETE` | `/api/v1/teams/{uuid}` | `teams.manage` + CSRF | Hard delete only if unused; otherwise archives team to preserve history. |
| `POST` | `/api/v1/teams/{uuid}/squad` | `teams.manage` + CSRF | Add player to club/tournament squad. |
| `POST` | `/api/v1/teams/{uuid}/leadership` | `teams.manage` + CSRF | Atomically assign Captain or Vice Captain. |
| `GET` | `/api/v1/players` | `tournaments.view` | Paginated, searchable player registry (`search`, `role`, `status`, `page`, `per_page`). |
| `POST` | `/api/v1/players` | `teams.manage` + CSRF | Create player (prevents duplicates by phone or name+city). |
| `GET` | `/api/v1/players/{uuid}` | `tournaments.view` | Player profile, live aggregated career statistics, and team history. |
| `PUT` | `/api/v1/players/{uuid}` | `teams.manage` + CSRF | Update player profile. |

## Phase 7: Venues, Matches & Fixtures API

| Method | Endpoint | Permission | Purpose |
|---|---|---|---|
| `GET` | `/api/v1/venues` | `tournaments.view` | Paginated, searchable venue list. |
| `POST` | `/api/v1/venues` | `tournaments.manage` + CSRF | Create cricket venue in active org. |
| `PUT` | `/api/v1/venues/{uuid}` | `tournaments.manage` + CSRF | Update venue metadata. |
| `DELETE` | `/api/v1/venues/{uuid}` | `tournaments.manage` + CSRF | Delete unused venue or archive if referenced by matches. |
| `GET` | `/api/v1/fixtures/calendar` | `tournaments.view` | Monthly scheduled matches in UTC (`month=YYYY-MM`). |
| `POST` | `/api/v1/fixtures/generate` | `matches.manage` + CSRF | Safely generate League (single/double RR) or Knockout fixtures with BYEs and duplicate prevention. |
| `GET` | `/api/v1/matches` | `tournaments.view` | Paginated, filterable match list (`tournament_uuid`, `status`, `search`). |
| `POST` | `/api/v1/matches` | `matches.manage` + CSRF | Create match (validates tournament team membership, distinct sides, org venue). |
| `GET` | `/api/v1/matches/{uuid}` | `tournaments.view` | Match detail with officials, Playing XI/subs, and innings setup. |
| `PUT` | `/api/v1/matches/{uuid}` | `matches.manage` + CSRF | Update match schedule, overs, stage, group, or venue. |
| `POST` | `/api/v1/matches/{uuid}/status` | `matches.manage` + CSRF | Update match status (`scheduled`, `toss`, `live`, `innings_break`, `completed`, `abandoned`, `postponed`). |
| `POST` | `/api/v1/matches/{uuid}/toss` | `matches.manage` + CSRF | Save toss winner, decision, batting-first team, and sync pending innings. |
| `POST` | `/api/v1/matches/{uuid}/officials` | `matches.manage` + CSRF | Assign scorer, assistant scorer, umpire, referee, or match manager. |
| `POST` | `/api/v1/matches/{uuid}/playing-xi` | `matches.manage` + CSRF | Save Playing XI (max 11), substitutes, C, VC, and WK for a match side. |

## Phase 8: Live Cricket Scoring Engine API

> **Concurrency & Integrity:** All scoring mutations execute inside MySQL transactions with `FOR UPDATE` row locking on `innings_state`, exclusive `controller_user_id` verification, optimistic `expected_state_version` checking (`409 Conflict` on mismatch), and per-organization `idempotency_key` replay protection. Assistant scorers (`scoring.assist` only) have read-only access and cannot mutate scores or take over control.

| Method | Endpoint | Permission | Purpose |
|---|---|---|---|
| `GET` | `/api/v1/scoring/{uuid}` | `scoring.assist` | Read complete live match state, reconstructed batting/bowling/fielding scorecards, fall of wickets, recent balls, and revision log (`?innings=...`). |
| `POST` | `/api/v1/scoring/{uuid}/start-innings` | `scoring.live` + CSRF | Start a pending innings (acquires controller lock, sets match `live` or `super_over`, creates `innings_state`). |
| `POST` | `/api/v1/scoring/{uuid}/take-over` | `scoring.correct` + CSRF | Explicitly transfer exclusive controller lock (`innings_uuid` in body) to the authenticated primary scorer/admin (audited). |
| `POST` | `/api/v1/scoring/{uuid}/ball` | `scoring.live` + CSRF | Record ball-by-ball delivery (`innings_uuid`, `idempotency_key`, optional `expected_state_version`, extras, optional `wicket` with all 12 dismissal types). |
| `POST` | `/api/v1/scoring/{uuid}/undo` | `scoring.correct` + CSRF | Non-destructively undo last active delivery (`innings_uuid` in body; `is_reversed = 1`, `scoring_revisions` `undo`, rebuilds state & stats). |
| `POST` | `/api/v1/scoring/{uuid}/correct` | `scoring.correct` + CSRF | Non-destructively replace a previous ball's runs/extras (`innings_uuid`, `event_uuid` in body; `is_reversed = 1`, links `reversed_by_event_id`, logs `edit`). |
| `POST` | `/api/v1/scoring/{uuid}/players` | `scoring.live` + CSRF | Manually update striker, non-striker, or bowler (enforces consecutive-over bowler rule). |
| `POST` | `/api/v1/scoring/{uuid}/end-innings` | `scoring.live` + CSRF | Manually end the active innings and set next innings target or compute match result. |
| `POST` | `/api/v1/scoring/{uuid}/super-over` | `scoring.live` + CSRF | Initialize Super Over innings pair (`max_legal_balls = balls_per_over`, `wickets_cap = 2`) for tied matches. |

## Phase 9: Scorecards, Points Table, NRR, Leaderboards & Awards API

| Method | Endpoint | Permission | Purpose |
|---|---|---|---|
| `GET` | `/api/v1/matches/{uuid}/scorecard` | `tournaments.view` | Verified ball-by-ball match scorecard (batting, bowling, extras, DNB, Fall of Wickets, Partnerships, Over-by-Over Summary, Result, Awards). |
| `GET` | `/api/v1/tournaments/{uuid}/points-table` | `tournaments.view` | Grouped tournament standings & NRR calculated using tournament playing conditions and integer legal balls. |
| `GET` | `/api/v1/tournaments/{uuid}/statistics` | `tournaments.view` | Aggregated player stats, team stats, and all 10 tournament leaderboards. |
| `GET` | `/api/v1/tournaments/{uuid}/leaderboards` | `tournaments.view` | All 10 leaderboards (`most_runs`, `most_wickets`, `highest_score`, `best_average`, `best_strike_rate`, `best_bowling_figures`, `best_economy`, `most_fours`, `most_sixes`, `most_catches`). |
| `POST` | `/api/v1/tournaments/{uuid}/recalculate` | `tournaments.manage` + CSRF | Administrative reproducible recalculation rebuilding `player_match_statistics` & `points_table` from `ball_events`. |
| `GET` | `/api/v1/tournaments/{uuid}/awards` | `tournaments.view` | Assigned awards plus auto-suggested winners from verified stats. |
| `POST` | `/api/v1/tournaments/{uuid}/awards` | `tournaments.manage` + CSRF | Create match or tournament award (tenant-verified player/team/match). |
| `DELETE` | `/api/v1/tournaments/{uuid}/awards/{awardUuid}` | `tournaments.manage` + CSRF | Remove award strictly scoped to active organization. |

## Phase 10 — Public Cricket Website Read-Only API v1
Read-only endpoints exposing **only** public tournaments and public matches from active organizations. Zero private organizer data, PII, or scoring mutation endpoints are exposed.

| Method | Endpoint | Auth / Limits | Description |
|---|---|---|---|
| `GET` | `/api/v1/public/live` | Public (`60/60s` rate limit, `max-age=5`) | Live public matches feed (supports `?q=` search). |
| `GET` | `/api/v1/public/match/{uuid}` | Public (`90/60s` rate limit, `max-age=3–15`) | Live Match Center snapshot (score, overs, CRR, RRR, target, batters, bowler, partnership, last 6 balls, commentary, `poll_interval_ms`; `?compact=0` includes full scorecard). |

## Phase 11 — PWA Offline Scoring Sync & Web Push API v1

> **Offline & Push Security:** Private `/api/*` responses are never cached by the Service Worker. IndexedDB stores only queued delivery fields and unique `event_uuid` keys — zero passwords, cookies, or CSRF tokens. Conflicts (`409`) halt batch synchronization immediately without silently merging two independent scorers' events.

| Method | Endpoint | Middleware & Permission | Purpose |
|---|---|---|---|
| `POST` | `/api/v1/scoring/{uuid}/sync` | Auth + `TenantMiddleware` + `scoring.live` + CSRF | Deterministically sorts offline-queued events by `client_seq` (`created_at_ms`, `event_uuid` tie-break), applies up to 100 events sequentially via `ScoringEngine::recordBall()`, skips duplicates via `idempotency_key`, and halts immediately on HTTP `409` (`controller_user_id` or `state_version` mismatch) or `422`. |
| `GET` | `/api/v1/push/status` | Auth | Returns caller's active push device count, `vapid_configured` flag, and optional public `VAPID_PUBLIC_KEY`. |
| `POST` | `/api/v1/push/subscribe` | Auth + CSRF | Validates HTTPS endpoint (`localhost` allowed in dev), `p256dh`, and `auth` keys; upserts SHA-256 `endpoint_hash` into `push_subscriptions` (Migration `002`). |
| `POST` | `/api/v1/push/unsubscribe` | Auth + CSRF | Deactivates the caller's own push subscription endpoint. |

