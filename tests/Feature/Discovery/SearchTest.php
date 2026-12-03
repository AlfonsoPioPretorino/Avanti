<?php

declare(strict_types=1);

use App\Domain\Discovery\NextFreeSlot;
use App\Enums\ShopStatus;
use App\Livewire\Public\Search;
use App\Models\Category;
use App\Models\Closure;
use App\Models\OpeningHour;
use App\Models\Service;
use App\Models\Shop;
use App\Models\ShopMember;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\Support\BookingWorld;

afterEach(fn () => CarbonImmutable::setTestNow());

function discoveryShop(array $attributes = []): Shop
{
    return Shop::factory()->published()->create($attributes + ['description' => 'Un posto accogliente.']);
}

it('lists only publicly visible shops', function () {
    discoveryShop(['name' => 'Visibile']);
    Shop::factory()->create(['name' => 'Bozza']);                                     // draft
    Shop::factory()->active()->create(['name' => 'Non pubblicato']);                  // active, unpublished
    Shop::factory()->published()->create(['name' => 'Sospeso', 'status' => ShopStatus::Suspended]);
    discoveryShop(['name' => 'Eliminato'])->delete();

    $this->get(route('search'))
        ->assertOk()
        ->assertSee('Visibile')
        ->assertDontSee('Bozza')
        ->assertDontSee('Non pubblicato')
        ->assertDontSee('Sospeso')
        ->assertDontSee('Eliminato')
        ->assertSee(trans_choice('search.results_count', 1, ['count' => 1]));
});

it('matches free text on the shop name, the description and active service names', function () {
    discoveryShop(['name' => 'Barberia Rossi']);
    discoveryShop(['name' => 'Studio Verdi', 'description' => 'Specialisti del colore.']);
    $withService = discoveryShop(['name' => 'Salone Bianchi']);
    Service::factory()->for($withService)->create(['name' => 'Rasatura classica']);
    $inactive = discoveryShop(['name' => 'Salone Neri']);
    Service::factory()->for($inactive)->inactive()->create(['name' => 'Rasatura veloce']);

    $this->get(route('search', ['q' => 'rossi']))->assertSee('Barberia Rossi')->assertDontSee('Studio Verdi');
    $this->get(route('search', ['q' => 'COLORE']))->assertSee('Studio Verdi')->assertDontSee('Barberia Rossi');
    $this->get(route('search', ['q' => 'rasatura']))->assertSee('Salone Bianchi')->assertDontSee('Salone Neri');
});

it('treats LIKE wildcards in the text literally', function () {
    discoveryShop(['name' => 'Barberia Rossi']);

    $this->get(route('search', ['q' => '%']))->assertDontSee('Barberia Rossi')->assertSee(__('search.empty.title'));
});

it('filters by city ignoring case and accents', function () {
    discoveryShop(['name' => 'Bottega Forlì', 'city' => 'Forlì']);
    discoveryShop(['name' => 'Bottega Milano', 'city' => 'Milano']);

    $this->get(route('search', ['citta' => 'FORLI']))
        ->assertSee('Bottega Forlì')
        ->assertDontSee('Bottega Milano');
});

it('filters by category slug', function () {
    $barber = Category::factory()->create(['name' => 'Barbiere', 'slug' => 'barbiere']);
    $nails = Category::factory()->create(['name' => 'Unghie', 'slug' => 'unghie']);
    discoveryShop(['name' => 'Taglio & Co', 'category_id' => $barber->id]);
    discoveryShop(['name' => 'Smalto Club', 'category_id' => $nails->id]);

    $this->get(route('search', ['categoria' => 'unghie']))
        ->assertSee('Smalto Club')
        ->assertDontSee('Taglio &amp; Co', false);
});

it('updates results live and resets the filters', function () {
    discoveryShop(['name' => 'Barberia Rossi', 'city' => 'Roma']);
    discoveryShop(['name' => 'Studio Verdi', 'city' => 'Torino']);

    Livewire::test(Search::class)
        ->set('citta', 'torino')
        ->assertSee('Studio Verdi')
        ->assertDontSee('Barberia Rossi')
        ->call('clearFilters')
        ->assertSee('Barberia Rossi')
        ->assertSet('citta', '');
});

it('paginates 12 shops per page', function () {
    foreach (range(1, 14) as $i) {
        discoveryShop(['name' => sprintf('Negozio %02d', $i)]);
    }

    $this->get(route('search'))
        ->assertSee('Negozio 12')
        ->assertDontSee('Negozio 13')
        ->assertSee(__('search.pagination.page', ['current' => 1, 'last' => 2]));

    $this->get(route('search', ['pagina' => 2]))
        ->assertSee('Negozio 13')
        ->assertSee('Negozio 14')
        ->assertDontSee('Negozio 01');
});

it('shows an empty state', function () {
    $this->get(route('search', ['q' => 'nulla di simile']))
        ->assertOk()
        ->assertSee(__('search.empty.title'))
        ->assertSee(__('search.clear'));
});

it('renders the category page with the category fixed', function () {
    $nails = Category::factory()->create(['name' => 'Unghie', 'slug' => 'unghie']);
    discoveryShop(['name' => 'Smalto Club', 'category_id' => $nails->id]);
    discoveryShop(['name' => 'Taglio Club']);

    $this->get(route('categories.show', 'unghie'))
        ->assertOk()
        ->assertSee('Smalto Club')
        ->assertDontSee('Taglio Club')
        ->assertSee('<link rel="canonical" href="'.route('categories.show', 'unghie').'">', false)
        ->assertSee(__('search.category_page.title', ['category' => 'Unghie']).' · Avanti', false);

    $this->get('/categorie/inesistente')->assertNotFound();
});

describe('next free slot', function () {
    function discoveryWorld(): BookingWorld
    {
        $world = BookingWorld::create();
        $world->shop->forceFill(['is_published' => true])->save();

        return $world;
    }

    it('shows the first online slot within 7 days', function () {
        $world = discoveryWorld();  // now: Monday 2027-01-04 09:00 Rome, lead time 60 min

        expect(app(NextFreeSlot::class)->forShop($world->shop)?->toIso8601String())
            ->toBe(BookingWorld::at('2027-01-04 10:00')->toIso8601String());

        $this->get(route('search'))
            ->assertSee(__('search.next_slot.today', ['time' => '10:00']));
    });

    it('labels tomorrow and later days in the shop timezone', function () {
        CarbonImmutable::setTestNow('2027-01-04 08:00:00');
        $slot = CarbonImmutable::parse('2027-01-05 09:30', 'Europe/Rome')->utc();
        $later = CarbonImmutable::parse('2027-01-07 17:45', 'Europe/Rome')->utc();

        expect(NextFreeSlot::label($slot, 'Europe/Rome'))->toBe('domani alle 09:30')
            ->and(NextFreeSlot::label($later, 'Europe/Rome'))->toBe('gio 07/01 alle 17:45');
    });

    it('finds nothing when the shop is closed for the next 7 days', function () {
        $world = discoveryWorld();
        Closure::factory()->for($world->shop)->between('2027-01-04', '2027-01-12')->create();

        expect(app(NextFreeSlot::class)->forShop($world->shop))->toBeNull();

        $this->get(route('search'))->assertSee(__('search.next_slot.none'));
    });

    it('finds nothing without a bookable service', function () {
        $world = discoveryWorld();
        $world->anna->update(['is_bookable' => false]);
        $world->bruno->update(['is_active' => false]);

        expect(app(NextFreeSlot::class)->forShop($world->shop))->toBeNull();
    });

    it('caches the result for 60 seconds', function () {
        $world = discoveryWorld();
        $first = app(NextFreeSlot::class)->forShop($world->shop);

        Closure::factory()->for($world->shop)->between('2027-01-04', '2027-01-12')->create();
        expect(app(NextFreeSlot::class)->forShop($world->shop)?->equalTo($first))->toBeTrue();

        CarbonImmutable::setTestNow(CarbonImmutable::now()->addSeconds(61));
        expect(app(NextFreeSlot::class)->forShop($world->shop))->toBeNull();
    });
});

it('keeps the number of queries bounded', function () {
    CarbonImmutable::setTestNow(BookingWorld::NOW);

    foreach (range(1, 12) as $i) {
        $shop = discoveryShop(['name' => sprintf('Negozio %02d', $i)]);
        foreach (range(1, 6) as $day) {
            OpeningHour::factory()->for($shop)->on($day, '09:00:00', '18:00:00')->create();
        }
        $service = Service::factory()->for($shop)->create(['duration_minutes' => 30]);
        $member = ShopMember::factory()->for($shop)->staff()->create();
        $service->staff()->attach($member->id, ['shop_id' => $shop->id]);
    }

    $count = function (): int {
        $queries = 0;
        DB::listen(function () use (&$queries): void {
            $queries++;
        });
        $this->get(route('search'))->assertOk()->assertDontSee(__('search.next_slot.none'));

        return $queries;
    };

    $cold = $count();
    $warm = $count();

    // Cold: a constant part + at most ~12 queries per shop on the page (next free slot); warm: constant.
    expect($cold)->toBeLessThanOrEqual(12 * 12 + 15)
        ->and($warm)->toBeLessThanOrEqual(10);
});
