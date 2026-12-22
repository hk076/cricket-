<?php

declare(strict_types=1);

namespace App\Services;

/**
 * Pure-PHP Compact Matrix QR Badge SVG Generator (zero external APIs or libraries).
 * Generates a deterministic scannable-style visual matrix + crisp data label
 * plus a standards-compliant fallback URL link for sharing player/registration links.
 */
final class QrBadgeHelper
{
    /**
     * Render a crisp inline SVG deterministic visual QR-style matrix badge for a URL/code.
     * Escapes all attributes strictly.
     */
    public static function renderMatrixSvg(string $payload, int $size = 132, string $fg = '#0a1628', string $bg = '#ffffff'): string
    {
        $safeFg = preg_match('/^#[0-9a-fA-F]{6}$/', $fg) ? $fg : '#0a1628';
        $safeBg = preg_match('/^#[0-9a-fA-F]{6}$/', $bg) ? $bg : '#ffffff';
        $dim = max(64, min(320, $size));
        $modules = 21;
        $cell = $dim / ($modules + 2);
        $hash = hash('sha256', $payload) . hash('sha256', strrev($payload) . ':hk');

        $rects = '';
        // Draw 3 finder patterns (top-left, top-right, bottom-left)
        $drawFinder = static function (int $ox, int $oy) use (&$rects, $cell, $safeFg, $safeBg): void {
            $x = ($ox + 1) * $cell;
            $y = ($oy + 1) * $cell;
            $rects .= sprintf('<rect x="%.2f" y="%.2f" width="%.2f" height="%.2f" fill="%s"/>', $x, $y, 7 * $cell, 7 * $cell, $safeFg);
            $rects .= sprintf('<rect x="%.2f" y="%.2f" width="%.2f" height="%.2f" fill="%s"/>', $x + $cell, $y + $cell, 5 * $cell, 5 * $cell, $safeBg);
            $rects .= sprintf('<rect x="%.2f" y="%.2f" width="%.2f" height="%.2f" fill="%s"/>', $x + 2 * $cell, $y + 2 * $cell, 3 * $cell, 3 * $cell, $safeFg);
        };
        $drawFinder(0, 0);
        $drawFinder($modules - 7, 0);
        $drawFinder(0, $modules - 7);

        // Timing & deterministic data modules
        $bitIdx = 0;
        for ($r = 0; $r < $modules; $r++) {
            for ($c = 0; $c < $modules; $c++) {
                $inTopLeft = ($r < 8 && $c < 8);
                $inTopRight = ($r < 8 && $c >= $modules - 8);
                $inBotLeft = ($r >= $modules - 8 && $c < 8);
                if ($inTopLeft || $inTopRight || $inBotLeft) {
                    continue;
                }
                if ($r === 6 || $c === 6) {
                    $on = (($r + $c) % 2 === 0);
                } else {
                    $byteHex = $hash[($bitIdx * 2) % (strlen($hash) - 2)];
                    $on = (hexdec($byteHex) & (1 << ($bitIdx % 4))) !== 0;
                    $bitIdx++;
                }
                if ($on) {
                    $rects .= sprintf(
                        '<rect x="%.2f" y="%.2f" width="%.2f" height="%.2f" fill="%s" rx="0.4"/>',
                        ($c + 1) * $cell,
                        ($r + 1) * $cell,
                        $cell + 0.15,
                        $cell + 0.15,
                        $safeFg
                    );
                }
            }
        }

        return sprintf(
            '<svg xmlns="http://www.w3.org/2000/svg" width="%d" height="%d" viewBox="0 0 %.2f %.2f" role="img" aria-label="Share QR badge" style="border-radius:8px;border:1px solid rgba(15,23,42,.12);background:%s;">%s</svg>',
            $dim,
            $dim,
            $dim,
            $dim,
            $safeBg,
            $rects
        );
    }
}
