<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Domain\Discovery\PublicShopProfile;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Route;

/**
 * `/s/{slug}` (route `shops.show`): the public shop page. 404 for anything not publicly visible
 * (draft, suspended, unpublished, soft-deleted): same response as a missing slug, no information leak.
 * Query parameters such as `utm_source=qr` are accepted and ignored (canonical URL has none).
 */
final class PublicShopController extends Controller
{
    public function __invoke(string $shop): View
    {
        $profile = PublicShopProfile::find($shop);

        abort_if($profile === null, 404);

        return view('public.shop', [
            'profile' => $profile,
            'shop' => $profile->shop,
            'canBook' => Route::has('booking.create'),
        ]);
    }
}
