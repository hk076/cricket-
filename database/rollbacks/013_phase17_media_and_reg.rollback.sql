-- Rollback for 013_phase17_media_and_reg.sql
ALTER TABLE team_registration_submissions
    DROP COLUMN player_photos_json,
    DROP COLUMN team_logo_path;
ALTER TABLE auction_players
    DROP COLUMN photo_path;
