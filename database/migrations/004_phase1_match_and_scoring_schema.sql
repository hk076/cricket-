-- =============================================================================
-- Migration: 004_phase1_match_and_scoring_schema.sql
-- Project:   Cricket Tournament Management Platform (HK COMPUTERS – RUNIJA)
-- Purpose:   Normalized multi-tenant match, innings, source-of-truth
--            ball_events, ball_dismissals, innings_state, scoring_revisions,
--            points_table, player_match_statistics, tournament_awards,
--            streaming_links, and match_event_outbox tables.
-- Integrity: Matches can only pair teams entered in the SAME tournament and
--            SAME organization via composite FKs to tournament_teams.
--            Legal ball counts are stored strictly as INT UNSIGNED integers.
-- Engine:    MySQL 8.0+ / MariaDB 10.6+ (InnoDB, utf8mb4)
-- =============================================================================

-- 17. Matches
CREATE TABLE IF NOT EXISTS matches (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    uuid CHAR(36) NOT NULL,
    organization_id BIGINT UNSIGNED NOT NULL,
    tournament_id BIGINT UNSIGNED NOT NULL,
    stage_id BIGINT UNSIGNED NULL,
    group_id BIGINT UNSIGNED NULL,
    venue_id BIGINT UNSIGNED NULL,
    match_number INT UNSIGNED NULL,
    title VARCHAR(180) NULL,
    team_a_id BIGINT UNSIGNED NOT NULL,
    team_b_id BIGINT UNSIGNED NOT NULL,
    scheduled_at_utc DATETIME NULL,
    overs_per_innings INT UNSIGNED NOT NULL DEFAULT 20,
    balls_per_over TINYINT UNSIGNED NOT NULL DEFAULT 6,
    max_legal_balls_per_innings INT UNSIGNED NOT NULL DEFAULT 120,
    toss_winner_team_id BIGINT UNSIGNED NULL,
    toss_decision ENUM('bat', 'bowl') NULL,
    status ENUM('scheduled', 'toss', 'live', 'innings_break', 'super_over', 'completed', 'tied', 'no_result', 'abandoned', 'postponed') NOT NULL DEFAULT 'scheduled',
    winner_team_id BIGINT UNSIGNED NULL,
    win_margin_runs SMALLINT UNSIGNED NULL,
    win_margin_wickets TINYINT UNSIGNED NULL,
    result_summary VARCHAR(255) NULL,
    visibility ENUM('public', 'unlisted', 'private') NOT NULL DEFAULT 'public',
    started_at_utc DATETIME NULL,
    completed_at_utc DATETIME NULL,
    created_by_user_id BIGINT UNSIGNED NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_matches_uuid (uuid),
    UNIQUE KEY uq_matches_org_id (organization_id, id),
    UNIQUE KEY uq_matches_org_tourn_id (organization_id, tournament_id, id),
    KEY idx_matches_org_tourn_status (organization_id, tournament_id, status),
    KEY idx_matches_live_feed (status, scheduled_at_utc),
    CONSTRAINT fk_matches_tourn
        FOREIGN KEY (organization_id, tournament_id) REFERENCES tournaments (organization_id, id) ON DELETE RESTRICT,
    CONSTRAINT fk_matches_stage
        FOREIGN KEY (organization_id, tournament_id, stage_id) REFERENCES tournament_stages (organization_id, tournament_id, id) ON DELETE RESTRICT,
    CONSTRAINT fk_matches_group
        FOREIGN KEY (organization_id, tournament_id, group_id) REFERENCES tournament_groups (organization_id, tournament_id, id) ON DELETE RESTRICT,
    CONSTRAINT fk_matches_venue
        FOREIGN KEY (organization_id, venue_id) REFERENCES venues (organization_id, id) ON DELETE RESTRICT,
    -- Prevents assigning teams from other orgs or unrelated tournaments
    CONSTRAINT fk_matches_team_a
        FOREIGN KEY (organization_id, tournament_id, team_a_id) REFERENCES tournament_teams (organization_id, tournament_id, team_id) ON DELETE RESTRICT,
    CONSTRAINT fk_matches_team_b
        FOREIGN KEY (organization_id, tournament_id, team_b_id) REFERENCES tournament_teams (organization_id, tournament_id, team_id) ON DELETE RESTRICT,
    CONSTRAINT fk_matches_toss_winner
        FOREIGN KEY (organization_id, tournament_id, toss_winner_team_id) REFERENCES tournament_teams (organization_id, tournament_id, team_id) ON DELETE RESTRICT,
    CONSTRAINT fk_matches_winner
        FOREIGN KEY (organization_id, tournament_id, winner_team_id) REFERENCES tournament_teams (organization_id, tournament_id, team_id) ON DELETE RESTRICT,
    CONSTRAINT fk_matches_creator
        FOREIGN KEY (created_by_user_id) REFERENCES users (id) ON DELETE SET NULL,
    CONSTRAINT chk_matches_distinct_teams CHECK (team_a_id <> team_b_id),
    CONSTRAINT chk_matches_max_balls CHECK (max_legal_balls_per_innings >= 1)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 18. Match Players (Playing XI & match-day bench/substitutes)
CREATE TABLE IF NOT EXISTS match_players (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    uuid CHAR(36) NOT NULL,
    organization_id BIGINT UNSIGNED NOT NULL,
    tournament_id BIGINT UNSIGNED NOT NULL,
    match_id BIGINT UNSIGNED NOT NULL,
    team_id BIGINT UNSIGNED NOT NULL,
    player_id BIGINT UNSIGNED NOT NULL,
    batting_order TINYINT UNSIGNED NULL,
    is_playing_xi TINYINT(1) NOT NULL DEFAULT 1,
    is_captain TINYINT(1) NOT NULL DEFAULT 0,
    is_vice_captain TINYINT(1) NOT NULL DEFAULT 0,
    is_wicket_keeper TINYINT(1) NOT NULL DEFAULT 0,
    is_substitute TINYINT(1) NOT NULL DEFAULT 0,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_match_players_uuid (uuid),
    UNIQUE KEY uq_match_players_unique (organization_id, match_id, team_id, player_id),
    KEY idx_match_players_match_team (organization_id, match_id, team_id, is_playing_xi),
    CONSTRAINT fk_match_players_match
        FOREIGN KEY (organization_id, tournament_id, match_id) REFERENCES matches (organization_id, tournament_id, id) ON DELETE RESTRICT,
    CONSTRAINT fk_match_players_tourn_team
        FOREIGN KEY (organization_id, tournament_id, team_id) REFERENCES tournament_teams (organization_id, tournament_id, team_id) ON DELETE RESTRICT,
    CONSTRAINT fk_match_players_player
        FOREIGN KEY (organization_id, player_id) REFERENCES players (organization_id, id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 19. Match Officials (umpires, referee, assigned scorers)
CREATE TABLE IF NOT EXISTS match_officials (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    uuid CHAR(36) NOT NULL,
    organization_id BIGINT UNSIGNED NOT NULL,
    match_id BIGINT UNSIGNED NOT NULL,
    user_id BIGINT UNSIGNED NULL,
    official_role ENUM('on_field_umpire_1', 'on_field_umpire_2', 'third_umpire', 'match_referee', 'primary_scorer', 'assistant_scorer', 'commentator') NOT NULL,
    official_name VARCHAR(150) NOT NULL,
    phone VARCHAR(30) NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_match_officials_uuid (uuid),
    KEY idx_match_officials_match (organization_id, match_id, official_role),
    KEY idx_match_officials_user (user_id),
    CONSTRAINT fk_match_officials_match
        FOREIGN KEY (organization_id, match_id) REFERENCES matches (organization_id, id) ON DELETE RESTRICT,
    CONSTRAINT fk_match_officials_user
        FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 20. Match Innings
CREATE TABLE IF NOT EXISTS match_innings (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    uuid CHAR(36) NOT NULL,
    organization_id BIGINT UNSIGNED NOT NULL,
    tournament_id BIGINT UNSIGNED NOT NULL,
    match_id BIGINT UNSIGNED NOT NULL,
    innings_number TINYINT UNSIGNED NOT NULL,
    is_super_over TINYINT(1) NOT NULL DEFAULT 0,
    batting_team_id BIGINT UNSIGNED NOT NULL,
    bowling_team_id BIGINT UNSIGNED NOT NULL,
    max_legal_balls INT UNSIGNED NOT NULL DEFAULT 120,
    target_runs INT UNSIGNED NULL,
    status ENUM('pending', 'in_progress', 'completed', 'declared', 'abandoned') NOT NULL DEFAULT 'pending',
    started_at_utc DATETIME NULL,
    completed_at_utc DATETIME NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_match_innings_uuid (uuid),
    UNIQUE KEY uq_match_innings_org_id (organization_id, id),
    UNIQUE KEY uq_match_innings_org_match_id (organization_id, match_id, id),
    UNIQUE KEY uq_match_innings_match_num (organization_id, match_id, innings_number),
    CONSTRAINT fk_match_innings_match
        FOREIGN KEY (organization_id, tournament_id, match_id) REFERENCES matches (organization_id, tournament_id, id) ON DELETE RESTRICT,
    CONSTRAINT fk_match_innings_batting_team
        FOREIGN KEY (organization_id, tournament_id, batting_team_id) REFERENCES tournament_teams (organization_id, tournament_id, team_id) ON DELETE RESTRICT,
    CONSTRAINT fk_match_innings_bowling_team
        FOREIGN KEY (organization_id, tournament_id, bowling_team_id) REFERENCES tournament_teams (organization_id, tournament_id, team_id) ON DELETE RESTRICT,
    CONSTRAINT chk_innings_distinct_teams CHECK (batting_team_id <> bowling_team_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 21. Ball Events (SOURCE OF TRUTH for all scoring, scorecards, NRR & stats)
CREATE TABLE IF NOT EXISTS ball_events (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    uuid CHAR(36) NOT NULL,
    organization_id BIGINT UNSIGNED NOT NULL,
    match_id BIGINT UNSIGNED NOT NULL,
    innings_id BIGINT UNSIGNED NOT NULL,
    event_seq INT UNSIGNED NOT NULL,
    idempotency_key VARCHAR(128) NOT NULL,
    -- Integer legal ball counts only (never decimal overs)
    legal_ball_number INT UNSIGNED NOT NULL DEFAULT 0,
    over_number INT UNSIGNED NOT NULL DEFAULT 0,
    ball_in_over TINYINT UNSIGNED NOT NULL DEFAULT 0,
    striker_player_id BIGINT UNSIGNED NOT NULL,
    non_striker_player_id BIGINT UNSIGNED NOT NULL,
    bowler_player_id BIGINT UNSIGNED NOT NULL,
    is_legal_delivery TINYINT(1) NOT NULL DEFAULT 1,
    is_free_hit TINYINT(1) NOT NULL DEFAULT 0,
    runs_batter SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    runs_extra SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    runs_penalty SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    total_runs SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    extra_type ENUM('none', 'wide', 'no_ball', 'bye', 'leg_bye', 'penalty') NOT NULL DEFAULT 'none',
    is_boundary_four TINYINT(1) NOT NULL DEFAULT 0,
    is_boundary_six TINYINT(1) NOT NULL DEFAULT 0,
    commentary_text VARCHAR(255) NULL,
    is_reversed TINYINT(1) NOT NULL DEFAULT 0,
    reversed_by_event_id BIGINT UNSIGNED NULL,
    recorded_by_user_id BIGINT UNSIGNED NOT NULL,
    recorded_at_utc DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_ball_events_uuid (uuid),
    UNIQUE KEY uq_ball_events_idempotency (organization_id, idempotency_key),
    UNIQUE KEY uq_ball_events_seq (organization_id, innings_id, event_seq),
    UNIQUE KEY uq_ball_events_composite_id (organization_id, match_id, innings_id, id),
    KEY idx_ball_events_innings_active (organization_id, innings_id, is_reversed, event_seq),
    KEY idx_ball_events_bowler (organization_id, bowler_player_id),
    KEY idx_ball_events_striker (organization_id, striker_player_id),
    CONSTRAINT fk_ball_events_innings
        FOREIGN KEY (organization_id, match_id, innings_id) REFERENCES match_innings (organization_id, match_id, id) ON DELETE RESTRICT,
    CONSTRAINT fk_ball_events_striker
        FOREIGN KEY (organization_id, striker_player_id) REFERENCES players (organization_id, id) ON DELETE RESTRICT,
    CONSTRAINT fk_ball_events_non_striker
        FOREIGN KEY (organization_id, non_striker_player_id) REFERENCES players (organization_id, id) ON DELETE RESTRICT,
    CONSTRAINT fk_ball_events_bowler
        FOREIGN KEY (organization_id, bowler_player_id) REFERENCES players (organization_id, id) ON DELETE RESTRICT,
    CONSTRAINT fk_ball_events_reversed_by
        FOREIGN KEY (reversed_by_event_id) REFERENCES ball_events (id) ON DELETE RESTRICT,
    CONSTRAINT fk_ball_events_recorder
        FOREIGN KEY (recorded_by_user_id) REFERENCES users (id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 22. Ball Dismissals (normalized wicket records linked to ball_events)
CREATE TABLE IF NOT EXISTS ball_dismissals (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    uuid CHAR(36) NOT NULL,
    organization_id BIGINT UNSIGNED NOT NULL,
    match_id BIGINT UNSIGNED NOT NULL,
    innings_id BIGINT UNSIGNED NOT NULL,
    ball_event_id BIGINT UNSIGNED NOT NULL,
    dismissed_player_id BIGINT UNSIGNED NOT NULL,
    dismissal_type ENUM(
        'bowled', 'caught', 'caught_and_bowled', 'lbw', 'run_out', 'stumped',
        'hit_wicket', 'retired_hurt', 'retired_out', 'obstructing_field',
        'hit_ball_twice', 'timed_out'
    ) NOT NULL,
    -- Never assume every dismissal is credited to the bowler
    bowler_credited TINYINT(1) NOT NULL DEFAULT 0,
    bowler_player_id BIGINT UNSIGNED NULL,
    fielder_player_id BIGINT UNSIGNED NULL,
    assistant_fielder_player_id BIGINT UNSIGNED NULL,
    notes VARCHAR(255) NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_ball_dismissals_uuid (uuid),
    UNIQUE KEY uq_ball_dismissals_event_player (organization_id, ball_event_id, dismissed_player_id),
    KEY idx_ball_dismissals_innings (organization_id, innings_id),
    KEY idx_ball_dismissals_player (organization_id, dismissed_player_id),
    CONSTRAINT fk_ball_dismissals_event
        FOREIGN KEY (organization_id, match_id, innings_id, ball_event_id) REFERENCES ball_events (organization_id, match_id, innings_id, id) ON DELETE RESTRICT,
    CONSTRAINT fk_ball_dismissals_player
        FOREIGN KEY (organization_id, dismissed_player_id) REFERENCES players (organization_id, id) ON DELETE RESTRICT,
    CONSTRAINT fk_ball_dismissals_bowler
        FOREIGN KEY (organization_id, bowler_player_id) REFERENCES players (organization_id, id) ON DELETE RESTRICT,
    CONSTRAINT fk_ball_dismissals_fielder
        FOREIGN KEY (organization_id, fielder_player_id) REFERENCES players (organization_id, id) ON DELETE RESTRICT,
    CONSTRAINT fk_ball_dismissals_assistant
        FOREIGN KEY (organization_id, assistant_fielder_player_id) REFERENCES players (organization_id, id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 23. Innings State (rebuildable live summary + optimistic concurrency lock)
CREATE TABLE IF NOT EXISTS innings_state (
    innings_id BIGINT UNSIGNED NOT NULL,
    organization_id BIGINT UNSIGNED NOT NULL,
    match_id BIGINT UNSIGNED NOT NULL,
    state_version INT UNSIGNED NOT NULL DEFAULT 0,
    last_event_seq INT UNSIGNED NOT NULL DEFAULT 0,
    total_runs INT UNSIGNED NOT NULL DEFAULT 0,
    wickets_lost TINYINT UNSIGNED NOT NULL DEFAULT 0,
    legal_balls INT UNSIGNED NOT NULL DEFAULT 0,
    extras_total INT UNSIGNED NOT NULL DEFAULT 0,
    wides INT UNSIGNED NOT NULL DEFAULT 0,
    no_balls INT UNSIGNED NOT NULL DEFAULT 0,
    byes INT UNSIGNED NOT NULL DEFAULT 0,
    leg_byes INT UNSIGNED NOT NULL DEFAULT 0,
    penalties INT UNSIGNED NOT NULL DEFAULT 0,
    fours INT UNSIGNED NOT NULL DEFAULT 0,
    sixes INT UNSIGNED NOT NULL DEFAULT 0,
    striker_player_id BIGINT UNSIGNED NULL,
    non_striker_player_id BIGINT UNSIGNED NULL,
    current_bowler_player_id BIGINT UNSIGNED NULL,
    free_hit_pending TINYINT(1) NOT NULL DEFAULT 0,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (innings_id),
    KEY idx_innings_state_match (organization_id, match_id),
    CONSTRAINT fk_innings_state_innings
        FOREIGN KEY (organization_id, match_id, innings_id) REFERENCES match_innings (organization_id, match_id, id) ON DELETE RESTRICT,
    CONSTRAINT fk_innings_state_striker
        FOREIGN KEY (organization_id, striker_player_id) REFERENCES players (organization_id, id) ON DELETE RESTRICT,
    CONSTRAINT fk_innings_state_non_striker
        FOREIGN KEY (organization_id, non_striker_player_id) REFERENCES players (organization_id, id) ON DELETE RESTRICT,
    CONSTRAINT fk_innings_state_bowler
        FOREIGN KEY (organization_id, current_bowler_player_id) REFERENCES players (organization_id, id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 24. Scoring Revisions (complete reversible audit trail for score corrections)
CREATE TABLE IF NOT EXISTS scoring_revisions (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    uuid CHAR(36) NOT NULL,
    organization_id BIGINT UNSIGNED NOT NULL,
    match_id BIGINT UNSIGNED NOT NULL,
    innings_id BIGINT UNSIGNED NOT NULL,
    original_ball_event_id BIGINT UNSIGNED NOT NULL,
    replacement_ball_event_id BIGINT UNSIGNED NULL,
    revision_type ENUM('undo', 'edit', 'void', 'rebuild') NOT NULL,
    reason VARCHAR(255) NOT NULL,
    previous_snapshot_json JSON NULL,
    new_snapshot_json JSON NULL,
    revised_by_user_id BIGINT UNSIGNED NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_scoring_revisions_uuid (uuid),
    KEY idx_scoring_revisions_innings (organization_id, innings_id, created_at),
    CONSTRAINT fk_scoring_revisions_innings
        FOREIGN KEY (organization_id, match_id, innings_id) REFERENCES match_innings (organization_id, match_id, id) ON DELETE RESTRICT,
    CONSTRAINT fk_scoring_revisions_orig
        FOREIGN KEY (organization_id, match_id, innings_id, original_ball_event_id) REFERENCES ball_events (organization_id, match_id, innings_id, id) ON DELETE RESTRICT,
    CONSTRAINT fk_scoring_revisions_repl
        FOREIGN KEY (organization_id, match_id, innings_id, replacement_ball_event_id) REFERENCES ball_events (organization_id, match_id, innings_id, id) ON DELETE RESTRICT,
    CONSTRAINT fk_scoring_revisions_user
        FOREIGN KEY (revised_by_user_id) REFERENCES users (id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 25. Points Table (rebuildable standings; integer balls for exact NRR)
CREATE TABLE IF NOT EXISTS points_table (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    uuid CHAR(36) NOT NULL,
    organization_id BIGINT UNSIGNED NOT NULL,
    tournament_id BIGINT UNSIGNED NOT NULL,
    group_id BIGINT UNSIGNED NULL,
    group_scope_id BIGINT UNSIGNED GENERATED ALWAYS AS (COALESCE(group_id, 0)) STORED,
    team_id BIGINT UNSIGNED NOT NULL,
    played INT UNSIGNED NOT NULL DEFAULT 0,
    won INT UNSIGNED NOT NULL DEFAULT 0,
    lost INT UNSIGNED NOT NULL DEFAULT 0,
    tied INT UNSIGNED NOT NULL DEFAULT 0,
    no_result INT UNSIGNED NOT NULL DEFAULT 0,
    points DECIMAL(6,2) NOT NULL DEFAULT 0.00,
    runs_scored INT UNSIGNED NOT NULL DEFAULT 0,
    legal_balls_faced INT UNSIGNED NOT NULL DEFAULT 0,
    runs_conceded INT UNSIGNED NOT NULL DEFAULT 0,
    legal_balls_bowled INT UNSIGNED NOT NULL DEFAULT 0,
    nrr DECIMAL(7,3) NOT NULL DEFAULT 0.000,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_points_table_uuid (uuid),
    UNIQUE KEY uq_points_table_entry (organization_id, tournament_id, group_scope_id, team_id),
    KEY idx_points_table_rank (organization_id, tournament_id, group_id, points, nrr),
    CONSTRAINT fk_points_table_tourn_team
        FOREIGN KEY (organization_id, tournament_id, team_id) REFERENCES tournament_teams (organization_id, tournament_id, team_id) ON DELETE RESTRICT,
    CONSTRAINT fk_points_table_group
        FOREIGN KEY (organization_id, tournament_id, group_id) REFERENCES tournament_groups (organization_id, tournament_id, id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 26. Player Match Statistics (rebuildable batting, bowling & fielding stats)
CREATE TABLE IF NOT EXISTS player_match_statistics (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    uuid CHAR(36) NOT NULL,
    organization_id BIGINT UNSIGNED NOT NULL,
    tournament_id BIGINT UNSIGNED NOT NULL,
    match_id BIGINT UNSIGNED NOT NULL,
    innings_id BIGINT UNSIGNED NOT NULL,
    team_id BIGINT UNSIGNED NOT NULL,
    player_id BIGINT UNSIGNED NOT NULL,
    -- Batting
    batting_position TINYINT UNSIGNED NULL,
    runs_scored INT UNSIGNED NOT NULL DEFAULT 0,
    balls_faced INT UNSIGNED NOT NULL DEFAULT 0,
    fours_hit INT UNSIGNED NOT NULL DEFAULT 0,
    sixes_hit INT UNSIGNED NOT NULL DEFAULT 0,
    is_out TINYINT(1) NOT NULL DEFAULT 0,
    dismissal_summary VARCHAR(180) NULL,
    -- Bowling
    legal_balls_bowled INT UNSIGNED NOT NULL DEFAULT 0,
    maidens_bowled TINYINT UNSIGNED NOT NULL DEFAULT 0,
    runs_conceded INT UNSIGNED NOT NULL DEFAULT 0,
    wickets_credited TINYINT UNSIGNED NOT NULL DEFAULT 0,
    wides_bowled INT UNSIGNED NOT NULL DEFAULT 0,
    no_balls_bowled INT UNSIGNED NOT NULL DEFAULT 0,
    -- Fielding
    catches_taken TINYINT UNSIGNED NOT NULL DEFAULT 0,
    stumpings_made TINYINT UNSIGNED NOT NULL DEFAULT 0,
    run_outs_direct TINYINT UNSIGNED NOT NULL DEFAULT 0,
    run_outs_assisted TINYINT UNSIGNED NOT NULL DEFAULT 0,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_player_match_stats_uuid (uuid),
    UNIQUE KEY uq_player_match_stats_unique (organization_id, innings_id, player_id),
    KEY idx_player_match_stats_tourn_player (organization_id, tournament_id, player_id),
    KEY idx_player_match_stats_match (organization_id, match_id),
    CONSTRAINT fk_pms_match
        FOREIGN KEY (organization_id, tournament_id, match_id) REFERENCES matches (organization_id, tournament_id, id) ON DELETE RESTRICT,
    CONSTRAINT fk_pms_innings
        FOREIGN KEY (organization_id, match_id, innings_id) REFERENCES match_innings (organization_id, match_id, id) ON DELETE RESTRICT,
    CONSTRAINT fk_pms_tourn_team
        FOREIGN KEY (organization_id, tournament_id, team_id) REFERENCES tournament_teams (organization_id, tournament_id, team_id) ON DELETE RESTRICT,
    CONSTRAINT fk_pms_player
        FOREIGN KEY (organization_id, player_id) REFERENCES players (organization_id, id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 27. Tournament Awards
CREATE TABLE IF NOT EXISTS tournament_awards (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    uuid CHAR(36) NOT NULL,
    organization_id BIGINT UNSIGNED NOT NULL,
    tournament_id BIGINT UNSIGNED NOT NULL,
    match_id BIGINT UNSIGNED NULL,
    player_id BIGINT UNSIGNED NULL,
    team_id BIGINT UNSIGNED NULL,
    award_type VARCHAR(80) NOT NULL,
    award_title VARCHAR(150) NOT NULL,
    metric_value VARCHAR(60) NULL,
    notes VARCHAR(255) NULL,
    awarded_at_utc DATETIME NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_tournament_awards_uuid (uuid),
    KEY idx_tournament_awards_tourn (organization_id, tournament_id, award_type),
    CONSTRAINT fk_awards_tourn
        FOREIGN KEY (organization_id, tournament_id) REFERENCES tournaments (organization_id, id) ON DELETE RESTRICT,
    CONSTRAINT fk_awards_match
        FOREIGN KEY (organization_id, tournament_id, match_id) REFERENCES matches (organization_id, tournament_id, id) ON DELETE RESTRICT,
    CONSTRAINT fk_awards_player
        FOREIGN KEY (organization_id, player_id) REFERENCES players (organization_id, id) ON DELETE RESTRICT,
    CONSTRAINT fk_awards_team
        FOREIGN KEY (organization_id, tournament_id, team_id) REFERENCES tournament_teams (organization_id, tournament_id, team_id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 28. Streaming Links (YouTube Live embeds & restricted OBS overlay tokens)
CREATE TABLE IF NOT EXISTS streaming_links (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    uuid CHAR(36) NOT NULL,
    organization_id BIGINT UNSIGNED NOT NULL,
    match_id BIGINT UNSIGNED NOT NULL,
    platform ENUM('youtube', 'facebook', 'twitch', 'obs_overlay', 'custom') NOT NULL DEFAULT 'youtube',
    label VARCHAR(120) NOT NULL DEFAULT 'Live Stream',
    stream_url VARCHAR(500) NULL,
    overlay_token_hash CHAR(64) NULL,
    is_primary TINYINT(1) NOT NULL DEFAULT 0,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    expires_at_utc DATETIME NULL,
    created_by_user_id BIGINT UNSIGNED NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_streaming_links_uuid (uuid),
    UNIQUE KEY uq_streaming_overlay_hash (overlay_token_hash),
    KEY idx_streaming_links_match (organization_id, match_id, is_active),
    CONSTRAINT fk_streaming_links_match
        FOREIGN KEY (organization_id, match_id) REFERENCES matches (organization_id, id) ON DELETE RESTRICT,
    CONSTRAINT fk_streaming_links_creator
        FOREIGN KEY (created_by_user_id) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 37. Match Event Outbox (transactional outbox for live overlay/push/API fanout)
CREATE TABLE IF NOT EXISTS match_event_outbox (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    uuid CHAR(36) NOT NULL,
    organization_id BIGINT UNSIGNED NOT NULL,
    match_id BIGINT UNSIGNED NOT NULL,
    innings_id BIGINT UNSIGNED NULL,
    ball_event_id BIGINT UNSIGNED NULL,
    event_type VARCHAR(80) NOT NULL,
    payload_json JSON NOT NULL,
    status ENUM('pending', 'processing', 'dispatched', 'failed') NOT NULL DEFAULT 'pending',
    attempts SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    last_error VARCHAR(255) NULL,
    available_at_utc DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    processed_at_utc DATETIME NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_outbox_uuid (uuid),
    KEY idx_outbox_pending (status, available_at_utc, id),
    KEY idx_outbox_match (organization_id, match_id, created_at),
    CONSTRAINT fk_outbox_match
        FOREIGN KEY (organization_id, match_id) REFERENCES matches (organization_id, id) ON DELETE RESTRICT,
    CONSTRAINT fk_outbox_innings
        FOREIGN KEY (organization_id, match_id, innings_id) REFERENCES match_innings (organization_id, match_id, id) ON DELETE RESTRICT,
    CONSTRAINT fk_outbox_ball_event
        FOREIGN KEY (organization_id, match_id, innings_id, ball_event_id) REFERENCES ball_events (organization_id, match_id, innings_id, id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
