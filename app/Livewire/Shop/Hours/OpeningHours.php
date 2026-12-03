<?php

declare(strict_types=1);

namespace App\Livewire\Shop\Hours;

use App\Actions\Hours\SaveOpeningHours;
use App\Domain\Hours\EffectiveSchedule;
use App\Livewire\Shop\Hours\Concerns\EditsWeeklySchedule;
use App\Models\OpeningHour;
use App\Models\Shop;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * Weekly opening hours editor (/gestione/{shop}/orari). Owners edit; other members see it read-only.
 */
#[Layout('components.layouts.shop')]
class OpeningHours extends Component
{
    use EditsWeeklySchedule;

    #[Locked]
    public Shop $shop;

    public function mount(Shop $shop): void
    {
        $this->authorize('viewAny', [OpeningHour::class, $shop]);

        $this->shop = $shop;
        $this->fillDays(EffectiveSchedule::forShop($shop));
    }

    public function save(SaveOpeningHours $action): void
    {
        $this->authorizeScheduleEdit();

        $action->handle($this->shop, $this->validatedSchedule());

        $this->fillDays(EffectiveSchedule::forShop($this->shop));
        $this->dispatch('toast', type: 'success', message: __('hours.opening.saved'));
    }

    protected function authorizeScheduleEdit(): void
    {
        $this->authorize('update', [OpeningHour::class, $this->shop]);
    }

    public function render(): View
    {
        return view('livewire.shop.hours.opening-hours', [
            'canEdit' => Gate::allows('update', [OpeningHour::class, $this->shop]),
        ])->layoutData([
            'title' => __('hours.opening.title'),
            'shopName' => $this->shop->name,
        ]);
    }
}
