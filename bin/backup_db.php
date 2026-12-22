<?php

declare(strict_types=1);

/**
 * Pure-PHP Automated Daily MySQL/MariaDB Backup Script (Hostinger / Shared Hosting Safe)
 *
 * Works without shell `mysqldump` binary! Saves gzip-compressed SQL dump inside
 * `storage/backups/`, keeps the most recent N backups (default: 14), and verifies output.
 *
 * Cron example (daily at 2:00 AM):
 *   0 2 * * * /usr/bin/php /path/to/cricket/bin/backup_db.php --keep=14 >> /path/to/cricket/storage/logs/backup.log 2>&1
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('CLI only.');
}

require_once dirname(__DIR__) . '/app/bootstrap.php';

use App\Core\Database;

$keep = 14;
foreach ($argv as $arg) {
    if (preg_match('/^--keep=(\d+)$/', $arg, $m)) {
        $keep = max(1, min(90, (int) $m[1]));
    }
}

$backupDir = dirname(__DIR__) . '/storage/backups';
if (!is_dir($backupDir)) {
    mkdir($backupDir, 0750, true);
}

$pdo = Database::connection();
$dbName = (string) $pdo->query('SELECT DATABASE()')->fetchColumn();
$tables = $pdo->query("SHOW FULL TABLES WHERE Table_type = 'BASE TABLE'")->fetchAll(PDO::FETCH_NUM) ?: [];

$sqlLines = [
    '-- HK Cricket Live Automated Database Backup',
    '-- Database: ' . $dbName,
    '-- Generated (UTC): ' . gmdate('Y-m-d H:i:s'),
    '-- Tables: ' . count($tables),
    '',
    'SET FOREIGN_KEY_CHECKS=0;',
    'SET SQL_MODE="NO_AUTO_VALUE_ON_ZERO";',
    '',
];

$totalRows = 0;
foreach ($tables as $tRow) {
    $table = (string) $tRow[0];
    $safeTable = '`' . str_replace('`', '``', $table) . '`';

    $createRow = $pdo->query("SHOW CREATE TABLE {$safeTable}")->fetch(PDO::FETCH_NUM);
    if (!is_array($createRow) || empty($createRow[1])) {
        continue;
    }

    $sqlLines[] = "DROP TABLE IF EXISTS {$safeTable};";
    $sqlLines[] = (string) $createRow[1] . ';';
    $sqlLines[] = '';

    $stmt = $pdo->query("SELECT * FROM {$safeTable}");
    if ($stmt === false) {
        continue;
    }
    while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
        $totalRows++;
        $cols = array_map(static fn (string $c): string => '`' . str_replace('`', '``', $c) . '`', array_keys($row));
        $vals = array_map(static function (mixed $v) use ($pdo): string {
            if ($v === null) {
                return 'NULL';
            }
            if (is_int($v) || is_float($v)) {
                return (string) $v;
            }
            return $pdo->quote((string) $v);
        }, array_values($row));

        $sqlLines[] = "INSERT INTO {$safeTable} (" . implode(', ', $cols) . ') VALUES (' . implode(', ', $vals) . ');';
    }
    $sqlLines[] = '';
}

$sqlLines[] = 'SET FOREIGN_KEY_CHECKS=1;';
$sqlLines[] = '';
$dump = implode("\n", $sqlLines);

$stamp = gmdate('Y-m-d_His');
$useGzip = function_exists('gzencode');
$filename = $backupDir . '/hk-cricket-' . $stamp . ($useGzip ? '.sql.gz' : '.sql');
$written = $useGzip ? file_put_contents($filename, gzencode($dump, 6)) : file_put_contents($filename, $dump);

if ($written === false || $written <= 0) {
    fwrite(STDERR, "ERROR: Failed to write backup file: {$filename}\n");
    exit(1);
}
@chmod($filename, 0600);

// Rotate old backups (keep latest $keep)
$files = glob($backupDir . '/hk-cricket-*.sql*') ?: [];
usort($files, static fn (string $a, string $b): int => filemtime($b) <=> filemtime($a));
$removed = 0;
foreach (array_slice($files, $keep) as $old) {
    if (@unlink($old)) {
        $removed++;
    }
}

echo sprintf(
    "[%s UTC] BACKUP OK: %s | tables=%d | rows=%d | bytes=%d | rotated=%d\n",
    gmdate('Y-m-d H:i:s'),
    basename($filename),
    count($tables),
    $totalRows,
    $written,
    $removed
);
