<?php

declare(strict_types=1);

namespace App\Services;

/**
 * Phase 15 — Pure, testable helper functions for:
 * - Official & Ground Clash Detection
 * - Knockout Bracket Tree Grouping
 * - Safe APK / Play Store URL Validation
 * - Sponsor CTR%, Fan Poll Percentages & WhatsApp Share Text
 */
final class Phase15Helper
{
    /**
     * Validate an APK or Play Store download link.
     * Allows strictly `https://` URLs or single-slash relative paths (`/downloads/app.apk`).
     */
    public static function validateSafeAppUrl(?string $url): ?string
    {
        $trimmed = trim((string) $url);
        if ($trimmed === '') {
            return null;
        }
        if (str_starts_with($trimmed, '/') && !str_starts_with($trimmed, '//') && !str_contains($trimmed, '\\')) {
            return $trimmed;
        }
        $parts = parse_url($trimmed);
        if (!is_array($parts)) {
            return null;
        }
        $scheme = strtolower((string) ($parts['scheme'] ?? ''));
        $host = trim((string) ($parts['host'] ?? ''));
        if ($scheme === 'https' && $host !== '') {
            return $trimmed;
        }
        return null;
    }

    public static function calculateCtr(int $impressions, int $clicks): float
    {
        if ($impressions <= 0 || $clicks <= 0) {
            return 0.0;
        }
        return round(($clicks / $impressions) * 100, 2);
    }

    /**
     * @return array{total: int, pct_a: int, pct_b: int, pct_c: int}
     */
    public static function calculatePollPercentages(int $a, int $b, int $c = 0, bool $hasC = false): array
    {
        $a = max(0, $a);
        $b = max(0, $b);
        $c = $hasC ? max(0, $c) : 0;
        $total = $a + $b + $c;
        if ($total === 0) {
            return ['total' => 0, 'pct_a' => 0, 'pct_b' => 0, 'pct_c' => 0];
        }
        $pctA = (int) round(($a / $total) * 100);
        $pctB = (int) round(($b / $total) * 100);
        $pctC = $hasC ? max(0, 100 - $pctA - $pctB) : 0;
        if (!$hasC) {
            $pctB = max(0, 100 - $pctA);
        }
        return ['total' => $total, 'pct_a' => $pctA, 'pct_b' => $pctB, 'pct_c' => $pctC];
    }

    /**
     * Detect overlapping official or venue scheduling clashes.
     *
     * @param array<int, array<string, mixed>> $assignments
     * @return array{clashes: array<int, array{type: string, resource: string, first_id: int, second_id: int, message: string}>, conflict_ids: array<int, bool>}
     */
    public static function detectOfficialClashes(array $assignments): array
    {
        $clashes = [];
        $conflictIds = [];
        $n = count($assignments);

        for ($i = 0; $i < $n; $i++) {
            $a = $assignments[$i];
            $idA = (int) ($a['id'] ?? 0);
            $startA = strtotime((string) ($a['slot_start_utc'] ?? ''));
            $endA = strtotime((string) ($a['slot_end_utc'] ?? ''));
            if ($startA === false || $endA === false) {
                continue;
            }
            $nameA = mb_strtolower(trim((string) ($a['official_name'] ?? '')));
            $venueA = mb_strtolower(trim((string) ($a['venue_name'] ?? '')));
            $matchA = (int) ($a['match_id'] ?? 0);

            for ($j = $i + 1; $j < $n; $j++) {
                $b = $assignments[$j];
                $idB = (int) ($b['id'] ?? 0);
                $startB = strtotime((string) ($b['slot_start_utc'] ?? ''));
                $endB = strtotime((string) ($b['slot_end_utc'] ?? ''));
                if ($startB === false || $endB === false) {
                    continue;
                }
                if (!($startA < $endB && $startB < $endA)) {
                    continue;
                }
                $matchB = (int) ($b['match_id'] ?? 0);
                if ($matchA === $matchB) {
                    continue;
                }
                $nameB = mb_strtolower(trim((string) ($b['official_name'] ?? '')));
                $venueB = mb_strtolower(trim((string) ($b['venue_name'] ?? '')));

                if ($nameA !== '' && $nameA === $nameB) {
                    $conflictIds[$idA] = true;
                    $conflictIds[$idB] = true;
                    $clashes[] = [
                        'type'      => 'official',
                        'resource'  => (string) ($a['official_name'] ?? ''),
                        'first_id'  => $idA,
                        'second_id' => $idB,
                        'message'   => sprintf('Official "%s" double-booked across overlapping matches.', (string) ($a['official_name'] ?? '')),
                    ];
                } elseif ($venueA !== '' && $venueA === $venueB && (string) ($a['official_role'] ?? '') === (string) ($b['official_role'] ?? '')) {
                    $conflictIds[$idA] = true;
                    $conflictIds[$idB] = true;
                    $clashes[] = [
                        'type'      => 'venue',
                        'resource'  => (string) ($a['venue_name'] ?? ''),
                        'first_id'  => $idA,
                        'second_id' => $idB,
                        'message'   => sprintf('Ground "%s" has overlapping matches at the same slot.', (string) ($a['venue_name'] ?? '')),
                    ];
                }
            }
        }

        return ['clashes' => $clashes, 'conflict_ids' => $conflictIds];
    }

    /**
     * Organize tournament matches into clean visual knockout bracket columns.
     *
     * @param array<int, array<string, mixed>> $matches
     * @return array{quarter_finals: array<int, array<string, mixed>>, semi_finals: array<int, array<string, mixed>>, finals: array<int, array<string, mixed>>, league: array<int, array<string, mixed>>}
     */
    public static function buildKnockoutBracket(array $matches): array
    {
        $qf = [];
        $sf = [];
        $final = [];
        $league = [];

        foreach ($matches as $m) {
            $label = strtolower(trim((string) ($m['stage_name'] ?? '') . ' ' . (string) ($m['stage_type'] ?? '') . ' ' . (string) ($m['notes'] ?? '')));
            if (str_contains($label, 'semi')) {
                $sf[] = $m;
            } elseif (str_contains($label, 'quarter') || str_contains($label, 'eliminator') || str_contains($label, 'qualifier')) {
                $qf[] = $m;
            } elseif (str_contains($label, 'final')) {
                $final[] = $m;
            } else {
                $league[] = $m;
            }
        }

        return [
            'quarter_finals' => $qf,
            'semi_finals'    => $sf,
            'finals'         => $final,
            'league'         => $league,
        ];
    }

    public static function buildWhatsAppShareText(
        string $teamA,
        string $teamB,
        string $scoreText,
        string $statusText,
        string $url
    ): string {
        $lines = [
            "🏏 *{$teamA} vs {$teamB}*",
            "📊 Score: {$scoreText}",
        ];
        if (trim($statusText) !== '') {
            $lines[] = "🔥 {$statusText}";
        }
        $lines[] = "👉 Live Scorecard & 3D View: {$url}";
        return implode("\n", $lines);
    }

    public static function buildUuidV4(): string
    {
        $data = random_bytes(16);
        $data[6] = chr((ord($data[6]) & 0x0f) | 0x40);
        $data[8] = chr((ord($data[8]) & 0x3f) | 0x80);
        return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($data), 4));
    }
}
