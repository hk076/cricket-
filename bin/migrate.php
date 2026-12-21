<?php

declare(strict_types=1);

/**
 * Zero-Dependency CLI Migration Runner
 * Usage (local PHP CLI or Hostinger SSH):
 *   php bin/migrate.php
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('CLI access only.');
}

require_once dirname(__DIR__) . '/app/bootstrap.php';

use App\Core\Database;

$pdo = Database::connection();

// Ensure tracking table exists
$pdo->exec(
    'CREATE TABLE IF NOT EXISTS schema_migrations (
        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
        migration VARCHAR(191) NOT NULL,
        batch INT UNSIGNED NOT NULL,
        executed_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY (id),
        UNIQUE KEY uq_schema_migrations_name (migration)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
);

$applied = $pdo->query('SELECT migration FROM schema_migrations')->fetchAll(PDO::FETCH_COLUMN);
$appliedMap = array_flip(is_array($applied) ? $applied : []);

$batch = (int) $pdo->query('SELECT COALESCE(MAX(batch), 0) + 1 FROM schema_migrations')->fetchColumn();

$dir = base_path('database/migrations');
$files = glob($dir . '/*.sql') ?: [];
sort($files, SORT_STRING);

$ran = 0;
foreach ($files as $file) {
    $name = basename($file);
    if (isset($appliedMap[$name])) {
        echo "[SKIP] {$name}\n";
        continue;
    }

    $sql = file_get_contents($file);
    if (!is_string($sql) || trim($sql) === '') {
        echo "[WARN] Empty migration: {$name}\n";
        continue;
    }

    echo "[RUN ] {$name}\n";
    $cleaned = preg_replace('/^\s*--.*$/m', '', $sql) ?? $sql;
    $statements = array_filter(array_map('trim', explode(';', $cleaned)), static fn(string $s): bool => $s !== '');
    foreach ($statements as $statement) {
        $pdo->exec($statement);
    }

    $stmt = $pdo->prepare('INSERT INTO schema_migrations (migration, batch, executed_at) VALUES (:name, :batch, :at)');
    $stmt->execute([
        ':name'  => $name,
        ':batch' => $batch,
        ':at'    => utc_now(),
    ]);
    $ran++;
}

echo $ran === 0 ? "Nothing to migrate.\n" : "Executed {$ran} migration(s) in batch {$batch}.\n";
