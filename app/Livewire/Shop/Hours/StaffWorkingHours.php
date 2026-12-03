<?php

declare(strict_types=1);

namespace App\Livewire\Shop\Hours;

use App\Actions\Hours\SaveWorkingHours;
use App\Domain\Hours\EffectiveSchedule;
use App\Domain\Hours\WeeklySchedule;
use App\Livewire\Shop\Hours\Concerns\EditsWeeklySchedule;
use App\Models\Shop;
use App\Models\ShopMember;
use App\Models\WorkingHour;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * Working hours of one member (/gestione/{shop}/staff/{member}/orari). Owners edit anyone's; a
 * staff member sees only their own, read-only. "Usa gli orari del negozio" = no rows (inheritance,
 * see App\Domain\Hours\EffectiveSchedule). Hours outside the opening hours only raise a warning.
 */
#[Layout('components.layouts.shop')]
class StaffWorkingHours extends Component
{
    use EditsWeeklySchedule;

    #[Locked]
    public Shop $shop;

    #[Locked]
    public ShopMember $member;

    public bool $useShopHours = true;

    public function mount(Shop $shop, ShopMember $member): void
    {
        // The route uses scoped bindings ($shop->members()); this is a second line of defence.
        abort_unless($member->shop_id === $shop->id, 404);

        $this->authorize('view', [WorkingHour::class, $member]);

        $this->shop = $shop;
        $this->member = $member;
        $this->loadFromDatabase();
    }

    public function save(SaveWorkingHours $action): void
    {
        $this->authorizeScheduleEdit();

        if ($this->useShopHours) {
            $action->handle($this->member, null);
        } else {
            $schedule = $this->validatedSchedule();

            if ($schedule->isEmpty()) {
                throw ValidationException::withMessages(['days' => __('hours.working.validation.empty')]);
            }

            $action->handle($this->member, $schedule);
        }

        $this->loadFromDatabase();
        $this->dispatch('toast', type: 'success', message: __('hours.working.saved'));
    }

    protected function authorizeScheduleEdit(): void
    {
        abort_unless($this->member->shop_id === $this->shop->id, 404);

        $this->authorize('manage', [WorkingHour::class, $this->member]);
    }

    private function loadFromDatabase(): void
    {
        $this->useShopHours = EffectiveSchedule::inheritsShopHours($this->member);
        // When inheriting, prefill the editor with the shop hours: a good starting point to customise.
        $this->fillDays(EffectiveSchedule::forMember($this->member, $this->shop));
        $this->resetErrorBag();
    }

    public function render(): View
    {
        $openingHours = EffectiveSchedule::forShop($this->shop);

        return view('livewire.shop.hours.staff-working-hours', [
            'canEdit' => Gate::allows('manage', [WorkingHour::class, $this->member]),
            'openingHours' => $openingHours,
            'daysOutside' => $this->useShopHours ? [] : $this->daysOutsideOpeningHours($openingHours),
        ])->layoutData([
            'title' => __('hours.working.title', ['name' => $this->member->display_name]),
            'shopName' => $this->shop->name,
        ]);
    }

    /**
     * Days of the form (even unsaved) with ranges outside the opening hours; [] while the form is invalid.
     *
     * @return list<int>
     */
    private function daysOutsideOpeningHours(WeeklySchedule $openingHours): array
    {
        try {
            return $this->validatedSchedule()->daysOutside($openingHours);
        } catch (ValidationException) {
            return [];
        }
    }
}
