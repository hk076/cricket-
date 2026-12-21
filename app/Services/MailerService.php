<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Config;
use App\Core\Logger;

/**
 * Lightweight Outbound Mail Adapter (Hostinger compatible, zero external libraries).
 * Sanitizes email headers against CRLF injection. Never logs raw tokens in production.
 */
final class MailerService
{
    public static function sendPlainText(string $toEmail, string $subject, string $body): bool
    {
        $safeTo = self::stripHeaderChars($toEmail);
        $safeSubject = self::stripHeaderChars($subject);

        if (filter_var($safeTo, FILTER_VALIDATE_EMAIL) === false) {
            return false;
        }

        $enabled = (bool) Config::get('security.mail.enabled', false);
        if (!$enabled) {
            Logger::info('Outbound mail skipped (MAIL_ENABLED=false)', [
                'subject' => $safeSubject,
            ]);
            return false;
        }

        $fromAddr = self::stripHeaderChars((string) Config::get('security.mail.from_address', 'no-reply@example.com'));
        $fromName = self::stripHeaderChars((string) Config::get('security.mail.from_name', 'HK Cricket SaaS'));

        $headers = [
            'From: ' . sprintf('%s <%s>', $fromName, $fromAddr),
            'Reply-To: ' . $fromAddr,
            'MIME-Version: 1.0',
            'Content-Type: text/plain; charset=UTF-8',
            'X-Mailer: HK-Cricket-SaaS',
        ];

        return @mail($safeTo, $safeSubject, $body, implode("\r\n", $headers));
    }

    private static function stripHeaderChars(string $value): string
    {
        return trim(str_replace(["\r", "\n", "\0"], '', $value));
    }
}
