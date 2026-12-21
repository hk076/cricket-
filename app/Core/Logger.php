<?php

declare(strict_types=1);

namespace App\Core;

use Throwable;

/**
 * Structured JSON File Logger + Database Audit Trail Writer
 * Never pass raw passwords, session IDs, or tokens into context arrays.
 */
final class Logger
{
    /** @param array<string, mixed> $context */
    public static function info(string $message, array $context = []): void
    {
        self::write('INFO', $message, $context);
    }

    /** @param array<string, mixed> $context */
    public static function warning(string $message, array $context = []): void
    {
        self::write('WARNING', $message, $context);
    }

    /** @param array<string, mixed> $context */
    public static function error(string $message, array $context = []): void
    {
        self::write('ERROR', $message, $context);
    }

    /**
     * Record a security or domain audit event in audit_logs table.
     *
     * @param array<string, mixed>|null $oldValues
     * @param array<string, mixed>|null $newValues
     */
    public static function audit(
        string $action,
        string $entityType,
        ?int $entityId = null,
        ?array $oldValues = null,
        ?array $newValues = null,
        ?int $organizationId = null,
        ?int $userId = null,
    ): void {
        try {
            $pdo = Database::connection();
            $stmt = $pdo->prepare(
                'INSERT INTO audit_logs
                    (organization_id, user_id, action, entity_type, entity_id, old_values_json, new_values_json, ip_address, user_agent, created_at)
                 VALUES
                    (:org_id, :user_id, :action, :entity_type, :entity_id, :old_json, :new_json, :ip, :ua, :created_at)'
            );
            $stmt->execute([
                ':org_id'      => $organizationId ?? TenantContext::organizationId(),
                ':user_id'     => $userId ?? TenantContext::userId(),
                ':action'      => mb_substr($action, 0, 100),
                ':entity_type' => mb_substr($entityType, 0, 100),
                ':entity_id'   => $entityId,
                ':old_json'    => $oldValues !== null ? json_encode($oldValues, JSON_UNESCAPED_SLASHES) : null,
                ':new_json'    => $newValues !== null ? json_encode($newValues, JSON_UNESCAPED_SLASHES) : null,
                ':ip'          => mb_substr((string) ($_SERVER['REMOTE_ADDR'] ?? ''), 0, 45),
                ':ua'          => mb_substr((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 255),
                ':created_at'  => utc_now(),
            ]);
        } catch (Throwable $e) {
            self::error('Failed to write audit log entry', ['action' => $action, 'error' => $e->getMessage()]);
        }
    }

    /** @param array<string, mixed> $context */
    private static function write(string $level, string $message, array $context): void
    {
        $dir = STORAGE_PATH . '/logs';
        if (!is_dir($dir)) {
            @mkdir($dir, 0750, true);
        }

        $line = json_encode([
            'timestamp_utc' => utc_now(),
            'level'         => $level,
            'message'       => $message,
            'context'       => $context,
        ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

        if ($line !== false) {
            $file = $dir . '/app-' . gmdate('Y-m-d') . '.log';
            @file_put_contents($file, $line . PHP_EOL, FILE_APPEND | LOCK_EX);
        }
    }
}
