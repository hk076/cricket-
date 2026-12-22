<?php

declare(strict_types=1);

namespace App\Controllers\Web;

use App\Core\Config;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Services\PublicCricketService;

/**
 * Public Cricket Website Web Controller (Phase 10).
 * Serves all 14 public pages cleanly with strict privacy isolation.
 */
final class PublicSiteController
{
    public function __construct(
        private readonly PublicCricketService $service = new PublicCricketService()
    ) {
    }

    public function home(Request $request): Response
    {
        $data = $this->service->getHomepageData();
        return Response::view('home/index', [
            'title'       => (string) Config::get('app.name') . ' — Live Scores & Tournaments',
            'developer'   => (string) Config::get('app.developer'),
            'founder'     => (string) Config::get('app.founder'),
            'tagline'     => (string) Config::get('app.tagline'),
            'counts'      => $data['counts'],
            'live'        => $data['live'],
            'upcoming'    => $data['upcoming'],
            'completed'   => $data['completed'],
            'tournaments' => $data['tournaments'],
        ]);
    }

    public function liveMatches(Request $request): Response
    {
        $search = trim((string) ($request->query['q'] ?? ''));
        return Response::view('public/matches', [
            'title'      => 'Live Matches — ' . (string) Config::get('app.name'),
            'mode'       => 'live',
            'heading'    => 'Live Matches',
            'subheading' => 'Real-time scores updated automatically every few seconds.',
            'search'     => $search,
            'matches'    => $this->service->getLiveMatches($search),
        ]);
    }

    public function upcomingMatches(Request $request): Response
    {
        $search = trim((string) ($request->query['q'] ?? ''));
        return Response::view('public/matches', [
            'title'      => 'Upcoming Matches — ' . (string) Config::get('app.name'),
            'mode'       => 'upcoming',
            'heading'    => 'Upcoming Matches',
            'subheading' => 'Scheduled fixtures across all public tournaments.',
            'search'     => $search,
            'matches'    => $this->service->getUpcomingMatches($search),
        ]);
    }

    public function completedMatches(Request $request): Response
    {
        $search = trim((string) ($request->query['q'] ?? ''));
        return Response::view('public/matches', [
            'title'      => 'Completed Matches — ' . (string) Config::get('app.name'),
            'mode'       => 'completed',
            'heading'    => 'Match Results',
            'subheading' => 'Final scores and verified results from completed public matches.',
            'search'     => $search,
            'matches'    => $this->service->getCompletedMatches($search),
        ]);
    }

    public function tournaments(Request $request): Response
    {
        $search = trim((string) ($request->query['q'] ?? ''));
        $status = trim((string) ($request->query['status'] ?? ''));
        return Response::view('public/tournaments', [
            'title'        => 'Tournaments — ' . (string) Config::get('app.name'),
            'search'       => $search,
            'statusFilter' => $status,
            'tournaments'  => $this->service->getTournamentListing($search, $status),
        ]);
    }

    public function tournamentDetail(Request $request): Response
    {
        $uuid = (string) $request->param('uuid', '');
        $detail = $this->service->getTournamentDetail($uuid);
        if ($detail === null) {
            return $this->notFound('Tournament not found or is not publicly available.');
        }
        return Response::view('public/tournament_detail', [
            'title'  => (string) $detail['tournament']['name'] . ' — Tournaments',
            'detail' => $detail,
        ]);
    }

    public function tournamentFixtures(Request $request): Response
    {
        $uuid = (string) $request->param('uuid', '');
        $data = $this->service->getTournamentFixtures($uuid);
        if ($data === null) {
            return $this->notFound('Tournament fixtures not found or private.');
        }
        return Response::view('public/fixtures', [
            'title'      => (string) $data['tournament']['name'] . ' — Fixtures',
            'tournament' => $data['tournament'],
            'matches'    => $data['matches'],
        ]);
    }

    public function tournamentPointsTable(Request $request): Response
    {
        $uuid = (string) $request->param('uuid', '');
        $data = $this->service->getTournamentPointsTable($uuid);
        if ($data === null) {
            return $this->notFound('Points table not found or private.');
        }
        return Response::view('public/points_table', [
            'title'      => (string) $data['tournament']['name'] . ' — Points Table',
            'tournament' => $data['tournament'],
            'standings'  => $data['standings'],
        ]);
    }

    public function teamProfile(Request $request): Response
    {
        $uuid = (string) $request->param('uuid', '');
        $profile = $this->service->getTeamProfile($uuid);
        if ($profile === null) {
            return $this->notFound('Team profile not found or not publicly listed.');
        }
        return Response::view('public/team_profile', [
            'title'   => (string) $profile['team']['name'] . ' — Team Profile',
            'profile' => $profile,
        ]);
    }

    public function playerProfile(Request $request): Response
    {
        $uuid = (string) $request->param('uuid', '');
        $profile = $this->service->getPlayerProfile($uuid);
        if ($profile === null) {
            return $this->notFound('Player profile not found or not publicly listed.');
        }
        return Response::view('public/player_profile', [
            'title'   => (string) $profile['player']['full_name'] . ' — Player Profile',
            'profile' => $profile,
        ]);
    }

    public function matchCenter(Request $request): Response
    {
        $uuid = (string) $request->param('uuid', '');
        $payload = $this->service->getLiveMatchCenter($uuid, false);
        if ($payload === null) {
            return $this->notFound('Match not found or is not publicly visible.');
        }
        $m = $payload['match'];
        return Response::view('public/match_center', [
            'title'   => $m['team_a_short'] . ' vs ' . $m['team_b_short'] . ' — Live Match Center',
            'payload' => $payload,
        ]);
    }

    public function matchScorecard(Request $request): Response
    {
        $uuid = (string) $request->param('uuid', '');
        $card = $this->service->getMatchScorecard($uuid);
        if ($card === null) {
            return $this->notFound('Scorecard not found or is not publicly visible.');
        }
        $m = $card['match'];
        return Response::view('public/scorecard', [
            'title' => $m['team_a_short'] . ' vs ' . $m['team_b_short'] . ' — Full Scorecard',
            'card'  => $card,
        ]);
    }

    public function about(Request $request): Response
    {
        return Response::view('public/about', [
            'title'     => 'About — ' . (string) Config::get('app.name'),
            'developer' => (string) Config::get('app.developer'),
            'founder'   => (string) Config::get('app.founder'),
            'tagline'   => (string) Config::get('app.tagline'),
        ]);
    }

    public function showContact(Request $request): Response
    {
        return Response::view('public/contact', [
            'title'     => 'Contact — ' . (string) Config::get('app.name'),
            'developer' => (string) Config::get('app.developer'),
            'founder'   => (string) Config::get('app.founder'),
            'tagline'   => (string) Config::get('app.tagline'),
            'errors'    => [],
            'old'       => [],
        ]);
    }

    public function submitContact(Request $request): Response
    {
        $result = $this->service->submitContactInquiry($request->body, $request->ip);
        if ($result['ok']) {
            Session::flash('success', $result['message']);
            return Response::redirect('/contact');
        }
        Session::flash('error', $result['message']);
        return Response::view('public/contact', [
            'title'     => 'Contact — ' . (string) Config::get('app.name'),
            'developer' => (string) Config::get('app.developer'),
            'founder'   => (string) Config::get('app.founder'),
            'tagline'   => (string) Config::get('app.tagline'),
            'errors'    => $result['errors'] ?? [],
            'old'       => [
                'name'    => (string) ($request->body['name'] ?? ''),
                'email'   => (string) ($request->body['email'] ?? ''),
                'subject' => (string) ($request->body['subject'] ?? ''),
                'message' => (string) ($request->body['message'] ?? ''),
            ],
        ], 'layouts/main', 422);
    }

    public function stadium3d(Request $request): Response
    {
        return Response::view('public/stadium_3d', [
            'title'     => '3D Cricket Stadium — ' . (string) Config::get('app.name'),
            'developer' => (string) Config::get('app.developer'),
            'tagline'   => (string) Config::get('app.tagline'),
        ]);
    }

    public function downloadApp(Request $request): Response
    {
        $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
        $appUrl = $scheme . '://' . (string) ($_SERVER['HTTP_HOST'] ?? 'localhost:8080') . '/';
        return Response::view('public/download_app', [
            'title'     => 'Download Mobile App — HK Cricket Live',
            'appUrl'    => $appUrl,
            'qrSvg'     => \App\Services\QrBadgeHelper::renderMatrixSvg($appUrl, 148),
            'developer' => (string) Config::get('app.developer'),
        ]);
    }

    private function notFound(string $message): Response
    {
        return Response::view('public/not_found', [
            'title'   => 'Page Not Found',
            'message' => $message,
        ], 'layouts/main', 404);
    }
}
