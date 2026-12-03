<?php

declare(strict_types=1);

use App\Actions\Hours\SaveOpeningHours;
use App\Domain\Hours\EffectiveSchedule;
use App\Domain\Hours\WeeklySchedule;
use App\Livewire\Shop\Hours\OpeningHours;
use App\Models\OpeningHour;
use App\Models\Shop;
use App\Models\ShopMember;
use Livewire\Livewire;

beforeEach(function () {
    $this->shop = Shop::factory()->active()->create();
    $this->owner = ShopMember::factory()->for($this->shop)->owner()->create()->user;
    $this->staff = ShopMember::factory()->for($this->shop)->staff()->create()->user;
});

it('shows the editor to the owner', function () {
    OpeningHour::factory()->for($this->shop)->on(1, '09:00:00', '13:00:00')->create();

    $this->actingAs($this->owner)->get(route('shop.hours.index', $this->shop))
        ->assertOk()
        ->assertSee(__('hours.opening.title'))
        ->assertSee(__('hours.days.1'))
        ->assertSee(__('hours.editor.closed'))
        ->assertSee(__('hours.editor.save'));
});

it('shows the hours read-only to staff, who cannot save', function () {
    OpeningHour::factory()->for($this->shop)->on(2, '09:00:00', '13:00:00')->create();

    $this->actingAs($this->staff)->get(route('shop.hours.index', $this->shop))
        ->assertOk()
        ->assertSee('09:00–13:00')
        ->assertSee(__('hours.editor.read_only'))
        ->assertDontSee(__('hours.editor.save'));

    Livewire::actingAs($this->staff)->test(OpeningHours::class, ['shop' => $this->shop])
        ->call('save')->assertForbidden();
    Livewire::actingAs($this->staff)->test(OpeningHours::class, ['shop' => $this->shop])
        ->call('addRange', 1)->assertForbidden();
});

it('saves multiple ranges per day, replacing the previous rows', function () {
    OpeningHour::factory()->for($this->shop)->on(7, '10:00:00', '12:00:00')->create();

    Livewire::actingAs($this->owner)->test(OpeningHours::class, ['shop' => $this->shop])
        ->set('days', [
            1 => [['start' => '15:00', 'end' => '19:30'], ['start' => '09:00', 'end' => '13:00']],
            6 => [['start' => '09:00', 'end' => '12:00']],
        ])
        ->call('save')
        ->assertHasNoErrors()
        ->assertDispatched('toast');

    expect(EffectiveSchedule::forShop($this->shop)->toArray())->toBe([
        1 => [['start' => '09:00', 'end' => '13:00'], ['start' => '15:00', 'end' => '19:30']],
        2 => [], 3 => [], 4 => [], 5 => [],
        6 => [['start' => '09:00', 'end' => '12:00']],
        7 => [],
    ])->and($this->shop->openingHours()->count())->toBe(3);
});

it('shows inline errors for invalid ranges and saves nothing', function () {
    OpeningHour::factory()->for($this->shop)->on(1, '09:00:00', '18:00:00')->create();

    Livewire::actingAs($this->owner)->test(OpeningHours::class, ['shop' => $this->shop])
        ->set('days', [
            1 => [['start' => '09:00', 'end' => '13:00'], ['start' => '12:00', 'end' => '15:00']],
            2 => [['start' => '13:00', 'end' => '09:00']],
            3 => [['start' => '09:03', 'end' => '10:00']],
            4 => [['start' => '', 'end' => '10:00']],
        ])
        ->call('save')
        ->assertHasErrors([
            'days.1.1.start' => __('hours.validation.overlap'),
            'days.2.0.end' => __('hours.validation.order'),
            'days.3.0.start' => __('hours.validation.time_step'),
            'days.4.0.start',
        ])
        ->assertSee(__('hours.validation.time_format'));

    expect($this->shop->openingHours()->count())->toBe(1);
});

it('adds and removes ranges and copies Monday to the weekdays', function () {
    $component = Livewire::actingAs($this->owner)->test(OpeningHours::class, ['shop' => $this->shop])
        ->call('addRange', 1)
        ->call('addRange', 1)
        ->assertSet('days.1', [['start' => '09:00', 'end' => '13:00'], ['start' => '14:00', 'end' => '17:00']])
        ->call('removeRange', 1, 0)
        ->assertSet('days.1', [['start' => '14:00', 'end' => '17:00']])
        ->call('addRange', 6)
        ->call('copyMondayToWeekdays');

    foreach ([2, 3, 4, 5] as $day) {
        $component->assertSet("days.{$day}", [['start' => '14:00', 'end' => '17:00']]);
    }
    $component->assertSet('days.6', [['start' => '09:00', 'end' => '13:00']])->assertSet('days.7', []);
});

it('closes the shop on every day when saving an empty week', function () {
    OpeningHour::factory()->for($this->shop)->on(1, '09:00:00', '18:00:00')->create();

    app(SaveOpeningHours::class)->handle($this->shop, WeeklySchedule::empty());

    expect($this->shop->openingHours()->count())->toBe(0);
});
