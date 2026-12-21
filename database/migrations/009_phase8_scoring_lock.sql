-- =============================================================================
-- Migration: 009_phase8_scoring_lock.sql
-- Project:   Cricket Tournament Management Platform (HK COMPUTERS – RUNIJA)
-- Purpose:   Adds exclusive single-controller scoring lock columns to
--            innings_state so concurrent scorers cannot overwrite the same
--            innings simultaneously.
-- Engine:    MySQL 8.0+ / MariaDB 10.6+ (InnoDB, utf8mb4)
-- =============================================================================

ALTER TABLE innings_state
    ADD COLUMN controller_user_id BIGINT UNSIGNED NULL AFTER free_hit_pending,
    ADD COLUMN controller_locked_at_utc DATETIME NULL AFTER controller_user_id,
    ADD COLUMN wickets_cap TINYINT UNSIGNED NOT NULL DEFAULT 10 AFTER wickets_lost,
    ADD KEY idx_innings_state_controller (controller_user_id),
    ADD CONSTRAINT fk_innings_state_controller
        FOREIGN KEY (controller_user_id) REFERENCES users (id) ON DELETE SET NULL;
