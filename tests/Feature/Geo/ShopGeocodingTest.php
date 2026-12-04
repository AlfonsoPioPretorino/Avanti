<?php

declare(strict_types=1);

use App\Domain\Geo\Address;
use App\Domain\Geo\Geocoder;
use App\Enums\LocationSource;
use App\Jobs\GeocodeShop;
use App\Livewire\Shop\Settings\Profile;
use App\Models\Shop;
use App\Models\ShopMember;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;

/*
| Geocoding of shop addresses (App\Domain\Geo\ShopLocation + App\Jobs\GeocodeShop). Nominatim is always
| faked: tests never hit the network (Http::preventStrayRequests in Tests\TestCase).
*/

function enableGeocoding(): void
{
    config([
        'geo.geocoder' => 'nominatim',
        'geo.nominatim.url' => 'https://nominatim.test',
        'geo.nominatim.contact' => null,
    ]);
}

function nominatimFinds(float $lat, float $lng): void
{
    Http::fake(['nominatim.test/*' => Http::response([['lat' => (string) $lat, 'lon' => (string) $lng]])]);
}

it('queues a geocoding when a shop is created or its address changes', function () {
    enableGeocoding();
    Queue::fake();

    $shop = Shop::factory()->create(['address_line' => 'Via Roma 1', 'city' => 'Milano']);
    Queue::assertPushed(GeocodeShop::class, fn (GeocodeShop $job): bool => $job->shopId === $shop->id
        && $job->fingerprint === Address::fromShop($shop)->fingerprint());

    Queue::fake();
    $shop->update(['name' => 'Nuovo nome', 'phone' => '+390212345678']);
    Queue::assertNothingPushed();

    $shop->update(['address_line' => 'Via Dante 2']);
    Queue::assertPushed(GeocodeShop::class, 1);
});

it('clears a stale pin when the address changes, but keeps coordinates given in the same save', function () {
    enableGeocoding();
    Queue::fake();
    $shop = Shop::factory()->located(45.46, 9.19)->create(['city' => 'Milano']);
    Queue::assertNothingPushed();

    $shop->update(['city' => 'Bologna', 'postal_code' => '40122']);

    expect($shop->fresh())
        ->latitude->toBeNull()
        ->longitude->toBeNull()
        ->location_source->toBeNull();
    Queue::assertPushed(GeocodeShop::class);

    Queue::fake();
    $shop->update(['city' => 'Torino', 'latitude' => 45.07, 'longitude' => 7.68]);

    expect((float) $shop->fresh()->latitude)->toBe(45.07);
    Queue::assertNothingPushed();
});

it('does not queue anything when geocoding is off or there is no address', function () {
    Queue::fake();
    Shop::factory()->create(); // phpunit.xml: GEOCODER=null
    Queue::assertNothingPushed();

    enableGeocoding();
    Shop::factory()->create(['address_line' => null, 'postal_code' => null, 'city' => null, 'province' => null]);
    Queue::assertNothingPushed();
});

it('stores the coordinates found by the geocoder', function () {
    enableGeocoding();
    nominatimFinds(45.4654219, 9.1859243);

    // Sync queue: the job runs after the save.
    $shop = Shop::factory()->create(['address_line' => 'Via Roma 1', 'postal_code' => '20121', 'city' => 'Milano']);

    expect($shop->fresh())
        ->latitude->toBe('45.4654219')
        ->longitude->toBe('9.1859243')
        ->location_source->toBe(LocationSource::Geocoded);
    Http::assertSentCount(1);
});

it('skips the job when the address changed again or the owner placed the pin meanwhile', function () {
    $shop = Shop::factory()->create(['city' => 'Milano']);
    $staleFingerprint = Address::fromShop($shop)->fingerprint();
    $shop->update(['city' => 'Bologna']);

    enableGeocoding();
    nominatimFinds(45.46, 9.19);

    (new GeocodeShop($shop->id, $staleFingerprint))->handle(app(Geocoder::class));
    expect($shop->fresh()->latitude)->toBeNull();

    $shop->forceFill(['latitude' => 44.49, 'longitude' => 11.34, 'location_source' => LocationSource::Manual])->save();
    (new GeocodeShop($shop->id, Address::fromShop($shop)->fingerprint()))->handle(app(Geocoder::class));

    expect($shop->fresh())->latitude->toBe('44.4900000')->location_source->toBe(LocationSource::Manual);
    Http::assertNothingSent();
});

it('leaves the pin empty when the address is not found', function () {
    enableGeocoding();
    Http::fake(['nominatim.test/*' => Http::response([])]);

    $shop = Shop::factory()->create(['address_line' => 'Via Inesistente 999', 'city' => 'Nessunluogo']);

    expect($shop->fresh()->latitude)->toBeNull();
});

it('never breaks saving the profile when the geocoder is down', function () {
    $shop = Shop::factory()->active()->create(['city' => 'Milano']);
    $owner = ShopMember::factory()->for($shop)->owner()->create()->user;
    enableGeocoding();
    Http::fake(['nominatim.test/*' => Http::response('down', 503)]);

    Livewire::actingAs($owner)
        ->test(Profile::class, ['shop' => $shop])
        ->set('address_line', 'Via Dante 2')
        ->set('postal_code', '20121')
        ->set('city', 'Milano')
        ->set('province', 'MI')
        ->call('save')
        ->assertHasNoErrors()
        ->assertDispatched('toast', type: 'success');

    expect($shop->fresh())->address_line->toBe('Via Dante 2')->latitude->toBeNull();
    Http::assertSent(fn (Request $request): bool => str_contains($request->url(), 'street=Via%20Dante%202') || str_contains($request->url(), 'street=Via+Dante+2'));
});
