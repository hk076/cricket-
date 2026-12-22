-- =============================================================================
-- Migration: 011_phase15_pro_suite.sql
-- Project:   HK Cricket Live — Phase 15 Pro Suite (All 14 Features)
-- Adds:      sponsor analytics columns, app_distribution_settings,
--            fan_polls, fan_poll_votes, player_auctions, auction_teams,
--            auction_players, match_official_assignments
-- =============================================================================

ALTER TABLE tournament_sponsors
    ADD COLUMN impressions_count BIGINT UNSIGNED NOT NULL DEFAULT 0 AFTER is_active,
    ADD COLUMN clicks_count BIGINT UNSIGNED NOT NULL DEFAULT 0 AFTER impressions_count;

CREATE TABLE IF NOT EXISTS app_distribution_settings (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    organization_id BIGINT UNSIGNED NULL,
    apk_enabled TINYINT(1) NOT NULL DEFAULT 0,
    apk_url VARCHAR(500) NULL,
    play_store_url VARCHAR(500) NULL,
    version_label VARCHAR(40) NOT NULL DEFAULT 'v1.0',
    release_notes VARCHAR(500) NULL,
    updated_by_user_id BIGINT UNSIGNED NULL,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_app_dist_org (organization_id),
    CONSTRAINT fk_app_dist_updater
        FOREIGN KEY (updated_by_user_id) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS fan_polls (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    uuid CHAR(36) NOT NULL,
    organization_id BIGINT UNSIGNED NOT NULL,
    match_id BIGINT UNSIGNED NULL,
    question VARCHAR(200) NOT NULL,
    option_a VARCHAR(80) NOT NULL,
    option_b VARCHAR(80) NOT NULL,
    option_c VARCHAR(80) NULL,
    votes_a INT UNSIGNED NOT NULL DEFAULT 0,
    votes_b INT UNSIGNED NOT NULL DEFAULT 0,
    votes_c INT UNSIGNED NOT NULL DEFAULT 0,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_fan_polls_uuid (uuid),
    KEY idx_fan_polls_match (match_id, is_active),
    KEY idx_fan_polls_org (organization_id, created_at),
    CONSTRAINT fk_fan_polls_org
        FOREIGN KEY (organization_id) REFERENCES organizations (id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS fan_poll_votes (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    poll_id BIGINT UNSIGNED NOT NULL,
    voter_hash CHAR(64) NOT NULL,
    choice ENUM('a', 'b', 'c') NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_fan_poll_voter (poll_id, voter_hash),
    CONSTRAINT fk_fpv_poll
        FOREIGN KEY (poll_id) REFERENCES fan_polls (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS player_auctions (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    uuid CHAR(36) NOT NULL,
    organization_id BIGINT UNSIGNED NOT NULL,
    tournament_id BIGINT UNSIGNED NULL,
    title VARCHAR(160) NOT NULL,
    public_token VARCHAR(40) NOT NULL,
    default_purse DECIMAL(12,2) NOT NULL DEFAULT 100000.00,
    bid_step DECIMAL(10,2) NOT NULL DEFAULT 5000.00,
    status ENUM('draft', 'live', 'completed') NOT NULL DEFAULT 'live',
    current_player_id BIGINT UNSIGNED NULL,
    current_bid DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    current_team_id BIGINT UNSIGNED NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_auctions_uuid (uuid),
    UNIQUE KEY uq_auctions_token (public_token),
    KEY idx_auctions_org (organization_id, status),
    CONSTRAINT fk_auctions_org
        FOREIGN KEY (organization_id) REFERENCES organizations (id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS auction_teams (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    auction_id BIGINT UNSIGNED NOT NULL,
    organization_id BIGINT UNSIGNED NOT NULL,
    team_name VARCHAR(120) NOT NULL,
    short_name VARCHAR(12) NOT NULL,
    color_hex CHAR(7) NOT NULL DEFAULT '#0B1F4D',
    purse_total DECIMAL(12,2) NOT NULL DEFAULT 100000.00,
    purse_spent DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    players_count INT UNSIGNED NOT NULL DEFAULT 0,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_auction_teams_auction (auction_id, organization_id),
    CONSTRAINT fk_auction_teams_auction
        FOREIGN KEY (auction_id) REFERENCES player_auctions (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS auction_players (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    auction_id BIGINT UNSIGNED NOT NULL,
    organization_id BIGINT UNSIGNED NOT NULL,
    player_name VARCHAR(140) NOT NULL,
    role_label VARCHAR(50) NOT NULL DEFAULT 'All-Rounder',
    base_price DECIMAL(12,2) NOT NULL DEFAULT 5000.00,
    sold_price DECIMAL(12,2) NULL,
    sold_team_id BIGINT UNSIGNED NULL,
    status ENUM('pending', 'live', 'sold', 'unsold') NOT NULL DEFAULT 'pending',
    sort_order INT UNSIGNED NOT NULL DEFAULT 0,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_auction_players_auction (auction_id, status, sort_order),
    CONSTRAINT fk_auction_players_auction
        FOREIGN KEY (auction_id) REFERENCES player_auctions (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS match_official_assignments (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    uuid CHAR(36) NOT NULL,
    organization_id BIGINT UNSIGNED NOT NULL,
    match_id BIGINT UNSIGNED NOT NULL,
    official_name VARCHAR(140) NOT NULL,
    official_role ENUM('umpire_1', 'umpire_2', 'third_umpire', 'match_referee', 'scorer') NOT NULL DEFAULT 'umpire_1',
    venue_name VARCHAR(160) NULL,
    slot_start_utc DATETIME NOT NULL,
    slot_end_utc DATETIME NOT NULL,
    notes VARCHAR(300) NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_moa_uuid (uuid),
    KEY idx_moa_org_slot (organization_id, slot_start_utc, slot_end_utc),
    CONSTRAINT fk_moa_match
        FOREIGN KEY (organization_id, match_id) REFERENCES matches (organization_id, id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
