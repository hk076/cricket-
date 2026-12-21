<?php

declare(strict_types=1);

use App\Services\AuthService;

// Password hashing & verification
$hash = AuthService::hashPassword('Cricket@2026');
assertTrue($hash !== 'Cricket@2026', 'Password hash is not plaintext');
assertTrue(AuthService::verifyPassword('Cricket@2026', $hash), 'password_verify accepts correct password');
assertTrue(!AuthService::verifyPassword('WrongPass@123', $hash), 'password_verify rejects incorrect password');

// Token hashing (SHA-256)
$tokenA = AuthService::generateToken(32);
$tokenB = AuthService::generateToken(32);
assertSame(64, strlen($tokenA), 'Generated token is 64 hex chars (256-bit entropy)');
assertTrue($tokenA !== $tokenB, 'Generated tokens are unique');
assertSame(64, strlen(AuthService::hashToken($tokenA)), 'Stored token hash is 64-char SHA-256');
assertTrue(AuthService::hashToken($tokenA) !== $tokenA, 'Stored token hash never equals raw token');

// Email normalization
assertSame('hariom@example.com', AuthService::normalizeEmail('  Hariom@Example.COM '), 'Email normalization trims and lowercases');

// Password length policy
assertTrue(!AuthService::isStrongPassword('short'), 'Password policy rejects < 8 chars');
assertTrue(AuthService::isStrongPassword('StrongPass123'), 'Password policy accepts valid password');

// UUID v4 format
$uuid = AuthService::generateUuidV4();
assertTrue(preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/', $uuid) === 1, 'UUID generator outputs RFC-4122 v4 format');
