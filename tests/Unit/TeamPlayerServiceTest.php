<?php

declare(strict_types=1);

use App\Services\MediaUploadHelper;
use App\Services\PlayerService;
use App\Services\TeamService;

$teamSvc = new TeamService();
$playerSvc = new PlayerService();

// 1. Team input validation
$okTeam = $teamSvc->validateTeamInput([
    'name'          => 'Runija Royals',
    'short_name'    => 'rrl',
    'city'          => 'Runija',
    'primary_color' => '#0b1f4d',
    'manager_name'  => 'Amit Verma',
    'manager_phone' => '+91 9876543210',
]);
assertTrue($okTeam['ok'], 'Valid team input passes validation');
assertSame('RRL', $okTeam['data']['short_name'], 'Short name normalized uppercase');

$badTeam = $teamSvc->validateTeamInput([
    'name'          => 'A',
    'short_name'    => 'X',
    'primary_color' => 'red',
    'manager_phone' => 'abc',
]);
assertTrue(!$badTeam['ok'], 'Invalid team fields rejected');
assertTrue(isset($badTeam['errors']['name'], $badTeam['errors']['short_name'], $badTeam['errors']['primary_color'], $badTeam['errors']['manager_phone']), 'All invalid team fields flagged');

// 2. Player input validation
$okPlayer = $playerSvc->validatePlayerInput([
    'full_name'     => 'Rohit Patel',
    'batting_style' => 'right_hand',
    'bowling_style' => 'Right-arm Medium',
    'player_role'   => 'all_rounder',
    'phone'         => '9876500001',
    'city'          => 'Runija',
    'jersey_number' => '18',
]);
assertTrue($okPlayer['ok'], 'Valid player input passes validation');
assertSame(18, $okPlayer['data']['jersey_number'], 'Jersey number parsed as int');

$badPlayer = $playerSvc->validatePlayerInput([
    'full_name'     => 'A',
    'batting_style' => 'switch_hit',
    'player_role'   => 'referee',
    'jersey_number' => '9999',
    'email'         => 'not-an-email',
]);
assertTrue(!$badPlayer['ok'], 'Invalid player input rejected');
assertTrue(isset($badPlayer['errors']['batting_style'], $badPlayer['errors']['player_role'], $badPlayer['errors']['jersey_number']), 'Player style/role/jersey errors flagged');

// 3. CSV validation & formula injection neutralization
assertSame('SUM(A1)', PlayerService::sanitizeCsvFormula('=SUM(A1)'), 'Leading = neutralized');
assertSame('Cmd', PlayerService::sanitizeCsvFormula('@Cmd'), 'Leading @ neutralized');

$missingHeaderCsv = $playerSvc->parseCsvContent("name,city\nAarav,Runija");
assertTrue(!$missingHeaderCsv['ok'], 'CSV missing full_name header rejected');

$emptyCsv = $playerSvc->parseCsvContent("   \n  ");
assertTrue(!$emptyCsv['ok'], 'Empty CSV rejected');

$mixedCsv = $playerSvc->parseCsvContent(
    "full_name,batting_style,player_role,phone,city,jersey_number\n" .
    "Virat Joshi,right_hand,batter,9000011111,Runija,7\n" .
    "X,bad_style,batter,9000022222,Runija,10\n" .
    "=Formula Name,left_hand,bowler,9000033333,Ujjain,23\n"
);
assertTrue($mixedCsv['ok'], 'Valid CSV with mixed rows parses cleanly');
assertSame(2, count($mixedCsv['rows']), 'CSV keeps 2 valid rows and skips invalid row');
assertSame(1, count($mixedCsv['errors']), 'CSV reports 1 row-level validation error');

// 4. Image upload security allow-list
assertTrue(array_key_exists('image/png', MediaUploadHelper::ALLOWED_IMAGE_MIMES), 'PNG allowed');
assertTrue(array_key_exists('image/jpeg', MediaUploadHelper::ALLOWED_IMAGE_MIMES), 'JPEG allowed');
assertTrue(array_key_exists('image/webp', MediaUploadHelper::ALLOWED_IMAGE_MIMES), 'WebP allowed');
assertTrue(!array_key_exists('image/svg+xml', MediaUploadHelper::ALLOWED_IMAGE_MIMES), 'SVG blocked from uploads');
assertTrue(!array_key_exists('text/html', MediaUploadHelper::ALLOWED_IMAGE_MIMES), 'HTML blocked from uploads');
assertTrue(!array_key_exists('application/x-php', MediaUploadHelper::ALLOWED_IMAGE_MIMES), 'PHP blocked from uploads');
