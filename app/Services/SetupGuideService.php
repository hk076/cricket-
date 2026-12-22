<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use PDO;

/**
 * Organizer "guided setup": works out which step of running a tournament
 * the organization has reached, and where the next step lives.
 */
final class SetupGuideService
{
    /**
     * @return array{steps: array<int, array<string, mixed>>, next: ?array<string, mixed>, tournament: ?array<string, mixed>, done: int, total: int}
     */
    public function build(int $orgId): array
    {
        $pdo = Database::connection();
        $one = static function (string $sql, array $params) use ($pdo): mixed {
            $st = $pdo->prepare($sql);
            $st->execute($params);
            return $st->fetchColumn();
        };
        $o = [':o' => $orgId];

        // Focus on the newest tournament that is not archived.
        $st = $pdo->prepare(
            "SELECT id, uuid, name, status FROM tournaments
             WHERE organization_id = :o AND status <> 'archived'
             ORDER BY (status = 'completed') ASC, id DESC LIMIT 1"
        );
        $st->execute($o);
        $t = $st->fetch(PDO::FETCH_ASSOC) ?: null;
        $tid = $t ? (int) $t['id'] : 0;
        $tu = $t ? (string) $t['uuid'] : '';
        $ot = [':o' => $orgId, ':t' => $tid];

        $teams       = (int) $one('SELECT COUNT(*) FROM teams WHERE organization_id = :o AND status = \'active\'', $o);
        $squad       = (int) $one('SELECT COUNT(DISTINCT player_id) FROM team_players WHERE organization_id = :o AND status = \'active\'', $o);
        $venues      = (int) $one('SELECT COUNT(*) FROM venues WHERE organization_id = :o AND status = \'active\'', $o);
        $tTeams      = $tid ? (int) $one("SELECT COUNT(*) FROM tournament_teams WHERE organization_id = :o AND tournament_id = :t AND status IN ('registered','approved')", $ot) : 0;
        $matches     = $tid ? (int) $one('SELECT COUNT(*) FROM matches WHERE organization_id = :o AND tournament_id = :t', $ot) : 0;
        $scorers     = $tid ? (int) $one("SELECT COUNT(*) FROM match_officials mo INNER JOIN matches m ON m.id = mo.match_id WHERE mo.organization_id = :o AND m.tournament_id = :t AND mo.official_role IN ('primary_scorer','assistant_scorer')", $ot) : 0;
        $tossed      = $tid ? (int) $one('SELECT COUNT(*) FROM matches WHERE organization_id = :o AND tournament_id = :t AND toss_winner_team_id IS NOT NULL', $ot) : 0;
        $scored      = $tid ? (int) $one("SELECT COUNT(*) FROM matches WHERE organization_id = :o AND tournament_id = :t AND status IN ('live','innings_break','super_over','completed','tied','no_result')", $ot) : 0;
        $completed   = $tid ? (int) $one("SELECT COUNT(*) FROM matches WHERE organization_id = :o AND tournament_id = :t AND status IN ('completed','tied','no_result')", $ot) : 0;
        $published   = $t && in_array((string) $t['status'], ['registration', 'live', 'completed'], true);

        // The match to work on next: earliest unfinished match of the focus tournament.
        $nextMatchUuid = '';
        if ($tid) {
            $st = $pdo->prepare(
                "SELECT uuid FROM matches WHERE organization_id = :o AND tournament_id = :t
                   AND status NOT IN ('completed','tied','no_result','abandoned')
                 ORDER BY COALESCE(scheduled_at_utc, '2999-01-01') ASC, id ASC LIMIT 1"
            );
            $st->execute($ot);
            $nextMatchUuid = (string) ($st->fetchColumn() ?: '');
        }
        $matchHref = $nextMatchUuid !== '' ? '/matches/' . $nextMatchUuid : '/matches';

        $steps = [
            ['key' => 'tournament', 'en' => 'Create tournament', 'hi' => 'टूर्नामेंट बनाएँ',
             'done' => $t !== null, 'href' => '/tournaments/create',
             'status' => $t ? 'Working on: ' . $t['name'] : 'No tournament yet',
             'hint' => 'Give it a name, overs per innings and format. You can change these later.'],
            ['key' => 'publish', 'en' => 'Open registration', 'hi' => 'रजिस्ट्रेशन खोलें',
             'done' => $published, 'href' => $tu !== '' ? '/tournaments/' . $tu : '/tournaments',
             'status' => $t ? 'Status: ' . ucfirst((string) $t['status']) : '',
             'hint' => 'Open the tournament and press "Publish (Registration)" so teams can be added.'],
            ['key' => 'teams', 'en' => 'Add teams', 'hi' => 'टीमें जोड़ें',
             'done' => $teams >= 2, 'href' => '/teams/create',
             'status' => $teams . ' team(s)',
             'hint' => 'Add at least 2 teams (name + short name like "RCB").'],
            ['key' => 'players', 'en' => 'Add players to squads', 'hi' => 'खिलाड़ी जोड़ें',
             'done' => $squad >= 4, 'href' => $squad > 0 ? '/teams' : '/players/create',
             'status' => $squad . ' player(s) in squads',
             'hint' => 'Create players (or import a CSV), then open each team and add them to its squad.'],
            ['key' => 'register', 'en' => 'Put teams in tournament', 'hi' => 'टीमों को टूर्नामेंट में डालें',
             'done' => $tTeams >= 2, 'href' => '/teams',
             'status' => $tTeams . ' team(s) registered',
             'hint' => 'Open a team → "Register in tournament" → choose the tournament.'],
            ['key' => 'venue', 'en' => 'Add venue', 'hi' => 'मैदान जोड़ें',
             'done' => $venues >= 1, 'href' => '/venues/create',
             'status' => $venues . ' venue(s)',
             'hint' => 'Add the ground where matches are played.'],
            ['key' => 'fixtures', 'en' => 'Make fixtures', 'hi' => 'मैच शेड्यूल बनाएँ',
             'done' => $matches >= 1, 'href' => '/fixtures',
             'status' => $matches . ' match(es)',
             'hint' => 'Auto-generate a league/knockout schedule, or create a single match.'],
            ['key' => 'scorer', 'en' => 'Assign scorer', 'hi' => 'स्कोरर नियुक्त करें',
             'done' => $scorers >= 1, 'href' => $nextMatchUuid !== '' ? $matchHref . '#officials' : '/organization/members',
             'status' => $scorers . ' scorer assignment(s)',
             'hint' => 'Open the match → Officials → choose a Primary Scorer. Invite scorers from Members.'],
            ['key' => 'toss', 'en' => 'Playing XI & toss', 'hi' => 'प्लेइंग XI और टॉस',
             'done' => $tossed >= 1, 'href' => $matchHref,
             'status' => $tossed . ' toss(es) done',
             'hint' => 'Open the match, tick the Playing XI for both teams, then save the toss.'],
            ['key' => 'scoring', 'en' => 'Live scoring', 'hi' => 'लाइव स्कोरिंग',
             'done' => $scored >= 1, 'href' => $nextMatchUuid !== '' ? '/scoring/' . $nextMatchUuid : '/scoring',
             'status' => $scored . ' match(es) scored',
             'hint' => 'Choose striker, non-striker and bowler, then tap the run buttons ball by ball.'],
            ['key' => 'results', 'en' => 'Results & points table', 'hi' => 'परिणाम और अंक तालिका',
             'done' => $completed >= 1, 'href' => $tu !== '' ? '/points-table?tournament=' . $tu : '/points-table',
             'status' => $completed . ' result(s)',
             'hint' => 'Points table and NRR update automatically after each result.'],
        ];

        $next = null;
        $done = 0;
        foreach ($steps as $i => $s) {
            $steps[$i]['num'] = $i + 1;
            if ($s['done']) {
                $done++;
            } elseif ($next === null) {
                $next = $steps[$i];
            }
        }

        return ['steps' => $steps, 'next' => $next, 'tournament' => $t, 'done' => $done, 'total' => count($steps)];
    }
}
