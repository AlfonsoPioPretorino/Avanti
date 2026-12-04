<?php

declare(strict_types=1);

namespace App\Livewire\Shop;

use App\Domain\Dashboard\ShopDashboardSummary;
use App\Domain\Inventory\LowStock;
use App\Domain\Onboarding\OnboardingChecklist;
use App\Domain\Shop\PublicUrl;
use App\Livewire\Shop\Concerns\ResolvesCurrentMembership;
use App\Models\Product;
use App\Models\Shop;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Component;

/**
 * Shop home (/gestione/{shop}): today's appointments, the next one and this week's counts, limited
 * to what the member may see (ShopDashboardSummary). Owners also see the onboarding checklist until
 * the shop is published.
 */
#[Layout('components.layouts.shop')]
class Dashboard extends Component
{
    use ResolvesCurrentMembership;

    #[Locked]
    public Shop $shop;

    public function mount(Shop $shop): void
    {
        $this->authorize('view', $shop);

        $this->shop = $shop;
    }

    /** A request answered from the banner (PendingRequestsList) changes today's list and the week counts. */
    #[On('calendar-refresh')]
    public function refresh(): void
    {
        // Re-render only.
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
            'summary' => ShopDashboardSummary::for($this->shop, $this->currentMembership()),
            // Inventory alert (empty when the shop has no inventory feature or nothing is low).
            'lowStock' => LowStock::for($this->shop),
            'linkProducts' => Gate::allows('create', [Product::class, $this->shop]),
        ])->layoutData([
            'title' => __('shop.dashboard.title'),
            'shopName' => $this->shop->name,
        ]);
    }
}
