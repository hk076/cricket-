<?php

declare(strict_types=1);

use App\Controllers\Web\OperationsController;
use App\Services\StreamingService;

// YouTube URL extraction tests
assertSame('dQw4w9WgXcQ', StreamingService::extractYouTubeVideoId('https://www.youtube.com/watch?v=dQw4w9WgXcQ'), 'Extracts ID from youtube watch URL');
assertSame('dQw4w9WgXcQ', StreamingService::extractYouTubeVideoId('https://youtu.be/dQw4w9WgXcQ?t=12'), 'Extracts ID from youtu.be short URL');
assertSame('dQw4w9WgXcQ', StreamingService::extractYouTubeVideoId('https://www.youtube.com/live/dQw4w9WgXcQ?feature=share'), 'Extracts ID from YouTube Live URL');
assertSame('dQw4w9WgXcQ', StreamingService::extractYouTubeVideoId('https://www.youtube-nocookie.com/embed/dQw4w9WgXcQ'), 'Extracts ID from nocookie embed URL');
assertSame(null, StreamingService::extractYouTubeVideoId('http://www.youtube.com/watch?v=dQw4w9WgXcQ'), 'Rejects insecure http:// YouTube URL');
assertSame(null, StreamingService::extractYouTubeVideoId('javascript:alert(1)'), 'Rejects javascript: URI');
assertSame(null, StreamingService::extractYouTubeVideoId('https://evil.example.com/watch?v=dQw4w9WgXcQ'), 'Rejects non-YouTube host');

assertSame(
    'https://www.youtube-nocookie.com/embed/dQw4w9WgXcQ?rel=0&modestbranding=1',
    StreamingService::buildYouTubeEmbedUrl('https://www.youtube.com/live/dQw4w9WgXcQ'),
    'Builds privacy-enhanced youtube-nocookie embed URL'
);

// Stream URL validation
assertTrue(StreamingService::validateStreamUrl('youtube', 'https://youtu.be/dQw4w9WgXcQ')['ok'], 'Validates YouTube URL');
assertTrue(!StreamingService::validateStreamUrl('youtube', 'https://twitch.tv/channel')['ok'], 'Rejects Twitch URL under youtube platform');
assertTrue(StreamingService::validateStreamUrl('twitch', 'https://www.twitch.tv/cricketlive')['ok'], 'Allows valid HTTPS Twitch URL');
assertTrue(!StreamingService::validateStreamUrl('custom', 'http://example.com/stream')['ok'], 'Rejects non-HTTPS custom stream URL');
assertTrue(StreamingService::validateStreamUrl('obs_overlay', '')['ok'], 'Allows empty stream URL for obs_overlay');

// OBS cryptographic token tests
$tok1 = StreamingService::generateRawToken();
$tok2 = StreamingService::generateRawToken();
assertTrue(StreamingService::isValidRawTokenFormat($tok1), 'Generated OBS token matches hko_ + 48 hex format');
assertTrue($tok1 !== $tok2, 'Generated OBS tokens are unique');
assertTrue(!StreamingService::isValidRawTokenFormat('invalid-token'), 'Rejects malformed OBS token');
assertSame(64, strlen(StreamingService::hashToken($tok1)), 'SHA-256 token hash is 64 hex chars');
assertTrue(StreamingService::hashToken($tok1) !== $tok1, 'Hashed token never equals raw token');

// Expiry UTC resolution
assertSame(null, StreamingService::resolveExpiryUtc(0), '0 hours means never expire (null)');
assertTrue(StreamingService::resolveExpiryUtc(24) !== null, '24 hours returns UTC expiry datetime');

// CSV formula neutralization in Reports exports
assertSame("'=SUM(A1:A2)", OperationsController::neutralizeCsvCell('=SUM(A1:A2)'), 'Neutralizes leading = in CSV');
assertSame("'+cmd", OperationsController::neutralizeCsvCell('+cmd'), 'Neutralizes leading + in CSV');
assertSame("'@macro", OperationsController::neutralizeCsvCell('@macro'), 'Neutralizes leading @ in CSV');
assertSame('Normal Team', OperationsController::neutralizeCsvCell('Normal Team'), 'Leaves normal CSV text unchanged');
