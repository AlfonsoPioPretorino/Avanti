<?php

declare(strict_types=1);

namespace App\Livewire\Shop;

use App\Domain\Onboarding\OnboardingChecklist;
use App\Domain\Shop\PublicUrl;
use App\Models\Shop;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * Placeholder shop home (/gestione/{shop}); the real dashboard comes with the calendar phase.
 * Owners see the onboarding checklist until the shop is published.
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
        $isOwner = Gate::allows('update', $this->shop);
        $published = $this->shop->is_published && $this->shop->isActive();

        return view('livewire.shop.dashboard', [
            'isOwner' => $isOwner,
            'published' => $published,
            'checklist' => $isOwner && ! $published ? OnboardingChecklist::for($this->shop) : null,
            'publicUrl' => PublicUrl::for($this->shop),
        ])->layoutData([
            'title' => __('shop.dashboard.title'),
            'shopName' => $this->shop->name,
        ]);
    }
}
