-- Rollback for 012_phase16_ipl_pro_engine.sql
DROP TABLE IF EXISTS match_drs_reviews;
DROP TABLE IF EXISTS match_substitutions;
ALTER TABLE tournament_sponsors DROP COLUMN logo_path;
ALTER TABLE matches
    DROP COLUMN dls_note,
    DROP COLUMN dls_applied,
    DROP COLUMN slow_over_rate_penalty_b,
    DROP COLUMN slow_over_rate_penalty_a,
    DROP COLUMN strategic_timeout_taken_b,
    DROP COLUMN strategic_timeout_taken_a,
    DROP COLUMN drs_left_team_b,
    DROP COLUMN drs_left_team_a,
    DROP COLUMN drs_reviews_per_team,
    DROP COLUMN max_overs_per_bowler,
    DROP COLUMN powerplay_overs;
ALTER TABLE ball_events
    DROP COLUMN is_powerplay,
    DROP COLUMN ball_speed_kmph,
    DROP COLUMN shot_type,
    DROP COLUMN pitch_y,
    DROP COLUMN pitch_x,
    DROP COLUMN wagon_y,
    DROP COLUMN wagon_x;
