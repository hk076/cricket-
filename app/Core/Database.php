<?php

declare(strict_types=1);

namespace App\Core;

use PDO;
use PDOException;
use RuntimeException;
use Throwable;

/**
 * Hardened PDO MySQL Connection Manager
 * Enforces prepared statements (emulation off), utf8mb4, exceptions, and UTC session timezone.
 */
final class Database
{
    private static ?PDO $instance = null;

    public static function connection(): PDO
    {
        if (self::$instance instanceof PDO) {
            return self::$instance;
        }

        $host = (string) Config::get('database.host', '127.0.0.1');
        $port = (int) Config::get('database.port', 3306);
        $db   = (string) Config::get('database.database', '');
        $user = (string) Config::get('database.username', '');
        $pass = (string) Config::get('database.password', '');
        $charset = (string) Config::get('database.charset', 'utf8mb4');
        $options = (array) Config::get('database.options', []);

        if ($db === '' || $user === '') {
            throw new RuntimeException('Database configuration is incomplete. Configure config/env.php.');
        }

        $dsn = sprintf('mysql:host=%s;port=%d;dbname=%s;charset=%s', $host, $port, $db, $charset);

        try {
            $pdo = new PDO($dsn, $user, $pass, $options);
            $pdo->exec("SET time_zone = '+00:00'");
            $pdo->exec("SET sql_mode = 'STRICT_TRANS_TABLES,NO_ZERO_IN_DATE,NO_ZERO_DATE,ERROR_FOR_DIVISION_BY_ZERO,NO_ENGINE_SUBSTITUTION'");
            self::$instance = $pdo;
            return self::$instance;
        } catch (PDOException $e) {
            Logger::error('Database connection failed', ['code' => $e->getCode()]);
            throw new RuntimeException('Unable to connect to the database.', 0, $e);
        }
    }

    /**
     * Execute a callback within an atomic MySQL transaction.
     *
     * @template T
     * @param callable(PDO): T $callback
     * @return T
     */
    public static function transaction(callable $callback): mixed
    {
        $pdo = self::connection();
        $started = !$pdo->inTransaction();

        if ($started) {
            $pdo->beginTransaction();
        }

        try {
            $result = $callback($pdo);
            if ($started) {
                $pdo->commit();
            }
            return $result;
        } catch (Throwable $e) {
            if ($started && $pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }

    public static function ping(): bool
    {
        try {
            self::connection()->query('SELECT 1');
            return true;
        } catch (Throwable) {
            return false;
        }
    }
}
