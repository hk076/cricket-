-- Rollback for 005_phase2_auth_extensions.sql
-- WARNING: Run ONLY on a disposable test database or after verified backup.

DROP TABLE IF EXISTS login_history;
DROP TABLE IF EXISTS email_verifications;

ALTER TABLE users
    DROP COLUMN email_verified_at;
