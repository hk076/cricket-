-- =============================================================================
-- Rollback: 007_phase6_player_city.rollback.sql
-- Reverts nullable `city` column added in 007_phase6_player_city.sql.
-- =============================================================================

ALTER TABLE players
    DROP COLUMN city;
