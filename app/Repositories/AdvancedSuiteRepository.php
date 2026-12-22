<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Core\Database;
use PDO;

/**
 * Phase 14 — Tenant-Scoped Repository for Team Self-Registration,
 * Sponsors, Finances, Broadcast Director State, and YouTube Highlights.
 */
final class AdvancedSuiteRepository
{
    /* ===================== TEAM SELF-REGISTRATION ===================== */

    /** @return array<int, array<string, mixed>> */
    public function listRegistrationLinks(int $orgId): array
    {
        $stmt = Database::connection()->prepare(
            'SELECT rl.*, t.name AS tournament_name, t.uuid AS tournament_uuid
             FROM team_registration_links rl
             INNER JOIN tournaments t ON t.organization_id = rl.organization_id AND t.id = rl.tournament_id
             WHERE rl.organization_id = :org_id
             ORDER BY rl.created_at DESC LIMIT 100'
        );
        $stmt->execute([':org_id' => $orgId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    /** @return array<string, mixed>|null */
    public function findActiveRegistrationLinkByCode(string $code): ?array
    {
        $stmt = Database::connection()->prepare(
            "SELECT rl.*, t.name AS tournament_name, t.uuid AS tournament_uuid,
                    t.overs_per_innings, t.ball_type, o.name AS organization_name
             FROM team_registration_links rl
             INNER JOIN organizations o ON o.id = rl.organization_id AND o.status = 'active'
             INNER JOIN tournaments t ON t.organization_id = rl.organization_id AND t.id = rl.tournament_id
             WHERE rl.public_code = :code
               AND rl.is_active = 1
               AND (rl.expires_at_utc IS NULL OR rl.expires_at_utc > UTC_TIMESTAMP())
             LIMIT 1"
        );
        $stmt->execute([':code' => $code]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return is_array($row) ? $row : null;
    }

    /** @return array<int, array<string, mixed>> */
    public function listSubmissions(int $orgId): array
    {
        $stmt = Database::connection()->prepare(
            'SELECT s.*, t.name AS tournament_name, rl.title AS link_title
             FROM team_registration_submissions s
             INNER JOIN tournaments t ON t.organization_id = s.organization_id AND t.id = s.tournament_id
             INNER JOIN team_registration_links rl ON rl.id = s.registration_link_id
             WHERE s.organization_id = :org_id
             ORDER BY FIELD(s.status, \'pending\', \'approved\', \'rejected\'), s.created_at DESC
             LIMIT 200'
        );
        $stmt->execute([':org_id' => $orgId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    /** @return array<string, mixed>|null */
    public function findSubmissionByUuid(int $orgId, string $uuid): ?array
    {
        $stmt = Database::connection()->prepare(
            'SELECT * FROM team_registration_submissions WHERE organization_id = :org_id AND uuid = :uuid LIMIT 1'
        );
        $stmt->execute([':org_id' => $orgId, ':uuid' => $uuid]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return is_array($row) ? $row : null;
    }

    /* ===================== SPONSORS & FINANCES ===================== */

    /** @return array<int, array<string, mixed>> */
    public function listSponsors(int $orgId, bool $activeOnly = false): array
    {
        $sql = 'SELECT s.*, t.name AS tournament_name
                FROM tournament_sponsors s
                LEFT JOIN tournaments t ON t.organization_id = s.organization_id AND t.id = s.tournament_id
                WHERE s.organization_id = :org_id';
        if ($activeOnly) {
            $sql .= ' AND s.is_active = 1';
        }
        $sql .= ' ORDER BY FIELD(s.tier, \'title\', \'gold\', \'silver\', \'partner\'), s.sort_order ASC, s.id DESC LIMIT 100';
        $stmt = Database::connection()->prepare($sql);
        $stmt->execute([':org_id' => $orgId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    /** @return array<int, array<string, mixed>> */
    public function listFinances(int $orgId): array
    {
        $stmt = Database::connection()->prepare(
            'SELECT f.*, t.name AS tournament_name
             FROM tournament_finances f
             LEFT JOIN tournaments t ON t.organization_id = f.organization_id AND t.id = f.tournament_id
             WHERE f.organization_id = :org_id
             ORDER BY f.entry_date DESC, f.id DESC LIMIT 200'
        );
        $stmt->execute([':org_id' => $orgId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    /** @return array{income_paid: float, income_pending: float, expense_total: float, balance: float} */
    public function getFinanceTotals(int $orgId): array
    {
        $stmt = Database::connection()->prepare(
            "SELECT
                COALESCE(SUM(CASE WHEN entry_type='income' AND payment_status='paid' THEN amount ELSE 0 END), 0) AS income_paid,
                COALESCE(SUM(CASE WHEN entry_type='income' AND payment_status='pending' THEN amount ELSE 0 END), 0) AS income_pending,
                COALESCE(SUM(CASE WHEN entry_type='expense' THEN amount ELSE 0 END), 0) AS expense_total
             FROM tournament_finances
             WHERE organization_id = :org_id"
        );
        $stmt->execute([':org_id' => $orgId]);
        $r = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];
        $inPaid = (float) ($r['income_paid'] ?? 0);
        $inPend = (float) ($r['income_pending'] ?? 0);
        $exp = (float) ($r['expense_total'] ?? 0);
        return [
            'income_paid'    => $inPaid,
            'income_pending' => $inPend,
            'expense_total'  => $exp,
            'balance'        => $inPaid - $exp,
        ];
    }

    /* ===================== DIRECTOR & HIGHLIGHTS ===================== */

    /** @return array<string, mixed> */
    public function getDirectorState(int $orgId, int $matchId): array
    {
        $stmt = Database::connection()->prepare(
            'SELECT * FROM broadcast_director_state WHERE organization_id = :org_id AND match_id = :match_id LIMIT 1'
        );
        $stmt->execute([':org_id' => $orgId, ':match_id' => $matchId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if (is_array($row)) {
            return $row;
        }
        return [
            'match_id'              => $matchId,
            'active_slate'          => 'scorebar',
            'show_sponsor_strip'    => 1,
            'stream_started_at_utc' => null,
        ];
    }

    /** @return array<int, array<string, mixed>> */
    public function listHighlights(int $orgId, int $matchId): array
    {
        $stmt = Database::connection()->prepare(
            'SELECT * FROM match_highlights
             WHERE organization_id = :org_id AND match_id = :match_id
             ORDER BY video_offset_seconds ASC, id ASC LIMIT 200'
        );
        $stmt->execute([':org_id' => $orgId, ':match_id' => $matchId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    /** @return array<int, array<string, mixed>> */
    public function listTournamentsMini(int $orgId): array
    {
        $stmt = Database::connection()->prepare(
            'SELECT id, uuid, name, status FROM tournaments WHERE organization_id = :org_id ORDER BY id DESC LIMIT 100'
        );
        $stmt->execute([':org_id' => $orgId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    /** @return array<int, array<string, mixed>> */
    public function listMatchesMini(int $orgId): array
    {
        $stmt = Database::connection()->prepare(
            "SELECT m.id, m.uuid, m.match_number, m.status, t.name AS tournament_name,
                    ta.short_name AS team_a_short, ta.name AS team_a_name,
                    tb.short_name AS team_b_short, tb.name AS team_b_name
             FROM matches m
             INNER JOIN tournaments t ON t.organization_id = m.organization_id AND t.id = m.tournament_id
             INNER JOIN teams ta ON ta.organization_id = m.organization_id AND ta.id = m.team_a_id
             INNER JOIN teams tb ON tb.organization_id = m.organization_id AND tb.id = m.team_b_id
             WHERE m.organization_id = :org_id
             ORDER BY FIELD(m.status, 'live', 'super_over', 'innings_break', 'toss', 'scheduled', 'completed', 'tied', 'no_result', 'abandoned'), m.id DESC
             LIMIT 100"
        );
        $stmt->execute([':org_id' => $orgId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    /** @return array<string, mixed>|null */
    public function findMatchFullForPrint(int $orgId, string $matchUuid): ?array
    {
        $stmt = Database::connection()->prepare(
            'SELECT m.*, t.name AS tournament_name, t.season_label, t.ball_type,
                    o.name AS organization_name,
                    v.name AS venue_name, v.city AS venue_city,
                    ta.name AS team_a_name, ta.short_name AS team_a_short,
                    tb.name AS team_b_name, tb.short_name AS team_b_short,
                    tw.name AS toss_winner_name
             FROM matches m
             INNER JOIN tournaments t ON t.organization_id = m.organization_id AND t.id = m.tournament_id
             INNER JOIN organizations o ON o.id = m.organization_id
             INNER JOIN teams ta ON ta.organization_id = m.organization_id AND ta.id = m.team_a_id
             INNER JOIN teams tb ON tb.organization_id = m.organization_id AND tb.id = m.team_b_id
             LEFT JOIN teams tw ON tw.organization_id = m.organization_id AND tw.id = m.toss_winner_team_id
             LEFT JOIN venues v ON v.organization_id = m.organization_id AND v.id = m.venue_id
             WHERE m.organization_id = :org_id AND m.uuid = :uuid LIMIT 1'
        );
        $stmt->execute([':org_id' => $orgId, ':uuid' => $matchUuid]);
        $match = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!is_array($match)) {
            return null;
        }
        $mid = (int) $match['id'];
        $off = Database::connection()->prepare(
            'SELECT official_role, official_name, phone FROM match_officials WHERE organization_id = :org_id AND match_id = :mid ORDER BY id ASC'
        );
        $off->execute([':org_id' => $orgId, ':mid' => $mid]);
        $match['officials'] = $off->fetchAll(PDO::FETCH_ASSOC) ?: [];

        $pl = Database::connection()->prepare(
            'SELECT mp.team_id, mp.is_captain, mp.is_vice_captain, mp.is_wicket_keeper, mp.is_substitute,
                    p.full_name, p.jersey_number, p.player_role
             FROM match_players mp
             INNER JOIN players p ON p.organization_id = mp.organization_id AND p.id = mp.player_id
             WHERE mp.organization_id = :org_id AND mp.match_id = :mid
             ORDER BY mp.team_id ASC, mp.is_playing_xi DESC, COALESCE(mp.batting_order, 99) ASC, p.full_name ASC'
        );
        $pl->execute([':org_id' => $orgId, ':mid' => $mid]);
        $match['players'] = $pl->fetchAll(PDO::FETCH_ASSOC) ?: [];

        return $match;
    }
}
