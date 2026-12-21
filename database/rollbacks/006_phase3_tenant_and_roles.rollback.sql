-- Rollback for 006_phase3_tenant_and_roles.sql
-- WARNING: Run ONLY on a disposable test database or after verified backup.

DROP TABLE IF EXISTS organization_invitations;
