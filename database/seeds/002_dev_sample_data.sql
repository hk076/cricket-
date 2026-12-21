-- =============================================================================
-- DEV / LOCAL ONLY Seed: 002_dev_sample_data.sql
-- Run AFTER migrations 001, 002, 003, and 004 and seed 001.
-- DO NOT run in production.
-- Contains ZERO hardcoded user passwords.
-- =============================================================================

INSERT IGNORE INTO subscription_plans
    (uuid, code, name, max_tournaments, max_teams_per_tournament, max_concurrent_live_matches, price_cents, currency, billing_interval, is_active)
VALUES
    (UUID(), 'starter_free', 'Starter (Pilot / Local)', 5, 32, 5, 0, 'INR', 'monthly', 1),
    (UUID(), 'pro_club',     'Pro Organizer',           25, 64, 10, 0, 'INR', 'monthly', 1);

INSERT IGNORE INTO system_settings (organization_id, setting_group, setting_key, setting_value, value_type, is_public)
VALUES
    (NULL, 'platform', 'app_name', 'Cricket Tournament Management Platform', 'string', 1),
    (NULL, 'platform', 'default_timezone', 'Asia/Kolkata', 'string', 1),
    (NULL, 'platform', 'internal_timezone', 'UTC', 'string', 1),
    (NULL, 'platform', 'auction_module_enabled', 'false', 'bool', 0);

-- Sample Organization A
INSERT IGNORE INTO organizations (uuid, name, slug, email, timezone, status)
VALUES (UUID(), 'Runija Cricket Association (Dev)', 'runija-cricket-dev', 'org-a@example.invalid', 'Asia/Kolkata', 'active');

-- Sample Organization B (used to verify tenant isolation constraints)
INSERT IGNORE INTO organizations (uuid, name, slug, email, timezone, status)
VALUES (UUID(), 'Malwa Sports Club (Dev)', 'malwa-sports-dev', 'org-b@example.invalid', 'Asia/Kolkata', 'active');

SET @org_a := (SELECT id FROM organizations WHERE slug = 'runija-cricket-dev' LIMIT 1);
SET @org_b := (SELECT id FROM organizations WHERE slug = 'malwa-sports-dev' LIMIT 1);

INSERT IGNORE INTO venues (uuid, organization_id, name, city, state, pitch_type)
VALUES (UUID(), @org_a, 'Runija Municipal Ground', 'Runija', 'Madhya Pradesh', 'Matting / Turf');

INSERT IGNORE INTO tournaments
    (uuid, organization_id, name, slug, short_name, season_label, format, ball_type, overs_per_innings, balls_per_over, max_teams, visibility, status)
VALUES
    (UUID(), @org_a, 'HK Premier League (Dev)', 'hk-premier-league-dev', 'HKPL', '2026-27', 'group_knockout', 'tennis', 12, 6, 32, 'public', 'draft');

SET @tourn_a := (SELECT id FROM tournaments WHERE organization_id = @org_a AND slug = 'hk-premier-league-dev' LIMIT 1);

INSERT IGNORE INTO tournament_stages (uuid, organization_id, tournament_id, name, stage_type, stage_order)
VALUES (UUID(), @org_a, @tourn_a, 'Group Stage', 'group', 1);

SET @stage_a := (SELECT id FROM tournament_stages WHERE organization_id = @org_a AND tournament_id = @tourn_a AND stage_order = 1 LIMIT 1);

INSERT IGNORE INTO tournament_groups (uuid, organization_id, tournament_id, stage_id, name, sort_order)
VALUES (UUID(), @org_a, @tourn_a, @stage_a, 'Group A', 1);

SET @group_a := (SELECT id FROM tournament_groups WHERE organization_id = @org_a AND tournament_id = @tourn_a AND name = 'Group A' LIMIT 1);

INSERT IGNORE INTO teams (uuid, organization_id, name, short_name, city, primary_color)
VALUES
    (UUID(), @org_a, 'Runija Royals', 'RR', 'Runija', '#0B1F4D'),
    (UUID(), @org_a, 'Ujjain Warriors', 'UW', 'Ujjain', '#FF7A00'),
    (UUID(), @org_b, 'Indore Challengers (Org B)', 'IC', 'Indore', '#1E293B');

SET @team_a1 := (SELECT id FROM teams WHERE organization_id = @org_a AND name = 'Runija Royals' LIMIT 1);
SET @team_a2 := (SELECT id FROM teams WHERE organization_id = @org_a AND name = 'Ujjain Warriors' LIMIT 1);

INSERT IGNORE INTO tournament_teams (uuid, organization_id, tournament_id, team_id, group_id, status)
VALUES
    (UUID(), @org_a, @tourn_a, @team_a1, @group_a, 'approved'),
    (UUID(), @org_a, @tourn_a, @team_a2, @group_a, 'approved');

INSERT IGNORE INTO players (uuid, organization_id, full_name, batting_style, bowling_style, player_role)
VALUES
    (UUID(), @org_a, 'Aarav Patel (Dev)', 'right_hand', 'Right-arm medium', 'all_rounder'),
    (UUID(), @org_a, 'Rohan Verma (Dev)', 'left_hand', 'Left-arm orthodox', 'bowler');

SET @p1 := (SELECT id FROM players WHERE organization_id = @org_a AND full_name = 'Aarav Patel (Dev)' LIMIT 1);
SET @p2 := (SELECT id FROM players WHERE organization_id = @org_a AND full_name = 'Rohan Verma (Dev)' LIMIT 1);

INSERT IGNORE INTO team_players (uuid, organization_id, tournament_id, team_id, player_id, is_captain)
VALUES
    (UUID(), @org_a, @tourn_a, @team_a1, @p1, 1),
    (UUID(), @org_a, @tourn_a, @team_a2, @p2, 1);

SET @venue_a := (SELECT id FROM venues WHERE organization_id = @org_a LIMIT 1);

INSERT IGNORE INTO matches
    (uuid, organization_id, tournament_id, stage_id, group_id, venue_id, match_number, title, team_a_id, team_b_id, overs_per_innings, balls_per_over, max_legal_balls_per_innings, status)
VALUES
    (UUID(), @org_a, @tourn_a, @stage_a, @group_a, @venue_a, 1, 'Match 1: RR vs UW', @team_a1, @team_a2, 12, 6, 72, 'scheduled');
