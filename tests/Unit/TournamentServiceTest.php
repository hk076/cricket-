<?php

declare(strict_types=1);

use App\Services\TournamentService;

$svc = new TournamentService();

// 1. Valid tournament payload passes validation
$valid = $svc->validateTournamentInput([
    'name'                  => 'Runija Premier League 2026',
    'short_name'            => 'RPL 26',
    'season_label'          => '2026',
    'format'                => 'ipl_playoffs',
    'ball_type'             => 'leather',
    'overs_per_innings'     => 20,
    'balls_per_over'        => 6,
    'max_teams'             => 16,
    'start_date'            => '2026-04-01',
    'end_date'              => '2026-04-20',
    'registration_deadline' => '2026-03-25',
    'entry_fee'             => '2500',
    'entry_fee_currency'    => 'INR',
    'prize_total_pool'      => '100000',
    'prize_winner'          => 'INR 60,000 + Trophy',
    'points_win'            => 2,
    'points_tie'            => 1,
    'points_no_result'      => 1,
    'points_loss'           => 0,
]);
assertTrue($valid['ok'], 'Valid IPL-style tournament passes validation');
assertSame('ipl_playoffs', $valid['data']['format'], 'Format preserved');
assertSame(2500.0, $valid['data']['meta']['entry_fee'], 'Entry fee parsed as float');
assertSame('2026-03-25', $valid['data']['meta']['registration_deadline'], 'Registration deadline preserved');

// 2. All 5 required formats supported
foreach (['league', 'knockout', 'group_knockout', 'ipl_playoffs', 'custom'] as $fmt) {
    assertTrue(array_key_exists($fmt, TournamentService::ALLOWED_FORMATS), "Format '{$fmt}' is supported");
}

// 3. All 8 required stage presets supported
foreach (['league_stage', 'group_stage', 'round_of_32', 'round_of_16', 'quarter_final', 'semi_final', 'final', 'custom'] as $st) {
    assertTrue(array_key_exists($st, TournamentService::STAGE_PRESETS), "Stage preset '{$st}' is supported");
}

// 4. Invalid format & short name rejected
$badBasic = $svc->validateTournamentInput([
    'name'              => 'AB',
    'format'            => 'invalid_format',
    'overs_per_innings' => 0,
]);
assertTrue(!$badBasic['ok'], 'Short name, invalid format, and 0 overs rejected');
assertTrue(isset($badBasic['errors']['name']), 'Name validation error present');
assertTrue(isset($badBasic['errors']['format']), 'Format validation error present');
assertTrue(isset($badBasic['errors']['overs_per_innings']), 'Overs validation error present');

// 5. Date ordering validation (end_date < start_date, registration_deadline > end_date)
$badDates = $svc->validateTournamentInput([
    'name'                  => 'Date Test Cup',
    'format'                => 'league',
    'start_date'            => '2026-05-10',
    'end_date'              => '2026-05-01',
    'registration_deadline' => '2026-05-15',
]);
assertTrue(!$badDates['ok'], 'Invalid date ordering rejected');
assertTrue(isset($badDates['errors']['end_date']), 'End date before start date flagged');
assertTrue(isset($badDates['errors']['registration_deadline']), 'Registration deadline after end date flagged');

// 6. Negative entry fee and prize pool rejected
$badMoney = $svc->validateTournamentInput([
    'name'             => 'Money Validation Cup',
    'format'           => 'knockout',
    'entry_fee'        => '-500',
    'prize_total_pool' => '-1000',
]);
assertTrue(!$badMoney['ok'], 'Negative entry fee and prize pool rejected');
assertTrue(isset($badMoney['errors']['entry_fee']), 'Entry fee error present');
assertTrue(isset($badMoney['errors']['prize_total_pool']), 'Prize pool error present');

// 7. Helper utilities
assertSame('hk-premier-cup-2026', TournamentService::slugify('HK Premier Cup 2026!'), 'Slugify normalizes tournament name');
assertSame(null, TournamentService::normalizeDate('2026-02-30'), 'Invalid calendar date rejected');
assertSame('2026-06-15', TournamentService::normalizeDate('2026-06-15'), 'Valid calendar date accepted');
assertTrue(!array_key_exists('image/svg+xml', TournamentService::ALLOWED_IMAGE_MIMES), 'SVG blocked from tournament image uploads');
