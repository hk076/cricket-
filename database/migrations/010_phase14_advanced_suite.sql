-- =============================================================================
-- Migration: 010_phase14_advanced_suite.sql
-- Project:   HK Cricket Live — Advanced Ground, Organizer & Broadcast Suite
-- Adds:      team_registration_links, team_registration_submissions,
--            tournament_sponsors, tournament_finances,
--            broadcast_director_state, match_highlights
-- =============================================================================

CREATE TABLE IF NOT EXISTS team_registration_links (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    uuid CHAR(36) NOT NULL,
    organization_id BIGINT UNSIGNED NOT NULL,
    tournament_id BIGINT UNSIGNED NOT NULL,
    public_code VARCHAR(32) NOT NULL,
    title VARCHAR(150) NOT NULL,
    max_submissions INT UNSIGNED NOT NULL DEFAULT 32,
    submissions_count INT UNSIGNED NOT NULL DEFAULT 0,
    entry_fee_amount DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    payment_upi VARCHAR(120) NULL,
    instructions VARCHAR(500) NULL,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    expires_at_utc DATETIME NULL,
    created_by_user_id BIGINT UNSIGNED NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_reg_links_uuid (uuid),
    UNIQUE KEY uq_reg_links_code (public_code),
    KEY idx_reg_links_org_tourn (organization_id, tournament_id, is_active),
    CONSTRAINT fk_reg_links_tourn
        FOREIGN KEY (organization_id, tournament_id) REFERENCES tournaments (organization_id, id) ON DELETE RESTRICT,
    CONSTRAINT fk_reg_links_creator
        FOREIGN KEY (created_by_user_id) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS team_registration_submissions (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    uuid CHAR(36) NOT NULL,
    organization_id BIGINT UNSIGNED NOT NULL,
    tournament_id BIGINT UNSIGNED NOT NULL,
    registration_link_id BIGINT UNSIGNED NOT NULL,
    team_name VARCHAR(150) NOT NULL,
    short_name VARCHAR(20) NOT NULL,
    city VARCHAR(100) NULL,
    captain_name VARCHAR(150) NOT NULL,
    captain_phone VARCHAR(30) NOT NULL,
    players_json JSON NULL,
    payment_status ENUM('pending', 'paid', 'waived') NOT NULL DEFAULT 'pending',
    payment_ref VARCHAR(120) NULL,
    status ENUM('pending', 'approved', 'rejected') NOT NULL DEFAULT 'pending',
    approved_team_id BIGINT UNSIGNED NULL,
    notes VARCHAR(500) NULL,
    reviewed_by_user_id BIGINT UNSIGNED NULL,
    reviewed_at_utc DATETIME NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_reg_sub_uuid (uuid),
    KEY idx_reg_sub_org_status (organization_id, status, created_at),
    CONSTRAINT fk_reg_sub_tourn
        FOREIGN KEY (organization_id, tournament_id) REFERENCES tournaments (organization_id, id) ON DELETE RESTRICT,
    CONSTRAINT fk_reg_sub_link
        FOREIGN KEY (registration_link_id) REFERENCES team_registration_links (id) ON DELETE RESTRICT,
    CONSTRAINT fk_reg_sub_reviewer
        FOREIGN KEY (reviewed_by_user_id) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS tournament_sponsors (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    uuid CHAR(36) NOT NULL,
    organization_id BIGINT UNSIGNED NOT NULL,
    tournament_id BIGINT UNSIGNED NULL,
    name VARCHAR(150) NOT NULL,
    tagline VARCHAR(180) NULL,
    website_url VARCHAR(500) NULL,
    logo_color CHAR(7) NOT NULL DEFAULT '#0B1F4D',
    tier ENUM('title', 'gold', 'silver', 'partner') NOT NULL DEFAULT 'partner',
    sort_order INT UNSIGNED NOT NULL DEFAULT 0,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_tourn_sponsors_uuid (uuid),
    KEY idx_tourn_sponsors_org (organization_id, is_active, sort_order),
    CONSTRAINT fk_tourn_sponsors_org
        FOREIGN KEY (organization_id) REFERENCES organizations (id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS tournament_finances (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    uuid CHAR(36) NOT NULL,
    organization_id BIGINT UNSIGNED NOT NULL,
    tournament_id BIGINT UNSIGNED NULL,
    entry_type ENUM('income', 'expense') NOT NULL DEFAULT 'income',
    category VARCHAR(80) NOT NULL DEFAULT 'entry_fee',
    title VARCHAR(180) NOT NULL,
    amount DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    payment_status ENUM('paid', 'pending') NOT NULL DEFAULT 'paid',
    entry_date DATE NOT NULL,
    notes VARCHAR(500) NULL,
    created_by_user_id BIGINT UNSIGNED NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_tourn_fin_uuid (uuid),
    KEY idx_tourn_fin_org_date (organization_id, entry_date, entry_type),
    CONSTRAINT fk_tourn_fin_org
        FOREIGN KEY (organization_id) REFERENCES organizations (id) ON DELETE RESTRICT,
    CONSTRAINT fk_tourn_fin_creator
        FOREIGN KEY (created_by_user_id) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS broadcast_director_state (
    match_id BIGINT UNSIGNED NOT NULL,
    organization_id BIGINT UNSIGNED NOT NULL,
    active_slate ENUM('scorebar', 'toss', 'playing_xi', 'partnership', 'bowler', 'sponsor', 'hidden') NOT NULL DEFAULT 'scorebar',
    show_sponsor_strip TINYINT(1) NOT NULL DEFAULT 1,
    stream_started_at_utc DATETIME NULL,
    updated_by_user_id BIGINT UNSIGNED NULL,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (match_id),
    KEY idx_bds_org (organization_id),
    CONSTRAINT fk_bds_match
        FOREIGN KEY (organization_id, match_id) REFERENCES matches (organization_id, id) ON DELETE RESTRICT,
    CONSTRAINT fk_bds_updater
        FOREIGN KEY (updated_by_user_id) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS match_highlights (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    uuid CHAR(36) NOT NULL,
    organization_id BIGINT UNSIGNED NOT NULL,
    match_id BIGINT UNSIGNED NOT NULL,
    ball_event_id BIGINT UNSIGNED NULL,
    event_kind ENUM('four', 'six', 'wicket', 'milestone', 'custom') NOT NULL DEFAULT 'custom',
    over_label VARCHAR(16) NULL,
    title VARCHAR(180) NOT NULL,
    description VARCHAR(400) NULL,
    video_offset_seconds INT UNSIGNED NOT NULL DEFAULT 0,
    created_by_user_id BIGINT UNSIGNED NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_match_highlights_uuid (uuid),
    KEY idx_match_highlights_match (organization_id, match_id, video_offset_seconds),
    CONSTRAINT fk_mh_match
        FOREIGN KEY (organization_id, match_id) REFERENCES matches (organization_id, id) ON DELETE RESTRICT,
    CONSTRAINT fk_mh_creator
        FOREIGN KEY (created_by_user_id) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
