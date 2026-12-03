<?php

declare(strict_types=1);

namespace App\Domain\Branding;

use App\Support\Phone;

/**
 * Normalises what shop owners type for their social profiles into canonical URLs
 * (`shops.social_links` json: {instagram, facebook, tiktok, whatsapp}).
 *
 * Accepted input: a full URL on the network's domain, a bare domain path ("instagram.com/x"),
 * or a handle ("@x" / "x"). WhatsApp takes a phone number (Italian by default) or a wa.me link and
 * becomes https://wa.me/<E.164 digits>. Unrecognised input returns null (= validation error).
 */
final class SocialLinks
{
    public const array NETWORKS = ['instagram', 'facebook', 'tiktok', 'whatsapp'];

    private const array PROFILE_PATTERNS = [
        'instagram' => '/^[A-Za-z0-9._]{1,30}$/',
        'facebook' => '/^[A-Za-z0-9.\-]{1,80}$/',
        'tiktok' => '/^[A-Za-z0-9._]{2,24}$/',
    ];

    private const array DOMAINS = [
        'instagram' => ['instagram.com', 'www.instagram.com', 'm.instagram.com'],
        'facebook' => ['facebook.com', 'www.facebook.com', 'm.facebook.com', 'fb.com', 'www.fb.com'],
        'tiktok' => ['tiktok.com', 'www.tiktok.com', 'm.tiktok.com'],
        'whatsapp' => ['wa.me', 'api.whatsapp.com'],
    ];

    private function __construct() {}

    public static function normalise(string $network, ?string $input): ?string
    {
        $input = trim((string) $input);

        if ($input === '' || ! in_array($network, self::NETWORKS, true)) {
            return null;
        }

        return $network === 'whatsapp' ? self::whatsapp($input) : self::profile($network, $input);
    }

    /**
     * Normalises every known network; empty values are dropped. Returns null for the whole set if one is invalid.
     *
     * @param  array<string, string|null>  $input
     * @return array<string, string>|null
     */
    public static function normaliseAll(array $input): ?array
    {
        $links = [];

        foreach (self::NETWORKS as $network) {
            $value = trim((string) ($input[$network] ?? ''));

            if ($value === '') {
                continue;
            }

            $url = self::normalise($network, $value);

            if ($url === null) {
                return null;
            }

            $links[$network] = $url;
        }

        return $links;
    }

    private static function profile(string $network, string $input): ?string
    {
        $handle = self::pathFromUrl($network, $input) ?? $input;
        $handle = ltrim(trim($handle, '/'), '@');

        // Facebook profiles without a username: facebook.com/profile.php?id=123
        if ($network === 'facebook' && preg_match('/^profile\.php\?id=(\d{5,20})$/', $handle, $m) === 1) {
            return 'https://www.facebook.com/profile.php?id='.$m[1];
        }

        // Only the first path segment identifies the profile (drop "/reels", query strings, …).
        $handle = explode('?', explode('/', $handle)[0])[0];

        if (preg_match(self::PROFILE_PATTERNS[$network], $handle) !== 1) {
            return null;
        }

        return match ($network) {
            'instagram' => 'https://www.instagram.com/'.$handle,
            'facebook' => 'https://www.facebook.com/'.$handle,
            default => 'https://www.tiktok.com/@'.$handle,
        };
    }

    private static function whatsapp(string $input): ?string
    {
        $number = self::pathFromUrl('whatsapp', $input);

        if ($number !== null) {
            // https://api.whatsapp.com/send?phone=39333… or https://wa.me/39333…
            parse_str((string) parse_url(self::withScheme($input), PHP_URL_QUERY), $query);
            $number = is_string($query['phone'] ?? null) ? $query['phone'] : trim($number, '/');
            $number = '+'.ltrim($number, '+');
        }

        $e164 = Phone::toE164($number ?? $input);

        return $e164 === null ? null : 'https://wa.me/'.ltrim($e164, '+');
    }

    /**
     * The path (plus query) of a URL on one of the network's domains; null if the input is not such a URL.
     */
    private static function pathFromUrl(string $network, string $input): ?string
    {
        $looksLikeUrl = preg_match('#^(https?://)?([a-z0-9-]+\.)+[a-z]{2,}(/|$)#i', $input) === 1;

        if (! $looksLikeUrl) {
            return null;
        }

        $parts = parse_url(self::withScheme($input));
        $host = strtolower($parts['host'] ?? '');

        if (! in_array($host, self::DOMAINS[$network], true)) {
            return null;
        }

        $path = $parts['path'] ?? '';

        return isset($parts['query']) ? trim($path, '/').'?'.$parts['query'] : $path;
    }

    private static function withScheme(string $url): string
    {
        return preg_match('#^https?://#i', $url) === 1 ? $url : 'https://'.$url;
    }
}
