<?php

declare(strict_types=1);

use App\Actions\Hours\SaveWorkingHours;
use App\Domain\Hours\EffectiveSchedule;
use App\Domain\Hours\WeeklySchedule;
use App\Livewire\Shop\Hours\StaffWorkingHours;
use App\Models\OpeningHour;
use App\Models\Shop;
use App\Models\ShopMember;
use App\Models\WorkingHour;
use Livewire\Livewire;

beforeEach(function () {
    $this->shop = Shop::factory()->active()->create();
    $this->ownerMember = ShopMember::factory()->for($this->shop)->owner()->create();
    $this->staffMember = ShopMember::factory()->for($this->shop)->staff()->create(['display_name' => 'Giulia']);
    $this->colleague = ShopMember::factory()->for($this->shop)->staff()->create();
    $this->owner = $this->ownerMember->user;

    OpeningHour::factory()->for($this->shop)->on(1, '09:00:00', '13:00:00')->create();
    OpeningHour::factory()->for($this->shop)->on(1, '15:00:00', '19:00:00')->create();
});

it('lets the owner open any member hours page', function () {
    $this->actingAs($this->owner)
        ->get(route('shop.staff.hours', ['shop' => $this->shop, 'member' => $this->staffMember]))
        ->assertOk()
        ->assertSee('Giulia')
        ->assertSee(__('hours.working.use_shop_hours'));
});

it('shows staff their own hours read-only and forbids other members pages', function () {
    $staff = $this->staffMember->user;

    $this->actingAs($staff)
        ->get(route('shop.staff.hours', ['shop' => $this->shop, 'member' => $this->staffMember]))
        ->assertOk()
        ->assertSee(__('hours.editor.read_only'))
        ->assertDontSee(__('hours.editor.save'));

    $this->actingAs($staff)
        ->get(route('shop.staff.hours', ['shop' => $this->shop, 'member' => $this->colleague]))
        ->assertForbidden();

    Livewire::actingAs($staff)
        ->test(StaffWorkingHours::class, ['shop' => $this->shop, 'member' => $this->staffMember])
        ->set('useShopHours', false)
        ->call('save')
        ->assertForbidden();
});

it('returns 404 for a member of another shop', function () {
    $foreign = ShopMember::factory()->for(Shop::factory()->active())->create();

    $this->actingAs($this->owner)
        ->get(route('shop.staff.hours', ['shop' => $this->shop, 'member' => $foreign]))
        ->assertNotFound();

    $this->actingAs($this->owner)
        ->get(route('shop.staff.time-off', ['shop' => $this->shop, 'member' => $foreign]))
        ->assertNotFound();

    Livewire::actingAs($this->owner)
        ->test(StaffWorkingHours::class, ['shop' => $this->shop, 'member' => $foreign])
        ->assertNotFound();
});

it('starts in "use shop hours" mode, prefilled with the opening hours', function () {
    Livewire::actingAs($this->owner)
        ->test(StaffWorkingHours::class, ['shop' => $this->shop, 'member' => $this->staffMember])
        ->assertSet('useShopHours', true)
        ->assertSet('days.1', [['start' => '09:00', 'end' => '13:00'], ['start' => '15:00', 'end' => '19:00']]);
});

it('saves custom hours replacing previous rows, then goes back to the shop hours', function () {
    WorkingHour::factory()->forMember($this->staffMember)->on(3, '08:00:00', '12:00:00')->create();

    $component = Livewire::actingAs($this->owner)
        ->test(StaffWorkingHours::class, ['shop' => $this->shop, 'member' => $this->staffMember])
        ->assertSet('useShopHours', false)
        ->set('days', [1 => [['start' => '10:00', 'end' => '13:00']], 2 => [['start' => '09:00', 'end' => '12:00']]])
        ->call('save')
        ->assertHasNoErrors();

    expect(WorkingHour::query()->where('shop_member_id', $this->staffMember->id)->orderBy('day_of_week')->get(['shop_id', 'day_of_week', 'starts_at', 'ends_at'])->toArray())
        ->toBe([
            ['shop_id' => $this->shop->id, 'day_of_week' => 1, 'starts_at' => '10:00:00', 'ends_at' => '13:00:00'],
            ['shop_id' => $this->shop->id, 'day_of_week' => 2, 'starts_at' => '09:00:00', 'ends_at' => '12:00:00'],
        ]);

    $component->set('useShopHours', true)->call('save')->assertHasNoErrors();

    expect(WorkingHour::query()->where('shop_member_id', $this->staffMember->id)->exists())->toBeFalse()
        ->and(EffectiveSchedule::forMember($this->staffMember->fresh())->toArray()[1])
        ->toBe([['start' => '09:00', 'end' => '13:00'], ['start' => '15:00', 'end' => '19:00']]);
});

it('refuses an empty custom schedule (it would silently inherit the shop hours)', function () {
    Livewire::actingAs($this->owner)
        ->test(StaffWorkingHours::class, ['shop' => $this->shop, 'member' => $this->staffMember])
        ->set('useShopHours', false)
        ->set('days', [])
        ->call('save')
        ->assertHasErrors(['days']);

    expect(fn () => app(SaveWorkingHours::class)->handle($this->staffMember, WeeklySchedule::empty()))
        ->toThrow(InvalidArgumentException::class);
});

it('warns, without blocking, about hours outside the opening hours', function () {
    Livewire::actingAs($this->owner)
        ->test(StaffWorkingHours::class, ['shop' => $this->shop, 'member' => $this->staffMember])
        ->set('useShopHours', false)
        ->set('days', [1 => [['start' => '08:00', 'end' => '13:00']], 3 => [['start' => '09:00', 'end' => '12:00']]])
        ->assertSee(__('hours.working.outside_warning', ['days' => 'lun, mer']))
        ->call('save')
        ->assertHasNoErrors();

    expect(WorkingHour::query()->where('shop_member_id', $this->staffMember->id)->count())->toBe(2);
});

it('applies the inheritance rule from the database', function () {
    expect(EffectiveSchedule::inheritsShopHours($this->staffMember))->toBeTrue()
        ->and(EffectiveSchedule::forMember($this->staffMember)->equals(EffectiveSchedule::forShop($this->shop)))->toBeTrue();

    WorkingHour::factory()->forMember($this->staffMember)->on(5, '14:00:00', '18:00:00')->create();
    // A working hour of another member never leaks into this one.
    WorkingHour::factory()->forMember($this->colleague)->on(1, '09:00:00', '10:00:00')->create();

    $effective = EffectiveSchedule::forMember($this->staffMember);

    expect(EffectiveSchedule::inheritsShopHours($this->staffMember))->toBeFalse()
        ->and($effective->isOpenOn(1))->toBeFalse()
        ->and($effective->toArray()[5])->toBe([['start' => '14:00', 'end' => '18:00']]);
});
