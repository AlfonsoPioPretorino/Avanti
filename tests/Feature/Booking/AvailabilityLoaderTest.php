<?php

declare(strict_types=1);

use App\Domain\Booking\AvailabilityLoader;
use App\Domain\Booking\Interval;
use App\Enums\AppointmentStatus;
use App\Models\Appointment;
use App\Models\Closure;
use App\Models\OpeningHour;
use App\Models\Service;
use App\Models\Shop;
use App\Models\ShopMember;
use App\Models\TimeOff;
use App\Models\WorkingHour;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Tests\Support\BookingWorld as W;

beforeEach(function () {
    $this->w = W::create();
    $this->loader = new AvailabilityLoader;
});

afterEach(fn () => CarbonImmutable::setTestNow());

/**
 * @return array{0: mixed, 1: int}
 */
function countingQueries(callable $callback): array
{
    DB::flushQueryLog();
    DB::enableQueryLog();
    $result = $callback();
    $count = count(DB::getQueryLog());
    DB::disableQueryLog();

    return [$result, $count];
}

it('loads everything for a service and a 14-day range in at most 5 queries', function () {
    $w = $this->w;
    WorkingHour::factory()->forMember($w->anna)->on(1, '10:00:00', '14:00:00')->create();
    WorkingHour::factory()->forMember($w->anna)->on(2, '10:00:00', '14:00:00')->create();
    Closure::factory()->for($w->shop)->between('2027-01-13', '2027-01-14')->create();
    TimeOff::factory()->forMember($w->bruno)->create(['starts_at' => W::at('12:00'), 'ends_at' => W::at('13:00')]);
    Appointment::factory()->forMember($w->anna)->forService($w->service)->forCustomer($w->customer)->at(W::at('10:00'), 30, 0, 10)->create();
    Appointment::factory()->forMember($w->bruno)->forService($w->service)->forCustomer($w->customer)->at(W::at('11:00'))->create();

    [$data, $queries] = countingQueries(fn () => $this->loader->forService($w->shop, $w->service, null, '2027-01-04', '2027-01-17'));

    expect($queries)->toBeLessThanOrEqual(5)
        ->and(array_map(fn ($s) => $s->memberId, $data->staff))->toBe([$w->anna->id, $w->bruno->id])
        ->and($data->shop->openingHours->forDay(1))->toHaveCount(1)
        ->and($data->shop->openingHours->isOpenOn(7))->toBeFalse()
        ->and($data->shop->closures)->toBe([['2027-01-13', '2027-01-14']])
        ->and($data->member($w->anna->id)->workingHours->isOpenOn(1))->toBeTrue()
        ->and($data->member($w->anna->id)->workingHours->isOpenOn(3))->toBeFalse()
        ->and($data->member($w->bruno->id)->workingHours->isEmpty())->toBeTrue()
        ->and((string) $data->member($w->bruno->id)->timeOff)->toBe('[2027-01-11 11:00:00, 2027-01-11 12:00:00)')
        ->and((string) $data->member($w->anna->id)->busy)->toBe('[2027-01-11 09:00:00, 2027-01-11 09:40:00)')
        ->and($data->member($w->anna->id)->appointments[0]->startsAt->format('H:i'))->toBe('09:00');
});

it('loads a single member in at most 4 queries', function () {
    $w = $this->w;
    $blocked = new Interval(W::at('10:00'), W::at('10:30'));

    [$data, $queries] = countingQueries(fn () => $this->loader->forMember($w->shop, $w->anna, $blocked));

    expect($queries)->toBeLessThanOrEqual(4)->and($data->staff)->toHaveCount(1);
});

it('only offers active, bookable members assigned to the service online', function () {
    $w = $this->w;
    $inactive = ShopMember::factory()->for($w->shop)->inactive()->create();
    $notBookable = ShopMember::factory()->for($w->shop)->create(['is_bookable' => false]);
    ShopMember::factory()->for($w->shop)->create(); // not assigned
    $w->assign($inactive);
    $w->assign($notBookable);

    $data = $this->loader->forService($w->shop, $w->service, null, W::DAY, W::DAY);

    expect(array_map(fn ($s) => $s->memberId, $data->staff))->toBe([$w->anna->id, $w->bruno->id])
        ->and($this->loader->forService($w->shop, $w->service, $notBookable, W::DAY, W::DAY)->staff)->toBe([]);
});

it('has nobody for a service without assigned staff', function () {
    $other = Service::factory()->for($this->w->shop)->create();

    expect($this->loader->forService($this->w->shop, $other, null, W::DAY, W::DAY)->staff)->toBe([]);
});

it('ignores inactive appointments, other shops and rows outside the range', function () {
    $w = $this->w;
    Appointment::factory()->forMember($w->anna)->forCustomer($w->customer)->forService($w->service)->at(W::at('10:00'))->status(AppointmentStatus::CancelledByShop)->create();
    Appointment::factory()->forMember($w->anna)->forCustomer($w->customer)->forService($w->service)->at(W::at('2027-01-12 10:00'))->create();
    $ignored = Appointment::factory()->forMember($w->anna)->forCustomer($w->customer)->forService($w->service)->at(W::at('15:00'))->create();

    $otherShop = Shop::factory()->create();
    OpeningHour::factory()->for($otherShop)->on(1, '06:00:00', '08:00:00')->create();
    Closure::factory()->for($otherShop)->between(W::DAY, W::DAY)->create();

    $data = $this->loader->forService($w->shop, $w->service, null, W::DAY, W::DAY);
    expect($data->member($w->anna->id)->appointments)->toHaveCount(1)
        ->and($data->shop->closures)->toBe([])
        ->and($data->shop->openingHours->forDay(1)[0]->start())->toBe('09:00');

    $blocked = new Interval(W::at('15:00'), W::at('15:30'));
    expect($this->loader->forMember($w->shop, $w->anna, $blocked, $ignored->id)->member($w->anna->id)->appointments)->toBe([]);
});
