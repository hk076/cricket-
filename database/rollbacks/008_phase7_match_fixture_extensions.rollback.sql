-- =============================================================================
-- Rollback: 008_phase7_match_fixture_extensions.rollback.sql
-- Project:  Cricket Tournament Management Platform (HK COMPUTERS – RUNIJA)
-- =============================================================================

ALTER TABLE matches
    DROP INDEX uq_matches_fixture_key,
    DROP COLUMN status_notes,
    DROP COLUMN fixture_key,
    DROP COLUMN fixture_round;

-- Remove match_manager entries before shrinking ENUM
DELETE FROM match_officials WHERE official_role = 'match_manager';

ALTER TABLE match_officials
    MODIFY COLUMN official_role ENUM(
        'on_field_umpire_1',
        'on_field_umpire_2',
        'third_umpire',
        'match_referee',
        'primary_scorer',
        'assistant_scorer',
        'commentator'
    ) NOT NULL;
