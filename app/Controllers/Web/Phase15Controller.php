<?php

declare(strict_types=1);

namespace App\Controllers\Web;

use App\Core\Config;
use App\Core\Database;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\TenantContext;
use App\Repositories\Phase15Repository;
use App\Services\DashboardService;
use App\Services\Phase15Helper;
use App\Services\PublicCricketService;
use App\Services\QrBadgeHelper;
use PDO;

/**
 * Phase 15 — Pro Cricket Suite Controller (All 14 Features).
 * Public tools (zero login required) + Tenant-isolated Organizer modules.
 */
final class Phase15Controller
{
    public function __construct(
        private readonly Phase15Repository $repo = new Phase15Repository(),
        private readonly PublicCricketService $publicService = new PublicCricketService()
    ) {
    }

    /** @return array<int, array<string, string>> */
    private function sidebar(): array
    {
        return (new DashboardService())->buildSidebarMenu();
    }

    private function orgId(): int
    {
        return (int) (TenantContext::organizationId() ?? 0);
    }

    private function userId(): int
    {
        return (int) (Session::get('auth_user_id') ?? 0);
    }

    /* ===================== 1. QUICK MATCH (10-SEC START) ===================== */

    public function quickMatch(Request $request): Response
    {
        return Response::view('public/quick_match', [
            'title' => 'Quick Match Scorer (10-Sec Start) — HK Cricket Live',
        ]);
    }

    /* ===================== 2. 3D DIGITAL COIN TOSS ===================== */

    public function coinToss(Request $request): Response
    {
        return Response::view('tools/toss', [
            'title' => '3D Digital Coin Toss — HK Cricket Live',
        ]);
    }

    /* ===================== 3. QR-VERIFIED AWARD CERTIFICATES ===================== */

    public function certificate(Request $request): Response
    {
        $recipient = trim((string) ($request->query['recipient'] ?? 'Player Name'));
        $award = trim((string) ($request->query['award'] ?? 'Man of the Match'));
        $tournament = trim((string) ($request->query['tournament'] ?? 'HK Premier Cup 2026'));
        $team = trim((string) ($request->query['team'] ?? ''));
        $metric = trim((string) ($request->query['metric'] ?? ''));
        $date = trim((string) ($request->query['date'] ?? gmdate('d M Y')));

        $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
        $verifyUrl = $scheme . '://' . (string) ($_SERVER['HTTP_HOST'] ?? 'localhost:8080')
            . '/certificate?' . http_build_query([
                'recipient'  => $recipient,
                'award'      => $award,
                'tournament' => $tournament,
                'team'       => $team,
                'metric'     => $metric,
                'date'       => $date,
            ]);

        return Response::view('tools/certificate', [
            'title'      => 'Digital Award Certificate — HK Cricket Live',
            'recipient'  => $recipient,
            'award'      => $award,
            'tournament' => $tournament,
            'team'       => $team,
            'metric'     => $metric,
            'date'       => $date,
            'developer'  => (string) Config::get('app.developer', 'HK COMPUTERS'),
            'qrSvg'      => QrBadgeHelper::renderMatrixSvg($verifyUrl, 96),
            'verifyUrl'  => $verifyUrl,
        ]);
    }

    /* ===================== 4. TEAM & PLAYER COMPARE ===================== */

    public function compare(Request $request): Response
    {
        $mode = ($request->query['mode'] ?? 'players') === 'teams' ? 'teams' : 'players';
        $players = $this->repo->listPublicPlayers(100);
        $teams = $this->repo->listPublicTeams(100);

        $p1Uuid = trim((string) ($request->query['p1'] ?? ($players[0]['uuid'] ?? '')));
        $p2Uuid = trim((string) ($request->query['p2'] ?? ($players[1]['uuid'] ?? $p1Uuid)));
        $t1Uuid = trim((string) ($request->query['t1'] ?? ($teams[0]['uuid'] ?? '')));
        $t2Uuid = trim((string) ($request->query['t2'] ?? ($teams[1]['uuid'] ?? $t1Uuid)));

        $p1 = $p1Uuid !== '' ? $this->repo->getPublicPlayerCareerStats($p1Uuid) : null;
        $p2 = $p2Uuid !== '' ? $this->repo->getPublicPlayerCareerStats($p2Uuid) : null;
        $t1 = $t1Uuid !== '' ? $this->repo->getPublicTeamRecord($t1Uuid) : null;
        $t2 = $t2Uuid !== '' ? $this->repo->getPublicTeamRecord($t2Uuid) : null;

        $h2h = [];
        if ($t1 !== null && $t2 !== null && (int) $t1['team']['id'] !== (int) $t2['team']['id']) {
            $h2h = $this->repo->getHeadToHeadMatches((int) $t1['team']['id'], (int) $t2['team']['id']);
        }

        return Response::view('public/compare', [
            'title'   => 'Player & Team Compare — HK Cricket Live',
            'mode'    => $mode,
            'players' => $players,
            'teams'   => $teams,
            'p1'      => $p1,
            'p2'      => $p2,
            't1'      => $t1,
            't2'      => $t2,
            'p1Uuid'  => $p1Uuid,
            'p2Uuid'  => $p2Uuid,
            't1Uuid'  => $t1Uuid,
            't2Uuid'  => $t2Uuid,
            'h2h'     => $h2h,
        ]);
    }

    /* ===================== 5. KNOCKOUT BRACKET TREE ===================== */

    public function tournamentBracket(Request $request): Response
    {
        $uuid = (string) $request->param('uuid', '');
        $detail = $this->publicService->getTournamentDetail($uuid);
        if ($detail === null) {
            return Response::view('public/not_found', ['title' => 'Not Found', 'message' => 'Tournament not found or private.'], 'layouts/main', 404);
        }
        $tournament = $detail['tournament'];
        $tIdStmt = Database::connection()->prepare("SELECT id FROM tournaments WHERE uuid = :uuid AND visibility = 'public' LIMIT 1");
        $tIdStmt->execute([':uuid' => $uuid]);
        $tId = (int) ($tIdStmt->fetchColumn() ?: 0);
        $matches = $tId > 0 ? $this->repo->getTournamentBracketMatches($tId) : [];
        $bracket = Phase15Helper::buildKnockoutBracket($matches);

        return Response::view('public/bracket', [
            'title'      => (string) $tournament['name'] . ' — Knockout Bracket',
            'tournament' => $tournament,
            'bracket'    => $bracket,
        ]);
    }

    /* ===================== 6. TV / LED PROJECTOR SCOREBOARD ===================== */

    public function tvScoreboard(Request $request): Response
    {
        $uuid = (string) $request->param('uuid', '');
        $payload = $this->publicService->getLiveMatchCenter($uuid, false);
        if ($payload === null) {
            return Response::view('public/not_found', ['title' => 'Not Found', 'message' => 'Match not found or private.'], 'layouts/main', 404);
        }
        $sponsors = [];
        $oStmt = Database::connection()->prepare("SELECT m.organization_id FROM matches m INNER JOIN tournaments t ON t.id = m.tournament_id WHERE m.uuid = :uuid AND t.visibility = 'public' LIMIT 1");
        $oStmt->execute([':uuid' => $uuid]);
        $orgId = (int) ($oStmt->fetchColumn() ?: 0);
        if ($orgId > 0) {
            $stmt = Database::connection()->prepare(
                'SELECT uuid, name, tagline, tier, logo_color, logo_path FROM tournament_sponsors WHERE organization_id = :org_id AND is_active = 1 ORDER BY sort_order ASC LIMIT 10'
            );
            $stmt->execute([':org_id' => $orgId]);
            $sponsors = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
        }

        // Render standalone layout-free full-screen TV view
        return Response::view('public/tv_scoreboard', [
            'title'    => 'TV Scoreboard — ' . (string) $payload['match']['team_a_short'] . ' vs ' . (string) $payload['match']['team_b_short'],
            'payload'  => $payload,
            'sponsors' => $sponsors,
        ], '');
    }

    /* ===================== 7. LIVE FAN POLLS ===================== */

    public function votePoll(Request $request): Response
    {
        $uuid = (string) $request->param('uuid', '');
        $choice = strtolower(trim((string) ($request->body['choice'] ?? '')));
        $voterKey = ($_COOKIE['hk_voter_id'] ?? '');
        if (!is_string($voterKey) || strlen($voterKey) < 16) {
            $voterKey = bin2hex(random_bytes(16));
            setcookie('hk_voter_id', $voterKey, [
                'expires'  => time() + 86400 * 30,
                'path'     => '/',
                'httponly' => true,
                'samesite' => 'Lax',
            ]);
        }
        $voterHash = hash('sha256', $voterKey . '|' . $request->ip);
        $res = $this->repo->castPollVote($uuid, $choice, $voterHash);
        return Response::json((bool) $res['ok'], (string) $res['message'], ['poll' => $res['poll'] ?? null], [], $res['ok'] ? 200 : 409);
    }

    public function pollsAdmin(Request $request): Response
    {
        $orgId = $this->orgId();
        $stmt = Database::connection()->prepare(
            'SELECT m.uuid, m.match_number, ta.short_name AS team_a_short, tb.short_name AS team_b_short
             FROM matches m
             INNER JOIN teams ta ON ta.id = m.team_a_id
             INNER JOIN teams tb ON tb.id = m.team_b_id
             WHERE m.organization_id = :org_id ORDER BY m.scheduled_at_utc DESC LIMIT 50'
        );
        $stmt->execute([':org_id' => $orgId]);

        return Response::view('advanced/polls', [
            'title'       => 'Live Fan Polls — Admin',
            'sidebarMenu' => $this->sidebar(),
            'activeNav'   => 'polls',
            'polls'       => $this->repo->listOrgPolls($orgId),
            'matches'     => $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [],
        ], 'layouts/dashboard');
    }

    public function storePoll(Request $request): Response
    {
        $orgId = $this->orgId();
        $q = trim((string) ($request->body['question'] ?? ''));
        $a = trim((string) ($request->body['option_a'] ?? ''));
        $b = trim((string) ($request->body['option_b'] ?? ''));
        $c = trim((string) ($request->body['option_c'] ?? ''));
        $matchUuid = trim((string) ($request->body['match_uuid'] ?? ''));

        if ($q === '' || $a === '' || $b === '') {
            Session::flash('error', 'Question and at least 2 options are required.');
            return Response::redirect('/polls');
        }
        $matchId = null;
        if ($matchUuid !== '') {
            $mStmt = Database::connection()->prepare('SELECT id FROM matches WHERE organization_id = :org_id AND uuid = :uuid LIMIT 1');
            $mStmt->execute([':org_id' => $orgId, ':uuid' => $matchUuid]);
            $mid = $mStmt->fetchColumn();
            if ($mid !== false) {
                $matchId = (int) $mid;
            }
        }
        $this->repo->createPoll($orgId, $matchId, $q, $a, $b, $c !== '' ? $c : null);
        Session::flash('success', 'Fan poll published!');
        return Response::redirect('/polls');
    }

    public function togglePoll(Request $request): Response
    {
        $this->repo->togglePoll($this->orgId(), (string) $request->param('uuid', ''));
        Session::flash('success', 'Poll status updated.');
        return Response::redirect('/polls');
    }

    public function deletePoll(Request $request): Response
    {
        $this->repo->deletePoll($this->orgId(), (string) $request->param('uuid', ''));
        Session::flash('success', 'Poll deleted.');
        return Response::redirect('/polls');
    }

    /* ===================== 8. SPONSOR ANALYTICS API ===================== */

    public function sponsorEventApi(Request $request): Response
    {
        $uuid = (string) $request->param('uuid', '');
        $event = strtolower(trim((string) ($request->body['event'] ?? 'impression')));
        $ok = $this->repo->recordSponsorEvent($uuid, $event);
        return Response::json($ok, $ok ? 'Recorded' : 'Sponsor not found', [], [], $ok ? 200 : 404);
    }

    /* ===================== 9. IPL-STYLE LIVE PLAYER AUCTION ===================== */

    public function auctionAdmin(Request $request): Response
    {
        $orgId = $this->orgId();
        $auctions = $this->repo->listAuctions($orgId);
        $selectedUuid = trim((string) ($request->query['auction'] ?? ($auctions[0]['uuid'] ?? '')));
        $bundle = $selectedUuid !== '' ? $this->repo->getAuctionBundleByUuid($orgId, $selectedUuid) : null;

        return Response::view('advanced/auction', [
            'title'       => 'Live Player Auction Room — Admin',
            'sidebarMenu' => $this->sidebar(),
            'activeNav'   => 'auction',
            'auctions'    => $auctions,
            'bundle'      => $bundle,
        ], 'layouts/dashboard');
    }

    public function createAuction(Request $request): Response
    {
        $title = trim((string) ($request->body['title'] ?? ''));
        $purse = (float) ($request->body['default_purse'] ?? 100000);
        $step = (float) ($request->body['bid_step'] ?? 5000);
        if ($title === '') {
            Session::flash('error', 'Auction title is required.');
            return Response::redirect('/auction');
        }
        $uuid = $this->repo->createAuction($this->orgId(), $title, $purse, $step);
        Session::flash('success', 'Auction room created! Add teams and players below.');
        return Response::redirect('/auction?auction=' . urlencode($uuid));
    }

    public function addAuctionTeam(Request $request): Response
    {
        $orgId = $this->orgId();
        $uuid = (string) $request->param('uuid', '');
        $bundle = $this->repo->getAuctionBundleByUuid($orgId, $uuid);
        if ($bundle === null) {
            return Response::redirect('/auction');
        }
        $name = trim((string) ($request->body['team_name'] ?? ''));
        $short = strtoupper(mb_substr(trim((string) ($request->body['short_name'] ?? $name)), 0, 4));
        $color = (string) ($request->body['color_hex'] ?? '#0B1F4D');
        if (!preg_match('/^#[0-9a-fA-F]{6}$/', $color)) {
            $color = '#0B1F4D';
        }
        $purse = max(1000, (float) ($request->body['purse_total'] ?? $bundle['auction']['default_purse']));
        if ($name !== '') {
            Database::connection()->prepare(
                'INSERT INTO auction_teams (auction_id, organization_id, team_name, short_name, color_hex, purse_total)
                 VALUES (:aid, :org_id, :name, :short, :color, :purse)'
            )->execute([
                ':aid'    => (int) $bundle['auction']['id'],
                ':org_id' => $orgId,
                ':name'   => mb_substr($name, 0, 120),
                ':short'  => $short !== '' ? $short : 'TM',
                ':color'  => $color,
                ':purse'  => $purse,
            ]);
            Session::flash('success', 'Auction team added.');
        }
        return Response::redirect('/auction?auction=' . urlencode($uuid));
    }

    public function addAuctionPlayer(Request $request): Response
    {
        $orgId = $this->orgId();
        $uuid = (string) $request->param('uuid', '');
        $bundle = $this->repo->getAuctionBundleByUuid($orgId, $uuid);
        if ($bundle === null) {
            return Response::redirect('/auction');
        }
        $name = trim((string) ($request->body['player_name'] ?? ''));
        $role = trim((string) ($request->body['role_label'] ?? 'All-Rounder'));
        $base = max(500, (float) ($request->body['base_price'] ?? 5000));
        $photoPath = null;
        if (isset($_FILES['photo']) && is_array($_FILES['photo']) && (int) ($_FILES['photo']['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_OK) {
            $up = \App\Services\MediaUploadHelper::uploadPublicSquareImage($_FILES['photo'], 'auction-photos', 'auc', 400);
            if ($up['ok']) {
                $photoPath = (string) $up['public_path'];
            }
        }
        if ($name !== '') {
            Database::connection()->prepare(
                'INSERT INTO auction_players (auction_id, organization_id, player_name, role_label, photo_path, base_price, status, sort_order)
                 VALUES (:aid, :org_id, :name, :role, :photo, :base, "pending", :ord)'
            )->execute([
                ':aid'    => (int) $bundle['auction']['id'],
                ':org_id' => $orgId,
                ':name'   => mb_substr($name, 0, 140),
                ':role'   => mb_substr($role, 0, 50),
                ':photo'  => $photoPath,
                ':base'   => $base,
                ':ord'    => count($bundle['players']) + 1,
            ]);
            Session::flash('success', 'Player added to auction pool' . ($photoPath ? ' with photo!' : '.'));
        }
        return Response::redirect('/auction?auction=' . urlencode($uuid));
    }

    public function uploadAuctionPlayerPhoto(Request $request): Response
    {
        $orgId = $this->orgId();
        $uuid = (string) $request->param('uuid', '');
        $playerId = (int) $request->param('playerId', 0);
        $bundle = $this->repo->getAuctionBundleByUuid($orgId, $uuid);
        if ($bundle === null || $playerId <= 0) {
            return Response::redirect('/auction');
        }
        $up = \App\Services\MediaUploadHelper::uploadPublicSquareImage(
            is_array($_FILES['photo'] ?? null) ? $_FILES['photo'] : [],
            'auction-photos',
            'auc-' . $playerId,
            400
        );
        if (!$up['ok']) {
            Session::flash('error', $up['message']);
            return Response::redirect('/auction?auction=' . urlencode($uuid));
        }
        Database::connection()->prepare(
            'UPDATE auction_players SET photo_path = :photo WHERE id = :pid AND auction_id = :aid AND organization_id = :org_id'
        )->execute([
            ':photo'  => (string) $up['public_path'],
            ':pid'    => $playerId,
            ':aid'    => (int) $bundle['auction']['id'],
            ':org_id' => $orgId,
        ]);
        Session::flash('success', 'Auction player photo updated (auto-cropped 400×400)!');
        return Response::redirect('/auction?auction=' . urlencode($uuid));
    }

    public function auctionAction(Request $request): Response
    {
        $orgId = $this->orgId();
        $uuid = (string) $request->param('uuid', '');
        $bundle = $this->repo->getAuctionBundleByUuid($orgId, $uuid);
        if ($bundle === null) {
            return Response::redirect('/auction');
        }
        $pdo = Database::connection();
        $auction = $bundle['auction'];
        $aid = (int) $auction['id'];
        $action = (string) ($request->body['action'] ?? '');

        if ($action === 'set_live') {
            $pid = (int) ($request->body['player_id'] ?? 0);
            $pStmt = $pdo->prepare('SELECT * FROM auction_players WHERE id = :pid AND auction_id = :aid AND organization_id = :org_id LIMIT 1');
            $pStmt->execute([':pid' => $pid, ':aid' => $aid, ':org_id' => $orgId]);
            $player = $pStmt->fetch(PDO::FETCH_ASSOC);
            if (is_array($player)) {
                $pdo->prepare('UPDATE auction_players SET status = "pending" WHERE auction_id = :aid AND status = "live"')->execute([':aid' => $aid]);
                $pdo->prepare('UPDATE auction_players SET status = "live" WHERE id = :pid')->execute([':pid' => $pid]);
                $pdo->prepare('UPDATE player_auctions SET current_player_id = :pid, current_bid = :bid, current_team_id = NULL WHERE id = :aid')
                    ->execute([':pid' => $pid, ':bid' => (float) $player['base_price'], ':aid' => $aid]);
                Session::flash('success', (string) $player['player_name'] . ' is now on the block!');
            }
        } elseif ($action === 'bid') {
            $tid = (int) ($request->body['team_id'] ?? 0);
            $inc = (float) ($request->body['increment'] ?? $auction['bid_step']);
            $tStmt = $pdo->prepare('SELECT * FROM auction_teams WHERE id = :tid AND auction_id = :aid AND organization_id = :org_id LIMIT 1');
            $tStmt->execute([':tid' => $tid, ':aid' => $aid, ':org_id' => $orgId]);
            $team = $tStmt->fetch(PDO::FETCH_ASSOC);
            if (is_array($team) && (int) ($auction['current_player_id'] ?? 0) > 0) {
                $nextBid = ((int) ($auction['current_team_id'] ?? 0) === 0)
                    ? max((float) $auction['current_bid'], 0)
                    : ((float) $auction['current_bid'] + max(500, $inc));
                $rem = (float) $team['purse_total'] - (float) $team['purse_spent'];
                if ($nextBid > $rem) {
                    Session::flash('error', (string) $team['team_name'] . ' purse insufficient (Remaining ₹' . number_format($rem, 0) . ')!');
                } else {
                    $pdo->prepare('UPDATE player_auctions SET current_bid = :bid, current_team_id = :tid WHERE id = :aid')
                        ->execute([':bid' => $nextBid, ':tid' => $tid, ':aid' => $aid]);
                }
            }
        } elseif ($action === 'sold') {
            $pid = (int) ($auction['current_player_id'] ?? 0);
            $tid = (int) ($auction['current_team_id'] ?? 0);
            $bid = (float) ($auction['current_bid'] ?? 0);
            if ($pid > 0 && $tid > 0 && $bid > 0) {
                $pdo->beginTransaction();
                $pdo->prepare('UPDATE auction_players SET status = "sold", sold_price = :price, sold_team_id = :tid WHERE id = :pid AND auction_id = :aid')
                    ->execute([':price' => $bid, ':tid' => $tid, ':pid' => $pid, ':aid' => $aid]);
                $pdo->prepare('UPDATE auction_teams SET purse_spent = purse_spent + :price, players_count = players_count + 1 WHERE id = :tid AND auction_id = :aid')
                    ->execute([':price' => $bid, ':tid' => $tid, ':aid' => $aid]);
                $pdo->prepare('UPDATE player_auctions SET current_player_id = NULL, current_bid = 0, current_team_id = NULL WHERE id = :aid')
                    ->execute([':aid' => $aid]);
                $pdo->commit();
                Session::flash('success', 'SOLD for ₹' . number_format($bid, 0) . '!');
            } else {
                Session::flash('error', 'Place at least one team bid before marking SOLD.');
            }
        } elseif ($action === 'unsold') {
            $pid = (int) ($auction['current_player_id'] ?? 0);
            if ($pid > 0) {
                $pdo->prepare('UPDATE auction_players SET status = "unsold" WHERE id = :pid AND auction_id = :aid')->execute([':pid' => $pid, ':aid' => $aid]);
                $pdo->prepare('UPDATE player_auctions SET current_player_id = NULL, current_bid = 0, current_team_id = NULL WHERE id = :aid')->execute([':aid' => $aid]);
                Session::flash('success', 'Player marked UNSOLD.');
            }
        } elseif ($action === 'undo_sold') {
            $pid = (int) ($request->body['player_id'] ?? 0);
            $pStmt = $pdo->prepare('SELECT * FROM auction_players WHERE id = :pid AND auction_id = :aid AND status = "sold" LIMIT 1');
            $pStmt->execute([':pid' => $pid, ':aid' => $aid]);
            $p = $pStmt->fetch(PDO::FETCH_ASSOC);
            if (is_array($p)) {
                $pdo->beginTransaction();
                $pdo->prepare('UPDATE auction_teams SET purse_spent = GREATEST(0, purse_spent - :price), players_count = GREATEST(0, players_count - 1) WHERE id = :tid')
                    ->execute([':price' => (float) $p['sold_price'], ':tid' => (int) $p['sold_team_id']]);
                $pdo->prepare('UPDATE auction_players SET status = "pending", sold_price = NULL, sold_team_id = NULL WHERE id = :pid')
                    ->execute([':pid' => $pid]);
                $pdo->commit();
                Session::flash('success', 'Sale reversed and purse refunded.');
            }
        }

        return Response::redirect('/auction?auction=' . urlencode($uuid));
    }

    public function auctionProjector(Request $request): Response
    {
        $token = (string) $request->param('token', '');
        $bundle = $this->repo->getAuctionBundleByToken($token);
        if ($bundle === null) {
            return Response::view('public/not_found', ['title' => 'Not Found', 'message' => 'Auction projector link not found.'], 'layouts/main', 404);
        }
        return Response::view('public/auction_projector', [
            'title'  => (string) $bundle['auction']['title'] . ' — Live Auction Screen',
            'bundle' => $bundle,
            'token'  => $token,
        ], '');
    }

    public function auctionProjectorApi(Request $request): Response
    {
        $token = (string) $request->param('token', '');
        $bundle = $this->repo->getAuctionBundleByToken($token);
        if ($bundle === null) {
            return Response::json(false, 'Not found', [], [], 404);
        }
        return Response::json(true, 'OK', $bundle, [], 200);
    }

    /* ===================== 10. OFFICIALS & CLASH CHECKER ===================== */

    public function officialsAdmin(Request $request): Response
    {
        $orgId = $this->orgId();
        $assignments = $this->repo->listOfficialAssignments($orgId);
        $clashReport = Phase15Helper::detectOfficialClashes($assignments);

        $mStmt = Database::connection()->prepare(
            'SELECT m.uuid, m.match_number, m.scheduled_at_utc, v.name AS venue_name,
                    ta.short_name AS team_a_short, tb.short_name AS team_b_short
             FROM matches m
             LEFT JOIN venues v ON v.id = m.venue_id
             INNER JOIN teams ta ON ta.id = m.team_a_id
             INNER JOIN teams tb ON tb.id = m.team_b_id
             WHERE m.organization_id = :org_id ORDER BY m.scheduled_at_utc DESC LIMIT 100'
        );
        $mStmt->execute([':org_id' => $orgId]);

        return Response::view('advanced/officials', [
            'title'        => 'Umpires, Scorers & Clash Checker — Admin',
            'sidebarMenu'  => $this->sidebar(),
            'activeNav'    => 'officials',
            'assignments'  => $assignments,
            'clashes'      => $clashReport['clashes'],
            'conflictIds'  => $clashReport['conflict_ids'],
            'matches'      => $mStmt->fetchAll(PDO::FETCH_ASSOC) ?: [],
        ], 'layouts/dashboard');
    }

    public function storeOfficialAssignment(Request $request): Response
    {
        $orgId = $this->orgId();
        $matchUuid = trim((string) ($request->body['match_uuid'] ?? ''));
        $name = trim((string) ($request->body['official_name'] ?? ''));
        $role = (string) ($request->body['official_role'] ?? 'umpire_1');
        $venue = trim((string) ($request->body['venue_name'] ?? ''));
        $start = trim((string) ($request->body['slot_start'] ?? ''));
        $end = trim((string) ($request->body['slot_end'] ?? ''));

        if (!in_array($role, ['umpire_1', 'umpire_2', 'third_umpire', 'match_referee', 'scorer'], true)) {
            $role = 'umpire_1';
        }
        $mStmt = Database::connection()->prepare('SELECT id FROM matches WHERE organization_id = :org_id AND uuid = :uuid LIMIT 1');
        $mStmt->execute([':org_id' => $orgId, ':uuid' => $matchUuid]);
        $matchId = $mStmt->fetchColumn();

        if ($matchId === false || $name === '' || $start === '' || $end === '') {
            Session::flash('error', 'Match, official name, start time, and end time are required.');
            return Response::redirect('/officials');
        }
        $startDb = date('Y-m-d H:i:s', strtotime($start) ?: time());
        $endDb = date('Y-m-d H:i:s', strtotime($end) ?: (time() + 10800));
        if (strtotime($endDb) <= strtotime($startDb)) {
            Session::flash('error', 'End time must be after start time.');
            return Response::redirect('/officials');
        }

        Database::connection()->prepare(
            'INSERT INTO match_official_assignments (uuid, organization_id, match_id, official_name, official_role, venue_name, slot_start_utc, slot_end_utc)
             VALUES (:uuid, :org_id, :mid, :name, :role, :venue, :start, :end)'
        )->execute([
            ':uuid'   => Phase15Helper::buildUuidV4(),
            ':org_id' => $orgId,
            ':mid'    => (int) $matchId,
            ':name'   => mb_substr($name, 0, 140),
            ':role'   => $role,
            ':venue'  => $venue !== '' ? mb_substr($venue, 0, 160) : null,
            ':start'  => $startDb,
            ':end'    => $endDb,
        ]);
        Session::flash('success', 'Official assigned. Any overlap clash is highlighted above.');
        return Response::redirect('/officials');
    }

    public function deleteOfficialAssignment(Request $request): Response
    {
        $uuid = (string) $request->param('uuid', '');
        Database::connection()->prepare(
            'DELETE FROM match_official_assignments WHERE organization_id = :org_id AND uuid = :uuid LIMIT 1'
        )->execute([':org_id' => $this->orgId(), ':uuid' => $uuid]);
        Session::flash('success', 'Assignment removed.');
        return Response::redirect('/officials');
    }

    /* ===================== 11. DIRECT ANDROID APK SETTINGS ===================== */

    public function appSettingsAdmin(Request $request): Response
    {
        return Response::view('advanced/app_settings', [
            'title'       => 'Mobile App & Direct APK Settings — Admin',
            'sidebarMenu' => $this->sidebar(),
            'activeNav'   => 'app-settings',
            'settings'    => $this->repo->getAppSettings($this->orgId()),
        ], 'layouts/dashboard');
    }

    public function saveAppSettings(Request $request): Response
    {
        $enabled = !empty($request->body['apk_enabled']) ? 1 : 0;
        $rawApk = trim((string) ($request->body['apk_url'] ?? ''));
        $rawPlay = trim((string) ($request->body['play_store_url'] ?? ''));
        $apkUrl = $rawApk !== '' ? Phase15Helper::validateSafeAppUrl($rawApk) : null;
        $playUrl = $rawPlay !== '' ? Phase15Helper::validateSafeAppUrl($rawPlay) : null;

        if (($rawApk !== '' && $apkUrl === null) || ($rawPlay !== '' && $playUrl === null)) {
            Session::flash('error', 'Download links must use HTTPS (or a local /path/to/file.apk).');
            return Response::redirect('/app-settings');
        }
        $version = mb_substr(trim((string) ($request->body['version_label'] ?? 'v1.0')), 0, 40) ?: 'v1.0';
        $notes = mb_substr(trim((string) ($request->body['release_notes'] ?? '')), 0, 500);

        $this->repo->saveAppSettings($this->orgId(), $enabled, $apkUrl, $playUrl, $version, $notes, $this->userId());
        // Also keep platform-default row synced so public /download-app picks it up cleanly
        $this->repo->saveAppSettings(null, $enabled, $apkUrl, $playUrl, $version, $notes, $this->userId());

        Session::flash('success', 'Mobile App & APK distribution settings saved!');
        return Response::redirect('/app-settings');
    }
}
