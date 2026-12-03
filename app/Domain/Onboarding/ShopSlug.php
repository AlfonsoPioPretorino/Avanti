<?php

declare(strict_types=1);

namespace App\Domain\Onboarding;

use App\Models\Shop;
use Illuminate\Support\Str;

/**
 * Unique slug for a new shop (`/s/{slug}`, `/gestione/{slug}`). Slugs are printed on QR posters, so
 * they are generated once and never changed. Soft-deleted shops keep their slug reserved.
 */
final class ShopSlug
{
    public const int MAX_LENGTH = 60;

    /**
     * Words that collide with fixed URL segments (e.g. `/gestione/nuovo`) or could look official.
     */
    public const array RESERVED = [
        'nuovo', 'nuova', 'gestione', 'configurazione', 'admin', 'api', 'avanti', 'cerca', 'prenota',
        'account', 'accedi', 'registrati', 'esci', 'invito', 'livewire', 'storage', 'up', 's',
    ];

    private function __construct() {}

    public static function generate(string $name): string
    {
        $base = Str::slug(Str::ascii($name));
        $base = trim(Str::limit($base, self::MAX_LENGTH - 4, ''), '-');

        if ($base === '') {
            $base = 'attivita';
        }

        $candidate = $base;
        $suffix = 1;

        while (self::isTaken($candidate)) {
            $suffix++;
            $candidate = $base.'-'.$suffix;
        }

        return $candidate;
    }

    public static function isTaken(string $slug): bool
    {
        return in_array($slug, self::RESERVED, true)
            || Shop::query()->withTrashed()->where('slug', $slug)->exists();
    }
}
