-- Rollback for 002_phase1_core_extensions.sql
-- WARNING: Run ONLY on a disposable test database or after verified backup.
-- Run 004 and 003 rollbacks first.

DROP TABLE IF EXISTS system_settings;
DROP TABLE IF EXISTS push_subscriptions;
DROP TABLE IF EXISTS notifications;
DROP TABLE IF EXISTS payments;
DROP TABLE IF EXISTS media_files;
DROP TABLE IF EXISTS password_resets;
DROP TABLE IF EXISTS user_sessions;

ALTER TABLE organization_subscriptions
    DROP INDEX uq_org_subs_org_id,
    DROP INDEX uq_org_subs_uuid,
    DROP COLUMN uuid;

ALTER TABLE subscription_plans
    DROP INDEX uq_subscription_plans_uuid,
    DROP COLUMN uuid;

ALTER TABLE organization_members
    DROP INDEX uq_org_members_uuid,
    DROP COLUMN uuid;

ALTER TABLE users
    DROP INDEX uq_users_uuid,
    DROP COLUMN uuid;

ALTER TABLE organizations
    DROP INDEX uq_organizations_uuid,
    DROP COLUMN uuid;
