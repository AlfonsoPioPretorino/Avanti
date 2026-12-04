<?php

declare(strict_types=1);

use App\Domain\Geo\Address;
use App\Domain\Geo\CityLocator;
use App\Domain\Geo\Coordinates;
use App\Domain\Geo\Geocoder;
use App\Domain\Geo\GeocodingFailed;
use App\Domain\Geo\NominatimGeocoder;
use App\Domain\Geo\NullGeocoder;
use App\Domain\Geo\RequestThrottle;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

/** Throttle that never waits (or always refuses). */
function nominatimThrottle(bool $allow = true): RequestThrottle
{
    return new class($allow) extends RequestThrottle
    {
        public int $calls = 0;

        public function __construct(private readonly bool $allow) {}

        public function acquire(string $key, int $perSecond = 1, int $maxWaitMs = 1500): bool
        {
            $this->calls++;

            return $this->allow;
        }
    };
}

function nominatim(?RequestThrottle $throttle = null, ?string $contact = null): NominatimGeocoder
{
    config([
        'geo.nominatim.url' => 'https://nominatim.test',
        'geo.nominatim.user_agent' => 'Avanti/1.0',
        'geo.nominatim.contact' => $contact,
    ]);

    return NominatimGeocoder::fromConfig($throttle ?? nominatimThrottle());
}

$milano = fn (): Address => new Address('Via Roma 1', '20121', 'Milano', 'MI');

it('geocodes a structured Italian address with a generic User-Agent', function () use ($milano) {
    Http::fake(['nominatim.test/*' => Http::response([['lat' => '45.4654219', 'lon' => '9.1859243', 'display_name' => 'Milano']])]);

    $found = nominatim()->geocode($milano());

    expect($found)->toEqual(new Coordinates(45.4654219, 9.1859243));

    Http::assertSentCount(1);
    Http::assertSent(function (Request $request): bool {
        parse_str((string) parse_url($request->url(), PHP_URL_QUERY), $query);

        return str_starts_with($request->url(), 'https://nominatim.test/search?')
            && $request->header('User-Agent') === ['Avanti/1.0']
            && $query['street'] === 'Via Roma 1'
            && $query['postalcode'] === '20121'
            && $query['city'] === 'Milano'
            && $query['countrycodes'] === 'it'
            && $query['format'] === 'jsonv2'
            && $query['limit'] === '1';
    });
});

it('appends the configured contact to the User-Agent', function () use ($milano) {
    Http::fake(['nominatim.test/*' => Http::response([['lat' => '45', 'lon' => '9']])]);

    nominatim(contact: 'https://avanti.example')->geocode($milano());

    Http::assertSent(fn (Request $request): bool => $request->header('User-Agent') === ['Avanti/1.0 (+https://avanti.example)']);
});

it('falls back to the town when the street is not found', function () use ($milano) {
    Http::fake(['nominatim.test/*' => Http::sequence()
        ->push([])
        ->push([['lat' => '45.4642', 'lon' => '9.19']])]);

    $throttle = nominatimThrottle();
    $found = nominatim($throttle)->geocode($milano());

    expect($found)->toEqual(new Coordinates(45.4642, 9.19))
        ->and($throttle->calls)->toBe(2); // every request goes through the 1 req/s gate

    Http::assertSentCount(2);
    Http::assertSent(fn (Request $request): bool => ! str_contains($request->url(), 'street=') && str_contains($request->url(), 'city=Milano'));
});

it('returns null when nothing is found or the answer is malformed', function (mixed $body) use ($milano) {
    Http::fake(['nominatim.test/*' => Http::response($body)]);

    expect(nominatim()->geocode($milano()))->toBeNull();
})->with([
    'empty' => [[]],
    'no coordinates' => [[['display_name' => 'Milano']]],
    'out of range' => [[['lat' => '123', 'lon' => '9']]],
    'not a list' => [['error' => 'nope']],
]);

it('does not call the service without a city or postal code', function () {
    Http::fake();

    expect(nominatim()->geocode(new Address('Via Roma 1')))->toBeNull();

    Http::assertNothingSent();
});

it('reports temporary failures as GeocodingFailed', function (Closure $fake) use ($milano) {
    Http::fake(['nominatim.test/*' => $fake]);

    nominatim()->geocode($milano());
})->with([
    'server error' => [fn () => Http::response('down', 503)],
    'rate limited by Nominatim' => [fn () => Http::response('slow down', 429)],
    'connection' => [fn () => throw new ConnectionException('timeout')],
])->throws(GeocodingFailed::class);

it('does not exceed the local rate limit', function () use ($milano) {
    Http::fake();

    expect(fn () => nominatim(nominatimThrottle(allow: false))->geocode($milano()))->toThrow(GeocodingFailed::class);

    Http::assertNothingSent();
});

it('lets the real throttle through once per second', function () {
    Cache::flush();
    $throttle = new RequestThrottle;

    expect($throttle->acquire('geo:test', 1, 0))->toBeTrue()
        ->and($throttle->acquire('geo:test', 1, 0))->toBeFalse();
});

it('binds the geocoder from the configuration', function () {
    config(['geo.geocoder' => 'nominatim']);
    expect(app(Geocoder::class))->toBeInstanceOf(NominatimGeocoder::class);

    config(['geo.geocoder' => 'null']);
    expect(app(Geocoder::class))->toBeInstanceOf(NullGeocoder::class)
        ->and(app(Geocoder::class)->geocode(new Address(city: 'Milano')))->toBeNull();
});

it('caches city lookups, found or not, but not failures', function () {
    Cache::flush();
    $geocoder = new class implements Geocoder
    {
        public int $calls = 0;

        public bool $fail = false;

        public function geocode(Address $address): ?Coordinates
        {
            $this->calls++;

            if ($this->fail) {
                throw new GeocodingFailed('down');
            }

            return $address->city === 'Milano' ? new Coordinates(45.4642, 9.19) : null;
        }
    };
    $locator = new CityLocator($geocoder);

    expect($locator->locate('Milano'))->toEqual(new Coordinates(45.4642, 9.19))
        ->and($locator->locate('  milano '))->toEqual(new Coordinates(45.4642, 9.19))
        ->and($locator->locate('Atlantide'))->toBeNull()
        ->and($locator->locate('Atlantide'))->toBeNull()
        ->and($geocoder->calls)->toBe(2);

    $geocoder->fail = true;
    expect($locator->locate('Bologna'))->toBeNull()
        ->and($locator->locate('Bologna'))->toBeNull()
        ->and($geocoder->calls)->toBe(4)
        ->and($locator->locate('x'))->toBeNull()
        ->and($geocoder->calls)->toBe(4);
});
