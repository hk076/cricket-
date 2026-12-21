-- =============================================================================
-- Migration: 005_phase2_auth_extensions.sql
-- Project:   Cricket Tournament Management Platform (HK COMPUTERS – RUNIJA)
-- Purpose:   Adds email_verified_at to users, email_verifications token table,
--            and login_history audit table for Phase 2 Authentication.
-- Note:      Does NOT mix organization roles/permissions into auth tables.
--            Reuses existing user_sessions and password_resets from Migration 002.
-- Engine:    MySQL 8.0+ / MariaDB 10.6+ (InnoDB, utf8mb4)
-- =============================================================================

ALTER TABLE users
    ADD COLUMN email_verified_at DATETIME NULL AFTER email;

CREATE TABLE IF NOT EXISTS email_verifications (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    user_id BIGINT UNSIGNED NOT NULL,
    email VARCHAR(191) NOT NULL,
    token_hash CHAR(64) NOT NULL,
    expires_at DATETIME NOT NULL,
    verified_at DATETIME NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_email_verifications_token_hash (token_hash),
    KEY idx_email_verifications_user (user_id, verified_at),
    KEY idx_email_verifications_expires (expires_at),
    CONSTRAINT fk_email_verifications_user
        FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS login_history (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    user_id BIGINT UNSIGNED NULL,
    email_attempted VARCHAR(191) NOT NULL,
    succeeded TINYINT(1) NOT NULL DEFAULT 0,
    failure_reason VARCHAR(80) NULL,
    ip_address VARCHAR(45) NULL,
    user_agent VARCHAR(255) NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_login_history_user_created (user_id, created_at),
    KEY idx_login_history_email_created (email_attempted, created_at),
    KEY idx_login_history_ip_created (ip_address, created_at),
    CONSTRAINT fk_login_history_user
        FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
