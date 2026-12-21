-- Rollback for 004_phase1_match_and_scoring_schema.sql
-- WARNING: Run ONLY on a disposable test database or after verified backup.
-- Execute in reverse dependency order before rolling back 003.

DROP TABLE IF EXISTS match_event_outbox;
DROP TABLE IF EXISTS streaming_links;
DROP TABLE IF EXISTS tournament_awards;
DROP TABLE IF EXISTS player_match_statistics;
DROP TABLE IF EXISTS points_table;
DROP TABLE IF EXISTS scoring_revisions;
DROP TABLE IF EXISTS innings_state;
DROP TABLE IF EXISTS ball_dismissals;
DROP TABLE IF EXISTS ball_events;
DROP TABLE IF EXISTS match_innings;
DROP TABLE IF EXISTS match_officials;
DROP TABLE IF EXISTS match_players;
DROP TABLE IF EXISTS matches;
