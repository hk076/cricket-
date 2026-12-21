-- =============================================================================
-- Migration: 008_phase7_match_fixture_extensions.sql
-- Project:   Cricket Tournament Management Platform (HK COMPUTERS – RUNIJA)
-- Purpose:   Additive Phase 7 extensions for match scheduling metadata,
--            DB-enforced fixture deduplication key, status notes, and
--            match_manager official role.
-- Engine:    MySQL 8.0+ / MariaDB 10.6+ (InnoDB, utf8mb4)
-- =============================================================================

-- Allow Match Manager to be assigned directly in match_officials
ALTER TABLE match_officials
    MODIFY COLUMN official_role ENUM(
        'on_field_umpire_1',
        'on_field_umpire_2',
        'third_umpire',
        'match_referee',
        'match_manager',
        'primary_scorer',
        'assistant_scorer',
        'commentator'
    ) NOT NULL;

-- Track fixture round, deterministic deduplication key, and reschedule/cancel notes
ALTER TABLE matches
    ADD COLUMN fixture_round SMALLINT UNSIGNED NULL AFTER match_number,
    ADD COLUMN fixture_key VARCHAR(120) NULL AFTER title,
    ADD COLUMN status_notes VARCHAR(255) NULL AFTER result_summary,
    ADD UNIQUE KEY uq_matches_fixture_key (organization_id, tournament_id, fixture_key);
