<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Core\Database;
use PDO;

/**
 * Phase 12 — Tenant-Scoped Streaming Links & OBS Overlay Token Repository.
 *
 * Uses the existing `streaming_links` table from Migration 004.
 * ZERO raw OBS tokens are stored; only SHA-256 `overlay_token_hash`.
 */
final class StreamingRepository
{
    /**
     * List all streaming links for an organization (optionally filtered by match UUID).
     *
     * @return array<int, array<string, mixed>>
     */
    public function listByOrganization(int $organizationId, ?string $matchUuid = null): array
    {
        $sql = 'SELECT sl.id, sl.uuid, sl.match_id, sl.platform, sl.label, sl.stream_url,
                       sl.is_primary, sl.is_active, sl.expires_at_utc, sl.created_at, sl.updated_at,
                       (sl.overlay_token_hash IS NOT NULL AND sl.overlay_token_hash <> \'\') AS has_overlay_token,
                       m.uuid AS match_uuid, m.match_number, m.status AS match_status, m.scheduled_at_utc,
                       t.name AS tournament_name,
                       ta.name AS team_a_name, ta.short_name AS team_a_short,
                       tb.name AS team_b_name, tb.short_name AS team_b_short
                FROM streaming_links sl
                INNER JOIN matches m ON m.organization_id = sl.organization_id AND m.id = sl.match_id
                INNER JOIN tournaments t ON t.organization_id = m.organization_id AND t.id = m.tournament_id
                INNER JOIN teams ta ON ta.organization_id = m.organization_id AND ta.id = m.team_a_id
                INNER JOIN teams tb ON tb.organization_id = m.organization_id AND tb.id = m.team_b_id
                WHERE sl.organization_id = :org_id';
        $params = [':org_id' => $organizationId];

        if ($matchUuid !== null && $matchUuid !== '') {
            $sql .= ' AND m.uuid = :match_uuid';
            $params[':match_uuid'] = $matchUuid;
        }

        $sql .= ' ORDER BY sl.is_active DESC, sl.is_primary DESC, sl.created_at DESC LIMIT 200';

        $stmt = Database::connection()->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    /**
     * List active matches selectable for streaming in this organization.
     *
     * @return array<int, array<string, mixed>>
     */
    public function listMatchesForStreaming(int $organizationId): array
    {
        $stmt = Database::connection()->prepare(
            "SELECT m.id, m.uuid, m.match_number, m.status, m.scheduled_at_utc,
                    t.name AS tournament_name,
                    ta.short_name AS team_a_short, ta.name AS team_a_name,
                    tb.short_name AS team_b_short, tb.name AS team_b_name
             FROM matches m
             INNER JOIN tournaments t ON t.organization_id = m.organization_id AND t.id = m.tournament_id
             INNER JOIN teams ta ON ta.organization_id = m.organization_id AND ta.id = m.team_a_id
             INNER JOIN teams tb ON tb.organization_id = m.organization_id AND tb.id = m.team_b_id
             WHERE m.organization_id = :org_id
               AND m.status NOT IN ('abandoned')
             ORDER BY FIELD(m.status, 'live', 'super_over', 'innings_break', 'toss', 'scheduled', 'postponed', 'completed', 'tied', 'no_result'),
                      COALESCE(m.scheduled_at_utc, m.created_at) DESC
             LIMIT 100"
        );
        $stmt->execute([':org_id' => $organizationId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    /** @return array<string, mixed>|null */
    public function findMatchByUuid(int $organizationId, string $matchUuid): ?array
    {
        $stmt = Database::connection()->prepare(
            'SELECT id, uuid, tournament_id, status, visibility
             FROM matches
             WHERE organization_id = :org_id AND uuid = :uuid
             LIMIT 1'
        );
        $stmt->execute([
            ':org_id' => $organizationId,
            ':uuid'   => $matchUuid,
        ]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return is_array($row) ? $row : null;
    }

    /** @return array<string, mixed>|null */
    public function findByUuid(int $organizationId, string $uuid): ?array
    {
        $stmt = Database::connection()->prepare(
            'SELECT id, uuid, organization_id, match_id, platform, label, stream_url,
                    (overlay_token_hash IS NOT NULL AND overlay_token_hash <> \'\') AS has_overlay_token,
                    is_primary, is_active, expires_at_utc, created_at, updated_at
             FROM streaming_links
             WHERE organization_id = :org_id AND uuid = :uuid
             LIMIT 1'
        );
        $stmt->execute([
            ':org_id' => $organizationId,
            ':uuid'   => $uuid,
        ]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return is_array($row) ? $row : null;
    }

    /** @param array<string, mixed> $data */
    public function create(array $data): int
    {
        $pdo = Database::connection();
        $stmt = $pdo->prepare(
            'INSERT INTO streaming_links
                (uuid, organization_id, match_id, platform, label, stream_url,
                 overlay_token_hash, is_primary, is_active, expires_at_utc, created_by_user_id)
             VALUES
                (:uuid, :org_id, :match_id, :platform, :label, :stream_url,
                 :token_hash, :is_primary, :is_active, :expires_at, :created_by)'
        );
        $stmt->execute([
            ':uuid'       => $data['uuid'],
            ':org_id'     => $data['organization_id'],
            ':match_id'   => $data['match_id'],
            ':platform'   => $data['platform'],
            ':label'      => $data['label'],
            ':stream_url' => $data['stream_url'],
            ':token_hash' => $data['overlay_token_hash'],
            ':is_primary' => $data['is_primary'],
            ':is_active'  => $data['is_active'],
            ':expires_at' => $data['expires_at_utc'],
            ':created_by' => $data['created_by_user_id'],
        ]);
        return (int) $pdo->lastInsertId();
    }

    public function clearPrimaryForMatch(int $organizationId, int $matchId, string $platform): void
    {
        $stmt = Database::connection()->prepare(
            'UPDATE streaming_links
             SET is_primary = 0
             WHERE organization_id = :org_id AND match_id = :match_id AND platform = :platform'
        );
        $stmt->execute([
            ':org_id'   => $organizationId,
            ':match_id' => $matchId,
            ':platform' => $platform,
        ]);
    }

    public function setActive(int $organizationId, string $uuid, int $isActive): bool
    {
        $stmt = Database::connection()->prepare(
            'UPDATE streaming_links
             SET is_active = :is_active
             WHERE organization_id = :org_id AND uuid = :uuid'
        );
        $stmt->execute([
            ':is_active' => $isActive,
            ':org_id'    => $organizationId,
            ':uuid'      => $uuid,
        ]);
        return $stmt->rowCount() > 0;
    }

    public function rotateTokenHash(int $organizationId, string $uuid, string $newHash, ?string $expiresAtUtc): bool
    {
        $stmt = Database::connection()->prepare(
            'UPDATE streaming_links
             SET overlay_token_hash = :token_hash,
                 expires_at_utc = :expires_at,
                 is_active = 1
             WHERE organization_id = :org_id AND uuid = :uuid AND platform = \'obs_overlay\''
        );
        $stmt->execute([
            ':token_hash' => $newHash,
            ':expires_at' => $expiresAtUtc,
            ':org_id'     => $organizationId,
            ':uuid'       => $uuid,
        ]);
        return $stmt->rowCount() > 0;
    }

    public function delete(int $organizationId, string $uuid): bool
    {
        $stmt = Database::connection()->prepare(
            'DELETE FROM streaming_links WHERE organization_id = :org_id AND uuid = :uuid'
        );
        $stmt->execute([
            ':org_id' => $organizationId,
            ':uuid'   => $uuid,
        ]);
        return $stmt->rowCount() > 0;
    }

    /**
     * Public read-only lookup for an active OBS overlay by SHA-256 token hash.
     * NEVER exposes overlay_token_hash or private organizer details.
     *
     * @return array<string, mixed>|null
     */
    public function findActiveOverlayByTokenHash(string $tokenHash): ?array
    {
        $stmt = Database::connection()->prepare(
            "SELECT sl.id, sl.uuid, sl.organization_id, sl.match_id, sl.label, sl.expires_at_utc,
                    m.uuid AS match_uuid, m.match_number, m.title, m.status, m.status_notes,
                    m.overs_per_innings, m.balls_per_over, m.max_legal_balls_per_innings,
                    m.result_summary, m.toss_decision,
                    t.name AS tournament_name, t.short_name AS tournament_short,
                    ta.name AS team_a_name, ta.short_name AS team_a_short, ta.primary_color AS team_a_color,
                    tb.name AS team_b_name, tb.short_name AS team_b_short, tb.primary_color AS team_b_color,
                    tw.name AS toss_winner_name,
                    v.name AS venue_name
             FROM streaming_links sl
             INNER JOIN organizations o ON o.id = sl.organization_id AND o.status = 'active'
             INNER JOIN matches m ON m.organization_id = sl.organization_id AND m.id = sl.match_id
             INNER JOIN tournaments t ON t.organization_id = m.organization_id AND t.id = m.tournament_id
             INNER JOIN teams ta ON ta.organization_id = m.organization_id AND ta.id = m.team_a_id
             INNER JOIN teams tb ON tb.organization_id = m.organization_id AND tb.id = m.team_b_id
             LEFT JOIN teams tw ON tw.organization_id = m.organization_id AND tw.id = m.toss_winner_team_id
             LEFT JOIN venues v ON v.organization_id = m.organization_id AND v.id = m.venue_id
             WHERE sl.platform = 'obs_overlay'
               AND sl.is_active = 1
               AND sl.overlay_token_hash = :token_hash
               AND (sl.expires_at_utc IS NULL OR sl.expires_at_utc > UTC_TIMESTAMP())
             LIMIT 1"
        );
        $stmt->execute([':token_hash' => $tokenHash]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return is_array($row) ? $row : null;
    }

    /**
     * Fetch public video stream links (YouTube/Facebook/Twitch/custom) for a public match.
     * Strictly excludes `obs_overlay` and NEVER selects `overlay_token_hash`.
     *
     * @return array<int, array<string, mixed>>
     */
    public function listActivePublicStreamsForMatch(int $organizationId, int $matchId): array
    {
        $stmt = Database::connection()->prepare(
            "SELECT uuid, platform, label, stream_url, is_primary
             FROM streaming_links
             WHERE organization_id = :org_id
               AND match_id = :match_id
               AND platform <> 'obs_overlay'
               AND is_active = 1
               AND (expires_at_utc IS NULL OR expires_at_utc > UTC_TIMESTAMP())
               AND stream_url IS NOT NULL
             ORDER BY is_primary DESC, id DESC
             LIMIT 6"
        );
        $stmt->execute([
            ':org_id'   => $organizationId,
            ':match_id' => $matchId,
        ]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }
}
