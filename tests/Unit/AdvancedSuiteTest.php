<?php

declare(strict_types=1);

use App\Services\DlsCalculator;
use App\Services\QrBadgeHelper;

// DLS Calculator tests
$dlsFull = DlsCalculator::calculateRevisedTarget(180, 20, 20, 0, 0);
assertSame(181, $dlsFull['revised_target'], 'Full 20 overs DLS target equals Team 1 score + 1');

$dlsShort = DlsCalculator::calculateRevisedTarget(180, 20, 10, 0, 0);
assertTrue($dlsShort['revised_target'] > 80 && $dlsShort['revised_target'] < 140, '10-over rain-shortened DLS target is proportionally scaled');

$dlsWkts = DlsCalculator::calculateRevisedTarget(180, 20, 15, 5, 6);
assertTrue($dlsWkts['revised_target'] > $dlsShort['revised_target'], 'Losing more wickets affects DLS resources properly');

// Resource curve monotonicity
$r20 = DlsCalculator::resourcePercent(20, 0, 20);
$r10 = DlsCalculator::resourcePercent(10, 0, 20);
$r10_5w = DlsCalculator::resourcePercent(10, 5, 20);
assertTrue($r20 > $r10 && $r10 > $r10_5w, 'DLS resources decrease as overs & wickets fall');

// Pure-PHP QR Badge SVG generator
$svg = QrBadgeHelper::renderMatrixSvg('https://example.com/register-team/reg_abc123', 128);
assertTrue(str_contains($svg, '<svg') && str_contains($svg, '</svg>'), 'QrBadgeHelper outputs valid inline SVG');
assertTrue(!str_contains(strtolower($svg), '<script'), 'QrBadgeHelper SVG contains zero scripts');
$svgSafe = QrBadgeHelper::renderMatrixSvg('test', 128, 'javascript:alert(1)', 'bad');
assertTrue(str_contains($svgSafe, '#0a1628'), 'QrBadgeHelper sanitizes invalid colors');
