-- =============================================================================
-- Rollback: 009_phase8_scoring_lock.rollback.sql
-- Project:  Cricket Tournament Management Platform (HK COMPUTERS – RUNIJA)
-- =============================================================================

ALTER TABLE innings_state
    DROP FOREIGN KEY fk_innings_state_controller,
    DROP INDEX idx_innings_state_controller,
    DROP COLUMN wickets_cap,
    DROP COLUMN controller_locked_at_utc,
    DROP COLUMN controller_user_id;
