-- =============================================================================
-- Migration: 002_phase1_core_extensions.sql
-- Project:   Cricket Tournament Management Platform (HK COMPUTERS – RUNIJA)
-- Purpose:   Adds public UUID identifiers to Phase 0 core tables and creates
--            remaining core tables: user_sessions, password_resets,
--            notifications, push_subscriptions, payments, system_settings,
--            and media_files.
-- Note:      Does NOT drop tables or modify existing data destructively.
--            Reuses existing organization_members (Organization Users) and
--            organization_subscriptions (Subscriptions) for compatibility.
-- Engine:    MySQL 8.0+ / MariaDB 10.6+ (InnoDB, utf8mb4)
-- =============================================================================

-- 1. Add public UUID columns safely to Phase 0 core tables
ALTER TABLE organizations
    ADD COLUMN uuid CHAR(36) NULL AFTER id;
UPDATE organizations SET uuid = UUID() WHERE uuid IS NULL;
ALTER TABLE organizations
    MODIFY COLUMN uuid CHAR(36) NOT NULL,
    ADD UNIQUE KEY uq_organizations_uuid (uuid);

ALTER TABLE users
    ADD COLUMN uuid CHAR(36) NULL AFTER id;
UPDATE users SET uuid = UUID() WHERE uuid IS NULL;
ALTER TABLE users
    MODIFY COLUMN uuid CHAR(36) NOT NULL,
    ADD UNIQUE KEY uq_users_uuid (uuid);

ALTER TABLE organization_members
    ADD COLUMN uuid CHAR(36) NULL AFTER id;
UPDATE organization_members SET uuid = UUID() WHERE uuid IS NULL;
ALTER TABLE organization_members
    MODIFY COLUMN uuid CHAR(36) NOT NULL,
    ADD UNIQUE KEY uq_org_members_uuid (uuid);

ALTER TABLE subscription_plans
    ADD COLUMN uuid CHAR(36) NULL AFTER id;
UPDATE subscription_plans SET uuid = UUID() WHERE uuid IS NULL;
ALTER TABLE subscription_plans
    MODIFY COLUMN uuid CHAR(36) NOT NULL,
    ADD UNIQUE KEY uq_subscription_plans_uuid (uuid);

ALTER TABLE organization_subscriptions
    ADD COLUMN uuid CHAR(36) NULL AFTER id;
UPDATE organization_subscriptions SET uuid = UUID() WHERE uuid IS NULL;
ALTER TABLE organization_subscriptions
    MODIFY COLUMN uuid CHAR(36) NOT NULL,
    ADD UNIQUE KEY uq_org_subs_uuid (uuid),
    ADD UNIQUE KEY uq_org_subs_org_id (organization_id, id);

-- 2. User Sessions (server-side session & device tracking; hashed token only)
CREATE TABLE IF NOT EXISTS user_sessions (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    uuid CHAR(36) NOT NULL,
    user_id BIGINT UNSIGNED NOT NULL,
    active_organization_id BIGINT UNSIGNED NULL,
    session_token_hash CHAR(64) NOT NULL,
    ip_address VARCHAR(45) NULL,
    user_agent VARCHAR(255) NULL,
    device_label VARCHAR(120) NULL,
    last_activity_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    expires_at DATETIME NOT NULL,
    revoked_at DATETIME NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_user_sessions_uuid (uuid),
    UNIQUE KEY uq_user_sessions_token_hash (session_token_hash),
    KEY idx_user_sessions_user_active (user_id, revoked_at, expires_at),
    KEY idx_user_sessions_expires (expires_at),
    CONSTRAINT fk_user_sessions_user
        FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE,
    CONSTRAINT fk_user_sessions_org
        FOREIGN KEY (active_organization_id) REFERENCES organizations (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 3. Password Resets (hashed single-use token only)
CREATE TABLE IF NOT EXISTS password_resets (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    user_id BIGINT UNSIGNED NOT NULL,
    email VARCHAR(191) NOT NULL,
    token_hash CHAR(64) NOT NULL,
    expires_at DATETIME NOT NULL,
    used_at DATETIME NULL,
    requested_ip VARCHAR(45) NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_password_resets_token_hash (token_hash),
    KEY idx_password_resets_email (email),
    KEY idx_password_resets_expires (expires_at),
    CONSTRAINT fk_password_resets_user
        FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 4. Media Files (tenant-scoped uploaded assets: logos, photos, banners)
CREATE TABLE IF NOT EXISTS media_files (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    uuid CHAR(36) NOT NULL,
    organization_id BIGINT UNSIGNED NULL,
    uploaded_by_user_id BIGINT UNSIGNED NULL,
    purpose ENUM('org_logo', 'team_logo', 'player_photo', 'tournament_banner', 'venue_photo', 'sponsor_logo', 'other') NOT NULL DEFAULT 'other',
    storage_disk VARCHAR(32) NOT NULL DEFAULT 'local',
    storage_path VARCHAR(255) NOT NULL,
    original_filename VARCHAR(255) NOT NULL,
    mime_type VARCHAR(100) NOT NULL,
    file_size_bytes BIGINT UNSIGNED NOT NULL,
    sha256_checksum CHAR(64) NULL,
    visibility ENUM('public', 'private') NOT NULL DEFAULT 'public',
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_media_files_uuid (uuid),
    UNIQUE KEY uq_media_files_org_id (organization_id, id),
    KEY idx_media_files_org_purpose (organization_id, purpose),
    CONSTRAINT fk_media_files_org
        FOREIGN KEY (organization_id) REFERENCES organizations (id) ON DELETE RESTRICT,
    CONSTRAINT fk_media_files_user
        FOREIGN KEY (uploaded_by_user_id) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 5. Payments (scaffold for future subscription billing; no gateway logic yet)
CREATE TABLE IF NOT EXISTS payments (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    uuid CHAR(36) NOT NULL,
    organization_id BIGINT UNSIGNED NOT NULL,
    subscription_id BIGINT UNSIGNED NULL,
    provider VARCHAR(50) NOT NULL DEFAULT 'manual',
    provider_payment_id VARCHAR(191) NULL,
    amount_minor BIGINT UNSIGNED NOT NULL,
    currency CHAR(3) NOT NULL DEFAULT 'INR',
    status ENUM('pending', 'authorized', 'paid', 'failed', 'refunded') NOT NULL DEFAULT 'pending',
    payment_method VARCHAR(60) NULL,
    paid_at DATETIME NULL,
    metadata_json JSON NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_payments_uuid (uuid),
    UNIQUE KEY uq_payments_provider_ref (provider, provider_payment_id),
    KEY idx_payments_org_status (organization_id, status, created_at),
    CONSTRAINT fk_payments_org
        FOREIGN KEY (organization_id) REFERENCES organizations (id) ON DELETE RESTRICT,
    CONSTRAINT fk_payments_subscription
        FOREIGN KEY (organization_id, subscription_id) REFERENCES organization_subscriptions (organization_id, id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 6. Notifications (in-app & multi-channel user/tenant notifications)
CREATE TABLE IF NOT EXISTS notifications (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    uuid CHAR(36) NOT NULL,
    organization_id BIGINT UNSIGNED NULL,
    user_id BIGINT UNSIGNED NOT NULL,
    type VARCHAR(80) NOT NULL,
    title VARCHAR(180) NOT NULL,
    body TEXT NOT NULL,
    data_json JSON NULL,
    read_at DATETIME NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_notifications_uuid (uuid),
    KEY idx_notifications_user_unread (user_id, read_at, created_at),
    KEY idx_notifications_org (organization_id, created_at),
    CONSTRAINT fk_notifications_org
        FOREIGN KEY (organization_id) REFERENCES organizations (id) ON DELETE CASCADE,
    CONSTRAINT fk_notifications_user
        FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 7. Push Subscriptions (Web Push / PWA endpoints)
CREATE TABLE IF NOT EXISTS push_subscriptions (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    uuid CHAR(36) NOT NULL,
    organization_id BIGINT UNSIGNED NULL,
    user_id BIGINT UNSIGNED NOT NULL,
    endpoint_hash CHAR(64) NOT NULL,
    endpoint_url VARCHAR(500) NOT NULL,
    public_key VARCHAR(255) NOT NULL,
    auth_token VARCHAR(255) NOT NULL,
    device_label VARCHAR(120) NULL,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    last_used_at DATETIME NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_push_subs_uuid (uuid),
    UNIQUE KEY uq_push_subs_endpoint_hash (endpoint_hash),
    KEY idx_push_subs_user_active (user_id, is_active),
    CONSTRAINT fk_push_subs_org
        FOREIGN KEY (organization_id) REFERENCES organizations (id) ON DELETE CASCADE,
    CONSTRAINT fk_push_subs_user
        FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 8. System Settings (global platform settings + optional org overrides)
CREATE TABLE IF NOT EXISTS system_settings (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    organization_id BIGINT UNSIGNED NULL,
    org_scope_id BIGINT UNSIGNED GENERATED ALWAYS AS (COALESCE(organization_id, 0)) STORED,
    setting_group VARCHAR(64) NOT NULL DEFAULT 'general',
    setting_key VARCHAR(120) NOT NULL,
    setting_value TEXT NULL,
    value_type ENUM('string', 'int', 'bool', 'json') NOT NULL DEFAULT 'string',
    is_public TINYINT(1) NOT NULL DEFAULT 0,
    updated_by_user_id BIGINT UNSIGNED NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_system_settings_scope_key (org_scope_id, setting_group, setting_key),
    KEY idx_system_settings_org (organization_id),
    CONSTRAINT fk_system_settings_org
        FOREIGN KEY (organization_id) REFERENCES organizations (id) ON DELETE CASCADE,
    CONSTRAINT fk_system_settings_updater
        FOREIGN KEY (updated_by_user_id) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
