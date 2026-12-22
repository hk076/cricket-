<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Core\Database;
use PDO;
use RuntimeException;
use Throwable;

/**
 * Platform Super Admin cross-organization data access.
 * Only ever called behind PlatformAdminMiddleware.
 *
 * Every entity is described by a whitelist (table, list columns, editable fields);
 * no table or column name is ever taken from request input.
 */
final class SuperAdminRepository
{
    /** @return array<string, array<string, mixed>> */
    public static function entities(): array
    {
        $status3 = ['active', 'inactive', 'archived'];
        return [
            'organizations' => [
                'label' => 'Organizations', 'label_hi' => 'संगठन', 'table' => 'organizations', 'org_scoped' => false,
                'title_col' => 'name',
                'list' => ['name' => 'Name', 'slug' => 'Slug', 'status' => 'Status', 'members_count' => 'Members', 'tournaments_count' => 'Tournaments', 'created_at' => 'Created (UTC)'],
                'select_extra' => '(SELECT COUNT(*) FROM organization_members om WHERE om.organization_id = x.id) AS members_count,
                                   (SELECT COUNT(*) FROM tournaments tt WHERE tt.organization_id = x.id) AS tournaments_count',
                'search' => ['x.name', 'x.slug', 'x.email'],
                'fields' => [
                    'name'     => ['type' => 'text', 'label' => 'Name', 'required' => true, 'max' => 150],
                    'email'    => ['type' => 'email', 'label' => 'Email', 'max' => 191],
                    'phone'    => ['type' => 'text', 'label' => 'Phone', 'max' => 30],
                    'timezone' => ['type' => 'text', 'label' => 'Timezone', 'required' => true, 'max' => 64],
                    'status'   => ['type' => 'enum', 'label' => 'Status', 'options' => ['active', 'suspended', 'pending', 'archived']],
                ],
            ],
            'users' => [
                'label' => 'Users', 'label_hi' => 'उपयोगकर्ता', 'table' => 'users', 'org_scoped' => false,
                'title_col' => 'email',
                'list' => ['full_name' => 'Name', 'email' => 'Email', 'status' => 'Status', 'is_super_admin' => 'Super Admin', 'memberships' => 'Organizations / Roles', 'last_login_at' => 'Last Login (UTC)'],
                'select_extra' => "(SELECT GROUP_CONCAT(CONCAT(o2.name, ' · ', r2.name) ORDER BY o2.name SEPARATOR ' | ')
                                    FROM organization_members om2
                                    INNER JOIN organizations o2 ON o2.id = om2.organization_id
                                    INNER JOIN roles r2 ON r2.id = om2.role_id
                                    WHERE om2.user_id = x.id) AS memberships",
                'search' => ['x.full_name', 'x.email', 'x.phone'],
                'fields' => [
                    'full_name' => ['type' => 'text', 'label' => 'Full name', 'required' => true, 'max' => 150],
                    'email'     => ['type' => 'email', 'label' => 'Email', 'required' => true, 'max' => 191],
                    'phone'     => ['type' => 'text', 'label' => 'Phone', 'max' => 30],
                    'status'    => ['type' => 'enum', 'label' => 'Status', 'options' => ['active', 'invited', 'suspended']],
                ],
            ],
            'tournaments' => [
                'label' => 'Tournaments', 'label_hi' => 'टूर्नामेंट', 'table' => 'tournaments', 'org_scoped' => true,
                'title_col' => 'name',
                'list' => ['name' => 'Name', 'org_name' => 'Organization', 'format' => 'Format', 'status' => 'Status', 'overs_per_innings' => 'Overs', 'start_date' => 'Start'],
                'search' => ['x.name', 'x.short_name', 'x.season_label'],
                'public_url' => '/series/{uuid}',
                'fields' => [
                    'name'              => ['type' => 'text', 'label' => 'Name', 'required' => true, 'max' => 180],
                    'short_name'        => ['type' => 'text', 'label' => 'Short name', 'max' => 40],
                    'season_label'      => ['type' => 'text', 'label' => 'Season', 'max' => 40],
                    'format'            => ['type' => 'enum', 'label' => 'Format', 'options' => ['league', 'knockout', 'group_knockout', 'ipl_playoffs', 'custom']],
                    'ball_type'         => ['type' => 'enum', 'label' => 'Ball type', 'options' => ['tennis', 'leather', 'soft_ball', 'other']],
                    'overs_per_innings' => ['type' => 'int', 'label' => 'Overs per innings', 'required' => true, 'min' => 1, 'max' => 90],
                    'status'            => ['type' => 'enum', 'label' => 'Status', 'options' => ['draft', 'registration', 'live', 'completed', 'archived']],
                    'visibility'        => ['type' => 'enum', 'label' => 'Visibility', 'options' => ['public', 'unlisted', 'private']],
                    'start_date'        => ['type' => 'date', 'label' => 'Start date'],
                    'end_date'          => ['type' => 'date', 'label' => 'End date'],
                ],
            ],
            'teams' => [
                'label' => 'Teams', 'label_hi' => 'टीमें', 'table' => 'teams', 'org_scoped' => true,
                'title_col' => 'name',
                'list' => ['name' => 'Name', 'short_name' => 'Short', 'org_name' => 'Organization', 'city' => 'City', 'status' => 'Status'],
                'search' => ['x.name', 'x.short_name', 'x.city'],
                'public_url' => '/team/{uuid}',
                'fields' => [
                    'name'          => ['type' => 'text', 'label' => 'Name', 'required' => true, 'max' => 150],
                    'short_name'    => ['type' => 'text', 'label' => 'Short name', 'required' => true, 'max' => 16],
                    'city'          => ['type' => 'text', 'label' => 'City', 'max' => 100],
                    'manager_name'  => ['type' => 'text', 'label' => 'Manager', 'max' => 120],
                    'manager_phone' => ['type' => 'text', 'label' => 'Manager phone', 'max' => 30],
                    'status'        => ['type' => 'enum', 'label' => 'Status', 'options' => $status3],
                ],
            ],
            'players' => [
                'label' => 'Players', 'label_hi' => 'खिलाड़ी', 'table' => 'players', 'org_scoped' => true,
                'title_col' => 'full_name',
                'list' => ['full_name' => 'Name', 'org_name' => 'Organization', 'player_role' => 'Role', 'jersey_number' => 'Jersey', 'city' => 'City', 'status' => 'Status'],
                'search' => ['x.full_name', 'x.display_name', 'x.phone', 'x.city'],
                'public_url' => '/player/{uuid}',
                'fields' => [
                    'full_name'     => ['type' => 'text', 'label' => 'Full name', 'required' => true, 'max' => 150],
                    'display_name'  => ['type' => 'text', 'label' => 'Display name', 'max' => 80],
                    'jersey_number' => ['type' => 'int', 'label' => 'Jersey number', 'min' => 0, 'max' => 999],
                    'player_role'   => ['type' => 'enum', 'label' => 'Role', 'options' => ['batter', 'bowler', 'all_rounder', 'wicket_keeper']],
                    'batting_style' => ['type' => 'enum', 'label' => 'Batting', 'options' => ['right_hand', 'left_hand', 'unknown']],
                    'bowling_style' => ['type' => 'text', 'label' => 'Bowling style', 'max' => 80],
                    'phone'         => ['type' => 'text', 'label' => 'Phone', 'max' => 30],
                    'city'          => ['type' => 'text', 'label' => 'City', 'max' => 100],
                    'status'        => ['type' => 'enum', 'label' => 'Status', 'options' => $status3],
                ],
            ],
            'venues' => [
                'label' => 'Venues', 'label_hi' => 'मैदान', 'table' => 'venues', 'org_scoped' => true,
                'title_col' => 'name',
                'list' => ['name' => 'Name', 'org_name' => 'Organization', 'city' => 'City', 'capacity' => 'Capacity', 'status' => 'Status'],
                'search' => ['x.name', 'x.city', 'x.address'],
                'fields' => [
                    'name'     => ['type' => 'text', 'label' => 'Name', 'required' => true, 'max' => 150],
                    'city'     => ['type' => 'text', 'label' => 'City', 'max' => 100],
                    'state'    => ['type' => 'text', 'label' => 'State', 'max' => 100],
                    'country'  => ['type' => 'text', 'label' => 'Country', 'max' => 80],
                    'address'  => ['type' => 'text', 'label' => 'Address', 'max' => 255],
                    'capacity' => ['type' => 'int', 'label' => 'Capacity', 'min' => 0, 'max' => 500000],
                    'status'   => ['type' => 'enum', 'label' => 'Status', 'options' => $status3],
                ],
            ],
            'matches' => [
                'label' => 'Matches & Fixtures', 'label_hi' => 'मैच', 'table' => 'matches', 'org_scoped' => true,
                'title_col' => 'title',
                'list' => ['fixture' => 'Fixture', 'tournament_name' => 'Tournament', 'org_name' => 'Organization', 'status' => 'Status', 'scheduled_at_utc' => 'Scheduled (UTC)', 'result_summary' => 'Result'],
                'select_extra' => "CONCAT(COALESCE(ta.short_name, '?'), ' vs ', COALESCE(tb.short_name, '?')) AS fixture, tr.name AS tournament_name",
                'joins' => 'LEFT JOIN teams ta ON ta.id = x.team_a_id LEFT JOIN teams tb ON tb.id = x.team_b_id LEFT JOIN tournaments tr ON tr.id = x.tournament_id',
                'search' => ['x.title', 'ta.name', 'tb.name', 'tr.name'],
                'public_url' => '/match/{uuid}',
                'fields' => [
                    'title'             => ['type' => 'text', 'label' => 'Title', 'max' => 180],
                    'match_number'      => ['type' => 'int', 'label' => 'Match number', 'min' => 0, 'max' => 100000],
                    'scheduled_at_utc'  => ['type' => 'datetime', 'label' => 'Scheduled (UTC)'],
                    'status'            => ['type' => 'enum', 'label' => 'Status', 'options' => ['scheduled', 'toss', 'live', 'innings_break', 'super_over', 'completed', 'tied', 'no_result', 'abandoned', 'postponed']],
                    'visibility'        => ['type' => 'enum', 'label' => 'Visibility', 'options' => ['public', 'unlisted', 'private']],
                    'result_summary'    => ['type' => 'text', 'label' => 'Result summary', 'max' => 255],
                    'status_notes'      => ['type' => 'text', 'label' => 'Status notes', 'max' => 255],
                ],
            ],
            'scorers' => [
                'label' => 'Scorers & Officials', 'label_hi' => 'स्कोरर', 'table' => 'match_officials', 'org_scoped' => true,
                'title_col' => 'official_name',
                'list' => ['official_name' => 'Name', 'user_email' => 'Login', 'official_role' => 'Role', 'match_label' => 'Match', 'org_name' => 'Organization'],
                'select_extra' => "u.email AS user_email, CONCAT(COALESCE(ta.short_name, '?'), ' vs ', COALESCE(tb.short_name, '?'), ' (M', COALESCE(mm.match_number, '-'), ')') AS match_label",
                'joins' => 'LEFT JOIN users u ON u.id = x.user_id LEFT JOIN matches mm ON mm.id = x.match_id LEFT JOIN teams ta ON ta.id = mm.team_a_id LEFT JOIN teams tb ON tb.id = mm.team_b_id',
                'search' => ['x.official_name', 'u.email', 'x.phone'],
                'fields' => [
                    'official_name' => ['type' => 'text', 'label' => 'Name', 'required' => true, 'max' => 150],
                    'official_role' => ['type' => 'enum', 'label' => 'Role', 'options' => ['primary_scorer', 'assistant_scorer', 'on_field_umpire_1', 'on_field_umpire_2', 'third_umpire', 'match_referee', 'match_manager', 'commentator']],
                    'phone'         => ['type' => 'text', 'label' => 'Phone', 'max' => 30],
                ],
            ],
            'streams' => [
                'label' => 'Streams', 'label_hi' => 'लाइव स्ट्रीम', 'table' => 'streaming_links', 'org_scoped' => true,
                'title_col' => 'label',
                'list' => ['label' => 'Label', 'platform' => 'Platform', 'match_label' => 'Match', 'org_name' => 'Organization', 'is_active' => 'Active', 'expires_at_utc' => 'Expires (UTC)'],
                'select_extra' => "CONCAT(COALESCE(ta.short_name, '?'), ' vs ', COALESCE(tb.short_name, '?')) AS match_label",
                'joins' => 'LEFT JOIN matches mm ON mm.id = x.match_id LEFT JOIN teams ta ON ta.id = mm.team_a_id LEFT JOIN teams tb ON tb.id = mm.team_b_id',
                'search' => ['x.label', 'x.stream_url'],
                'fields' => [
                    'label'          => ['type' => 'text', 'label' => 'Label', 'required' => true, 'max' => 120],
                    'platform'       => ['type' => 'enum', 'label' => 'Platform', 'options' => ['youtube', 'facebook', 'twitch', 'obs_overlay', 'custom']],
                    'stream_url'     => ['type' => 'text', 'label' => 'Stream URL', 'max' => 500],
                    'is_active'      => ['type' => 'bool', 'label' => 'Active'],
                    'is_primary'     => ['type' => 'bool', 'label' => 'Primary'],
                    'expires_at_utc' => ['type' => 'datetime', 'label' => 'Expires (UTC)'],
                ],
            ],
        ];
    }

    private function pdo(): PDO
    {
        return Database::connection();
    }

    /** @return array<string, int> */
    public function counts(): array
    {
        $out = [];
        foreach (self::entities() as $key => $cfg) {
            $out[$key] = (int) $this->pdo()->query('SELECT COUNT(*) FROM ' . $cfg['table'])->fetchColumn();
        }
        $out['live_matches'] = (int) $this->pdo()->query("SELECT COUNT(*) FROM matches WHERE status IN ('live','innings_break','super_over')")->fetchColumn();
        $out['suspended_users'] = (int) $this->pdo()->query("SELECT COUNT(*) FROM users WHERE status = 'suspended'")->fetchColumn();
        return $out;
    }

    /** @return array<int, array<string, mixed>> */
    public function listOrganizationsBrief(): array
    {
        return $this->pdo()->query('SELECT id, uuid, name, status FROM organizations ORDER BY name ASC')->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    /** @return array<int, array<string, mixed>> */
    public function listRoles(): array
    {
        return $this->pdo()->query("SELECT id, slug, name FROM roles WHERE scope = 'organization' ORDER BY id ASC")->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    /** @return array<int, array<string, mixed>> */
    public function listRows(string $entity, string $search = '', int $orgId = 0, int $limit = 200): array
    {
        $cfg = self::entities()[$entity] ?? null;
        if ($cfg === null) {
            return [];
        }
        $select = 'x.*';
        if (!empty($cfg['select_extra'])) {
            $select .= ', ' . $cfg['select_extra'];
        }
        $joins = (string) ($cfg['joins'] ?? '');
        if ($cfg['org_scoped']) {
            $select .= ', o.name AS org_name, o.uuid AS org_uuid';
            $joins .= ' LEFT JOIN organizations o ON o.id = x.organization_id';
        }
        $where = [];
        $params = [];
        if ($search !== '') {
            $or = [];
            foreach ($cfg['search'] as $i => $col) {
                $or[] = $col . ' LIKE :q' . $i;
                $params[':q' . $i] = '%' . $search . '%';
            }
            $where[] = '(' . implode(' OR ', $or) . ')';
        }
        if ($orgId > 0) {
            if ($cfg['org_scoped']) {
                $where[] = 'x.organization_id = :org_id';
                $params[':org_id'] = $orgId;
            } elseif ($entity === 'users') {
                $where[] = 'EXISTS (SELECT 1 FROM organization_members omf WHERE omf.user_id = x.id AND omf.organization_id = :org_id)';
                $params[':org_id'] = $orgId;
            } elseif ($entity === 'organizations') {
                $where[] = 'x.id = :org_id';
                $params[':org_id'] = $orgId;
            }
        }
        $sql = 'SELECT ' . $select . ' FROM ' . $cfg['table'] . ' x ' . $joins
            . ($where !== [] ? ' WHERE ' . implode(' AND ', $where) : '')
            . ' ORDER BY x.id DESC LIMIT ' . max(1, min(500, $limit));
        $stmt = $this->pdo()->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    /** @return array<string, mixed>|null */
    public function findByUuid(string $entity, string $uuid): ?array
    {
        $cfg = self::entities()[$entity] ?? null;
        if ($cfg === null || $uuid === '') {
            return null;
        }
        $select = 'x.*';
        $joins = '';
        if ($cfg['org_scoped']) {
            $select .= ', o.name AS org_name';
            $joins = ' LEFT JOIN organizations o ON o.id = x.organization_id';
        }
        $stmt = $this->pdo()->prepare('SELECT ' . $select . ' FROM ' . $cfg['table'] . ' x' . $joins . ' WHERE x.uuid = :uuid LIMIT 1');
        $stmt->execute([':uuid' => $uuid]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    }

    /** @param array<string, mixed> $values Already validated, keys from the entity whitelist only. */
    public function update(string $entity, int $id, array $values): void
    {
        $cfg = self::entities()[$entity];
        $sets = [];
        $params = [':id' => $id];
        foreach ($values as $col => $val) {
            if (!isset($cfg['fields'][$col])) {
                continue;
            }
            $sets[] = $col . ' = :v_' . $col;
            $params[':v_' . $col] = $val;
        }
        if ($sets === []) {
            return;
        }
        $this->pdo()->prepare('UPDATE ' . $cfg['table'] . ' SET ' . implode(', ', $sets) . ' WHERE id = :id')->execute($params);
    }

    /* ------------------------------------------------------------------ */
    /*  Users                                                             */
    /* ------------------------------------------------------------------ */

    /** @return array<int, array<string, mixed>> */
    public function userMemberships(int $userId): array
    {
        $stmt = $this->pdo()->prepare(
            'SELECT om.id, om.status, o.uuid AS org_uuid, o.name AS org_name, r.slug AS role_slug, r.name AS role_name
             FROM organization_members om
             INNER JOIN organizations o ON o.id = om.organization_id
             INNER JOIN roles r ON r.id = om.role_id
             WHERE om.user_id = :uid ORDER BY o.name ASC'
        );
        $stmt->execute([':uid' => $userId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    public function setUserFlag(int $userId, string $column, string|int $value): void
    {
        if (!in_array($column, ['status', 'is_super_admin', 'password_hash'], true)) {
            throw new RuntimeException('Column not allowed.');
        }
        $this->pdo()->prepare('UPDATE users SET ' . $column . ' = :v WHERE id = :id')->execute([':v' => $value, ':id' => $userId]);
    }

    public function revokeUserSessions(int $userId): void
    {
        $this->pdo()->prepare('UPDATE user_sessions SET revoked_at = UTC_TIMESTAMP() WHERE user_id = :id AND revoked_at IS NULL')
            ->execute([':id' => $userId]);
    }

    public function countSuperAdmins(): int
    {
        return (int) $this->pdo()->query("SELECT COUNT(*) FROM users WHERE is_super_admin = 1 AND status = 'active'")->fetchColumn();
    }

    /** @return array<string, mixed>|null */
    public function findOrgByUuid(string $uuid): ?array
    {
        $stmt = $this->pdo()->prepare('SELECT id, uuid, name FROM organizations WHERE uuid = :u LIMIT 1');
        $stmt->execute([':u' => $uuid]);
        return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    /** @return array<string, mixed>|null */
    public function findRoleBySlug(string $slug): ?array
    {
        $stmt = $this->pdo()->prepare("SELECT id, slug, name FROM roles WHERE slug = :s AND scope = 'organization' LIMIT 1");
        $stmt->execute([':s' => $slug]);
        return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    /** @return array<string, mixed>|null */
    public function findMembership(int $orgId, int $userId): ?array
    {
        $stmt = $this->pdo()->prepare(
            'SELECT om.id, om.role_id, r.slug AS role_slug FROM organization_members om
             INNER JOIN roles r ON r.id = om.role_id
             WHERE om.organization_id = :o AND om.user_id = :u LIMIT 1'
        );
        $stmt->execute([':o' => $orgId, ':u' => $userId]);
        return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    public function countOwners(int $orgId): int
    {
        $stmt = $this->pdo()->prepare(
            "SELECT COUNT(*) FROM organization_members om INNER JOIN roles r ON r.id = om.role_id
             WHERE om.organization_id = :o AND r.slug = 'org_owner' AND om.status = 'active'"
        );
        $stmt->execute([':o' => $orgId]);
        return (int) $stmt->fetchColumn();
    }

    public function upsertMembership(int $orgId, int $userId, int $roleId, int $actorId, string $uuid): void
    {
        $existing = $this->findMembership($orgId, $userId);
        if ($existing) {
            $this->pdo()->prepare("UPDATE organization_members SET role_id = :r, status = 'active' WHERE id = :id")
                ->execute([':r' => $roleId, ':id' => (int) $existing['id']]);
            return;
        }
        $this->pdo()->prepare(
            "INSERT INTO organization_members (uuid, organization_id, user_id, role_id, status, invited_by_user_id, joined_at)
             VALUES (:uuid, :o, :u, :r, 'active', :by, UTC_TIMESTAMP())"
        )->execute([':uuid' => $uuid, ':o' => $orgId, ':u' => $userId, ':r' => $roleId, ':by' => $actorId]);
    }

    public function removeMembership(int $orgId, int $userId): void
    {
        $this->pdo()->prepare('DELETE FROM organization_members WHERE organization_id = :o AND user_id = :u')
            ->execute([':o' => $orgId, ':u' => $userId]);
    }

    /* ------------------------------------------------------------------ */
    /*  Safe deletes (explicit cleanup of RESTRICT foreign keys)          */
    /* ------------------------------------------------------------------ */

    /** @var array<string, string[]>|null column => tables having it */
    private ?array $columnIndex = null;

    /** @return string[] tables (base tables only) that have the given column */
    private function tablesWithColumn(string $column): array
    {
        if ($this->columnIndex === null) {
            $rows = $this->pdo()->query(
                "SELECT c.TABLE_NAME, c.COLUMN_NAME FROM information_schema.COLUMNS c
                 INNER JOIN information_schema.TABLES t ON t.TABLE_SCHEMA = c.TABLE_SCHEMA AND t.TABLE_NAME = c.TABLE_NAME
                 WHERE c.TABLE_SCHEMA = DATABASE() AND t.TABLE_TYPE = 'BASE TABLE'"
            )->fetchAll(PDO::FETCH_ASSOC) ?: [];
            $this->columnIndex = [];
            foreach ($rows as $r) {
                $this->columnIndex[(string) $r['COLUMN_NAME']][] = (string) $r['TABLE_NAME'];
            }
        }
        return $this->columnIndex[$column] ?? [];
    }

    /**
     * Delete every row in tables carrying $column IN ($ids), skipping $except.
     * Caller must have disabled FK checks inside a transaction.
     *
     * @param int[] $ids
     * @param string[] $except
     */
    private function purgeByColumn(string $column, array $ids, array $except = []): int
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids), static fn (int $v): bool => $v > 0)));
        if ($ids === []) {
            return 0;
        }
        $in = implode(',', $ids);
        $n = 0;
        foreach ($this->tablesWithColumn($column) as $table) {
            if (in_array($table, $except, true)) {
                continue;
            }
            if (!preg_match('/^[a-z0-9_]+$/', $table)) {
                continue;
            }
            $n += $this->pdo()->exec('DELETE FROM `' . $table . '` WHERE `' . $column . '` IN (' . $in . ')');
        }
        return $n;
    }

    /** @param int[] $ids */
    private function idList(string $sql, array $params): array
    {
        $stmt = $this->pdo()->prepare($sql);
        $stmt->execute($params);
        return array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN) ?: []);
    }

    /**
     * Runs $work in a transaction with FK checks off, then restores checks.
     * Deletes are complete (every dependent row is removed explicitly), so no orphans remain.
     */
    private function inPurgeTx(callable $work): int
    {
        $pdo = $this->pdo();
        $pdo->beginTransaction();
        $pdo->exec('SET FOREIGN_KEY_CHECKS = 0');
        try {
            $n = (int) $work();
            $pdo->exec('SET FOREIGN_KEY_CHECKS = 1');
            $pdo->commit();
            return $n;
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            $pdo->exec('SET FOREIGN_KEY_CHECKS = 1');
            throw $e;
        }
    }

    /** @param int[] $matchIds */
    private function purgeMatchesNoTx(array $matchIds): int
    {
        if ($matchIds === []) {
            return 0;
        }
        // match_id tables cover innings, ball events, dismissals, outbox, revisions, stats, officials, XI, streams, highlights, awards.
        $n = $this->purgeByColumn('match_id', $matchIds, ['matches']);
        $n += $this->pdo()->exec('DELETE FROM matches WHERE id IN (' . implode(',', array_map('intval', $matchIds)) . ')');
        return $n;
    }

    public function deleteMatch(int $matchId): int
    {
        return $this->inPurgeTx(fn (): int => $this->purgeMatchesNoTx([$matchId]));
    }

    public function deleteTournament(int $tournamentId): int
    {
        return $this->inPurgeTx(function () use ($tournamentId): int {
            $matchIds = $this->idList('SELECT id FROM matches WHERE tournament_id = :t', [':t' => $tournamentId]);
            $n = $this->purgeMatchesNoTx($matchIds);
            $n += $this->purgeByColumn('tournament_id', [$tournamentId], ['tournaments']);
            $n += $this->pdo()->exec('DELETE FROM tournaments WHERE id = ' . (int) $tournamentId);
            return $n;
        });
    }

    public function deleteTeam(int $teamId): int
    {
        return $this->inPurgeTx(function () use ($teamId): int {
            $matchIds = $this->idList(
                'SELECT id FROM matches WHERE team_a_id = :a OR team_b_id = :b',
                [':a' => $teamId, ':b' => $teamId]
            );
            $n = $this->purgeMatchesNoTx($matchIds);
            $n += $this->purgeByColumn('team_id', [$teamId], ['teams']);
            $this->pdo()->prepare('UPDATE team_registration_submissions SET approved_team_id = NULL WHERE approved_team_id = :t')->execute([':t' => $teamId]);
            $n += $this->pdo()->exec('DELETE FROM teams WHERE id = ' . (int) $teamId);
            return $n;
        });
    }

    public function playerHasScoringHistory(int $playerId): bool
    {
        $stmt = $this->pdo()->prepare(
            'SELECT
                (SELECT COUNT(*) FROM ball_events WHERE striker_player_id = :a OR non_striker_player_id = :b OR bowler_player_id = :c)
              + (SELECT COUNT(*) FROM ball_dismissals WHERE dismissed_player_id = :d OR fielder_player_id = :e OR bowler_player_id = :f OR assistant_fielder_player_id = :g)'
        );
        $stmt->execute([':a' => $playerId, ':b' => $playerId, ':c' => $playerId, ':d' => $playerId, ':e' => $playerId, ':f' => $playerId, ':g' => $playerId]);
        return (int) $stmt->fetchColumn() > 0;
    }

    public function deletePlayer(int $playerId): int
    {
        return $this->inPurgeTx(function () use ($playerId): int {
            $n = $this->purgeByColumn('player_id', [$playerId], ['players']);
            $n += $this->pdo()->exec('DELETE FROM players WHERE id = ' . (int) $playerId);
            return $n;
        });
    }

    public function deleteVenue(int $venueId): int
    {
        return $this->inPurgeTx(function () use ($venueId): int {
            $this->pdo()->prepare('UPDATE matches SET venue_id = NULL WHERE venue_id = :v')->execute([':v' => $venueId]);
            return $this->pdo()->exec('DELETE FROM venues WHERE id = ' . (int) $venueId);
        });
    }

    public function deleteSimple(string $table, int $id): int
    {
        if (!in_array($table, ['match_officials', 'streaming_links'], true)) {
            throw new RuntimeException('Table not allowed.');
        }
        return (int) $this->pdo()->exec('DELETE FROM ' . $table . ' WHERE id = ' . (int) $id);
    }

    public function userHasScoringHistory(int $userId): bool
    {
        $stmt = $this->pdo()->prepare(
            'SELECT (SELECT COUNT(*) FROM ball_events WHERE recorded_by_user_id = :a)
                  + (SELECT COUNT(*) FROM scoring_revisions WHERE revised_by_user_id = :b)'
        );
        $stmt->execute([':a' => $userId, ':b' => $userId]);
        return (int) $stmt->fetchColumn() > 0;
    }

    public function deleteUser(int $userId): int
    {
        return $this->inPurgeTx(function () use ($userId): int {
            $n = $this->pdo()->exec('DELETE FROM organization_members WHERE user_id = ' . (int) $userId);
            foreach (['email_verifications', 'notifications', 'password_resets', 'push_subscriptions', 'user_sessions'] as $t) {
                $n += $this->pdo()->exec('DELETE FROM ' . $t . ' WHERE user_id = ' . (int) $userId);
            }
            // SET NULL style references
            $nullable = [
                ['audit_logs', 'user_id'], ['login_history', 'user_id'], ['match_officials', 'user_id'],
                ['innings_state', 'controller_user_id'], ['broadcast_director_state', 'updated_by_user_id'],
                ['matches', 'created_by_user_id'], ['match_highlights', 'created_by_user_id'],
                ['media_files', 'uploaded_by_user_id'], ['organization_invitations', 'invited_by_user_id'],
                ['organization_members', 'invited_by_user_id'], ['streaming_links', 'created_by_user_id'],
                ['system_settings', 'updated_by_user_id'], ['team_registration_links', 'created_by_user_id'],
                ['team_registration_submissions', 'reviewed_by_user_id'], ['tournaments', 'created_by_user_id'],
                ['tournament_finances', 'created_by_user_id'],
            ];
            foreach ($nullable as [$t, $c]) {
                if (in_array($t, $this->tablesWithColumn($c), true)) {
                    $this->pdo()->exec('UPDATE ' . $t . ' SET ' . $c . ' = NULL WHERE ' . $c . ' = ' . (int) $userId);
                }
            }
            $n += $this->pdo()->exec('DELETE FROM users WHERE id = ' . (int) $userId);
            return $n;
        });
    }

    public function deleteOrganization(int $orgId): int
    {
        return $this->inPurgeTx(function () use ($orgId): int {
            $this->pdo()->prepare('UPDATE audit_logs SET organization_id = NULL WHERE organization_id = :o')->execute([':o' => $orgId]);
            $this->pdo()->prepare('UPDATE user_sessions SET active_organization_id = NULL WHERE active_organization_id = :o')->execute([':o' => $orgId]);
            // Every tenant row carries organization_id, so this removes the whole tenant.
            $n = $this->purgeByColumn('organization_id', [$orgId], ['organizations', 'audit_logs']);
            $n += $this->pdo()->exec('DELETE FROM organizations WHERE id = ' . (int) $orgId);
            return $n;
        });
    }

    /** @return array<int, array<string, mixed>> */
    public function recentAudit(int $limit = 40): array
    {
        $stmt = $this->pdo()->prepare(
            'SELECT a.action, a.entity_type, a.entity_id, a.created_at, a.ip_address, u.email AS actor_email, o.name AS organization_name
             FROM audit_logs a
             LEFT JOIN users u ON u.id = a.user_id
             LEFT JOIN organizations o ON o.id = a.organization_id
             ORDER BY a.id DESC LIMIT ' . max(1, min(200, $limit))
        );
        $stmt->execute();
        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }
}
