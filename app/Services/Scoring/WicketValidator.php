<?php

declare(strict_types=1);

namespace App\Services\Scoring;

/**
 * Pure Cricket Dismissal & Bowler-Credit Validator.
 * Enforces all 12 official dismissal types, Free Hit exclusions,
 * Wide/No-Ball dismissal legality, and team wicket counting rules.
 */
final class WicketValidator
{
    public const BOWLER_CREDITED_TYPES = [
        'bowled',
        'caught',
        'caught_and_bowled',
        'lbw',
        'stumped',
        'hit_wicket',
    ];

    public const ALL_TYPES = [
        'bowled'            => 'Bowled',
        'caught'            => 'Caught',
        'caught_and_bowled' => 'Caught & Bowled',
        'lbw'               => 'LBW',
        'run_out'           => 'Run Out',
        'stumped'           => 'Stumped',
        'hit_wicket'        => 'Hit Wicket',
        'retired_hurt'      => 'Retired Hurt',
        'retired_out'       => 'Retired Out',
        'obstructing_field' => 'Obstructing the Field',
        'hit_ball_twice'    => 'Hit the Ball Twice',
        'timed_out'         => 'Timed Out',
    ];

    /** Dismissals allowed on a Free Hit */
    public const FREE_HIT_ALLOWED = [
        'run_out',
        'retired_hurt',
        'retired_out',
        'obstructing_field',
        'hit_ball_twice',
    ];

    /** Dismissals allowed on a No Ball */
    public const NO_BALL_ALLOWED = [
        'run_out',
        'retired_hurt',
        'retired_out',
        'obstructing_field',
        'hit_ball_twice',
    ];

    /** Dismissals allowed on a Wide */
    public const WIDE_ALLOWED = [
        'stumped',
        'hit_wicket',
        'run_out',
        'retired_hurt',
        'retired_out',
        'obstructing_field',
    ];

    /** Dismissals that can apply to the non-striker as well as striker */
    public const NON_STRIKER_ALLOWED = [
        'run_out',
        'retired_hurt',
        'retired_out',
    ];

    public static function isBowlerCredited(string $dismissalType): bool
    {
        return in_array($dismissalType, self::BOWLER_CREDITED_TYPES, true);
    }

    /**
     * Retired hurt does NOT increment the team wickets lost tally.
     */
    public static function countsAsTeamWicket(string $dismissalType): bool
    {
        return $dismissalType !== 'retired_hurt';
    }

    /**
     * Validate a wicket/dismissal event against delivery context.
     *
     * @param array<string, mixed> $wicketInput
     * @return array{ok: bool, error?: string, normalized?: array<string, mixed>}
     */
    public static function validate(
        array $wicketInput,
        string $extraType,
        bool $isFreeHit,
        int $strikerId,
        int $nonStrikerId,
        int $bowlerId
    ): array {
        $type = trim((string) ($wicketInput['dismissal_type'] ?? ''));
        if (!array_key_exists($type, self::ALL_TYPES)) {
            return ['ok' => false, 'error' => 'Invalid dismissal type selected.'];
        }

        if ($extraType === 'no_ball' && !in_array($type, self::NO_BALL_ALLOWED, true)) {
            return ['ok' => false, 'error' => self::ALL_TYPES[$type] . ' is not allowed on a No Ball.'];
        }

        if ($isFreeHit && !in_array($type, self::FREE_HIT_ALLOWED, true)) {
            return ['ok' => false, 'error' => self::ALL_TYPES[$type] . ' is not allowed on a Free Hit.'];
        }

        if ($extraType === 'wide' && !in_array($type, self::WIDE_ALLOWED, true)) {
            return ['ok' => false, 'error' => self::ALL_TYPES[$type] . ' is not allowed on a Wide delivery.'];
        }

        $dismissedId = (int) ($wicketInput['dismissed_player_id'] ?? $strikerId);
        if ($dismissedId !== $strikerId && $dismissedId !== $nonStrikerId) {
            return ['ok' => false, 'error' => 'Dismissed batter must be either the current striker or non-striker.'];
        }

        if ($dismissedId === $nonStrikerId && !in_array($type, self::NON_STRIKER_ALLOWED, true)) {
            return ['ok' => false, 'error' => self::ALL_TYPES[$type] . ' can only dismiss the striker.'];
        }

        $bowlerCredited = self::isBowlerCredited($type);
        $creditBowlerId = $bowlerCredited ? $bowlerId : null;
        $fielderId = !empty($wicketInput['fielder_player_id']) ? (int) $wicketInput['fielder_player_id'] : null;
        $assistantFielderId = !empty($wicketInput['assistant_fielder_player_id']) ? (int) $wicketInput['assistant_fielder_player_id'] : null;

        if ($type === 'caught_and_bowled') {
            $fielderId = $bowlerId;
        }

        return [
            'ok' => true,
            'normalized' => [
                'dismissed_player_id'         => $dismissedId,
                'dismissal_type'              => $type,
                'bowler_credited'             => $bowlerCredited ? 1 : 0,
                'counts_as_team_wicket'       => self::countsAsTeamWicket($type),
                'bowler_player_id'            => $creditBowlerId,
                'fielder_player_id'           => $fielderId,
                'assistant_fielder_player_id' => $assistantFielderId,
                'notes'                       => isset($wicketInput['notes']) ? mb_substr(trim((string) $wicketInput['notes']), 0, 255) : null,
            ],
        ];
    }
}
