<?php

declare(strict_types=1);

use App\Core\Validator;

$validator = new Validator();

$ok = $validator->validate(
    ['name' => 'Runija Premier League', 'email' => 'organizer@example.com', 'overs' => 20],
    ['name' => 'required|string|min:3|max:120', 'email' => 'required|email', 'overs' => 'required|positive_int']
);
assertTrue($ok, 'Validator accepts valid tournament input');

$bad = $validator->validate(
    ['name' => 'A', 'email' => 'not-an-email', 'overs' => 0],
    ['name' => 'required|string|min:3', 'email' => 'required|email', 'overs' => 'required|positive_int']
);
assertTrue(!$bad, 'Validator rejects invalid tournament input');
assertTrue(isset($validator->errors()['email']), 'Validator records email error');
assertTrue(isset($validator->errors()['overs']), 'Validator records overs error');
