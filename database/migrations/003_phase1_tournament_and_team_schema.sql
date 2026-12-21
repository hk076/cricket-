-- =============================================================================
-- Migration: 003_phase1_tournament_and_team_schema.sql
-- Project:   Cricket Tournament Management Platform (HK COMPUTERS – RUNIJA)
-- Purpose:   Normalized multi-tenant tables for venues, tournaments,
--            tournament_stages, tournament_groups, teams, players,
--            tournament_teams, and team_players with airtight composite
--            foreign keys preventing cross-tenant & cross-tournament leaks.
-- Engine:    MySQL 8.0+ / MariaDB 10.6+ (InnoDB, utf8mb4)
-- =============================================================================

-- 13. Venues
CREATE TABLE IF NOT EXISTS venues (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    uuid CHAR(36) NOT NULL,
    organization_id BIGINT UNSIGNED NOT NULL,
    name VARCHAR(150) NOT NULL,
    city VARCHAR(100) NULL,
    state VARCHAR(100) NULL,
    country VARCHAR(80) NOT NULL DEFAULT 'India',
    address VARCHAR(255) NULL,
    pitch_type VARCHAR(60) NULL,
    capacity INT UNSIGNED NULL,
    latitude DECIMAL(10,7) NULL,
    longitude DECIMAL(10,7) NULL,
    photo_media_id BIGINT UNSIGNED NULL,
    status ENUM('active', 'inactive', 'archived') NOT NULL DEFAULT 'active',
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_venues_uuid (uuid),
    UNIQUE KEY uq_venues_org_id (organization_id, id),
    KEY idx_venues_org_name (organization_id, name),
    CONSTRAINT fk_venues_org
        FOREIGN KEY (organization_id) REFERENCES organizations (id) ON DELETE RESTRICT,
    CONSTRAINT fk_venues_photo
        FOREIGN KEY (organization_id, photo_media_id) REFERENCES media_files (organization_id, id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 9. Tournaments (supports 32+ teams, configurable competition rules)
CREATE TABLE IF NOT EXISTS tournaments (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    uuid CHAR(36) NOT NULL,
    organization_id BIGINT UNSIGNED NOT NULL,
    name VARCHAR(180) NOT NULL,
    slug VARCHAR(150) NOT NULL,
    short_name VARCHAR(40) NULL,
    season_label VARCHAR(40) NULL,
    format ENUM('league', 'knockout', 'group_knockout', 'ipl_playoffs', 'custom') NOT NULL DEFAULT 'league',
    ball_type ENUM('tennis', 'leather', 'soft_ball', 'other') NOT NULL DEFAULT 'leather',
    overs_per_innings INT UNSIGNED NOT NULL DEFAULT 20,
    balls_per_over TINYINT UNSIGNED NOT NULL DEFAULT 6,
    max_teams INT UNSIGNED NOT NULL DEFAULT 32,
    wide_runs TINYINT UNSIGNED NOT NULL DEFAULT 1,
    no_ball_runs TINYINT UNSIGNED NOT NULL DEFAULT 1,
    free_hit_on_no_ball TINYINT(1) NOT NULL DEFAULT 1,
    super_over_enabled TINYINT(1) NOT NULL DEFAULT 1,
    points_win DECIMAL(4,2) NOT NULL DEFAULT 2.00,
    points_tie DECIMAL(4,2) NOT NULL DEFAULT 1.00,
    points_no_result DECIMAL(4,2) NOT NULL DEFAULT 1.00,
    points_loss DECIMAL(4,2) NOT NULL DEFAULT 0.00,
    nrr_all_out_full_quota TINYINT(1) NOT NULL DEFAULT 1,
    rules_json JSON NULL,
    visibility ENUM('public', 'unlisted', 'private') NOT NULL DEFAULT 'public',
    status ENUM('draft', 'registration', 'live', 'completed', 'archived') NOT NULL DEFAULT 'draft',
    start_date DATE NULL,
    end_date DATE NULL,
    banner_media_id BIGINT UNSIGNED NULL,
    description TEXT NULL,
    created_by_user_id BIGINT UNSIGNED NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_tournaments_uuid (uuid),
    UNIQUE KEY uq_tournaments_org_id (organization_id, id),
    UNIQUE KEY uq_tournaments_org_slug (organization_id, slug),
    KEY idx_tournaments_org_status (organization_id, status),
    KEY idx_tournaments_public_listing (visibility, status, start_date),
    CONSTRAINT fk_tournaments_org
        FOREIGN KEY (organization_id) REFERENCES organizations (id) ON DELETE RESTRICT,
    CONSTRAINT fk_tournaments_banner
        FOREIGN KEY (organization_id, banner_media_id) REFERENCES media_files (organization_id, id) ON DELETE RESTRICT,
    CONSTRAINT fk_tournaments_creator
        FOREIGN KEY (created_by_user_id) REFERENCES users (id) ON DELETE SET NULL,
    CONSTRAINT chk_tournaments_balls_per_over CHECK (balls_per_over >= 1),
    CONSTRAINT chk_tournaments_overs CHECK (overs_per_innings >= 1)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 10. Tournament Stages (League, Groups, Qualifier 1, Eliminator, Semi-Final, Final, etc.)
CREATE TABLE IF NOT EXISTS tournament_stages (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    uuid CHAR(36) NOT NULL,
    organization_id BIGINT UNSIGNED NOT NULL,
    tournament_id BIGINT UNSIGNED NOT NULL,
    name VARCHAR(100) NOT NULL,
    stage_type ENUM('league', 'group', 'playoff', 'knockout', 'custom') NOT NULL DEFAULT 'league',
    stage_order SMALLINT UNSIGNED NOT NULL DEFAULT 1,
    advancing_teams_count SMALLINT UNSIGNED NULL,
    status ENUM('pending', 'active', 'completed') NOT NULL DEFAULT 'pending',
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_tourn_stages_uuid (uuid),
    UNIQUE KEY uq_tourn_stages_org_id (organization_id, id),
    UNIQUE KEY uq_tourn_stages_org_tourn_id (organization_id, tournament_id, id),
    UNIQUE KEY uq_tourn_stages_order (organization_id, tournament_id, stage_order),
    CONSTRAINT fk_tourn_stages_tourn
        FOREIGN KEY (organization_id, tournament_id) REFERENCES tournaments (organization_id, id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 11. Tournament Groups (e.g. Group A, Group B within a stage)
CREATE TABLE IF NOT EXISTS tournament_groups (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    uuid CHAR(36) NOT NULL,
    organization_id BIGINT UNSIGNED NOT NULL,
    tournament_id BIGINT UNSIGNED NOT NULL,
    stage_id BIGINT UNSIGNED NULL,
    name VARCHAR(80) NOT NULL,
    sort_order SMALLINT UNSIGNED NOT NULL DEFAULT 1,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_tourn_groups_uuid (uuid),
    UNIQUE KEY uq_tourn_groups_org_id (organization_id, id),
    UNIQUE KEY uq_tourn_groups_org_tourn_id (organization_id, tournament_id, id),
    UNIQUE KEY uq_tourn_groups_unique_name (organization_id, tournament_id, name),
    CONSTRAINT fk_tourn_groups_tourn
        FOREIGN KEY (organization_id, tournament_id) REFERENCES tournaments (organization_id, id) ON DELETE RESTRICT,
    CONSTRAINT fk_tourn_groups_stage
        FOREIGN KEY (organization_id, tournament_id, stage_id) REFERENCES tournament_stages (organization_id, tournament_id, id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 14. Teams (organization-owned reusable team catalog)
CREATE TABLE IF NOT EXISTS teams (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    uuid CHAR(36) NOT NULL,
    organization_id BIGINT UNSIGNED NOT NULL,
    name VARCHAR(150) NOT NULL,
    short_name VARCHAR(16) NOT NULL,
    city VARCHAR(100) NULL,
    primary_color CHAR(7) NOT NULL DEFAULT '#0B1F4D',
    logo_media_id BIGINT UNSIGNED NULL,
    manager_name VARCHAR(120) NULL,
    manager_phone VARCHAR(30) NULL,
    status ENUM('active', 'inactive', 'archived') NOT NULL DEFAULT 'active',
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_teams_uuid (uuid),
    UNIQUE KEY uq_teams_org_id (organization_id, id),
    UNIQUE KEY uq_teams_org_name (organization_id, name),
    KEY idx_teams_org_status (organization_id, status),
    CONSTRAINT fk_teams_org
        FOREIGN KEY (organization_id) REFERENCES organizations (id) ON DELETE RESTRICT,
    CONSTRAINT fk_teams_logo
        FOREIGN KEY (organization_id, logo_media_id) REFERENCES media_files (organization_id, id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 15. Players (organization-owned reusable player registry)
CREATE TABLE IF NOT EXISTS players (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    uuid CHAR(36) NOT NULL,
    organization_id BIGINT UNSIGNED NOT NULL,
    full_name VARCHAR(150) NOT NULL,
    display_name VARCHAR(80) NULL,
    date_of_birth DATE NULL,
    jersey_number SMALLINT UNSIGNED NULL,
    batting_style ENUM('right_hand', 'left_hand', 'unknown') NOT NULL DEFAULT 'unknown',
    bowling_style VARCHAR(80) NULL,
    player_role ENUM('batter', 'bowler', 'all_rounder', 'wicket_keeper') NOT NULL DEFAULT 'all_rounder',
    phone VARCHAR(30) NULL,
    email VARCHAR(191) NULL,
    photo_media_id BIGINT UNSIGNED NULL,
    status ENUM('active', 'inactive', 'archived') NOT NULL DEFAULT 'active',
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_players_uuid (uuid),
    UNIQUE KEY uq_players_org_id (organization_id, id),
    KEY idx_players_org_name (organization_id, full_name),
    KEY idx_players_org_status (organization_id, status),
    CONSTRAINT fk_players_org
        FOREIGN KEY (organization_id) REFERENCES organizations (id) ON DELETE RESTRICT,
    CONSTRAINT fk_players_photo
        FOREIGN KEY (organization_id, photo_media_id) REFERENCES media_files (organization_id, id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 12. Tournament Teams (blocks cross-organization assignment at DB level)
CREATE TABLE IF NOT EXISTS tournament_teams (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    uuid CHAR(36) NOT NULL,
    organization_id BIGINT UNSIGNED NOT NULL,
    tournament_id BIGINT UNSIGNED NOT NULL,
    team_id BIGINT UNSIGNED NOT NULL,
    group_id BIGINT UNSIGNED NULL,
    seed_number SMALLINT UNSIGNED NULL,
    status ENUM('registered', 'approved', 'withdrawn', 'disqualified') NOT NULL DEFAULT 'approved',
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_tourn_teams_uuid (uuid),
    UNIQUE KEY uq_tourn_teams_org_tourn_team (organization_id, tournament_id, team_id),
    KEY idx_tourn_teams_group (organization_id, tournament_id, group_id),
    CONSTRAINT fk_tourn_teams_tourn
        FOREIGN KEY (organization_id, tournament_id) REFERENCES tournaments (organization_id, id) ON DELETE RESTRICT,
    CONSTRAINT fk_tourn_teams_team
        FOREIGN KEY (organization_id, team_id) REFERENCES teams (organization_id, id) ON DELETE RESTRICT,
    CONSTRAINT fk_tourn_teams_group
        FOREIGN KEY (organization_id, tournament_id, group_id) REFERENCES tournament_groups (organization_id, tournament_id, id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 16. Team Players (club roster when tournament_id IS NULL, or tournament squad)
CREATE TABLE IF NOT EXISTS team_players (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    uuid CHAR(36) NOT NULL,
    organization_id BIGINT UNSIGNED NOT NULL,
    tournament_id BIGINT UNSIGNED NULL,
    tournament_scope_id BIGINT UNSIGNED GENERATED ALWAYS AS (COALESCE(tournament_id, 0)) STORED,
    team_id BIGINT UNSIGNED NOT NULL,
    player_id BIGINT UNSIGNED NOT NULL,
    is_captain TINYINT(1) NOT NULL DEFAULT 0,
    is_vice_captain TINYINT(1) NOT NULL DEFAULT 0,
    is_wicket_keeper TINYINT(1) NOT NULL DEFAULT 0,
    jersey_number SMALLINT UNSIGNED NULL,
    status ENUM('active', 'released', 'injured', 'suspended') NOT NULL DEFAULT 'active',
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_team_players_uuid (uuid),
    UNIQUE KEY uq_team_players_unique (organization_id, tournament_scope_id, team_id, player_id),
    KEY idx_team_players_player (organization_id, player_id),
    CONSTRAINT fk_team_players_team
        FOREIGN KEY (organization_id, team_id) REFERENCES teams (organization_id, id) ON DELETE RESTRICT,
    CONSTRAINT fk_team_players_player
        FOREIGN KEY (organization_id, player_id) REFERENCES players (organization_id, id) ON DELETE RESTRICT,
    -- When tournament_id is set, ensures the team is actually entered in that tournament & org
    CONSTRAINT fk_team_players_tourn_team
        FOREIGN KEY (organization_id, tournament_id, team_id) REFERENCES tournament_teams (organization_id, tournament_id, team_id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
