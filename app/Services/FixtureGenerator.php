<?php

declare(strict_types=1);

namespace App\Services;

/**
 * Pure, Deterministic Cricket Fixture Generator (Zero DB dependencies).
 *
 * Supports:
 * - Single Round-Robin League (Circle Method, odd-team BYE rotation)
 * - Double Round-Robin League (Home & Away legs, odd-team BYE rotation)
 * - Single-Elimination Knockout (standard seeding, non-power-of-two Round 1 BYEs)
 *
 * Every generated fixture carries a canonical `fixture_key` so regenerating
 * fixtures never duplicates existing or completed matches.
 */
final class FixtureGenerator
{
    public const MODE_LEAGUE_SINGLE = 'league_single';
    public const MODE_LEAGUE_DOUBLE = 'league_double';
    public const MODE_KNOCKOUT      = 'knockout';

    public const ALLOWED_MODES = [
        self::MODE_LEAGUE_SINGLE => 'League (Single Round-Robin)',
        self::MODE_LEAGUE_DOUBLE => 'League (Double Round-Robin)',
        self::MODE_KNOCKOUT      => 'Knockout (Round 1 Bracket + BYEs)',
    ];

    /**
     * Generate single or double round-robin league fixtures using the Circle Method.
     *
     * @param array<int, array{team_id: int, team_name: string, short_name?: string}> $teams
     * @return array{
     *   mode: string,
     *   rounds_total: int,
     *   matches: array<int, array<string, mixed>>,
     *   byes: array<int, array{round: int, team_id: int, team_name: string, short_name: string}>
     * }
     */
    public static function generateLeague(
        array $teams,
        bool $doubleRoundRobin = false,
        int $tournamentId = 0,
        ?int $stageId = null,
        ?int $groupId = null
    ): array {
        $pool = array_values(array_map(static fn (array $t): array => [
            'team_id'    => (int) $t['team_id'],
            'team_name'  => (string) $t['team_name'],
            'short_name' => (string) ($t['short_name'] ?? $t['team_name']),
        ], $teams));

        // Deduplicate input teams by team_id while preserving order
        $seen = [];
        $unique = [];
        foreach ($pool as $t) {
            if ($t['team_id'] > 0 && !isset($seen[$t['team_id']])) {
                $seen[$t['team_id']] = true;
                $unique[] = $t;
            }
        }
        $pool = $unique;

        $count = count($pool);
        if ($count < 2) {
            return [
                'mode'         => $doubleRoundRobin ? self::MODE_LEAGUE_DOUBLE : self::MODE_LEAGUE_SINGLE,
                'rounds_total' => 0,
                'matches'      => [],
                'byes'         => [],
            ];
        }

        // Odd number of teams => append virtual BYE slot (team_id = 0)
        $hasBye = ($count % 2) === 1;
        if ($hasBye) {
            $pool[] = ['team_id' => 0, 'team_name' => 'BYE', 'short_name' => 'BYE'];
            $count++;
        }

        $roundsPerLeg = $count - 1;
        $half = (int) ($count / 2);
        $scopeTag = sprintf('t%d:s%d:g%d', $tournamentId, $stageId ?? 0, $groupId ?? 0);

        $matches = [];
        $byes = [];

        $legs = $doubleRoundRobin ? 2 : 1;
        for ($leg = 1; $leg <= $legs; $leg++) {
            $slots = $pool;
            for ($r = 0; $r < $roundsPerLeg; $r++) {
                $roundNumber = (($leg - 1) * $roundsPerLeg) + $r + 1;

                for ($i = 0; $i < $half; $i++) {
                    $home = $slots[$i];
                    $away = $slots[$count - 1 - $i];

                    if ($home['team_id'] === 0 && $away['team_id'] === 0) {
                        continue;
                    }

                    if ($home['team_id'] === 0 || $away['team_id'] === 0) {
                        $byeTeam = $home['team_id'] === 0 ? $away : $home;
                        $byes[] = [
                            'round'      => $roundNumber,
                            'team_id'    => $byeTeam['team_id'],
                            'team_name'  => $byeTeam['team_name'],
                            'short_name' => $byeTeam['short_name'],
                        ];
                        continue;
                    }

                    // Alternate home/away on second leg or odd round index for fairness
                    $teamA = $leg === 2 ? $away : (($r % 2 === 1 && $i === 0) ? $away : $home);
                    $teamB = $teamA['team_id'] === $home['team_id'] ? $away : $home;

                    $key = $doubleRoundRobin
                        ? sprintf('L:%s:l%d:%d-%d', $scopeTag, $leg, $teamA['team_id'], $teamB['team_id'])
                        : sprintf('L:%s:l1:%d-%d', $scopeTag, min($teamA['team_id'], $teamB['team_id']), max($teamA['team_id'], $teamB['team_id']));

                    $matches[] = [
                        'round'            => $roundNumber,
                        'leg'              => $leg,
                        'team_a_id'        => $teamA['team_id'],
                        'team_a_name'      => $teamA['team_name'],
                        'team_a_short'     => $teamA['short_name'],
                        'team_b_id'        => $teamB['team_id'],
                        'team_b_name'      => $teamB['team_name'],
                        'team_b_short'     => $teamB['short_name'],
                        'title'            => sprintf('Round %d: %s vs %s', $roundNumber, $teamA['short_name'], $teamB['short_name']),
                        'fixture_key'      => $key,
                        'pair_signature'   => self::pairSignature($teamA['team_id'], $teamB['team_id'], $doubleRoundRobin),
                    ];
                }

                // Circle rotation: keep index 0 fixed, rotate remaining clockwise
                $fixed = $slots[0];
                $tail = array_slice($slots, 1);
                $last = array_pop($tail);
                array_unshift($tail, $last);
                $slots = array_merge([$fixed], $tail);
            }
        }

        return [
            'mode'         => $doubleRoundRobin ? self::MODE_LEAGUE_DOUBLE : self::MODE_LEAGUE_SINGLE,
            'rounds_total' => $roundsPerLeg * $legs,
            'matches'      => $matches,
            'byes'         => $byes,
        ];
    }

    /**
     * Generate Round 1 Knockout fixtures with proper power-of-two BYEs for top seeds.
     *
     * Example:
     * - 8 teams => P = 8, 0 BYEs, 4 Round 1 matches.
     * - 6 teams => P = 8, 2 BYEs (seeds 1 & 2 advance directly to Round 2), 2 Round 1 matches (3v6, 4v5).
     * - 5 teams => P = 8, 3 BYEs (seeds 1, 2 & 3 advance directly), 1 Round 1 match (4v5).
     *
     * @param array<int, array{team_id: int, team_name: string, short_name?: string, seed_number?: int|null}> $teams
     * @return array{
     *   mode: string,
     *   bracket_size: int,
     *   rounds_total: int,
     *   matches: array<int, array<string, mixed>>,
     *   byes: array<int, array{round: int, team_id: int, team_name: string, short_name: string}>
     * }
     */
    public static function generateKnockout(
        array $teams,
        int $tournamentId = 0,
        ?int $stageId = null,
        ?int $groupId = null
    ): array {
        $seen = [];
        $pool = [];
        foreach ($teams as $t) {
            $tid = (int) ($t['team_id'] ?? 0);
            if ($tid > 0 && !isset($seen[$tid])) {
                $seen[$tid] = true;
                $pool[] = [
                    'team_id'     => $tid,
                    'team_name'   => (string) $t['team_name'],
                    'short_name'  => (string) ($t['short_name'] ?? $t['team_name']),
                    'seed_number' => isset($t['seed_number']) && is_numeric($t['seed_number']) ? (int) $t['seed_number'] : null,
                ];
            }
        }

        $count = count($pool);
        if ($count < 2) {
            return [
                'mode'         => self::MODE_KNOCKOUT,
                'bracket_size' => 0,
                'rounds_total' => 0,
                'matches'      => [],
                'byes'         => [],
            ];
        }

        // Next power of 2 >= $count
        $bracketSize = 2;
        $roundsTotal = 1;
        while ($bracketSize < $count) {
            $bracketSize *= 2;
            $roundsTotal++;
        }

        $byesCount = $bracketSize - $count;
        $scopeTag = sprintf('t%d:s%d:g%d', $tournamentId, $stageId ?? 0, $groupId ?? 0);

        $byes = [];
        for ($i = 0; $i < $byesCount; $i++) {
            $byeTeam = $pool[$i];
            $byes[] = [
                'round'      => 1,
                'team_id'    => $byeTeam['team_id'],
                'team_name'  => $byeTeam['team_name'],
                'short_name' => $byeTeam['short_name'],
            ];
        }

        // Remaining teams play Round 1 (high seed vs low seed)
        $playIn = array_slice($pool, $byesCount);
        $playInCount = count($playIn);
        $matches = [];
        $roundLabel = self::knockoutRoundLabel($roundsTotal, 1);

        for ($i = 0; $i < (int) ($playInCount / 2); $i++) {
            $teamA = $playIn[$i];
            $teamB = $playIn[$playInCount - 1 - $i];
            $minId = min($teamA['team_id'], $teamB['team_id']);
            $maxId = max($teamA['team_id'], $teamB['team_id']);

            $matches[] = [
                'round'          => 1,
                'leg'            => 1,
                'team_a_id'      => $teamA['team_id'],
                'team_a_name'    => $teamA['team_name'],
                'team_a_short'   => $teamA['short_name'],
                'team_b_id'      => $teamB['team_id'],
                'team_b_name'    => $teamB['team_name'],
                'team_b_short'   => $teamB['short_name'],
                'title'          => sprintf('%s %d: %s vs %s', $roundLabel, $i + 1, $teamA['short_name'], $teamB['short_name']),
                'fixture_key'    => sprintf('K:%s:r1:%d-%d', $scopeTag, $minId, $maxId),
                'pair_signature' => self::pairSignature($teamA['team_id'], $teamB['team_id'], false),
            ];
        }

        return [
            'mode'         => self::MODE_KNOCKOUT,
            'bracket_size' => $bracketSize,
            'rounds_total' => $roundsTotal,
            'matches'      => $matches,
            'byes'         => $byes,
        ];
    }

    public static function knockoutRoundLabel(int $roundsTotal, int $roundNumber): string
    {
        $remaining = $roundsTotal - $roundNumber;
        return match ($remaining) {
            0 => 'Final',
            1 => 'Semi Final',
            2 => 'Quarter Final',
            3 => 'Round of 16',
            4 => 'Round of 32',
            default => 'Round ' . $roundNumber,
        };
    }

    /**
     * Canonical pair signature for duplicate detection.
     */
    public static function pairSignature(int $teamAId, int $teamBId, bool $ordered = false): string
    {
        if ($ordered) {
            return $teamAId . '>' . $teamBId;
        }
        return min($teamAId, $teamBId) . '-' . max($teamAId, $teamBId);
    }

    /**
     * Filter out fixtures that already exist by fixture_key OR team-pair signature.
     * Existing completed/live/abandoned matches are never touched.
     *
     * @param array<int, array<string, mixed>> $generated
     * @param array<int, array<string, mixed>> $existingMatches
     * @return array{to_create: array<int, array<string, mixed>>, skipped_duplicates: int}
     */
    public static function filterDuplicates(array $generated, array $existingMatches, bool $orderedPair = false): array
    {
        $existingKeys = [];
        $existingPairs = [];

        foreach ($existingMatches as $row) {
            if (!empty($row['fixture_key'])) {
                $existingKeys[(string) $row['fixture_key']] = true;
            }
            $ta = (int) ($row['team_a_id'] ?? 0);
            $tb = (int) ($row['team_b_id'] ?? 0);
            if ($ta > 0 && $tb > 0) {
                $existingPairs[self::pairSignature($ta, $tb, $orderedPair)] = true;
            }
        }

        $toCreate = [];
        $skipped = 0;

        foreach ($generated as $fx) {
            $key = (string) ($fx['fixture_key'] ?? '');
            $sig = self::pairSignature((int) $fx['team_a_id'], (int) $fx['team_b_id'], $orderedPair);

            if (($key !== '' && isset($existingKeys[$key])) || isset($existingPairs[$sig])) {
                $skipped++;
                continue;
            }

            if ($key !== '') {
                $existingKeys[$key] = true;
            }
            $existingPairs[$sig] = true;
            $toCreate[] = $fx;
        }

        return [
            'to_create'          => $toCreate,
            'skipped_duplicates' => $skipped,
        ];
    }

    /**
     * Assign UTC schedule timestamps across generated matches.
     * Start date/time are wall-clock values in \$localTz (UTC when null).
     *
     * @param array<int, array<string, mixed>> $fixtures
     * @param int[] $venueIds
     * @return array<int, array<string, mixed>>
     */
    public static function assignSchedule(
        array $fixtures,
        ?string $startDateYmd,
        string $firstSlotHm = '09:30',
        int $matchesPerDay = 2,
        int $daysInterval = 1,
        array $venueIds = [],
        ?\DateTimeZone $localTz = null
    ): array {
        if ($fixtures === []) {
            return [];
        }

        $safePerDay = max(1, min(12, $matchesPerDay));
        $safeInterval = max(1, min(14, $daysInterval));
        $baseDt = null;

        if ($startDateYmd !== null && preg_match('/^\d{4}-\d{2}-\d{2}$/', $startDateYmd)) {
            $timePart = preg_match('/^\d{2}:\d{2}$/', $firstSlotHm) ? $firstSlotHm : '09:30';
            $baseDt = \DateTimeImmutable::createFromFormat('Y-m-d H:i', $startDateYmd . ' ' . $timePart, $localTz ?? new \DateTimeZone('UTC')) ?: null;
        }

        $venueCount = count($venueIds);
        $result = [];

        foreach (array_values($fixtures) as $idx => $fx) {
            if ($baseDt !== null) {
                $dayBucket = intdiv($idx, $safePerDay);
                $slotInDay = $idx % $safePerDay;
                $slotDt = $baseDt
                    ->modify('+' . ($dayBucket * $safeInterval) . ' days')
                    ->modify('+' . ($slotInDay * 4) . ' hours');
                $fx['scheduled_at_utc'] = $slotDt->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d H:i:s');
            } else {
                $fx['scheduled_at_utc'] = null;
            }

            $fx['venue_id'] = $venueCount > 0 ? (int) $venueIds[$idx % $venueCount] : null;
            $result[] = $fx;
        }

        return $result;
    }
}
