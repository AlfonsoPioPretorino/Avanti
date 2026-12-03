<?php

declare(strict_types=1);

use App\Domain\CustomerBooking\SlotOption;
use App\Livewire\Booking\BookingWizard;
use App\Models\Service;
use Carbon\CarbonImmutable;
use Livewire\Livewire;
use Tests\Support\BookingWorld;

beforeEach(function () {
    $this->world = BookingWorld::create();
    $this->world->shop->forceFill(['is_published' => true])->save();
    $this->shop = $this->world->shop;
    $this->service = $this->world->service;
});

afterEach(fn () => CarbonImmutable::setTestNow());

describe('step change hook (focus + announcement)', function () {
    it('does not fire on the first render', function () {
        Livewire::test(BookingWizard::class, ['shop' => $this->shop])
            ->assertNotDispatched('booking-step-changed');
    });

    it('fires with the new step and an Italian announcement when the step changes', function () {
        Livewire::test(BookingWizard::class, ['shop' => $this->shop])
            ->call('chooseService', $this->service->id)
            ->assertSet('step', 'staff')
            ->assertDispatched('booking-step-changed', fn (string $name, array $params) => $params['step'] === 'staff'
                && $params['announcement'] === __('booking_flow.steps.announce', ['n' => 2, 'total' => 4, 'step' => __('booking_flow.steps.staff')]))
            ->call('chooseMember', 'anyone')
            ->assertDispatched('booking-step-changed', fn (string $name, array $params) => $params['step'] === 'slot')
            ->call('goTo', 'service')
            ->assertDispatched('booking-step-changed', fn (string $name, array $params) => $params['step'] === 'service');
    });

    it('does not fire when the step stays the same', function () {
        Livewire::test(BookingWizard::class, ['shop' => $this->shop])
            ->call('chooseService', $this->service->id)
            ->call('chooseMember', 'anyone')
            ->call('selectDay', BookingWorld::DAY)
            ->assertSet('step', 'slot')
            ->assertNotDispatched('booking-step-changed');
    });

    it('renders a focusable step heading and the live region', function () {
        Livewire::test(BookingWizard::class, ['shop' => $this->shop])
            ->assertSeeHtml('id="step-title" tabindex="-1"')
            ->assertSeeHtml('aria-live="polite"')
            ->assertSeeHtml('x-on:booking-step-changed.window');
    });
});

it('links the note error to the textarea', function () {
    Livewire::actingAs($this->world->user)->test(BookingWizard::class, ['shop' => $this->shop])
        ->call('chooseService', $this->service->id)
        ->call('chooseMember', 'anyone')
        ->call('selectDay', BookingWorld::DAY)
        ->call('chooseSlot', SlotOption::keyFor(BookingWorld::at('10:00')))
        ->set('note', str_repeat('a', BookingWizard::NOTE_MAX + 1))
        ->call('confirm')
        ->assertHasErrors('note')
        ->assertSeeHtml('aria-invalid="true"')
        ->assertSeeHtml('booking-note-error"')
        ->assertSeeHtml('id="booking-note-error"');
});

describe('empty states', function () {
    it('suggests another day when the chosen day has no free time', function () {
        // Sunday: closed. The suggestion is the next open day of the strip, or the next strip page.
        $html = Livewire::test(BookingWizard::class, ['shop' => $this->shop])
            ->call('chooseService', $this->service->id)
            ->call('chooseMember', 'anyone')
            ->call('selectDay', '2027-01-10')
            ->assertSee(__('booking_flow.picker.no_slots_title'))
            ->assertSeeHtml('data-empty-state')
            ->html();

        expect(str_contains($html, 'data-next-available-day="2027-01-11"') || str_contains($html, e(__('booking_flow.picker.try_next_days'))))->toBeTrue();
    });

    it('offers a way back when nobody performs the service', function () {
        // No member is assigned to this service.
        $lonely = Service::factory()->for($this->shop)->create(['name' => 'Piega', 'is_active' => true]);

        Livewire::test(BookingWizard::class, ['shop' => $this->shop])
            ->call('chooseService', $lonely->id)
            ->assertSee(__('booking_flow.staff.none_title'))
            ->assertSee(__('booking_flow.staff.none_action'));
    });

    it('shows a friendly empty state when the shop has no bookable services', function () {
        Service::query()->where('shop_id', $this->shop->id)->update(['is_active' => false]);

        Livewire::test(BookingWizard::class, ['shop' => $this->shop])
            ->assertSee(__('booking_flow.service.none_title'))
            ->assertSeeHtml('data-empty-state');
    });
});
