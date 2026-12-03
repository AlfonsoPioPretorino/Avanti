<?php

declare(strict_types=1);

namespace App\Livewire\Public;

use App\Actions\Favourite\ToggleFavourite;
use App\Domain\Shop\PublicUrl;
use App\Models\Shop;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * Heart toggle on the public shop page. Guests are sent to the login page and come back to the shop
 * page afterwards; authenticated users toggle through App\Actions\Favourite\ToggleFavourite (which
 * refuses to add shops that are not publicly visible).
 */
class FavouriteButton extends Component
{
    #[Locked]
    public int $shopId;

    #[Locked]
    public string $shopName = '';

    public bool $isFavourite = false;

    public function mount(Shop $shop): void
    {
        $this->shopId = $shop->id;
        $this->shopName = $shop->name;

        $user = auth()->user();
        $this->isFavourite = $user instanceof User && $user->hasFavourite($shop);
    }

    public function toggle(ToggleFavourite $action): void
    {
        $shop = Shop::query()->withTrashed()->find($this->shopId);
        $user = auth()->user();

        if (! $user instanceof User) {
            if ($shop !== null) {
                session()->put('url.intended', PublicUrl::for($shop));
            }

            $this->redirectRoute('login');

            return;
        }

        if ($shop === null) {
            $this->isFavourite = false;

            return;
        }

        $wasFavourite = $user->hasFavourite($shop);
        $this->isFavourite = $action->handle($user, $shop);

        if (! $wasFavourite && ! $this->isFavourite) {
            // Not publicly visible any more: nothing was added.
            $this->dispatch('toast', type: 'error', message: __('public.favourite.unavailable'));

            return;
        }

        $this->dispatch('toast', type: 'success', message: $this->isFavourite
            ? __('public.favourite.added', ['shop' => $this->shopName])
            : __('public.favourite.removed', ['shop' => $this->shopName]));
    }

    public function render(): View
    {
        return view('livewire.public.favourite-button');
    }
}
