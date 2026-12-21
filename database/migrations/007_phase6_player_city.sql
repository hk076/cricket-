-- =============================================================================
-- Migration: 007_phase6_player_city.sql
-- Adds nullable `city` column to `players` for Player City/Village profile field.
-- Compatible with MySQL 8.0+ and MariaDB 10.6+.
-- =============================================================================

ALTER TABLE players
    ADD COLUMN city VARCHAR(100) NULL AFTER phone;
