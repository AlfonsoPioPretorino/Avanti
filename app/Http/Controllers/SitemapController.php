<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\Category;
use App\Models\Shop;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Cache;

/**
 * `/sitemap.xml` (route `sitemap`): home, search, category pages and every publicly visible shop
 * (lastmod = updated_at). Rendered once per hour (database cache), as a plain XML string.
 */
final class SitemapController extends Controller
{
    public const string CACHE_KEY = 'seo:sitemap';

    public const int CACHE_SECONDS = 3600;

    public function __invoke(): Response
    {
        $xml = Cache::remember(self::CACHE_KEY, self::CACHE_SECONDS, fn (): string => view('seo.sitemap', [
            'categories' => Category::query()->ordered()->get(['id', 'slug', 'updated_at']),
            'shops' => Shop::query()->publiclyVisible()->orderBy('id')->get(['id', 'slug', 'updated_at']),
        ])->render());

        return response((string) $xml, 200, ['Content-Type' => 'application/xml; charset=UTF-8']);
    }
}
