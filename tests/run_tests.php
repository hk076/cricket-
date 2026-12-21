<?php

declare(strict_types=1);

/**
 * Zero-Composer CLI Unit Test Runner
 * Usage: php tests/run_tests.php
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('CLI access only.');
}

require_once dirname(__DIR__) . '/app/bootstrap.php';

$passed = 0;
$failed = 0;

function assertTrue(bool $condition, string $label): void
{
    global $passed, $failed;
    if ($condition) {
        $passed++;
        echo "[PASS] {$label}\n";
    } else {
        $failed++;
        echo "[FAIL] {$label}\n";
    }
}

function assertSame(mixed $expected, mixed $actual, string $label): void
{
    assertTrue($expected === $actual, $label . ($expected === $actual ? '' : sprintf(' (expected %s, got %s)', var_export($expected, true), var_export($actual, true))));
}

$files = glob(__DIR__ . '/Unit/*Test.php') ?: [];
sort($files, SORT_STRING);

foreach ($files as $testFile) {
    echo "\nRunning " . basename($testFile) . "\n";
    require $testFile;
}

echo sprintf("\nSummary: %d passed, %d failed\n", $passed, $failed);
exit($failed > 0 ? 1 : 0);
