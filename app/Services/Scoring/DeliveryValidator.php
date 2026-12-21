<?php

declare(strict_types=1);

namespace App\Services\Scoring;

/**
 * Pure Delivery Input Validator.
 */
final class DeliveryValidator
{
    /**
     * @param array<string, mixed> $input
     * @return array{ok: bool, error?: string, normalized?: array<string, mixed>}
     */
    public static function validate(
        array $input,
        int $strikerId,
        int $nonStrikerId,
        int $bowlerId,
        ?int $previousOverBowlerId = null,
        bool $atStartOfNewOver = false
    ): array {
        if ($strikerId <= 0 || $nonStrikerId <= 0) {
            return ['ok' => false, 'error' => 'Both striker and non-striker must be selected before scoring.'];
        }
        if ($strikerId === $nonStrikerId) {
            return ['ok' => false, 'error' => 'Striker and non-striker must be different players.'];
        }
        if ($bowlerId <= 0) {
            return ['ok' => false, 'error' => 'Please select a bowler before scoring.'];
        }
        if ($atStartOfNewOver && $previousOverBowlerId !== null && $bowlerId === $previousOverBowlerId) {
            return ['ok' => false, 'error' => 'The same bowler cannot bowl two consecutive overs.'];
        }

        $extraType = trim((string) ($input['extra_type'] ?? 'none'));
        if (!in_array($extraType, RunAndExtraCalculator::EXTRA_TYPES, true)) {
            return ['ok' => false, 'error' => 'Invalid extra type.'];
        }

        $runsBatter = filter_var($input['runs_batter'] ?? 0, FILTER_VALIDATE_INT);
        $runsExtra = filter_var($input['runs_extra'] ?? 0, FILTER_VALIDATE_INT);
        $runsPenalty = filter_var($input['runs_penalty'] ?? 0, FILTER_VALIDATE_INT);

        if ($runsBatter === false || $runsBatter < 0 || $runsBatter > 12) {
            return ['ok' => false, 'error' => 'Batter runs must be an integer between 0 and 12.'];
        }
        if ($runsExtra === false || $runsExtra < 0 || $runsExtra > 12) {
            return ['ok' => false, 'error' => 'Extra runs must be an integer between 0 and 12.'];
        }
        if ($runsPenalty === false || $runsPenalty < 0 || $runsPenalty > 25) {
            return ['ok' => false, 'error' => 'Penalty runs must be an integer between 0 and 25.'];
        }

        if (in_array($extraType, ['wide', 'bye', 'leg_bye', 'penalty'], true) && $runsBatter > 0) {
            return ['ok' => false, 'error' => 'Batter runs must be 0 on ' . str_replace('_', ' ', $extraType) . ' deliveries.'];
        }

        $isBoundary = !empty($input['is_boundary']);
        if (!isset($input['is_boundary']) && in_array($runsBatter, [4, 6], true) && in_array($extraType, ['none', 'no_ball'], true)) {
            $isBoundary = true;
        }

        $idempotencyKey = trim((string) ($input['idempotency_key'] ?? ''));
        if ($idempotencyKey === '') {
            return ['ok' => false, 'error' => 'Missing idempotency_key for delivery submission.'];
        }
        if (strlen($idempotencyKey) > 128) {
            return ['ok' => false, 'error' => 'idempotency_key exceeds maximum length (128).'];
        }

        return [
            'ok' => true,
            'normalized' => [
                'extra_type'      => $extraType,
                'runs_batter'     => (int) $runsBatter,
                'runs_extra'      => (int) $runsExtra,
                'runs_penalty'    => (int) $runsPenalty,
                'is_boundary'     => $isBoundary,
                'idempotency_key' => $idempotencyKey,
                'commentary_text' => isset($input['commentary_text']) ? mb_substr(trim((string) $input['commentary_text']), 0, 255) : null,
                'crossed_on_wicket' => !empty($input['crossed_on_wicket']),
            ],
        ];
    }
}
