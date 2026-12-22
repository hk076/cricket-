-- Rollback for 011_phase15_pro_suite.sql
DROP TABLE IF EXISTS match_official_assignments;
DROP TABLE IF EXISTS auction_players;
DROP TABLE IF EXISTS auction_teams;
DROP TABLE IF EXISTS player_auctions;
DROP TABLE IF EXISTS fan_poll_votes;
DROP TABLE IF EXISTS fan_polls;
DROP TABLE IF EXISTS app_distribution_settings;
ALTER TABLE tournament_sponsors
    DROP COLUMN clicks_count,
    DROP COLUMN impressions_count;
