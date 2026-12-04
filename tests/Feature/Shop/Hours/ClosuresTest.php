<?php

declare(strict_types=1);

use App\Actions\Hours\AcceptHolidays;
use App\Actions\Hours\CreateClosure;
use App\Domain\Hours\HolidaySuggestions;
use App\Enums\ClosureSource;
use App\Livewire\Shop\Hours\Closures;
use App\Models\Closure;
use App\Models\Shop;
use App\Models\ShopMember;
use Carbon\CarbonImmutable;
use Livewire\Livewire;

beforeEach(function () {
    CarbonImmutable::setTestNow('2026-12-03 10:00:00');

    $this->shop = Shop::factory()->active()->create();
    $this->owner = ShopMember::factory()->for($this->shop)->owner()->create()->user;
    $this->staff = ShopMember::factory()->for($this->shop)->staff()->create()->user;
});

afterEach(fn () => CarbonImmutable::setTestNow());

function closuresOf(Shop $shop): array
{
    return $shop->closures()->orderBy('starts_on')->get()
        ->map(fn (Closure $c): array => [$c->starts_on->toDateString(), $c->ends_on->toDateString(), $c->reason, $c->source])
        ->all();
}

it('lists upcoming closures in dd/MM/yyyy and hides past ones', function () {
    Closure::factory()->for($this->shop)->between('2026-12-20', '2027-01-06')->create(['reason' => 'Ferie invernali']);
    Closure::factory()->for($this->shop)->between('2026-12-03', '2026-12-03')->create(['reason' => 'Oggi chiuso']);
    Closure::factory()->for($this->shop)->between('2026-11-01', '2026-11-02')->create(['reason' => 'Passata']);

    $this->actingAs($this->owner)->get(route('shop.closures.index', $this->shop))
        ->assertOk()
        ->assertSeeInOrder(['03/12/2026', 'Oggi chiuso', 'dal 20/12/2026 al 06/01/2027', 'Ferie invernali'])
        ->assertDontSee('Passata')
        ->assertSee(__('hours.holidays.title'));
});

it('adds a closure (single day when the end is empty) and a date range', function () {
    Livewire::actingAs($this->owner)->test(Closures::class, ['shop' => $this->shop])
        ->set('startsOn', '2027-02-10')
        ->set('reason', '  Inventario ')
        ->call('add')
        ->assertHasNoErrors()
        ->assertSet('startsOn', '')
        ->set('startsOn', '2027-08-01')
        ->set('endsOn', '2027-08-21')
        ->call('add')
        ->assertHasNoErrors();

    expect(closuresOf($this->shop))->toBe([
        ['2027-02-10', '2027-02-10', 'Inventario', ClosureSource::Manual],
        ['2027-08-01', '2027-08-21', null, ClosureSource::Manual],
    ]);
});

it('adds a closure limited to a time range and lists it with the hours', function () {
    Livewire::actingAs($this->owner)->test(Closures::class, ['shop' => $this->shop])
        ->set('startsOn', '2027-02-10')
        ->set('endsOn', '2027-02-12')
        ->set('partial', true)
        ->set('fromTime', '14:00')
        ->set('toTime', '16:30')
        ->set('reason', 'Riunione')
        ->call('add')
        ->assertHasNoErrors()
        ->assertSet('partial', false)
        ->assertSee(__('hours.closures.time_range', ['range' => '14:00–16:30']));

    $closure = $this->shop->closures()->sole();
    expect($closure->from_time)->toBe('14:00:00')
        ->and($closure->to_time)->toBe('16:30:00')
        ->and($closure->isPartial())->toBeTrue()
        ->and($closure->timeLabel())->toBe('14:00–16:30');
});

it('validates the time range of a closure', function () {
    Livewire::actingAs($this->owner)->test(Closures::class, ['shop' => $this->shop])
        ->set('startsOn', '2027-02-10')
        ->set('partial', true)
        ->set('fromTime', '16:00')
        ->set('toTime', '14:00')
        ->call('add')
        ->assertHasErrors(['toTime' => 'after'])
        ->set('toTime', '25:00')
        ->call('add')
        ->assertHasErrors(['toTime' => 'regex']);

    expect($this->shop->closures()->count())->toBe(0)
        ->and(fn () => app(CreateClosure::class)->handle($this->shop, '2027-02-10', '2027-02-10', fromTime: '14:00'))->toThrow(InvalidArgumentException::class)
        ->and(fn () => app(CreateClosure::class)->handle($this->shop, '2027-02-10', '2027-02-10', fromTime: '14:00', toTime: '14:00'))->toThrow(InvalidArgumentException::class);
});

it('validates closure dates', function () {
    Livewire::actingAs($this->owner)->test(Closures::class, ['shop' => $this->shop])
        ->set('startsOn', '2027-08-10')
        ->set('endsOn', '2027-08-01')
        ->call('add')
        ->assertHasErrors(['endsOn' => 'after_or_equal'])
        ->set('startsOn', '10/08/2027')
        ->call('add')
        ->assertHasErrors(['startsOn' => 'date_format']);

    expect($this->shop->closures()->count())->toBe(0)
        ->and(fn () => app(CreateClosure::class)->handle($this->shop, '2027-08-10', '2027-08-01'))->toThrow(InvalidArgumentException::class);
});

it('deletes a closure of the shop', function () {
    $closure = Closure::factory()->for($this->shop)->create();

    Livewire::actingAs($this->owner)->test(Closures::class, ['shop' => $this->shop])
        ->call('delete', $closure->id)
        ->assertOk();

    expect(Closure::query()->whereKey($closure->id)->exists())->toBeFalse();
});

it('never deletes another shop closure (404)', function () {
    $foreign = Closure::factory()->for(Shop::factory()->active())->create();

    Livewire::actingAs($this->owner)->test(Closures::class, ['shop' => $this->shop])
        ->call('delete', $foreign->id)
        ->assertNotFound();

    expect(Closure::query()->whereKey($foreign->id)->exists())->toBeTrue();
});

it('lets staff see closures but not change them', function () {
    $closure = Closure::factory()->for($this->shop)->create(['reason' => 'Ferie']);

    $this->actingAs($this->staff)->get(route('shop.closures.index', $this->shop))
        ->assertOk()
        ->assertSee('Ferie')
        ->assertDontSee(__('hours.closures.add'))
        ->assertDontSee(__('hours.holidays.title'));

    // A fresh component per call: after a 403 the test component has no usable snapshot.
    $component = fn () => Livewire::actingAs($this->staff)->test(Closures::class, ['shop' => $this->shop]);
    $component()->set('startsOn', '2027-02-10')->call('add')->assertForbidden();
    $component()->call('delete', $closure->id)->assertForbidden();
    $component()->call('acceptHoliday', '2026-12-25:natale')->assertForbidden();
    $component()->call('acceptAllHolidays')->assertForbidden();

    expect($this->shop->closures()->count())->toBe(1);
});

it('suggests the remaining holidays of this year and all of next year', function () {
    $suggestions = HolidaySuggestions::forShop($this->shop);

    expect(array_column($suggestions, 'id'))->toBe([
        '2026-12-08:immacolata', '2026-12-25:natale', '2026-12-26:santo_stefano',
        '2027-01-01:capodanno', '2027-01-06:epifania', '2027-03-28:pasqua', '2027-03-29:pasquetta',
        '2027-04-25:liberazione', '2027-05-01:lavoro', '2027-06-02:repubblica', '2027-08-15:ferragosto',
        '2027-11-01:ognissanti', '2027-12-08:immacolata', '2027-12-25:natale', '2027-12-26:santo_stefano',
    ]);
});

it('accepts a holiday with one click, without duplicates, and stops suggesting it', function () {
    $component = Livewire::actingAs($this->owner)->test(Closures::class, ['shop' => $this->shop])
        ->assertSee('Natale')
        ->call('acceptHoliday', '2026-12-25:natale')
        ->call('acceptHoliday', '2026-12-25:natale');

    expect(closuresOf($this->shop))->toBe([['2026-12-25', '2026-12-25', 'Natale', ClosureSource::Holiday]])
        ->and(array_column(HolidaySuggestions::forShop($this->shop), 'id'))->not->toContain('2026-12-25:natale')
        ->and(array_column(HolidaySuggestions::forShop($this->shop), 'id'))->toContain('2027-12-25:natale');

    $component->call('acceptHoliday', '2026-12-24:natale')->assertStatus(422);
});

it('suggests a holiday again after its closure is deleted, and keeps manual closures apart', function () {
    $closure = app(AcceptHolidays::class)->handle($this->shop, ['2027-01-06:epifania'])[0];
    // A manual closure on a holiday date does not count as accepting the holiday.
    Closure::factory()->for($this->shop)->between('2027-01-01', '2027-01-01')->create();

    expect(array_column(HolidaySuggestions::forShop($this->shop), 'id'))
        ->not->toContain('2027-01-06:epifania')
        ->toContain('2027-01-01:capodanno');

    $closure->delete();

    expect(array_column(HolidaySuggestions::forShop($this->shop), 'id'))->toContain('2027-01-06:epifania');
});

it('accepts all suggested holidays at once', function () {
    app(AcceptHolidays::class)->handle($this->shop, ['2026-12-08:immacolata']);

    Livewire::actingAs($this->owner)->test(Closures::class, ['shop' => $this->shop])
        ->call('acceptAllHolidays')
        ->assertDispatched('toast')
        ->assertSee(__('hours.holidays.empty'));

    expect($this->shop->closures()->where('source', ClosureSource::Holiday->value)->count())->toBe(15)
        ->and(HolidaySuggestions::forShop($this->shop))->toBe([]);
});

it('ignores holidays accepted by another shop', function () {
    $other = Shop::factory()->active()->create();
    app(AcceptHolidays::class)->handle($other, ['2026-12-25:natale']);

    expect(array_column(HolidaySuggestions::forShop($this->shop), 'id'))->toContain('2026-12-25:natale');
});
