<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Core\Database;
use App\Services\Phase15Helper;
use PDO;

/**
 * Phase 15 — Repository for APK settings, Fan Polls, Live Player Auction,
 * Match Official Scheduling, Sponsor Analytics, Brackets & Head-to-Head Compare.
 */
final class Phase15Repository
{
    /* ===================== APK / APP DISTRIBUTION ===================== */

    /** @return array<string, mixed> */
    public function getAppSettings(?int $orgId = null): array
    {
        $pdo = Database::connection();
        if ($orgId !== null) {
            $stmt = $pdo->prepare('SELECT * FROM app_distribution_settings WHERE organization_id = :org_id LIMIT 1');
            $stmt->execute([':org_id' => $orgId]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            if (is_array($row)) {
                return $row;
            }
        }
        $stmt = $pdo->query('SELECT * FROM app_distribution_settings WHERE organization_id IS NULL ORDER BY id ASC LIMIT 1');
        $row = $stmt ? $stmt->fetch(PDO::FETCH_ASSOC) : false;
        if (is_array($row)) {
            return $row;
        }
        return [
            'apk_enabled'    => 0,
            'apk_url'        => '',
            'play_store_url' => '',
            'version_label'  => 'v1.0',
            'release_notes'  => '',
        ];
    }

    public function saveAppSettings(?int $orgId, int $apkEnabled, ?string $apkUrl, ?string $playUrl, string $version, string $notes, int $userId): void
    {
        $pdo = Database::connection();
        $stmt = $pdo->prepare(
            'SELECT id FROM app_distribution_settings WHERE ' . ($orgId === null ? 'organization_id IS NULL' : 'organization_id = :org_id') . ' LIMIT 1'
        );
        $stmt->execute($orgId === null ? [] : [':org_id' => $orgId]);
        $existingId = $stmt->fetchColumn();

        if ($existingId !== false) {
            $upd = $pdo->prepare(
                'UPDATE app_distribution_settings
                 SET apk_enabled = :apk_enabled, apk_url = :apk_url, play_store_url = :play_url,
                     version_label = :ver, release_notes = :notes, updated_by_user_id = :uid
                 WHERE id = :id'
            );
            $upd->execute([
                ':apk_enabled' => $apkEnabled ? 1 : 0,
                ':apk_url'     => $apkUrl,
                ':play_url'    => $playUrl,
                ':ver'         => $version,
                ':notes'       => $notes,
                ':uid'         => $userId,
                ':id'          => (int) $existingId,
            ]);
            return;
        }

        $ins = $pdo->prepare(
            'INSERT INTO app_distribution_settings (organization_id, apk_enabled, apk_url, play_store_url, version_label, release_notes, updated_by_user_id)
             VALUES (:org_id, :apk_enabled, :apk_url, :play_url, :ver, :notes, :uid)'
        );
        $ins->execute([
            ':org_id'      => $orgId,
            ':apk_enabled' => $apkEnabled ? 1 : 0,
            ':apk_url'     => $apkUrl,
            ':play_url'    => $playUrl,
            ':ver'         => $version,
            ':notes'       => $notes,
            ':uid'         => $userId,
        ]);
    }

    /* ===================== SPONSOR ANALYTICS ===================== */

    public function recordSponsorEvent(string $sponsorUuid, string $eventType): bool
    {
        if (!in_array($eventType, ['impression', 'click'], true)) {
            return false;
        }
        $col = $eventType === 'click' ? 'clicks_count' : 'impressions_count';
        $stmt = Database::connection()->prepare(
            "UPDATE tournament_sponsors SET {$col} = {$col} + 1 WHERE uuid = :uuid AND is_active = 1 LIMIT 1"
        );
        $stmt->execute([':uuid' => $sponsorUuid]);
        return $stmt->rowCount() > 0;
    }

    /* ===================== FAN POLLS ===================== */

    /** @return array<int, array<string, mixed>> */
    public function listOrgPolls(int $orgId): array
    {
        $stmt = Database::connection()->prepare(
            'SELECT p.*, m.match_number, ta.short_name AS team_a_short, tb.short_name AS team_b_short
             FROM fan_polls p
             LEFT JOIN matches m ON m.id = p.match_id AND m.organization_id = p.organization_id
             LEFT JOIN teams ta ON ta.id = m.team_a_id
             LEFT JOIN teams tb ON tb.id = m.team_b_id
             WHERE p.organization_id = :org_id
             ORDER BY p.created_at DESC LIMIT 100'
        );
        $stmt->execute([':org_id' => $orgId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    /** @return array<string, mixed>|null */
    public function findOrCreateMatchPoll(int $matchId, int $orgId, string $teamAName, string $teamBName): ?array
    {
        $pdo = Database::connection();
        $stmt = $pdo->prepare('SELECT * FROM fan_polls WHERE match_id = :mid AND is_active = 1 ORDER BY id DESC LIMIT 1');
        $stmt->execute([':mid' => $matchId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if (is_array($row)) {
            return $row;
        }

        $uuid = Phase15Helper::buildUuidV4();
        $ins = $pdo->prepare(
            'INSERT INTO fan_polls (uuid, organization_id, match_id, question, option_a, option_b, option_c, is_active)
             VALUES (:uuid, :org_id, :mid, :q, :a, :b, :c, 1)'
        );
        $ins->execute([
            ':uuid'   => $uuid,
            ':org_id' => $orgId,
            ':mid'    => $matchId,
            ':q'      => 'Aaj ka match kaun jeetega? (Who will win?)',
            ':a'      => mb_substr($teamAName, 0, 80),
            ':b'      => mb_substr($teamBName, 0, 80),
            ':c'      => 'Super Over / Tie',
        ]);
        $stmt->execute([':mid' => $matchId]);
        $created = $stmt->fetch(PDO::FETCH_ASSOC);
        return is_array($created) ? $created : null;
    }

    /** @return array{ok: bool, message: string, poll?: array<string, mixed>} */
    public function castPollVote(string $pollUuid, string $choice, string $voterHash): array
    {
        if (!in_array($choice, ['a', 'b', 'c'], true)) {
            return ['ok' => false, 'message' => 'Invalid poll choice.'];
        }
        $pdo = Database::connection();
        $stmt = $pdo->prepare('SELECT * FROM fan_polls WHERE uuid = :uuid AND is_active = 1 LIMIT 1');
        $stmt->execute([':uuid' => $pollUuid]);
        $poll = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!is_array($poll)) {
            return ['ok' => false, 'message' => 'Poll not found or closed.'];
        }
        if ($choice === 'c' && empty($poll['option_c'])) {
            return ['ok' => false, 'message' => 'Invalid poll option.'];
        }

        $pollId = (int) $poll['id'];
        try {
            $pdo->beginTransaction();
            $ins = $pdo->prepare('INSERT INTO fan_poll_votes (poll_id, voter_hash, choice) VALUES (:pid, :vh, :ch)');
            $ins->execute([':pid' => $pollId, ':vh' => $voterHash, ':ch' => $choice]);
            $col = 'votes_' . $choice;
            $pdo->prepare("UPDATE fan_polls SET {$col} = {$col} + 1 WHERE id = :pid")->execute([':pid' => $pollId]);
            $pdo->commit();
        } catch (\Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            return ['ok' => false, 'message' => 'You have already voted in this poll!'];
        }

        $stmt->execute([':uuid' => $pollUuid]);
        return ['ok' => true, 'message' => 'Vote recorded!', 'poll' => $stmt->fetch(PDO::FETCH_ASSOC) ?: $poll];
    }

    public function createPoll(int $orgId, ?int $matchId, string $question, string $a, string $b, ?string $c): string
    {
        $uuid = Phase15Helper::buildUuidV4();
        Database::connection()->prepare(
            'INSERT INTO fan_polls (uuid, organization_id, match_id, question, option_a, option_b, option_c, is_active)
             VALUES (:uuid, :org_id, :mid, :q, :a, :b, :c, 1)'
        )->execute([
            ':uuid'   => $uuid,
            ':org_id' => $orgId,
            ':mid'    => $matchId,
            ':q'      => mb_substr($question, 0, 200),
            ':a'      => mb_substr($a, 0, 80),
            ':b'      => mb_substr($b, 0, 80),
            ':c'      => $c !== null && trim($c) !== '' ? mb_substr(trim($c), 0, 80) : null,
        ]);
        return $uuid;
    }

    public function togglePoll(int $orgId, string $uuid): void
    {
        Database::connection()->prepare(
            'UPDATE fan_polls SET is_active = IF(is_active = 1, 0, 1) WHERE organization_id = :org_id AND uuid = :uuid LIMIT 1'
        )->execute([':org_id' => $orgId, ':uuid' => $uuid]);
    }

    public function deletePoll(int $orgId, string $uuid): void
    {
        Database::connection()->prepare(
            'DELETE FROM fan_polls WHERE organization_id = :org_id AND uuid = :uuid LIMIT 1'
        )->execute([':org_id' => $orgId, ':uuid' => $uuid]);
    }

    /* ===================== LIVE PLAYER AUCTION ROOM ===================== */

    /** @return array<int, array<string, mixed>> */
    public function listAuctions(int $orgId): array
    {
        $stmt = Database::connection()->prepare(
            'SELECT a.*,
                    (SELECT COUNT(*) FROM auction_teams t WHERE t.auction_id = a.id) AS teams_count,
                    (SELECT COUNT(*) FROM auction_players p WHERE p.auction_id = a.id) AS players_count,
                    (SELECT COUNT(*) FROM auction_players p WHERE p.auction_id = a.id AND p.status = "sold") AS sold_count
             FROM player_auctions a
             WHERE a.organization_id = :org_id
             ORDER BY a.created_at DESC LIMIT 50'
        );
        $stmt->execute([':org_id' => $orgId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    public function createAuction(int $orgId, string $title, float $defaultPurse, float $bidStep): string
    {
        $uuid = Phase15Helper::buildUuidV4();
        $token = 'hka_' . bin2hex(random_bytes(10));
        Database::connection()->prepare(
            'INSERT INTO player_auctions (uuid, organization_id, title, public_token, default_purse, bid_step, status)
             VALUES (:uuid, :org_id, :title, :token, :purse, :step, "live")'
        )->execute([
            ':uuid'   => $uuid,
            ':org_id' => $orgId,
            ':title'  => mb_substr($title, 0, 160),
            ':token'  => $token,
            ':purse'  => max(1000, $defaultPurse),
            ':step'   => max(500, $bidStep),
        ]);
        return $uuid;
    }

    /** @return array<string, mixed>|null */
    public function getAuctionBundleByUuid(int $orgId, string $uuid): ?array
    {
        $stmt = Database::connection()->prepare(
            'SELECT * FROM player_auctions WHERE organization_id = :org_id AND uuid = :uuid LIMIT 1'
        );
        $stmt->execute([':org_id' => $orgId, ':uuid' => $uuid]);
        $auction = $stmt->fetch(PDO::FETCH_ASSOC);
        return is_array($auction) ? $this->hydrateAuction($auction) : null;
    }

    /** @return array<string, mixed>|null */
    public function getAuctionBundleByToken(string $token): ?array
    {
        if (!preg_match('/^hka_[a-f0-9]{20}$/', $token)) {
            return null;
        }
        $stmt = Database::connection()->prepare('SELECT * FROM player_auctions WHERE public_token = :tok LIMIT 1');
        $stmt->execute([':tok' => $token]);
        $auction = $stmt->fetch(PDO::FETCH_ASSOC);
        return is_array($auction) ? $this->hydrateAuction($auction) : null;
    }

    /**
     * @param array<string, mixed> $auction
     * @return array<string, mixed>
     */
    private function hydrateAuction(array $auction): array
    {
        $pdo = Database::connection();
        $aid = (int) $auction['id'];

        $tStmt = $pdo->prepare('SELECT * FROM auction_teams WHERE auction_id = :aid ORDER BY id ASC');
        $tStmt->execute([':aid' => $aid]);
        $teams = $tStmt->fetchAll(PDO::FETCH_ASSOC) ?: [];

        $pStmt = $pdo->prepare(
            'SELECT p.*, t.team_name AS sold_team_name, t.short_name AS sold_team_short, t.color_hex AS sold_team_color
             FROM auction_players p
             LEFT JOIN auction_teams t ON t.id = p.sold_team_id
             WHERE p.auction_id = :aid
             ORDER BY FIELD(p.status, "live", "pending", "sold", "unsold"), p.sort_order ASC, p.id ASC'
        );
        $pStmt->execute([':aid' => $aid]);
        $players = $pStmt->fetchAll(PDO::FETCH_ASSOC) ?: [];

        $currentPlayer = null;
        foreach ($players as $p) {
            if ((int) $p['id'] === (int) ($auction['current_player_id'] ?? 0)) {
                $currentPlayer = $p;
                break;
            }
        }
        $currentTeam = null;
        foreach ($teams as $t) {
            if ((int) $t['id'] === (int) ($auction['current_team_id'] ?? 0)) {
                $currentTeam = $t;
                break;
            }
        }

        return [
            'auction'        => $auction,
            'teams'          => $teams,
            'players'        => $players,
            'current_player' => $currentPlayer,
            'current_team'   => $currentTeam,
        ];
    }

    /* ===================== OFFICIALS & CLASH SCHEDULER ===================== */

    /** @return array<int, array<string, mixed>> */
    public function listOfficialAssignments(int $orgId): array
    {
        $stmt = Database::connection()->prepare(
            'SELECT oa.*, m.match_number, ta.short_name AS team_a_short, tb.short_name AS team_b_short
             FROM match_official_assignments oa
             INNER JOIN matches m ON m.organization_id = oa.organization_id AND m.id = oa.match_id
             INNER JOIN teams ta ON ta.id = m.team_a_id
             INNER JOIN teams tb ON tb.id = m.team_b_id
             WHERE oa.organization_id = :org_id
             ORDER BY oa.slot_start_utc ASC LIMIT 200'
        );
        $stmt->execute([':org_id' => $orgId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    /* ===================== PUBLIC BRACKET & COMPARE ===================== */

    /** @return array<int, array<string, mixed>> */
    public function getTournamentBracketMatches(int $tournamentId): array
    {
        $stmt = Database::connection()->prepare(
            "SELECT m.id, m.uuid, m.match_number, m.status, m.result_summary, m.scheduled_at_utc, '' AS notes,
                    ts.name AS stage_name, ts.stage_type,
                    ta.name AS team_a_name, ta.short_name AS team_a_short, ta.primary_color AS team_a_color,
                    tb.name AS team_b_name, tb.short_name AS team_b_short, tb.primary_color AS team_b_color
             FROM matches m
             LEFT JOIN tournament_stages ts ON ts.id = m.stage_id
             INNER JOIN teams ta ON ta.id = m.team_a_id
             INNER JOIN teams tb ON tb.id = m.team_b_id
             WHERE m.tournament_id = :tid
             ORDER BY m.scheduled_at_utc ASC, m.match_number ASC, m.id ASC
             LIMIT 120"
        );
        $stmt->execute([':tid' => $tournamentId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    /** @return array<int, array<string, mixed>> */
    public function listPublicPlayers(int $limit = 80): array
    {
        $stmt = Database::connection()->prepare(
            "SELECT p.uuid, p.full_name, p.player_role AS playing_role, p.batting_style, p.bowling_style,
                    o.name AS organization_name
             FROM players p
             INNER JOIN organizations o ON o.id = p.organization_id AND o.status = 'active'
             WHERE p.status = 'active'
             ORDER BY p.full_name ASC
             LIMIT {$limit}"
        );
        $stmt->execute();
        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    /** @return array<int, array<string, mixed>> */
    public function listPublicTeams(int $limit = 80): array
    {
        $stmt = Database::connection()->prepare(
            "SELECT t.uuid, t.name, t.short_name, t.primary_color, o.name AS organization_name
             FROM teams t
             INNER JOIN organizations o ON o.id = t.organization_id AND o.status = 'active'
             WHERE t.status = 'active'
             ORDER BY t.name ASC
             LIMIT {$limit}"
        );
        $stmt->execute();
        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    /** @return array<string, mixed>|null */
    public function getPublicPlayerCareerStats(string $uuid): ?array
    {
        $pdo = Database::connection();
        $stmt = $pdo->prepare(
            "SELECT p.*, p.player_role AS playing_role, mf.storage_path AS photo_path, o.name AS organization_name
             FROM players p
             LEFT JOIN media_files mf ON mf.organization_id = p.organization_id AND mf.id = p.photo_media_id
             INNER JOIN organizations o ON o.id = p.organization_id AND o.status = 'active'
             WHERE p.uuid = :uuid AND p.status = 'active' LIMIT 1"
        );
        $stmt->execute([':uuid' => $uuid]);
        $player = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!is_array($player)) {
            return null;
        }
        $pid = (int) $player['id'];
        $agg = $pdo->prepare(
            'SELECT COUNT(DISTINCT innings_id) AS innings,
                    COALESCE(SUM(runs_scored), 0) AS runs,
                    COALESCE(SUM(balls_faced), 0) AS balls,
                    COALESCE(SUM(fours_hit), 0) AS fours,
                    COALESCE(SUM(sixes_hit), 0) AS sixes,
                    COALESCE(MAX(runs_scored), 0) AS highest_score,
                    COALESCE(SUM(CASE WHEN is_out = 1 THEN 1 ELSE 0 END), 0) AS outs,
                    COALESCE(SUM(wickets_credited), 0) AS wickets,
                    COALESCE(SUM(runs_conceded), 0) AS runs_conceded,
                    COALESCE(SUM(legal_balls_bowled), 0) AS balls_bowled
             FROM player_match_statistics WHERE player_id = :pid'
        );
        $agg->execute([':pid' => $pid]);
        $b = $agg->fetch(PDO::FETCH_ASSOC) ?: [];

        $runs = (int) ($b['runs'] ?? 0);
        $balls = (int) ($b['balls'] ?? 0);
        $outs = (int) ($b['outs'] ?? 0);
        $wkts = (int) ($b['wickets'] ?? 0);
        $conceded = (int) ($b['runs_conceded'] ?? 0);
        $ballsBowled = (int) ($b['balls_bowled'] ?? 0);

        return [
            'player'        => $player,
            'innings'       => (int) ($b['innings'] ?? 0),
            'runs'          => $runs,
            'balls'         => $balls,
            'fours'         => (int) ($b['fours'] ?? 0),
            'sixes'         => (int) ($b['sixes'] ?? 0),
            'highest_score' => (int) ($b['highest_score'] ?? 0),
            'average'       => $outs > 0 ? round($runs / $outs, 2) : (float) $runs,
            'strike_rate'   => $balls > 0 ? round(($runs / $balls) * 100, 2) : 0.0,
            'wickets'       => $wkts,
            'economy'       => $ballsBowled > 0 ? round(($conceded / $ballsBowled) * 6, 2) : 0.0,
        ];
    }

    /** @return array<string, mixed>|null */
    public function getPublicTeamRecord(string $uuid): ?array
    {
        $pdo = Database::connection();
        $stmt = $pdo->prepare(
            "SELECT t.*, o.name AS organization_name
             FROM teams t
             INNER JOIN organizations o ON o.id = t.organization_id AND o.status = 'active'
             WHERE t.uuid = :uuid AND t.status = 'active' LIMIT 1"
        );
        $stmt->execute([':uuid' => $uuid]);
        $team = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!is_array($team)) {
            return null;
        }
        $tid = (int) $team['id'];
        $mStmt = $pdo->prepare(
            "SELECT COUNT(*) AS played,
                    SUM(CASE WHEN winner_team_id = :tid1 THEN 1 ELSE 0 END) AS won,
                    SUM(CASE WHEN status = 'completed' AND winner_team_id IS NOT NULL AND winner_team_id != :tid2 THEN 1 ELSE 0 END) AS lost
             FROM matches
             WHERE (team_a_id = :tid3 OR team_b_id = :tid4)
               AND status IN ('completed', 'tied', 'no_result')"
        );
        $mStmt->execute([':tid1' => $tid, ':tid2' => $tid, ':tid3' => $tid, ':tid4' => $tid]);
        $stats = $mStmt->fetch(PDO::FETCH_ASSOC) ?: [];
        $played = (int) ($stats['played'] ?? 0);
        $won = (int) ($stats['won'] ?? 0);
        $lost = (int) ($stats['lost'] ?? 0);

        return [
            'team'     => $team,
            'played'   => $played,
            'won'      => $won,
            'lost'     => $lost,
            'win_rate' => $played > 0 ? round(($won / $played) * 100, 1) : 0.0,
        ];
    }

    /** @return array<int, array<string, mixed>> */
    public function getHeadToHeadMatches(int $teamAId, int $teamBId): array
    {
        $stmt = Database::connection()->prepare(
            'SELECT m.uuid, m.status, m.result_summary, m.scheduled_at_utc,
                    t.name AS tournament_name, ta.short_name AS team_a_short, tb.short_name AS team_b_short
             FROM matches m
             INNER JOIN tournaments t ON t.id = m.tournament_id
             INNER JOIN teams ta ON ta.id = m.team_a_id
             INNER JOIN teams tb ON tb.id = m.team_b_id
             WHERE ((m.team_a_id = :a1 AND m.team_b_id = :b1) OR (m.team_a_id = :b2 AND m.team_b_id = :a2))
             ORDER BY m.scheduled_at_utc DESC LIMIT 10'
        );
        $stmt->execute([':a1' => $teamAId, ':b1' => $teamBId, ':b2' => $teamBId, ':a2' => $teamAId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    /**
     * Get per-over cumulative runs series for SVG Run Worm graph.
     * @return array<int, array{label: string, color: string, overs: array<int, array{over: int, runs: int, wickets: int}>}>
     */
    public function getMatchWormSeries(int $matchId): array
    {
        $pdo = Database::connection();
        $innStmt = $pdo->prepare(
            'SELECT i.id, i.innings_number, t.short_name, t.primary_color
             FROM match_innings i
             INNER JOIN teams t ON t.id = i.batting_team_id
             WHERE i.match_id = :mid AND i.is_super_over = 0
             ORDER BY i.innings_number ASC LIMIT 2'
        );
        $innStmt->execute([':mid' => $matchId]);
        $innings = $innStmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
        $series = [];

        foreach ($innings as $inn) {
            $bStmt = $pdo->prepare(
                'SELECT be.over_number,
                        SUM(be.total_runs) AS over_runs,
                        COUNT(w.id) AS over_wkts
                 FROM ball_events be
                 LEFT JOIN ball_dismissals w ON w.ball_event_id = be.id
                 WHERE be.innings_id = :iid AND be.is_reversed = 0
                 GROUP BY be.over_number
                 ORDER BY be.over_number ASC'
            );
            $bStmt->execute([':iid' => (int) $inn['id']]);
            $rows = $bStmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
            $cumRuns = 0;
            $points = [];
            foreach ($rows as $r) {
                $cumRuns += (int) $r['over_runs'];
                $points[] = [
                    'over'    => ((int) $r['over_number']) + 1,
                    'runs'    => $cumRuns,
                    'wickets' => (int) $r['over_wkts'],
                ];
            }
            $series[] = [
                'label' => (string) $inn['short_name'],
                'color' => preg_match('/^#[0-9a-fA-F]{6}$/', (string) ($inn['primary_color'] ?? ''))
                    ? (string) $inn['primary_color']
                    : (((int) $inn['innings_number'] === 1) ? '#0ea5e9' : '#f97316'),
                'overs' => $points,
            ];
        }
        return $series;
    }
}
