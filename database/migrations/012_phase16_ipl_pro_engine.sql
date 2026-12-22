-- =============================================================================
-- Migration: 012_phase16_ipl_pro_engine.sql
-- Project:   HK Cricket Live — Phase 16 IPL Pro Engine
-- Adds:      Real Wagon Wheel / Pitch Map / Speed / Shot Type / Powerplay cols,
--            DRS reviews, Impact Player / Concussion Substitutions,
--            Strategic Timeout, Over-Rate Penalty, DLS apply flags,
--            and real Sponsor Logo Image upload path.
-- =============================================================================

ALTER TABLE ball_events
    ADD COLUMN wagon_x SMALLINT NULL AFTER is_boundary_six,
    ADD COLUMN wagon_y SMALLINT NULL AFTER wagon_x,
    ADD COLUMN pitch_x SMALLINT NULL AFTER wagon_y,
    ADD COLUMN pitch_y SMALLINT NULL AFTER pitch_x,
    ADD COLUMN shot_type VARCHAR(40) NULL AFTER pitch_y,
    ADD COLUMN ball_speed_kmph DECIMAL(5,1) NULL AFTER shot_type,
    ADD COLUMN is_powerplay TINYINT(1) NOT NULL DEFAULT 0 AFTER ball_speed_kmph;

ALTER TABLE matches
    ADD COLUMN powerplay_overs TINYINT UNSIGNED NOT NULL DEFAULT 6 AFTER max_legal_balls_per_innings,
    ADD COLUMN max_overs_per_bowler TINYINT UNSIGNED NULL AFTER powerplay_overs,
    ADD COLUMN drs_reviews_per_team TINYINT UNSIGNED NOT NULL DEFAULT 2 AFTER max_overs_per_bowler,
    ADD COLUMN drs_left_team_a TINYINT UNSIGNED NOT NULL DEFAULT 2 AFTER drs_reviews_per_team,
    ADD COLUMN drs_left_team_b TINYINT UNSIGNED NOT NULL DEFAULT 2 AFTER drs_left_team_a,
    ADD COLUMN strategic_timeout_taken_a TINYINT(1) NOT NULL DEFAULT 0 AFTER drs_left_team_b,
    ADD COLUMN strategic_timeout_taken_b TINYINT(1) NOT NULL DEFAULT 0 AFTER strategic_timeout_taken_a,
    ADD COLUMN slow_over_rate_penalty_a TINYINT(1) NOT NULL DEFAULT 0 AFTER strategic_timeout_taken_b,
    ADD COLUMN slow_over_rate_penalty_b TINYINT(1) NOT NULL DEFAULT 0 AFTER slow_over_rate_penalty_a,
    ADD COLUMN dls_applied TINYINT(1) NOT NULL DEFAULT 0 AFTER slow_over_rate_penalty_b,
    ADD COLUMN dls_note VARCHAR(255) NULL AFTER dls_applied;

ALTER TABLE tournament_sponsors
    ADD COLUMN logo_path VARCHAR(255) NULL AFTER logo_color;

CREATE TABLE IF NOT EXISTS match_substitutions (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    uuid CHAR(36) NOT NULL,
    organization_id BIGINT UNSIGNED NOT NULL,
    match_id BIGINT UNSIGNED NOT NULL,
    team_id BIGINT UNSIGNED NOT NULL,
    sub_type ENUM('impact_player', 'concussion_sub', 'twelfth_man') NOT NULL DEFAULT 'impact_player',
    player_out_id BIGINT UNSIGNED NULL,
    player_in_id BIGINT UNSIGNED NOT NULL,
    reason VARCHAR(200) NULL,
    created_by_user_id BIGINT UNSIGNED NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_msub_uuid (uuid),
    KEY idx_msub_match (organization_id, match_id),
    CONSTRAINT fk_msub_match
        FOREIGN KEY (organization_id, match_id) REFERENCES matches (organization_id, id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS match_drs_reviews (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    uuid CHAR(36) NOT NULL,
    organization_id BIGINT UNSIGNED NOT NULL,
    match_id BIGINT UNSIGNED NOT NULL,
    innings_id BIGINT UNSIGNED NULL,
    team_id BIGINT UNSIGNED NOT NULL,
    review_type ENUM('lbw', 'caught_behind', 'wide_noball', 'run_out_stumping', 'other') NOT NULL DEFAULT 'lbw',
    decision ENUM('retained', 'lost', 'umpires_call') NOT NULL DEFAULT 'umpires_call',
    over_label VARCHAR(16) NULL,
    notes VARCHAR(250) NULL,
    created_by_user_id BIGINT UNSIGNED NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_mdrs_uuid (uuid),
    KEY idx_mdrs_match (organization_id, match_id),
    CONSTRAINT fk_mdrs_match
        FOREIGN KEY (organization_id, match_id) REFERENCES matches (organization_id, id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
