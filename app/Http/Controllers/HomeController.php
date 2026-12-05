<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Domain\Media\ImageProcessor;
use App\Models\Category;
use App\Models\Shop;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

/**
 * `/` (route `home`): search box, the logged-in user's favourite shops, category tiles, how it works,
 * CTA for businesses.
 */
final class HomeController extends Controller
{
    /** Favourites shown on the home page; the rest are one link away (/account/preferiti). */
    public const int FAVOURITES_LIMIT = 6;

    public function __invoke(Request $request, ImageProcessor $images): View
    {
        $user = $request->user();
        $favourites = $user instanceof User ? $this->favourites($user) : collect();

        return view('home', [
            'categories' => Category::query()->ordered()->get(['id', 'name', 'slug', 'is_health']),
            // One extra row tells whether "Vedi tutti" is needed without a count query.
            'favourites' => $favourites->take(self::FAVOURITES_LIMIT),
            'moreFavourites' => $favourites->count() > self::FAVOURITES_LIMIT,
            'favouriteLogos' => $favourites->mapWithKeys(fn (Shop $shop): array => [$shop->id => $images->url($shop->logo_path)])->all(),
        ]);
    }

    /**
     * The user's favourites that can still be booked (publicly visible), most recently saved first.
     * Shops that went offline are only listed on /account/preferiti.
     *
     * @return Collection<int, Shop>
     */
    private function favourites(User $user): Collection
    {
        return $user->favouriteShops()
            ->publiclyVisible()
            ->with('category:id,name')
            ->limit(self::FAVOURITES_LIMIT + 1)
            ->get();
    }
}
