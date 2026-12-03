<?php

declare(strict_types=1);

namespace App\Livewire\Account;

use App\Actions\Favourite\ToggleFavourite;
use App\Domain\Media\ImageProcessor;
use App\Models\Shop;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Livewire\Component;

/**
 * /account/preferiti: the user's favourite shops. Bookable (publicly visible) shops are shown as cards;
 * shops that went offline are listed separately and can only be removed.
 */
class Favourites extends Component
{
    /**
     * Removes a shop from the current user's favourites. The shop is looked up among the user's own
     * favourites only, so a forged ULID can neither touch other users' data nor add a favourite.
     */
    public function remove(string $shop, ToggleFavourite $toggle): void
    {
        $user = $this->user();
        $favourite = $user->favouriteShops()->withTrashed()->where('shops.ulid', $shop)->first();

        if (! $favourite instanceof Shop) {
            return;
        }

        $toggle->handle($user, $favourite);
        $this->dispatch('toast', type: 'success', message: __('account.favourites.removed', ['name' => $favourite->name]));
    }

    public function render(): View
    {
        $shops = $this->user()->favouriteShops()->withTrashed()->with('category:id,name')->get();
        $visibleIds = Shop::query()->publiclyVisible()->whereIn('id', $shops->modelKeys())->pluck('id')->all();
        [$available, $unavailable] = $shops->partition(fn (Shop $shop): bool => in_array($shop->id, $visibleIds, true));
        $images = app(ImageProcessor::class);

        return view('livewire.account.favourites', [
            'available' => $available->values(),
            'unavailable' => $unavailable->values(),
            'logos' => $available->mapWithKeys(fn (Shop $shop): array => [$shop->id => $images->url($shop->logo_path)])->all(),
        ])->layoutData(['title' => __('account.favourites.title')]);
    }

    private function user(): User
    {
        $user = auth()->user();
        abort_unless($user instanceof User, 403);

        return $user;
    }
}
