-- =============================================================================
-- Base Seed: 001_dev_roles_and_permissions.sql
-- Safe system catalog seed for Roles & Permissions (idempotent via INSERT IGNORE).
-- =============================================================================

INSERT IGNORE INTO roles (slug, name, scope, description, is_system) VALUES
('super_admin',     'Platform Super Admin', 'platform',     'Manages platform-wide tenants, plans, and security.', 1),
('org_admin',       'Organizer Admin',      'organization', 'Full administration inside a single organization.', 1),
('tournament_mgr',  'Tournament Manager',   'organization', 'Creates and manages tournaments, schedules, teams, and rules.', 1),
('scorer',          'Official Scorer',      'organization', 'Records live ball-by-ball scoring for assigned matches.', 1),
('viewer',          'Organization Viewer',  'organization', 'Read-only access to organization dashboards and reports.', 1);

INSERT IGNORE INTO permissions (slug, name, module) VALUES
('platform.organizations.manage', 'Manage all organizations',       'platform'),
('platform.plans.manage',         'Manage subscription plans',      'platform'),
('org.settings.manage',           'Manage organization settings',   'organization'),
('org.members.manage',            'Manage organization members',    'organization'),
('tournaments.view',              'View tournaments',               'tournaments'),
('tournaments.manage',            'Create and edit tournaments',    'tournaments'),
('teams.manage',                  'Manage teams and players',       'teams'),
('matches.manage',                'Schedule and configure matches', 'matches'),
('scoring.live',                  'Record live ball-by-ball score', 'scoring'),
('scoring.correct',               'Undo or correct recorded balls', 'scoring'),
('overlay.tokens.manage',         'Generate/revoke OBS tokens',     'overlay'),
('audit.view',                    'View organization audit logs',   'audit');

-- Organizer Admin: all organization-scoped permissions
INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id
FROM roles r
JOIN permissions p ON p.module <> 'platform'
WHERE r.slug = 'org_admin';

-- Tournament Manager
INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id
FROM roles r
JOIN permissions p ON p.slug IN (
    'tournaments.view', 'tournaments.manage', 'teams.manage',
    'matches.manage', 'overlay.tokens.manage'
)
WHERE r.slug = 'tournament_mgr';

-- Official Scorer
INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id
FROM roles r
JOIN permissions p ON p.slug IN ('tournaments.view', 'scoring.live', 'scoring.correct')
WHERE r.slug = 'scorer';

-- Viewer
INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id
FROM roles r
JOIN permissions p ON p.slug IN ('tournaments.view')
WHERE r.slug = 'viewer';

-- Note: Default subscription_plans are seeded in 002_dev_sample_data.sql
-- (after Migration 002 adds the NOT NULL uuid column).

