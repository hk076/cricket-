-- =============================================================================
-- Migration: 006_phase3_tenant_and_roles.sql
-- Project:   Cricket Tournament Management Platform (HK COMPUTERS – RUNIJA)
-- Purpose:   Adds organization_invitations table for secure tenant member
--            onboarding (SHA-256 hashed single-use invite tokens).
-- Engine:    MySQL 8.0+ / MariaDB 10.6+ (InnoDB, utf8mb4)
-- =============================================================================

CREATE TABLE IF NOT EXISTS organization_invitations (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    uuid CHAR(36) NOT NULL,
    organization_id BIGINT UNSIGNED NOT NULL,
    email VARCHAR(191) NOT NULL,
    role_id BIGINT UNSIGNED NOT NULL,
    token_hash CHAR(64) NOT NULL,
    invited_by_user_id BIGINT UNSIGNED NULL,
    expires_at DATETIME NOT NULL,
    accepted_at DATETIME NULL,
    revoked_at DATETIME NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_org_inv_uuid (uuid),
    UNIQUE KEY uq_org_inv_token_hash (token_hash),
    KEY idx_org_inv_org_email (organization_id, email),
    KEY idx_org_inv_expires (expires_at),
    CONSTRAINT fk_org_inv_org
        FOREIGN KEY (organization_id) REFERENCES organizations (id) ON DELETE RESTRICT,
    CONSTRAINT fk_org_inv_role
        FOREIGN KEY (role_id) REFERENCES roles (id) ON DELETE RESTRICT,
    CONSTRAINT fk_org_inv_inviter
        FOREIGN KEY (invited_by_user_id) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
