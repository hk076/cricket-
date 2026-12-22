<?php

declare(strict_types=1);

namespace App\Controllers\Web;

use App\Core\Database;
use App\Core\Logger;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\TenantContext;
use App\Repositories\AdvancedSuiteRepository;
use App\Services\DashboardService;
use App\Services\DlsCalculator;
use App\Services\PublicCricketService;
use App\Services\QrBadgeHelper;
use PDO;

/**
 * Phase 14 — Advanced Ground, Organizer & Broadcast Features Controller.
 * Covers: Team Self-Registration + QR, Approve/Reject, Sponsors, Finance Ledger,
 * Clone Tournament, OBS Director Remote + YouTube Highlights, Printable Match Sheet,
 * Rain/DLS Calculator, HD Poster Generator, and Player QR Profile Card.
 */
final class AdvancedSuiteController
{
    public function __construct(
        private readonly AdvancedSuiteRepository $repo = new AdvancedSuiteRepository(),
        private readonly DashboardService $dashboard = new DashboardService()
    ) {
    }

    private static function uuidV4(): string
    {
        $b = random_bytes(16);
        $b[6] = chr((ord($b[6]) & 0x0f) | 0x40);
        $b[8] = chr((ord($b[8]) & 0x3f) | 0x80);
        return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($b), 4));
    }

    private static function baseOrigin(): string
    {
        $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
        return $scheme . '://' . (string) ($_SERVER['HTTP_HOST'] ?? 'localhost:8080');
    }

    /* ===================== 1. PUBLIC DLS CALCULATOR ===================== */

    public function dlsTool(Request $request): Response
    {
        $t1 = (int) ($request->query['score'] ?? 160);
        $maxOv = max(1, min(50, (int) ($request->query['overs'] ?? 20)));
        $revOv = max(1, min($maxOv, (int) ($request->query['revised_overs'] ?? 15)));
        $wkts = max(0, min(9, (int) ($request->query['wickets'] ?? 0)));
        $bowled = max(0.0, min((float) $revOv, (float) ($request->query['bowled'] ?? 0)));
        $t1Lost = max(0.0, min((float) ($maxOv - 1), (float) ($request->query['t1_lost'] ?? 0)));
        $t1Bowled = max(0.0, min((float) $maxOv, (float) ($request->query['t1_bowled'] ?? 0)));
        $t1Wkts = max(0, min(9, (int) ($request->query['t1_wickets'] ?? 0)));
        $s2Lost = max(0.0, min((float) $revOv, (float) ($request->query['stop2_lost'] ?? 0)));
        $s2Bowled = max(0.0, min((float) $revOv, (float) ($request->query['stop2_bowled'] ?? 0)));
        $s2Wkts = max(0, min(9, (int) ($request->query['stop2_wickets'] ?? 0)));

        $t1Stops = $t1Lost > 0 ? [['overs_bowled' => $t1Bowled, 'wickets_lost' => $t1Wkts, 'overs_lost' => $t1Lost]] : [];
        $t2Stops = [];
        $firstLost = max(0.0, (float) $maxOv - (float) $revOv);
        if ($firstLost > 0) {
            $t2Stops[] = ['overs_bowled' => $bowled, 'wickets_lost' => $wkts, 'overs_lost' => $firstLost];
        }
        if ($s2Lost > 0) {
            $t2Stops[] = ['overs_bowled' => $s2Bowled, 'wickets_lost' => $s2Wkts, 'overs_lost' => $s2Lost];
        }
        $calc = DlsCalculator::calculateMultiStopTarget($t1, $maxOv, $t1Stops, $t2Stops);

        return Response::view('tools/dls', [
            'title'  => 'Rain / DLS v2 Target Calculator — HK Cricket Live',
            'inputs' => compact('t1', 'maxOv', 'revOv', 'wkts', 'bowled', 't1Lost', 't1Bowled', 't1Wkts', 's2Lost', 's2Bowled', 's2Wkts'),
            'calc'   => $calc,
        ]);
    }

    /* ===================== 2. HD WHATSAPP POSTER GENERATOR ===================== */

    public function posterTool(Request $request): Response
    {
        return Response::view('tools/poster', [
            'title' => 'Match & Score Poster Generator — HK Cricket Live',
        ]);
    }

    /* ===================== 3. PLAYER QR PROFILE CARD ===================== */

    public function playerCard(Request $request): Response
    {
        $uuid = trim((string) $request->param('uuid', ''));
        $profile = (new PublicCricketService())->getPlayerProfile($uuid);
        if ($profile === null) {
            return new Response('Player card not found or private.', 404, ['Content-Type' => 'text/plain; charset=UTF-8']);
        }
        $shareUrl = self::baseOrigin() . '/player/' . rawurlencode($uuid);
        return Response::view('public/player_card', [
            'title'    => (string) ($profile['player']['full_name'] ?? 'Player') . ' — Digital Card',
            'profile'  => $profile,
            'shareUrl' => $shareUrl,
            'qrSvg'    => QrBadgeHelper::renderMatrixSvg($shareUrl, 136),
        ]);
    }

    /* ===================== 4. TEAM SELF-REGISTRATION (ADMIN + PUBLIC) ===================== */

    public function registrations(Request $request): Response
    {
        $orgId = TenantContext::requireOrganizationId();
        $links = $this->repo->listRegistrationLinks($orgId);
        $origin = self::baseOrigin();
        foreach ($links as &$lnk) {
            $url = $origin . '/register-team/' . rawurlencode((string) $lnk['public_code']);
            $lnk['public_url'] = $url;
            $lnk['qr_svg'] = QrBadgeHelper::renderMatrixSvg($url, 108);
        }
        unset($lnk);

        return Response::view('advanced/registrations', [
            'title'       => 'Team Self-Registration & QR — HK Cricket Admin',
            'activeNav'   => 'registrations',
            'sidebarMenu' => $this->dashboard->buildSidebarMenu(),
            'links'       => $links,
            'submissions' => $this->repo->listSubmissions($orgId),
            'tournaments' => $this->repo->listTournamentsMini($orgId),
            'flash'       => Session::pullFlash(),
        ], 'layouts/dashboard');
    }

    public function createRegistrationLink(Request $request): Response
    {
        $orgId = TenantContext::requireOrganizationId();
        $actorId = (int) Session::get('auth_user_id', 0);
        $tournUuid = trim((string) ($request->body['tournament_uuid'] ?? ''));
        $title = mb_substr(trim((string) ($request->body['title'] ?? 'Open Team Entry')), 0, 150);
        $maxSub = max(2, min(256, (int) ($request->body['max_submissions'] ?? 32)));
        $fee = max(0.0, (float) ($request->body['entry_fee_amount'] ?? 0));
        $upi = mb_substr(trim((string) ($request->body['payment_upi'] ?? '')), 0, 120);
        $notes = mb_substr(trim((string) ($request->body['instructions'] ?? '')), 0, 500);

        $pdo = Database::connection();
        $tStmt = $pdo->prepare('SELECT id FROM tournaments WHERE organization_id = :org_id AND uuid = :uuid LIMIT 1');
        $tStmt->execute([':org_id' => $orgId, ':uuid' => $tournUuid]);
        $tournId = (int) ($tStmt->fetchColumn() ?: 0);
        if ($tournId === 0) {
            Session::flash('error', 'Select a valid tournament.');
            return Response::redirect('/registrations');
        }

        $code = 'reg_' . bin2hex(random_bytes(6));
        $pdo->prepare(
            'INSERT INTO team_registration_links
                (uuid, organization_id, tournament_id, public_code, title, max_submissions, entry_fee_amount, payment_upi, instructions, is_active, created_by_user_id)
             VALUES (:uuid, :org_id, :tourn_id, :code, :title, :max_sub, :fee, :upi, :notes, 1, :creator)'
        )->execute([
            ':uuid'     => self::uuidV4(),
            ':org_id'   => $orgId,
            ':tourn_id' => $tournId,
            ':code'     => $code,
            ':title'    => $title !== '' ? $title : 'Open Team Entry',
            ':max_sub'  => $maxSub,
            ':fee'      => round($fee, 2),
            ':upi'      => $upi !== '' ? $upi : null,
            ':notes'    => $notes !== '' ? $notes : null,
            ':creator'  => $actorId > 0 ? $actorId : null,
        ]);

        Session::flash('success', 'Team registration link & QR code generated!');
        return Response::redirect('/registrations');
    }

    public function reviewSubmission(Request $request): Response
    {
        $orgId = TenantContext::requireOrganizationId();
        $actorId = (int) Session::get('auth_user_id', 0);
        $uuid = trim((string) $request->param('uuid', ''));
        $decision = strtolower(trim((string) ($request->body['decision'] ?? '')));
        if (!in_array($decision, ['approved', 'rejected'], true)) {
            Session::flash('error', 'Invalid review decision.');
            return Response::redirect('/registrations');
        }

        $sub = $this->repo->findSubmissionByUuid($orgId, $uuid);
        if (!$sub || (string) $sub['status'] !== 'pending') {
            Session::flash('error', 'Submission not found or already reviewed.');
            return Response::redirect('/registrations');
        }

        $pdo = Database::connection();
        $approvedTeamId = null;

        if ($decision === 'approved') {
            // Auto-create team inside this org and register it into the tournament!
            $tName = (string) $sub['team_name'];
            $tShort = (string) $sub['short_name'];
            $chk = $pdo->prepare('SELECT id FROM teams WHERE organization_id = :org_id AND LOWER(name) = LOWER(:name) LIMIT 1');
            $chk->execute([':org_id' => $orgId, ':name' => $tName]);
            $approvedTeamId = (int) ($chk->fetchColumn() ?: 0);

            if ($approvedTeamId === 0) {
                $pdo->prepare(
                    'INSERT INTO teams (uuid, organization_id, name, short_name, city, manager_name, manager_phone, primary_color, status)
                     VALUES (:uuid, :org_id, :name, :short, :city, :mgr, :phone, :color, \'active\')'
                )->execute([
                    ':uuid'   => self::uuidV4(),
                    ':org_id' => $orgId,
                    ':name'   => $tName,
                    ':short'  => $tShort,
                    ':city'   => $sub['city'] ?: null,
                    ':mgr'    => $sub['captain_name'],
                    ':phone'  => $sub['captain_phone'],
                    ':color'  => '#0B1F4D',
                ]);
                $approvedTeamId = (int) $pdo->lastInsertId();
            }

            $pdo->prepare(
                'INSERT IGNORE INTO tournament_teams (uuid, organization_id, tournament_id, team_id, status)
                 VALUES (:uuid, :org_id, :tourn_id, :team_id, \'approved\')'
            )->execute([
                ':uuid'     => self::uuidV4(),
                ':org_id'   => $orgId,
                ':tourn_id' => (int) $sub['tournament_id'],
                ':team_id'  => $approvedTeamId,
            ]);
        }

        $pdo->prepare(
            'UPDATE team_registration_submissions
             SET status = :status, approved_team_id = :team_id, reviewed_by_user_id = :reviewer, reviewed_at_utc = UTC_TIMESTAMP()
             WHERE organization_id = :org_id AND uuid = :uuid'
        )->execute([
            ':status'   => $decision,
            ':team_id'  => $approvedTeamId,
            ':reviewer' => $actorId > 0 ? $actorId : null,
            ':org_id'   => $orgId,
            ':uuid'     => $uuid,
        ]);

        Session::flash('success', $decision === 'approved' ? 'Team approved & added to tournament automatically!' : 'Registration rejected.');
        return Response::redirect('/registrations');
    }

    public function publicTeamRegistrationForm(Request $request): Response
    {
        $code = trim((string) $request->param('code', ''));
        $link = $this->repo->findActiveRegistrationLinkByCode($code);
        if (!$link) {
            return Response::view('public/not_found', [
                'title'   => 'Registration Link Expired',
                'message' => 'This team registration link is invalid, paused, or has expired.',
            ], 'layouts/main', 404);
        }

        return Response::view('public/register_team', [
            'title' => 'Register Team — ' . (string) $link['tournament_name'],
            'link'  => $link,
            'flash' => Session::pullFlash(),
        ]);
    }

    public function submitPublicTeamRegistration(Request $request): Response
    {
        $code = trim((string) $request->param('code', ''));
        $link = $this->repo->findActiveRegistrationLinkByCode($code);
        if (!$link) {
            Session::flash('error', 'This registration link is no longer active.');
            return Response::redirect('/');
        }
        if ((int) $link['submissions_count'] >= (int) $link['max_submissions']) {
            Session::flash('error', 'Maximum team registrations reached for this tournament.');
            return Response::redirect('/register-team/' . rawurlencode($code));
        }

        $teamName = mb_substr(trim((string) ($request->body['team_name'] ?? '')), 0, 150);
        $short = mb_strtoupper(mb_substr(preg_replace('/[^A-Za-z0-9]/', '', (string) ($request->body['short_name'] ?? '')) ?: '', 0, 6));
        $city = mb_substr(trim((string) ($request->body['city'] ?? '')), 0, 100);
        $capName = mb_substr(trim((string) ($request->body['captain_name'] ?? '')), 0, 150);
        $capPhone = mb_substr(trim((string) ($request->body['captain_phone'] ?? '')), 0, 30);
        $payRef = mb_substr(trim((string) ($request->body['payment_ref'] ?? '')), 0, 120);
        $playersRaw = trim((string) ($request->body['players_list'] ?? ''));

        if ($teamName === '' || $capName === '' || $capPhone === '') {
            Session::flash('error', 'Team name, captain name, and mobile number are required.');
            return Response::redirect('/register-team/' . rawurlencode($code));
        }
        if ($short === '') {
            $short = mb_strtoupper(mb_substr(preg_replace('/[^A-Za-z]/', '', $teamName) ?: 'TM', 0, 3));
        }

        $players = array_values(array_filter(array_map('trim', preg_split('/\r?\n/', $playersRaw) ?: [])));
        $players = array_slice($players, 0, 20);

        // Optional Team Logo self-upload (auto-cropped 400x400 WebP/JPEG via PHP GD)
        $teamLogoPath = null;
        if (isset($_FILES['team_logo']) && is_array($_FILES['team_logo']) && (int) ($_FILES['team_logo']['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_OK) {
            $tlUp = \App\Services\MediaUploadHelper::uploadPublicSquareImage($_FILES['team_logo'], 'team-reg', 'treg', 400);
            if ($tlUp['ok']) {
                $teamLogoPath = (string) $tlUp['public_path'];
            }
        }

        // Optional individual player photo rows (name + selfie/photo)
        $playerPhotos = [];
        $pNames = is_array($request->body['photo_player_names'] ?? null) ? $request->body['photo_player_names'] : [];
        if (isset($_FILES['player_photos']) && is_array($_FILES['player_photos']['name'] ?? null)) {
            $count = min(16, count($_FILES['player_photos']['name']));
            for ($i = 0; $i < $count; $i++) {
                $pName = mb_substr(trim((string) ($pNames[$i] ?? '')), 0, 120);
                $err = (int) ($_FILES['player_photos']['error'][$i] ?? UPLOAD_ERR_NO_FILE);
                if ($pName === '' && $err !== UPLOAD_ERR_OK) {
                    continue;
                }
                $photoUrl = null;
                if ($err === UPLOAD_ERR_OK) {
                    $singleFile = [
                        'name'     => (string) ($_FILES['player_photos']['name'][$i] ?? ''),
                        'type'     => (string) ($_FILES['player_photos']['type'][$i] ?? ''),
                        'tmp_name' => (string) ($_FILES['player_photos']['tmp_name'][$i] ?? ''),
                        'error'    => $err,
                        'size'     => (int) ($_FILES['player_photos']['size'][$i] ?? 0),
                    ];
                    $up = \App\Services\MediaUploadHelper::uploadPublicSquareImage($singleFile, 'player-reg', 'preg', 400);
                    if ($up['ok']) {
                        $photoUrl = (string) $up['public_path'];
                    }
                }
                if ($pName !== '' || $photoUrl !== null) {
                    $label = $pName !== '' ? $pName : ('Player ' . ($i + 1));
                    $playerPhotos[] = ['name' => $label, 'photo' => $photoUrl];
                    if ($pName !== '' && !in_array($pName, $players, true)) {
                        $players[] = $pName;
                    }
                }
            }
        }
        $players = array_slice($players, 0, 25);

        $pdo = Database::connection();
        $pdo->prepare(
            'INSERT INTO team_registration_submissions
                (uuid, organization_id, tournament_id, registration_link_id, team_name, short_name, team_logo_path, city,
                 captain_name, captain_phone, players_json, player_photos_json, payment_status, payment_ref, status)
             VALUES (:uuid, :org_id, :tourn_id, :link_id, :tname, :short, :tlogo, :city, :cname, :cphone, :pjson, :ppjson, :pstatus, :pref, \'pending\')'
        )->execute([
            ':uuid'     => self::uuidV4(),
            ':org_id'   => (int) $link['organization_id'],
            ':tourn_id' => (int) $link['tournament_id'],
            ':link_id'  => (int) $link['id'],
            ':tname'    => $teamName,
            ':short'    => $short,
            ':tlogo'    => $teamLogoPath,
            ':city'     => $city !== '' ? $city : null,
            ':cname'    => $capName,
            ':cphone'   => $capPhone,
            ':pjson'    => json_encode($players, JSON_UNESCAPED_UNICODE) ?: '[]',
            ':ppjson'   => json_encode($playerPhotos, JSON_UNESCAPED_UNICODE) ?: '[]',
            ':pstatus'  => $payRef !== '' ? 'paid' : 'pending',
            ':pref'     => $payRef !== '' ? $payRef : null,
        ]);

        $pdo->prepare('UPDATE team_registration_links SET submissions_count = submissions_count + 1 WHERE id = :id')
            ->execute([':id' => (int) $link['id']]);

        Session::flash('success', 'Team registration submitted with photos! Organizer will review and approve soon.');
        return Response::redirect('/register-team/' . rawurlencode($code));
    }

    /* ===================== 5. FINANCES & SPONSORS HUB ===================== */

    public function finances(Request $request): Response
    {
        $orgId = TenantContext::requireOrganizationId();
        return Response::view('advanced/finances', [
            'title'       => 'Fees, Expenses & Sponsors — HK Cricket Admin',
            'activeNav'   => 'finances',
            'sidebarMenu' => $this->dashboard->buildSidebarMenu(),
            'totals'      => $this->repo->getFinanceTotals($orgId),
            'entries'     => $this->repo->listFinances($orgId),
            'sponsors'    => $this->repo->listSponsors($orgId, false),
            'tournaments' => $this->repo->listTournamentsMini($orgId),
            'flash'       => Session::pullFlash(),
        ], 'layouts/dashboard');
    }

    public function storeFinance(Request $request): Response
    {
        $orgId = TenantContext::requireOrganizationId();
        $actorId = (int) Session::get('auth_user_id', 0);
        $type = ($request->body['entry_type'] ?? 'income') === 'expense' ? 'expense' : 'income';
        $category = mb_substr(trim((string) ($request->body['category'] ?? 'entry_fee')), 0, 80);
        $title = mb_substr(trim((string) ($request->body['title'] ?? '')), 0, 180);
        $amount = round(max(0.0, (float) ($request->body['amount'] ?? 0)), 2);
        $pStatus = ($request->body['payment_status'] ?? 'paid') === 'pending' ? 'pending' : 'paid';
        $date = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) ($request->body['entry_date'] ?? ''))
            ? (string) $request->body['entry_date'] : gmdate('Y-m-d');
        $tournUuid = trim((string) ($request->body['tournament_uuid'] ?? ''));

        if ($title === '' || $amount <= 0) {
            Session::flash('error', 'Title and valid positive amount are required.');
            return Response::redirect('/finances');
        }

        $pdo = Database::connection();
        $tournId = null;
        if ($tournUuid !== '') {
            $ts = $pdo->prepare('SELECT id FROM tournaments WHERE organization_id = :org_id AND uuid = :uuid LIMIT 1');
            $ts->execute([':org_id' => $orgId, ':uuid' => $tournUuid]);
            $tid = (int) ($ts->fetchColumn() ?: 0);
            $tournId = $tid > 0 ? $tid : null;
        }

        $pdo->prepare(
            'INSERT INTO tournament_finances (uuid, organization_id, tournament_id, entry_type, category, title, amount, payment_status, entry_date, created_by_user_id)
             VALUES (:uuid, :org_id, :tourn_id, :etype, :cat, :title, :amt, :pstatus, :edate, :creator)'
        )->execute([
            ':uuid'     => self::uuidV4(),
            ':org_id'   => $orgId,
            ':tourn_id' => $tournId,
            ':etype'    => $type,
            ':cat'      => $category,
            ':title'    => $title,
            ':amt'      => $amount,
            ':pstatus'  => $pStatus,
            ':edate'    => $date,
            ':creator'  => $actorId > 0 ? $actorId : null,
        ]);

        Session::flash('success', 'Ledger entry added.');
        return Response::redirect('/finances');
    }

    public function storeSponsor(Request $request): Response
    {
        $orgId = TenantContext::requireOrganizationId();
        $name = mb_substr(trim((string) ($request->body['name'] ?? '')), 0, 150);
        $tagline = mb_substr(trim((string) ($request->body['tagline'] ?? '')), 0, 180);
        $tier = in_array((string) ($request->body['tier'] ?? 'partner'), ['title', 'gold', 'silver', 'partner'], true)
            ? (string) $request->body['tier'] : 'partner';
        $color = preg_match('/^#[0-9a-fA-F]{6}$/', (string) ($request->body['logo_color'] ?? ''))
            ? (string) $request->body['logo_color'] : '#0B1F4D';
        $url = trim((string) ($request->body['website_url'] ?? ''));
        if ($url !== '' && !str_starts_with(strtolower($url), 'https://')) {
            $url = '';
        }

        if ($name === '') {
            Session::flash('error', 'Sponsor name is required.');
            return Response::redirect('/finances');
        }

        Database::connection()->prepare(
            'INSERT INTO tournament_sponsors (uuid, organization_id, name, tagline, website_url, logo_color, tier, is_active)
             VALUES (:uuid, :org_id, :name, :tagline, :url, :color, :tier, 1)'
        )->execute([
            ':uuid'    => self::uuidV4(),
            ':org_id'  => $orgId,
            ':name'    => $name,
            ':tagline' => $tagline !== '' ? $tagline : null,
            ':url'     => $url !== '' ? $url : null,
            ':color'   => $color,
            ':tier'    => $tier,
        ]);

        Session::flash('success', 'Sponsor slot added! It will rotate in public & OBS views.');
        return Response::redirect('/finances');
    }

    public function deleteSponsor(Request $request): Response
    {
        $orgId = TenantContext::requireOrganizationId();
        $uuid = trim((string) $request->param('uuid', ''));
        Database::connection()->prepare('DELETE FROM tournament_sponsors WHERE organization_id = :org_id AND uuid = :uuid')
            ->execute([':org_id' => $orgId, ':uuid' => $uuid]);
        Session::flash('success', 'Sponsor removed.');
        return Response::redirect('/finances');
    }

    /* ===================== 6. OBS DIRECTOR REMOTE & YOUTUBE HIGHLIGHTS ===================== */

    public function director(Request $request): Response
    {
        $orgId = TenantContext::requireOrganizationId();
        $matches = $this->repo->listMatchesMini($orgId);
        $selectedUuid = trim((string) ($request->query['match'] ?? ''));
        $selected = null;
        foreach ($matches as $m) {
            if ($selectedUuid !== '' && (string) $m['uuid'] === $selectedUuid) {
                $selected = $m;
                break;
            }
        }
        if ($selected === null && $matches !== []) {
            $selected = $matches[0];
        }

        $state = $selected ? $this->repo->getDirectorState($orgId, (int) $selected['id']) : null;
        $highlights = $selected ? $this->repo->listHighlights($orgId, (int) $selected['id']) : [];

        return Response::view('advanced/director', [
            'title'       => 'OBS Broadcast Director & Highlights — HK Cricket Admin',
            'activeNav'   => 'director',
            'sidebarMenu' => $this->dashboard->buildSidebarMenu(),
            'matches'     => $matches,
            'selected'    => $selected,
            'state'       => $state,
            'highlights'  => $highlights,
            'sponsors'    => $this->repo->listSponsors($orgId, true),
            'flash'       => Session::pullFlash(),
        ], 'layouts/dashboard');
    }

    public function updateDirectorSlate(Request $request): Response
    {
        $orgId = TenantContext::requireOrganizationId();
        $actorId = (int) Session::get('auth_user_id', 0);
        $matchUuid = trim((string) ($request->body['match_uuid'] ?? ''));
        $slate = (string) ($request->body['active_slate'] ?? 'scorebar');
        $allowed = ['scorebar', 'toss', 'playing_xi', 'partnership', 'bowler', 'sponsor', 'hidden'];
        if (!in_array($slate, $allowed, true)) {
            $slate = 'scorebar';
        }
        $showSponsor = !empty($request->body['show_sponsor_strip']) ? 1 : 0;

        $pdo = Database::connection();
        $ms = $pdo->prepare('SELECT id FROM matches WHERE organization_id = :org_id AND uuid = :uuid LIMIT 1');
        $ms->execute([':org_id' => $orgId, ':uuid' => $matchUuid]);
        $matchId = (int) ($ms->fetchColumn() ?: 0);
        if ($matchId === 0) {
            Session::flash('error', 'Match not found.');
            return Response::redirect('/director');
        }

        $pdo->prepare(
            'INSERT INTO broadcast_director_state (match_id, organization_id, active_slate, show_sponsor_strip, stream_started_at_utc, updated_by_user_id)
             VALUES (:mid, :org_id, :slate, :sp, UTC_TIMESTAMP(), :uid)
             ON DUPLICATE KEY UPDATE active_slate = VALUES(active_slate), show_sponsor_strip = VALUES(show_sponsor_strip), updated_by_user_id = VALUES(updated_by_user_id)'
        )->execute([
            ':mid'    => $matchId,
            ':org_id' => $orgId,
            ':slate'  => $slate,
            ':sp'     => $showSponsor,
            ':uid'    => $actorId > 0 ? $actorId : null,
        ]);

        Session::flash('success', 'OBS live slate updated to: ' . strtoupper(str_replace('_', ' ', $slate)));
        return Response::redirect('/director?match=' . rawurlencode($matchUuid));
    }

    public function addHighlight(Request $request): Response
    {
        $orgId = TenantContext::requireOrganizationId();
        $actorId = (int) Session::get('auth_user_id', 0);
        $matchUuid = trim((string) ($request->body['match_uuid'] ?? ''));
        $kind = in_array((string) ($request->body['event_kind'] ?? 'custom'), ['four', 'six', 'wicket', 'milestone', 'custom'], true)
            ? (string) $request->body['event_kind'] : 'custom';
        $overLabel = mb_substr(trim((string) ($request->body['over_label'] ?? '')), 0, 16);
        $title = mb_substr(trim((string) ($request->body['title'] ?? '')), 0, 180);
        $offset = max(0, (int) ($request->body['video_offset_seconds'] ?? 0));

        $pdo = Database::connection();
        $ms = $pdo->prepare('SELECT id FROM matches WHERE organization_id = :org_id AND uuid = :uuid LIMIT 1');
        $ms->execute([':org_id' => $orgId, ':uuid' => $matchUuid]);
        $matchId = (int) ($ms->fetchColumn() ?: 0);
        if ($matchId === 0 || $title === '') {
            Session::flash('error', 'Select a valid match and enter highlight title.');
            return Response::redirect('/director');
        }

        $pdo->prepare(
            'INSERT INTO match_highlights (uuid, organization_id, match_id, event_kind, over_label, title, video_offset_seconds, created_by_user_id)
             VALUES (:uuid, :org_id, :mid, :kind, :ov, :title, :offset, :uid)'
        )->execute([
            ':uuid'   => self::uuidV4(),
            ':org_id' => $orgId,
            ':mid'    => $matchId,
            ':kind'   => $kind,
            ':ov'     => $overLabel !== '' ? $overLabel : null,
            ':title'  => $title,
            ':offset' => $offset,
            ':uid'    => $actorId > 0 ? $actorId : null,
        ]);

        Session::flash('success', 'Highlight chapter added for YouTube!');
        return Response::redirect('/director?match=' . rawurlencode($matchUuid));
    }

    /* ===================== 7. QUICK CLONE TOURNAMENT ===================== */

    public function cloneTournament(Request $request): Response
    {
        $orgId = TenantContext::requireOrganizationId();
        $actorId = (int) Session::get('auth_user_id', 0);
        $uuid = trim((string) $request->param('uuid', ''));

        $pdo = Database::connection();
        $stmt = $pdo->prepare('SELECT * FROM tournaments WHERE organization_id = :org_id AND uuid = :uuid LIMIT 1');
        $stmt->execute([':org_id' => $orgId, ':uuid' => $uuid]);
        $src = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!is_array($src)) {
            Session::flash('error', 'Tournament not found.');
            return Response::redirect('/tournaments');
        }

        $newUuid = self::uuidV4();
        $newName = mb_substr((string) $src['name'] . ' (Copy ' . gmdate('Y') . ')', 0, 150);
        $newSlug = strtolower(preg_replace('/[^a-z0-9]+/i', '-', $newName) ?: 'tournament') . '-' . substr(bin2hex(random_bytes(3)), 0, 5);

        $pdo->prepare(
            'INSERT INTO tournaments
                (uuid, organization_id, name, slug, short_name, season_label, format, ball_type,
                 overs_per_innings, balls_per_over, max_teams, wide_runs, no_ball_runs, free_hit_on_no_ball,
                 super_over_enabled, points_win, points_tie, points_no_result, points_loss, nrr_all_out_full_quota,
                 visibility, status, description, created_by_user_id)
             VALUES
                (:uuid, :org_id, :name, :slug, :short, :season, :format, :ball,
                 :overs, :bpo, :max_teams, :wr, :nbr, :fh,
                 :so, :pw, :pt, :pnr, :pl, :nrr,
                 :vis, \'draft\', :desc, :creator)'
        )->execute([
            ':uuid'      => $newUuid,
            ':org_id'    => $orgId,
            ':name'      => $newName,
            ':slug'      => $newSlug,
            ':short'     => $src['short_name'],
            ':season'    => gmdate('Y'),
            ':format'    => $src['format'],
            ':ball'      => $src['ball_type'],
            ':overs'     => $src['overs_per_innings'],
            ':bpo'       => $src['balls_per_over'],
            ':max_teams' => $src['max_teams'],
            ':wr'        => $src['wide_runs'],
            ':nbr'       => $src['no_ball_runs'],
            ':fh'        => $src['free_hit_on_no_ball'],
            ':so'        => $src['super_over_enabled'],
            ':pw'        => $src['points_win'],
            ':pt'        => $src['points_tie'],
            ':pnr'       => $src['points_no_result'],
            ':pl'        => $src['points_loss'],
            ':nrr'       => $src['nrr_all_out_full_quota'],
            ':vis'       => $src['visibility'],
            ':desc'      => $src['description'],
            ':creator'   => $actorId > 0 ? $actorId : null,
        ]);

        Logger::audit('tournament.cloned', 'tournaments', null, null, ['source' => $uuid, 'clone' => $newUuid], $orgId, $actorId);
        Session::flash('success', 'Tournament cloned as a fresh draft season!');
        return Response::redirect('/tournaments/' . rawurlencode($newUuid));
    }

    /* ===================== 8. PRINTABLE OFFICIAL MATCH SHEET ===================== */

    public function printMatchSheet(Request $request): Response
    {
        $orgId = TenantContext::requireOrganizationId();
        $uuid = trim((string) $request->param('uuid', ''));
        $match = $this->repo->findMatchFullForPrint($orgId, $uuid);
        if (!$match) {
            return new Response('Match not found.', 404, ['Content-Type' => 'text/plain; charset=UTF-8']);
        }
        return Response::view('matches/print_sheet', [
            'match' => $match,
        ], null, 200);
    }
}
