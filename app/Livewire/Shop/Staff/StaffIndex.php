<?php

declare(strict_types=1);

namespace App\Livewire\Shop\Staff;

use App\Models\Shop;
use App\Models\ShopMember;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * /gestione/{shop}/staff: every member can see the team; only owners get the management links.
 */
#[Layout('components.layouts.shop')]
class StaffIndex extends Component
{
    #[Locked]
    public Shop $shop;

    public function mount(Shop $shop): void
    {
        $this->authorize('viewAny', [ShopMember::class, $shop]);

        $this->shop = $shop;
    }

    #[Computed]
    public function canManage(): bool
    {
        return auth()->user()?->can('create', [ShopMember::class, $this->shop]) ?? false;
    }

    /**
     * @return Collection<int, ShopMember>
     */
    #[Computed]
    public function members(): Collection
    {
        return $this->shop->members()
            ->with('user:id,avatar_path')
            ->withCount('services')
            ->orderByDesc('is_active')
            ->orderBy('sort_order')
            ->orderBy('display_name')
            ->get();
    }

    public function render(): View
    {
        return view('livewire.shop.staff.index')
            ->layoutData([
                'title' => __('staff.index.title'),
                'shopName' => $this->shop->name,
            ]);
    }
}
