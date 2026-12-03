<?php

declare(strict_types=1);

namespace App\Livewire\Shop\Hours;

use App\Actions\Hours\AcceptHolidays;
use App\Actions\Hours\CreateClosure;
use App\Actions\Hours\DeleteClosure;
use App\Domain\Hours\HolidaySuggestions;
use App\Models\Closure;
use App\Models\Shop;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Gate;
use InvalidArgumentException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * Closures and Italian holiday suggestions (/gestione/{shop}/chiusure). Owners manage; other members
 * see the upcoming closures only. Closure ids from the client are always looked up within this shop.
 */
#[Layout('components.layouts.shop')]
class Closures extends Component
{
    #[Locked]
    public Shop $shop;

    public string $startsOn = '';

    public string $endsOn = '';

    public string $reason = '';

    public function mount(Shop $shop): void
    {
        $this->authorize('viewAny', [Closure::class, $shop]);

        $this->shop = $shop;
    }

    public function add(CreateClosure $action): void
    {
        $this->authorize('create', [Closure::class, $this->shop]);

        if ($this->endsOn === '') {
            $this->endsOn = $this->startsOn;
        }

        $this->validate([
            'startsOn' => ['required', 'date_format:Y-m-d'],
            'endsOn' => ['required', 'date_format:Y-m-d', 'after_or_equal:startsOn'],
            'reason' => ['nullable', 'string', 'max:255'],
        ], [], [
            'startsOn' => __('hours.closures.fields.starts_on'),
            'endsOn' => __('hours.closures.fields.ends_on'),
            'reason' => __('hours.closures.fields.reason'),
        ]);

        $action->handle($this->shop, $this->startsOn, $this->endsOn, $this->reason);

        $this->reset('startsOn', 'endsOn', 'reason');
        $this->dispatch('toast', type: 'success', message: __('hours.closures.added'));
    }

    public function delete(int $closureId, DeleteClosure $action): void
    {
        // Looked up through this shop: another shop's id is a 404, whatever the global scope does.
        $closure = $this->shop->closures()->findOrFail($closureId);

        $this->authorize('delete', $closure);

        $action->handle($closure);
        $this->dispatch('toast', type: 'success', message: __('hours.closures.deleted'));
    }

    public function acceptHoliday(string $id, AcceptHolidays $action): void
    {
        $this->authorize('create', [Closure::class, $this->shop]);

        try {
            $action->handle($this->shop, [$id]);
        } catch (InvalidArgumentException) {
            abort(422);
        }

        $this->dispatch('toast', type: 'success', message: __('hours.holidays.accepted'));
    }

    public function acceptAllHolidays(AcceptHolidays $action): void
    {
        $this->authorize('create', [Closure::class, $this->shop]);

        $ids = array_column(HolidaySuggestions::forShop($this->shop), 'id');

        if ($ids !== []) {
            $action->handle($this->shop, $ids);
        }

        $this->dispatch('toast', type: 'success', message: __('hours.holidays.accepted_all', ['count' => count($ids)]));
    }

    public function render(): View
    {
        $canEdit = Gate::allows('create', [Closure::class, $this->shop]);
        $today = CarbonImmutable::now($this->shop->timezone)->toDateString();

        return view('livewire.shop.hours.closures', [
            'canEdit' => $canEdit,
            'closures' => $this->shop->closures()
                ->whereDate('ends_on', '>=', $today)
                ->orderBy('starts_on')
                ->orderBy('id')
                ->get(),
            'suggestions' => $canEdit ? HolidaySuggestions::forShop($this->shop) : [],
        ])->layoutData([
            'title' => __('hours.closures.title'),
            'shopName' => $this->shop->name,
        ]);
    }
}
