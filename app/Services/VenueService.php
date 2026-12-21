<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Core\Logger;
use App\Core\Validator;
use App\Repositories\VenueRepository;

/**
 * Multi-Tenant Venue Management Service.
 */
final class VenueService
{
    public const ALLOWED_STATUSES = [
        'active'   => 'Active',
        'inactive' => 'Inactive',
        'archived' => 'Archived',
    ];

    private VenueRepository $repo;

    public function __construct(?VenueRepository $repo = null)
    {
        $this->repo = $repo ?? new VenueRepository();
    }

    public function repository(): VenueRepository
    {
        return $this->repo;
    }

    /**
     * @param array<string, mixed> $input
     * @return array{ok: bool, message: string, status_code: int, errors: array<string, string[]>, data?: array<string, mixed>}
     */
    public function validateInput(array $input): array
    {
        $validator = new Validator();
        $validator->validate($input, [
            'name'       => 'required|string|min:2|max:150',
            'city'       => 'string|max:100',
            'state'      => 'string|max:100',
            'country'    => 'string|max:80',
            'address'    => 'string|max:255',
            'pitch_type' => 'string|max:60',
        ]);
        $errors = $validator->errors();

        $capacityRaw = trim((string) ($input['capacity'] ?? ''));
        $capacity = null;
        if ($capacityRaw !== '') {
            $parsed = filter_var($capacityRaw, FILTER_VALIDATE_INT);
            if ($parsed === false || $parsed < 0 || $parsed > 250000) {
                $errors['capacity'][] = 'Capacity must be a whole number between 0 and 250,000.';
            } else {
                $capacity = $parsed;
            }
        }

        $status = trim((string) ($input['status'] ?? 'active'));
        if (!array_key_exists($status, self::ALLOWED_STATUSES)) {
            $status = 'active';
        }

        if ($errors !== []) {
            return ['ok' => false, 'message' => 'Please fix the highlighted venue fields.', 'status_code' => 422, 'errors' => $errors];
        }

        return [
            'ok'          => true,
            'message'     => 'Valid venue data.',
            'status_code' => 200,
            'errors'      => [],
            'data'        => [
                'name'       => trim((string) $input['name']),
                'city'       => self::nullIfEmpty((string) ($input['city'] ?? ''), 100),
                'state'      => self::nullIfEmpty((string) ($input['state'] ?? ''), 100),
                'country'    => self::nullIfEmpty((string) ($input['country'] ?? 'India'), 80) ?? 'India',
                'address'    => self::nullIfEmpty((string) ($input['address'] ?? ''), 255),
                'pitch_type' => self::nullIfEmpty((string) ($input['pitch_type'] ?? ''), 60),
                'capacity'   => $capacity,
                'status'     => $status,
            ],
        ];
    }

    /**
     * @param array<string, mixed> $input
     * @return array{ok: bool, message: string, status_code: int, errors: array<string, string[]>, venue?: array<string, mixed>}
     */
    public function create(int $organizationId, array $input, int $actorUserId): array
    {
        $checked = $this->validateInput($input);
        if (!$checked['ok']) {
            return $checked;
        }
        $d = $checked['data'];

        if ($this->repo->nameExists($organizationId, $d['name'])) {
            return [
                'ok'          => false,
                'message'     => 'A venue with this name already exists in your organization.',
                'status_code' => 422,
                'errors'      => ['name' => ['Duplicate venue name in this organization.']],
            ];
        }

        $uuid = self::generateUuid();
        $stmt = Database::connection()->prepare(
            'INSERT INTO venues (uuid, organization_id, name, city, state, country, address, pitch_type, capacity, status)
             VALUES (:uuid, :org_id, :name, :city, :state, :country, :address, :pitch_type, :capacity, :status)'
        );
        $stmt->execute([
            ':uuid'       => $uuid,
            ':org_id'     => $organizationId,
            ':name'       => $d['name'],
            ':city'       => $d['city'],
            ':state'      => $d['state'],
            ':country'    => $d['country'],
            ':address'    => $d['address'],
            ':pitch_type' => $d['pitch_type'],
            ':capacity'   => $d['capacity'],
            ':status'     => $d['status'],
        ]);

        self::audit($organizationId, $actorUserId, 'venue.created', 'venue', (int) Database::connection()->lastInsertId(), ['name' => $d['name']]);
        Logger::info('Venue created', ['org_id' => $organizationId, 'venue_uuid' => $uuid]);

        return [
            'ok'          => true,
            'message'     => 'Venue created successfully.',
            'status_code' => 201,
            'errors'      => [],
            'venue'       => $this->repo->findByUuid($organizationId, $uuid) ?? ['uuid' => $uuid],
        ];
    }

    /**
     * @param array<string, mixed> $input
     * @return array{ok: bool, message: string, status_code: int, errors: array<string, string[]>, venue?: array<string, mixed>}
     */
    public function update(int $organizationId, string $venueUuid, array $input, int $actorUserId): array
    {
        $existing = $this->repo->findByUuid($organizationId, $venueUuid);
        if (!$existing) {
            return ['ok' => false, 'message' => 'Venue not found in your organization.', 'status_code' => 404, 'errors' => []];
        }

        $checked = $this->validateInput($input);
        if (!$checked['ok']) {
            return $checked;
        }
        $d = $checked['data'];
        $venueId = (int) $existing['id'];

        if ($this->repo->nameExists($organizationId, $d['name'], $venueId)) {
            return [
                'ok'          => false,
                'message'     => 'Another venue with this name already exists.',
                'status_code' => 422,
                'errors'      => ['name' => ['Duplicate venue name in this organization.']],
            ];
        }

        $stmt = Database::connection()->prepare(
            'UPDATE venues
             SET name = :name, city = :city, state = :state, country = :country,
                 address = :address, pitch_type = :pitch_type, capacity = :capacity, status = :status
             WHERE organization_id = :org_id AND id = :id'
        );
        $stmt->execute([
            ':name'       => $d['name'],
            ':city'       => $d['city'],
            ':state'      => $d['state'],
            ':country'    => $d['country'],
            ':address'    => $d['address'],
            ':pitch_type' => $d['pitch_type'],
            ':capacity'   => $d['capacity'],
            ':status'     => $d['status'],
            ':org_id'     => $organizationId,
            ':id'         => $venueId,
        ]);

        self::audit($organizationId, $actorUserId, 'venue.updated', 'venue', $venueId, ['name' => $d['name']]);

        return [
            'ok'          => true,
            'message'     => 'Venue updated successfully.',
            'status_code' => 200,
            'errors'      => [],
            'venue'       => $this->repo->findByUuid($organizationId, $venueUuid) ?? $existing,
        ];
    }

    /** @return array{ok: bool, message: string, status_code: int, action?: string} */
    public function deleteOrArchive(int $organizationId, string $venueUuid, int $actorUserId): array
    {
        $existing = $this->repo->findByUuid($organizationId, $venueUuid);
        if (!$existing) {
            return ['ok' => false, 'message' => 'Venue not found in your organization.', 'status_code' => 404];
        }
        $venueId = (int) $existing['id'];

        if ($this->repo->countMatches($organizationId, $venueId) > 0) {
            $stmt = Database::connection()->prepare(
                'UPDATE venues SET status = \'archived\' WHERE organization_id = :org_id AND id = :id'
            );
            $stmt->execute([':org_id' => $organizationId, ':id' => $venueId]);
            self::audit($organizationId, $actorUserId, 'venue.archived', 'venue', $venueId, ['name' => $existing['name']]);
            return ['ok' => true, 'message' => 'Venue is used by matches and has been archived safely.', 'status_code' => 200, 'action' => 'archived'];
        }

        $stmt = Database::connection()->prepare('DELETE FROM venues WHERE organization_id = :org_id AND id = :id');
        $stmt->execute([':org_id' => $organizationId, ':id' => $venueId]);
        self::audit($organizationId, $actorUserId, 'venue.deleted', 'venue', $venueId, ['name' => $existing['name']]);
        return ['ok' => true, 'message' => 'Venue deleted.', 'status_code' => 200, 'action' => 'deleted'];
    }

    private static function nullIfEmpty(string $val, int $max): ?string
    {
        $trimmed = trim($val);
        return $trimmed === '' ? null : mb_substr($trimmed, 0, $max);
    }

    private static function generateUuid(): string
    {
        $bytes = random_bytes(16);
        $bytes[6] = chr((ord($bytes[6]) & 0x0f) | 0x40);
        $bytes[8] = chr((ord($bytes[8]) & 0x3f) | 0x80);
        return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($bytes), 4));
    }

    /** @param array<string, mixed> $newValues */
    private static function audit(int $orgId, int $userId, string $action, string $entityType, int $entityId, array $newValues): void
    {
        try {
            $stmt = Database::connection()->prepare(
                'INSERT INTO audit_logs (organization_id, user_id, action, entity_type, entity_id, new_values_json, ip_address, user_agent)
                 VALUES (:org_id, :user_id, :action, :entity_type, :entity_id, :new_json, :ip, :ua)'
            );
            $stmt->execute([
                ':org_id'      => $orgId,
                ':user_id'     => $userId > 0 ? $userId : null,
                ':action'      => $action,
                ':entity_type' => $entityType,
                ':entity_id'   => $entityId,
                ':new_json'    => json_encode($newValues, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '{}',
                ':ip'          => isset($_SERVER['REMOTE_ADDR']) ? mb_substr((string) $_SERVER['REMOTE_ADDR'], 0, 45) : null,
                ':ua'          => isset($_SERVER['HTTP_USER_AGENT']) ? mb_substr((string) $_SERVER['HTTP_USER_AGENT'], 0, 255) : null,
            ]);
        } catch (\Throwable $e) {
            Logger::warning('Audit log failed', ['action' => $action, 'error' => $e->getMessage()]);
        }
    }
}
