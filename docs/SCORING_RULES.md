# Cricket Scoring Engine Architecture & Test Specification (Phase 8)

**Project:** Cricket Tournament Management Platform — HK COMPUTERS – RUNIJA  
**Status:** Phase 8 Architecture & Test Matrix — Implemented via `App\Services\Scoring\*` + `App\Services\ScoringEngine`

---

## 1. Architectural Separation of Concerns

All cricket scoring rules live in a dedicated, pure-PHP domain pipeline under `app/Services/Scoring/` orchestrated transactionally by `app/Services/ScoringEngine.php`:

| Component | Responsibility | DB Access |
|---|---|---|
| `Scoring\DeliveryValidator` | Validates delivery inputs, extra type, runs bounds, striker/non-striker/bowler distinctness, free-hit legality, and dismissal combinations. | None (Pure) |
| `Scoring\RunAndExtraCalculator` | Computes `is_legal_delivery`, `runs_batter`, `runs_extra`, `runs_penalty`, `total_runs`, `is_boundary_four`, `is_boundary_six`, `extra_buckets`, and `free_hit_next` according to tournament rules (`wide_runs`, `no_ball_runs`, `free_hit_on_no_ball`). | None (Pure) |
| `Scoring\WicketValidator` | Validates all 12 dismissal types (incl. `bowled`, `caught`, `caught_and_bowled`, `lbw`, `stumped`, `run_out`, `hit_wicket`, `retired_hurt`, `retired_out`, `obstructing_field`, `hit_ball_twice`, `timed_out`), enforces bowler-credit rules, Free Hit wicket exclusions, and `counts_as_team_wicket` (NOTE: `retired_hurt` does NOT increment team wickets!). | None (Pure) |
| `Scoring\StrikeAndOverCalculator` | Computes `legal_ball_number`, `over_number`, `ball_in_over`, odd/even run strike swap, run-out crossing handling, over-completion switch, and `formatOvers(int $legalBalls, int $ballsPerOver)`. | None (Pure) |
| `Scoring\ScorecardRebuilder` | Pure deterministic event-sourcing projector: replays non-reversed `ball_events` + `ball_dismissals` in ascending `event_seq` order to reconstruct `innings_state`, batting scorecard, bowling scorecard, fielding stats, fall of wickets, recent balls, run rate, and required run rate. | None (Pure) |
| `Scoring\MatchResultCalculator` | Determines innings completion (all-out `10` or `max_wickets`, max legal balls reached, target chased) and computes exact match outcome (`runs`, `wickets`, `tied`, `super_over` trigger). | None (Pure) |
| `App\Repositories\ScoringRepository` | Tenant-scoped PDO data access, `FOR UPDATE` row locking on `innings_state`, idempotency lookup, event insertion, revision persistence, `player_match_statistics` upsert, and transactional `match_event_outbox` append. | MySQL PDO |
| `App\Services\ScoringEngine` | Transaction coordinator enforcing `Auth` + `Tenant` + RBAC + exclusive controller lock + `state_version` optimistic lock + idempotency + rollback on failure. | Delegates |

---

## 2. Core Cricket Rules & Edge-Case Matrix

1. **Integer Legal Balls Only:**
   - Stored strictly as `INT UNSIGNED` (`legal_balls`, `legal_ball_number`, `max_legal_balls`).
   - Display formatting only: `intdiv($legalBalls, $bpo) . '.' . ($legalBalls % $bpo)`.
   - Zero floating-point overs anywhere in storage or NRR math.
2. **Deliveries & Extras:**
   - **Normal (`none`):** Legal delivery (`+1`). Batter runs (`0, 1, 2, 3, 4, 6` or custom ran runs). Counts toward batter balls faced & bowler runs conceded.
   - **Wide (`wide`):** Illegal delivery (`+0` legal balls). Adds `tournament.wide_runs` (default `1`) + any additional runs ran (`runs_extra = wide_runs + extra_ran`). Does NOT credit batter runs, does NOT count as batter ball faced, DOES charge bowler runs conceded. Strike rotates on **odd additional runs ran** (not the 1-run wide penalty itself!).
   - **No Ball (`no_ball`):** Illegal delivery (`+0` legal balls). Adds `tournament.no_ball_runs` (default `1`) to `runs_extra`. If batter hits the ball off the bat (`runs_batter > 0`), those credit to the batter (and boundaries `4`/`6` count!). If byes/leg-byes ran off a no-ball, pass them via `extra_runs_additional`. Counts as batter ball faced, DOES charge bowler `no_ball_runs + runs_batter`. Triggers **Free Hit** (`free_hit_pending = 1`) if `tournament.free_hit_on_no_ball === 1`.
   - **Bye (`bye`):** Legal delivery (`+1`). All runs go to `runs_extra` (bucket `byes`). Counts as batter ball faced (`0` batter runs), does NOT charge bowler runs conceded.
   - **Leg Bye (`leg_bye`):** Legal delivery (`+1`). All runs go to `runs_extra` (bucket `leg_byes`). Counts as batter ball faced (`0` batter runs), does NOT charge bowler runs conceded.
   - **Penalty (`penalty`):** Illegal/administrative event (`+0` legal balls). Adds `runs_penalty` (typically `5`). Does NOT rotate strike, does NOT count as ball faced, does NOT charge bowler runs conceded.
3. **Free Hit Rules:**
   - Tracked explicitly on `innings_state.free_hit_pending` and `ball_events.is_free_hit`.
   - A **No Ball** sets `free_hit_pending = 1`.
   - A **Wide** or another **No Ball** while `free_hit_pending === 1` keeps `free_hit_pending = 1` (Free Hit carries over to the next legal delivery!).
   - A legal delivery clears `free_hit_pending = 0`.
   - On a Free Hit, bowler-credited dismissals (`bowled`, `caught`, `caught_and_bowled`, `lbw`, `stumped`, `hit_wicket`) are **rejected**! Only `run_out`, `retired_hurt`, `retired_out`, `obstructing_field`, `hit_ball_twice` are permitted.
4. **Wickets & Bowler Credit Rules:**
   - **Bowler-credited (and counts as team wicket):** `bowled`, `caught`, `caught_and_bowled`, `lbw`, `stumped`, `hit_wicket`.
   - **NOT bowler-credited, counts as team wicket:** `run_out`, `retired_out`, `obstructing_field`, `hit_ball_twice`, `timed_out`.
   - **NOT bowler-credited, NOT team wicket:** `retired_hurt` (batter leaves injured; can return later!).
   - **Wide + Stumped / Hit Wicket / Run Out:** Allowed on a Wide!
   - **No Ball + Run Out / Obstructing Field / Hit Ball Twice:** Allowed on a No Ball; `bowled`, `caught`, `lbw`, `stumped`, `hit_wicket` are rejected on a No Ball!
   - **Out-Batter Selection:** For `run_out`, either `striker` or `non_striker` may be dismissed; for `retired_hurt`/`retired_out`, either batter may be dismissed; for all other dismissals, only `striker` may be dismissed.
5. **Strike Rotation & Over Completion:**
   - Swap ends if runs crossed (completed runs: `runs_batter + runs_ran_extra`) is **odd** (never swap on penalty runs).
   - At over completion (`is_legal_delivery && legal_balls > 0 && legal_balls % balls_per_over === 0`), swap ends **again** (so if 1 run on ball 6: odd swap + end-of-over swap => same batter faces next over!).
   - Consecutive-over bowler check: the same bowler may **not** bowl two consecutive overs (`previous_over_bowler_id === new_bowler_id` rejected when switching overs).
6. **Innings End, Second Innings & Super Over:**
   - First innings ends when `wickets_lost >= max_wickets` (default `10`, or `2` in Super Over!) OR `legal_balls >= max_legal_balls` OR manual `endInnings()`.
   - Second innings starts with `target_runs = first_innings_runs + 1`.
   - Second innings ends immediately when `total_runs >= target_runs` (chasing team wins by remaining wickets), OR all out, OR legal balls exhausted.
   - If tied after 2nd innings: match status becomes `tied`, and if `tournament.super_over_enabled === 1`, scorer can start a Super Over (`innings_number = 3` and `4`, `is_super_over = 1`, `max_legal_balls = balls_per_over`, `max_wickets = 2`).
7. **Undo, Correction & Audit History (Non-Destructive):**
   - **Never `DELETE` `ball_events`.**
   - **Undo Last Ball:** Marks the latest active `ball_events` row `is_reversed = 1`, writes a `scoring_revisions` row (`revision_type = 'undo'`) with `previous_snapshot_json` and `new_snapshot_json`, replays all remaining non-reversed events from `ScorecardRebuilder`, updates `innings_state` + `player_match_statistics`, increments `state_version`, appends `match_event_outbox`, and logs `audit_logs`.
   - **Correct Previous Ball:** Reverses the target active event (`is_reversed = 1`), inserts a replacement event linked via `reversed_by_event_id` and `scoring_revisions.replacement_ball_event_id` (`revision_type = 'edit'`), replays the entire innings cleanly from event #1 so every batter/bowler/over/free-hit state stays 100% consistent!
   - **Restore Previous State:** Allows restoring a reversed event (`is_reversed = 0`) with a `scoring_revisions` entry (`revision_type = 'rebuild'`).
8. **Transaction Safety, Idempotency & Exclusive Controller Lock:**
   - Every mutation runs inside `PDO::beginTransaction()` with `SELECT ... FROM innings_state ... FOR UPDATE`.
   - Unique `idempotency_key` per organization: re-submitting the same key returns the existing outcome cleanly without double-counting (`idempotent_replay: true`).
   - Optimistic concurrency: client sends `expected_state_version`; mismatch returns `409 Conflict` with latest snapshot.
   - Exclusive lock (`innings_state.controller_user_id`): only the active lock holder can score; `scoring.correct` / `org_owner` / `org_admin` can explicitly take over control (audited). `assistant_scorer` (`scoring.assist` only) cannot undo, correct, or hijack control.

---

## 3. Comprehensive Automated Test Cases

### Unit Tests (`tests/Unit/ScoringEngineTest.php`)
1. Normal dot ball, 1, 2, 3, 4 (`is_boundary_four`), 6 (`is_boundary_six`).
2. Wide (base wide run + extra runs ran + odd/even strike rotation + legal balls unchanged).
3. No Ball (base NB + batter hit 4 off NB + boundary flag + Free Hit armed).
4. Free Hit carryover on subsequent Wide / No Ball; cleared on legal delivery.
5. Free Hit rejects `bowled`/`caught`/`lbw`/`stumped`/`hit_wicket`, allows `run_out`.
6. No Ball rejects `bowled`/`caught`/`lbw`/`stumped`/`hit_wicket`, allows `run_out` and `obstructing_field`.
7. Bye & Leg Bye (legal ball +1, batter runs = 0, bowler runs conceded = 0, extras bucket correct).
8. Penalty runs (5 runs, legal balls unchanged, strike unchanged, bowler conceded unchanged).
9. Bowler-credited vs non-bowler-credited dismissals (all 12 types verified).
10. `retired_hurt` does NOT increment team wickets; `retired_out` DOES increment team wickets.
11. Unusual dismissals: Wide + Stumped, Wide + Run Out (non-striker), No Ball + Run Out, Caught & Bowled, Hit Ball Twice, Obstructing Field, Timed Out.
12. Strike rotation on odd/even runs, ball 6 odd run (double swap = keeps strike), ball 6 dot (single swap = rotates).
13. Over completion strictly based on integer legal balls (`formatOvers(5,6) === '0.5'`, `formatOvers(6,6) === '1.0'`, `formatOvers(11,6) === '1.5'`).
14. Full scorecard reconstruction from `ball_events` array (`ScorecardRebuilder::rebuild()`).
15. Undo/reversal exclusion during reconstruction matches exact prior state.
16. Match result calculation: win by runs, win by wickets, tie, Super Over (max 2 wickets, 6 legal balls).
17. Validation rejects striker === non-striker, negative runs, invalid dismissal, duplicate consecutive-over bowler.

### Live MySQL Integration Tests (`tests/Integration/scoring_engine_test.php`)
1. Start innings (locks controller, sets match `live`, creates `innings_state`).
2. Record sequence of dots, runs, wide, no-ball + free hit, bye, leg-bye, penalty, caught wicket, run-out.
3. Duplicate `idempotency_key` replay returns cached event with zero double-counting.
4. Stale `expected_state_version` rejected with `409 Conflict`.
5. Second concurrent scorer blocked from submitting while another user holds controller lock; takeover works only for authorized role.
6. Undo Last Ball marks `is_reversed = 1`, logs `scoring_revisions`, rebuilds `innings_state` & `player_match_statistics` identically.
7. Correct Previous Ball links replacement event and reconstructs exact scorecard from `ball_events`.
8. Cross-tenant isolation: Org B user cannot read/score/undo Org A innings (`404`).
9. Complete 1st innings -> Start 2nd innings (target = runs + 1) -> Chase target -> Match automatically marked `completed` with accurate `result_summary`.
