<?php

declare(strict_types=1);

namespace App\Domain\Feedback;

use Illuminate\Routing\Route;
use Illuminate\Routing\RouteCollectionInterface;

/**
 * Removes secrets from the paths and URLs kept in the feedback trail (docs/10-PILOT-FEEDBACK.md §6.3).
 *
 * - Query parameters whose name contains token, signature, email, password or hash: value → "…".
 * - Route parameters named token or hash (password reset, email verification, invitations): the path segment → "…".
 *   Paths are matched against the URI templates of the routes having such a parameter (e.g.
 *   `reimposta-password/{token}`), so it also works for paths without a resolved route (Livewire's original page,
 *   URLs sent by the browser). The same templates are handed to resources/js/feedback.js (self::templates()).
 *
 * Registered as a singleton (templates read once from the router).
 */
final class TrailRedactor
{
    public const string MASK = '…';

    public const int MAX_URL = 2048;

    /** Query parameter names containing one of these are masked. */
    public const array SENSITIVE_QUERY = ['token', 'signature', 'email', 'password', 'hash'];

    /** Route parameters with one of these names are masked in the path. */
    public const array SENSITIVE_ROUTE_PARAMS = ['token', 'hash'];

    /** @var list<list<string>> templates split into segments, e.g. [['reimposta-password', '{token}']] */
    private readonly array $segments;

    /**
     * @param  list<string>  $templates  route URI templates having a sensitive parameter, e.g. "invito/{member}/{token}"
     */
    public function __construct(private readonly array $templates = [])
    {
        $this->segments = array_map(
            fn (string $template): array => explode('/', trim($template, '/')),
            $templates,
        );
    }

    public static function fromRoutes(RouteCollectionInterface $routes): self
    {
        $templates = [];

        /** @var Route $route */
        foreach ($routes->getRoutes() as $route) {
            $sensitive = array_intersect($route->parameterNames(), self::SENSITIVE_ROUTE_PARAMS);

            if ($sensitive !== []) {
                $templates[] = trim($route->uri(), '/');
            }
        }

        return new self(array_values(array_unique($templates)));
    }

    /**
     * Route templates with a sensitive parameter (for the browser recorder).
     *
     * @return list<string>
     */
    public function templates(): array
    {
        return $this->templates;
    }

    /**
     * A path plus optional query ("/a/b?x=1"), redacted. The fragment, if any, is dropped.
     */
    public function redact(string $pathAndQuery): string
    {
        $pathAndQuery = explode('#', $pathAndQuery, 2)[0];
        [$path, $query] = array_pad(explode('?', $pathAndQuery, 2), 2, null);

        $path = $this->redactPath($path);

        if ($query === null || $query === '') {
            return $path;
        }

        return $path.'?'.$this->redactQuery($query);
    }

    /** Masks the segments of sensitive route parameters ("/reimposta-password/abc" → "/reimposta-password/…"). */
    public function redactPath(string $path): string
    {
        $leading = str_starts_with($path, '/');
        $parts = explode('/', trim($path, '/'));

        foreach ($this->segments as $template) {
            if (count($template) !== count($parts) || ! $this->matches($template, $parts)) {
                continue;
            }

            foreach ($template as $i => $segment) {
                if ($this->isSensitiveParameter($segment)) {
                    $parts[$i] = self::MASK;
                }
            }

            break;
        }

        $result = implode('/', $parts);

        return $leading ? '/'.$result : $result;
    }

    /** Masks the values of sensitive query parameters, keeping order and the other parameters as they are. */
    public function redactQuery(string $query): string
    {
        $pairs = [];

        foreach (explode('&', $query) as $pair) {
            if ($pair === '') {
                continue;
            }

            [$key, $value] = array_pad(explode('=', $pair, 2), 2, null);
            $name = strtolower(urldecode($key));

            $sensitive = false;
            foreach (self::SENSITIVE_QUERY as $word) {
                if (str_contains($name, $word)) {
                    $sensitive = true;
                    break;
                }
            }

            $pairs[] = $sensitive ? $key.'='.self::MASK : ($value === null ? $key : $key.'='.$value);
        }

        return implode('&', $pairs);
    }

    /**
     * Normalises a URL sent by the browser to a redacted same-origin "path?query" (max 2048 characters).
     * Returns null for anything else: other hosts, other schemes, relative paths, garbage.
     */
    public function sameOriginPath(mixed $url, string $host): ?string
    {
        if (! is_string($url)) {
            return null;
        }

        $url = trim($url);

        if ($url === '' || strlen($url) > 8192 || preg_match('/[\x00-\x1F\x7F\\\\]/', $url) === 1) {
            return null;
        }

        $parts = parse_url($url);

        if ($parts === false) {
            return null;
        }

        if (isset($parts['scheme']) || isset($parts['host'])) {
            $scheme = strtolower($parts['scheme'] ?? 'https');

            if (! in_array($scheme, ['http', 'https'], true) || ! isset($parts['host'])) {
                return null;
            }

            if (strcasecmp($parts['host'], $host) !== 0) {
                return null;
            }
        } elseif (! str_starts_with($url, '/')) {
            return null;
        }

        $path = $parts['path'] ?? '/';

        if (! str_starts_with($path, '/')) {
            $path = '/'.$path;
        }

        $result = $this->redact($path.(isset($parts['query']) && $parts['query'] !== '' ? '?'.$parts['query'] : ''));

        return mb_substr($result, 0, self::MAX_URL);
    }

    /**
     * @param  list<string>  $template
     * @param  list<string>  $parts
     */
    private function matches(array $template, array $parts): bool
    {
        foreach ($template as $i => $segment) {
            if ($this->isParameter($segment)) {
                if ($parts[$i] === '') {
                    return false;
                }

                continue;
            }

            if (strcasecmp($segment, $parts[$i]) !== 0) {
                return false;
            }
        }

        return true;
    }

    private function isParameter(string $segment): bool
    {
        return str_starts_with($segment, '{') && str_ends_with($segment, '}');
    }

    private function isSensitiveParameter(string $segment): bool
    {
        if (! $this->isParameter($segment)) {
            return false;
        }

        // "{token}", "{token?}", "{shop:slug}" → the parameter name before ":" / "?".
        $name = strtolower((string) preg_replace('/[:?].*$/', '', trim($segment, '{}')));

        return in_array($name, self::SENSITIVE_ROUTE_PARAMS, true);
    }
}
