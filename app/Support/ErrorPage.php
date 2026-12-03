<?php

declare(strict_types=1);

namespace App\Support;

use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

/**
 * Helpers for resources/views/errors (which must render without database, session, auth or Vite).
 *
 * Exception messages are never shown as-is: they may be English framework text ("This action is
 * unauthorized.") or internal details. Only messages that are one of the translated domain messages
 * listed here (e.g. the 403 for a suspended shop) are displayed.
 */
final class ErrorPage
{
    /** Translation keys whose text may be shown on an error page when used as the exception message. */
    public const array DISPLAYABLE_MESSAGE_KEYS = [
        'shop.errors.suspended',
        'shop.errors.account_blocked',
    ];

    public static function domainMessage(?Throwable $exception): ?string
    {
        $message = trim((string) $exception?->getMessage());

        if ($message === '') {
            return null;
        }

        foreach (self::DISPLAYABLE_MESSAGE_KEYS as $key) {
            if ($message === __($key)) {
                return $message;
            }
        }

        return null;
    }

    /** Minutes until a throttled request may be retried (from the Retry-After header), if known. */
    public static function retryAfterMinutes(?Throwable $exception): ?int
    {
        if (! $exception instanceof HttpExceptionInterface) {
            return null;
        }

        $retryAfter = $exception->getHeaders()['Retry-After'] ?? null;

        if (! is_numeric($retryAfter) || (int) $retryAfter <= 0) {
            return null;
        }

        return (int) ceil((int) $retryAfter / 60);
    }
}
