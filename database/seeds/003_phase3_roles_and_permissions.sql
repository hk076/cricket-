-- =============================================================================
-- Seed: 003_phase3_roles_and_permissions.sql
-- Complete 9-Role Multi-Tenant RBAC Catalog (idempotent INSERT IGNORE).
-- Strictly separates platform-level permissions from organization permissions.
-- =============================================================================

INSERT IGNORE INTO roles (slug, name, scope, description, is_system) VALUES
('super_admin',       'Platform Super Admin', 'platform',     'Platform-wide administration across organizations, status, plans, and audits.', 1),
('org_owner',         'Organization Owner',   'organization', 'Highest authority inside a single organization including settings and ownership.', 1),
('org_admin',         'Organizer Admin',      'organization', 'Administrative management of an organization, members, and events.', 1),
('tournament_mgr',    'Tournament Manager',   'organization', 'Manages tournaments, formats, schedules, and standings.', 1),
('match_mgr',         'Match Manager',        'organization', 'Manages match assignments, toss, officials, and match status.', 1),
('scorer',            'Scorer',               'organization', 'Records and corrects live ball-by-ball scoring for assigned matches.', 1),
('assistant_scorer',  'Assistant Scorer',     'organization', 'Assists live scoring without destructive correction rights.', 1),
('team_mgr',          'Team Manager',         'organization', 'Manages assigned team roster and player details.', 1),
('player',            'Player',               'organization', 'Read-only access to assigned organization, team, and match information.', 1);

-- Platform-level permissions (module = 'platform')
INSERT IGNORE INTO permissions (slug, name, module) VALUES
('platform.dashboard.view',       'View Platform Admin dashboard',        'platform'),
('platform.organizations.manage', 'View and manage all organizations',    'platform'),
('platform.organizations.status', 'Change organization status',           'platform'),
('platform.plans.manage',         'Manage subscription plans',            'platform'),
('platform.audit.view',           'View platform-wide audit logs',        'platform');

-- Organization-level permissions (module <> 'platform')
INSERT IGNORE INTO permissions (slug, name, module) VALUES
('org.profile.view',      'View organization profile',          'organization'),
('org.settings.manage',   'Manage organization settings',       'organization'),
('org.logo.manage',       'Upload organization logo',           'organization'),
('org.members.view',      'View organization members',          'organization'),
('org.members.invite',    'Invite users to organization',       'organization'),
('org.members.manage',    'Assign roles and remove members',    'organization'),
('tournaments.view',      'View tournaments',                   'tournaments'),
('tournaments.manage',    'Create and edit tournaments',        'tournaments'),
('teams.manage',          'Manage teams and players',           'teams'),
('matches.manage',        'Schedule and manage matches',        'matches'),
('scoring.live',          'Record live ball-by-ball score',     'scoring'),
('scoring.assist',        'Assist live match scoring',          'scoring'),
('scoring.correct',       'Undo or correct recorded balls',     'scoring'),
('overlay.tokens.manage', 'Generate/revoke OBS overlay tokens', 'overlay'),
('audit.view',            'View organization audit logs',       'audit');

-- Platform Super Admin: platform permissions ONLY (explicit separation)
INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id
FROM roles r
JOIN permissions p ON p.module = 'platform'
WHERE r.slug = 'super_admin';

-- Organization Owner: all organization-scoped permissions (never platform)
INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id
FROM roles r
JOIN permissions p ON p.module <> 'platform'
WHERE r.slug = 'org_owner';

-- Organizer Admin: all organization-scoped permissions (never platform)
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
    'org.profile.view', 'org.members.view', 'tournaments.view',
    'tournaments.manage', 'teams.manage', 'matches.manage', 'overlay.tokens.manage'
)
WHERE r.slug = 'tournament_mgr';

-- Match Manager
INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id
FROM roles r
JOIN permissions p ON p.slug IN (
    'org.profile.view', 'tournaments.view', 'matches.manage', 'overlay.tokens.manage'
)
WHERE r.slug = 'match_mgr';

-- Scorer
INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id
FROM roles r
JOIN permissions p ON p.slug IN (
    'org.profile.view', 'tournaments.view', 'scoring.live', 'scoring.assist', 'scoring.correct'
)
WHERE r.slug = 'scorer';

-- Assistant Scorer
INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id
FROM roles r
JOIN permissions p ON p.slug IN (
    'org.profile.view', 'tournaments.view', 'scoring.assist'
)
WHERE r.slug = 'assistant_scorer';

-- Team Manager
INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id
FROM roles r
JOIN permissions p ON p.slug IN (
    'org.profile.view', 'tournaments.view', 'teams.manage'
)
WHERE r.slug = 'team_mgr';

-- Player
INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id
FROM roles r
JOIN permissions p ON p.slug IN (
    'org.profile.view', 'tournaments.view'
)
WHERE r.slug = 'player';
