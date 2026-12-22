-- =============================================================================
-- Migration: 013_phase17_media_and_reg.sql
-- Project:   HK Cricket Live — Phase 17 Player Photos & Team Registration Media
-- Adds:      auction_players.photo_path,
--            team_registration_submissions.team_logo_path,
--            team_registration_submissions.player_photos_json
-- =============================================================================

ALTER TABLE auction_players
    ADD COLUMN photo_path VARCHAR(255) NULL AFTER role_label;

ALTER TABLE team_registration_submissions
    ADD COLUMN team_logo_path VARCHAR(255) NULL AFTER short_name,
    ADD COLUMN player_photos_json JSON NULL AFTER players_json;
