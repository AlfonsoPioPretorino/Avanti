<?php

declare(strict_types=1);

namespace App\Livewire\Shop;

use App\Models\Shop;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * Placeholder shop home (/gestione/{shop}); the real dashboard comes with the calendar phase.
 */
#[Layout('components.layouts.shop')]
class Dashboard extends Component
{
    #[Locked]
    public Shop $shop;

    public function mount(Shop $shop): void
    {
        $this->authorize('view', $shop);

        $this->shop = $shop;
    }

    public function render(): View
    {
        return view('livewire.shop.dashboard')
            ->layoutData([
                'title' => __('shop.dashboard.title'),
                'shopName' => $this->shop->name,
            ]);
    }
}
