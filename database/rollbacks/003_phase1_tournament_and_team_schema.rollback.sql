-- Rollback for 003_phase1_tournament_and_team_schema.sql
-- WARNING: Run ONLY on a disposable test database or after verified backup.
-- Run 004_phase1_match_and_scoring_schema.rollback.sql first.

DROP TABLE IF EXISTS team_players;
DROP TABLE IF EXISTS tournament_teams;
DROP TABLE IF EXISTS players;
DROP TABLE IF EXISTS teams;
DROP TABLE IF EXISTS tournament_groups;
DROP TABLE IF EXISTS tournament_stages;
DROP TABLE IF EXISTS tournaments;
DROP TABLE IF EXISTS venues;
