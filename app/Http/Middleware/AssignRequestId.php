<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/**
 * Global middleware, always on (docs/10-PILOT-FEEDBACK.md §6.1): gives every request a random 16-character ID,
 * shared with every log line (`request_id` in the log context), returned as the `X-Request-Id` header and stored on
 * the request (`$request->attributes->get('request_id')`) for the feedback trail.
 * To find a report's errors: `grep <request id> storage/logs/laravel.log`.
 */
final class AssignRequestId
{
    public const string ATTRIBUTE = 'request_id';

    public const string HEADER = 'X-Request-Id';

    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $id = strtolower(Str::random(16));

        $request->attributes->set(self::ATTRIBUTE, $id);
        Log::shareContext([self::ATTRIBUTE => $id]);

        $response = $next($request);
        $response->headers->set(self::HEADER, $id);

        return $response;
    }

    /** The current request's ID, or null outside a request (console, queue). */
    public static function current(?Request $request = null): ?string
    {
        $request ??= request();
        $id = $request->attributes->get(self::ATTRIBUTE);

        return is_string($id) ? $id : null;
    }
}
