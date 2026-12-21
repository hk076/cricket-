-- =============================================================================
-- Phase 1 Integrity Verification Script (DISPOSABLE TEST DATABASE ONLY)
-- Verifies tables, engine, charset, foreign keys, and unique constraints.
-- =============================================================================

-- 1. List all application tables with engine & collation
SELECT TABLE_NAME, ENGINE, TABLE_COLLATION
FROM information_schema.TABLES
WHERE TABLE_SCHEMA = DATABASE()
ORDER BY TABLE_NAME;

-- 2. Count foreign keys created in this schema
SELECT TABLE_NAME, COUNT(*) AS fk_count
FROM information_schema.TABLE_CONSTRAINTS
WHERE TABLE_SCHEMA = DATABASE()
  AND CONSTRAINT_TYPE = 'FOREIGN KEY'
GROUP BY TABLE_NAME
ORDER BY TABLE_NAME;

-- 3. Verify no non-InnoDB or non-utf8mb4 tables exist
SELECT TABLE_NAME, ENGINE, TABLE_COLLATION
FROM information_schema.TABLES
WHERE TABLE_SCHEMA = DATABASE()
  AND (ENGINE <> 'InnoDB' OR TABLE_COLLATION NOT LIKE 'utf8mb4%');

-- 4. Verify UUID uniqueness indexes exist on public-facing tables
SELECT TABLE_NAME, INDEX_NAME
FROM information_schema.STATISTICS
WHERE TABLE_SCHEMA = DATABASE()
  AND COLUMN_NAME = 'uuid'
  AND NON_UNIQUE = 0
ORDER BY TABLE_NAME;

-- 5. Expected negative test (run manually; MUST FAIL with FK error 1452):
-- Assign Org B's team into Org A's tournament:
-- SET @org_a   := (SELECT id FROM organizations WHERE slug = 'runija-cricket-dev');
-- SET @org_b   := (SELECT id FROM organizations WHERE slug = 'malwa-sports-dev');
-- SET @tourn_a := (SELECT id FROM tournaments WHERE organization_id = @org_a LIMIT 1);
-- SET @team_b  := (SELECT id FROM teams WHERE organization_id = @org_b LIMIT 1);
-- INSERT INTO tournament_teams (uuid, organization_id, tournament_id, team_id)
-- VALUES (UUID(), @org_a, @tourn_a, @team_b);
-- Expected: ERROR 1452 (23000): Cannot add or update a child row: a foreign key constraint fails (`fk_tourn_teams_team`)
