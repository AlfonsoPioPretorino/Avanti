<?php

declare(strict_types=1);

use App\Domain\Branding\AccentColor;
use App\Domain\Shop\PublicUrl;
use App\Enums\ShopStatus;
use App\Models\Category;
use App\Models\Closure;
use App\Models\OpeningHour;
use App\Models\Service;
use App\Models\ServiceCategory;
use App\Models\Shop;
use App\Models\ShopMember;
use App\Models\ShopPhoto;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

beforeEach(fn () => CarbonImmutable::setTestNow('2027-01-04 08:00:00')); // Monday 09:00 in Rome
afterEach(fn () => CarbonImmutable::setTestNow());

function shopPageShop(array $attributes = []): Shop
{
    return Shop::factory()->published()->create($attributes + [
        'name' => 'Barberia Centrale',
        'slug' => 'barberia-centrale',
        'description' => "Dal 1980 in centro.\nTaglio e barba.",
        'address_line' => 'Via Roma 1',
        'postal_code' => '20121',
        'city' => 'Milano',
        'province' => 'MI',
        'phone' => '+390212345678',
        'email' => 'ciao@barberia.test',
        'website' => 'https://www.barberia.test',
        'social_links' => ['instagram' => 'https://www.instagram.com/barberia', 'whatsapp' => 'https://wa.me/393331234567'],
    ]);
}

it('returns 404 for shops that are not publicly visible, like a missing slug', function (Shop $shop) {
    $this->get('/s/'.$shop->slug)->assertNotFound()->assertDontSee($shop->name);
})->with([
    'draft' => fn () => Shop::factory()->create(),
    'active, unpublished' => fn () => Shop::factory()->active()->create(),
    'suspended' => fn () => Shop::factory()->published()->create(['status' => ShopStatus::Suspended]),
    'soft-deleted' => fn () => tap(Shop::factory()->published()->create())->delete(),
]);

it('returns 404 for an unknown slug', function () {
    $this->get('/s/non-esiste')->assertNotFound();
});

it('accepts and ignores utm_source, with a canonical URL without it', function () {
    $shop = shopPageShop();

    $this->get(PublicUrl::for($shop, ['utm_source' => 'qr']))
        ->assertOk()
        ->assertSee('<link rel="canonical" href="'.PublicUrl::for($shop).'">', false);

    expect(route('shops.show', $shop))->toBe(PublicUrl::for($shop));
});

it('shows the shop profile, contacts, social links and hours', function () {
    $shop = shopPageShop(['category_id' => Category::factory()->create(['name' => 'Barbiere', 'slug' => 'barbiere'])->id]);
    OpeningHour::factory()->for($shop)->on(1, '09:00:00', '13:00:00')->create();
    OpeningHour::factory()->for($shop)->on(1, '15:00:00', '19:00:00')->create();
    OpeningHour::factory()->for($shop)->on(6, '09:00:00', '12:30:00')->create();

    $response = $this->get(route('shops.show', $shop))->assertOk();

    $response
        ->assertSee('Barberia Centrale')
        ->assertSee('Barbiere')
        ->assertSee(route('categories.show', 'barbiere'), false)
        ->assertSee("Dal 1980 in centro.\nTaglio e barba.")
        ->assertSee('Via Roma 1, 20121 Milano (MI)')
        ->assertSee('href="tel:+390212345678"', false)
        ->assertSee('mailto:ciao@barberia.test', false)
        ->assertSee('href="https://www.barberia.test"', false)
        ->assertSee('https://www.instagram.com/barberia', false)
        ->assertSee('https://wa.me/393331234567', false)
        ->assertSee('data-social="instagram"', false)
        ->assertSee('title="Instagram"', false)
        ->assertSee('rel="noopener noreferrer nofollow"', false)
        ->assertSeeInOrder(['Lunedì', '09:00–13:00, 15:00–19:00', 'Martedì', __('public.shop.closed'), 'Sabato', '09:00–12:30', 'Domenica', __('public.shop.closed')])
        ->assertDontSee('public.shop.')
        ->assertDontSee('hours.days.');
});

it('does not render unsafe links', function () {
    $shop = shopPageShop(['website' => 'javascript:alert(1)']);
    $shop->forceFill(['social_links' => ['instagram' => 'javascript:alert(1)']])->save();

    $this->get(route('shops.show', $shop))->assertOk()->assertDontSee('javascript:', false);
});

it('lists upcoming closures within 30 days only', function () {
    $shop = shopPageShop();
    Closure::factory()->for($shop)->between('2027-01-10', '2027-01-12')->create(['reason' => 'Ferie invernali']);
    Closure::factory()->for($shop)->between('2027-01-20', '2027-01-20')->create(['reason' => 'Inventario']);
    Closure::factory()->for($shop)->between('2027-03-01', '2027-03-02')->create(['reason' => 'Lontana']);
    Closure::factory()->for($shop)->between('2026-12-24', '2026-12-26')->create(['reason' => 'Passata']);

    $this->get(route('shops.show', $shop))
        ->assertSee(__('public.shop.upcoming_closures'))
        ->assertSee('dal 10/01/2027 al 12/01/2027')
        ->assertSee('Ferie invernali')
        ->assertSee('20/01/2027')
        ->assertDontSee('Lontana')
        ->assertDontSee('Passata');
});

it('groups active services by service category with duration and price', function () {
    $shop = shopPageShop();
    $beard = ServiceCategory::factory()->for($shop)->create(['name' => 'Barba', 'sort_order' => 2]);
    $hair = ServiceCategory::factory()->for($shop)->create(['name' => 'Capelli', 'sort_order' => 1]);
    Service::factory()->for($shop)->create(['name' => 'Taglio uomo', 'service_category_id' => $hair->id, 'duration_minutes' => 30, 'price_cents' => 123456]);
    Service::factory()->for($shop)->create(['name' => 'Rifinitura barba', 'service_category_id' => $beard->id, 'duration_minutes' => 15, 'price_cents' => null]);
    Service::factory()->for($shop)->create(['name' => 'Consulenza', 'service_category_id' => null]);
    Service::factory()->for($shop)->inactive()->create(['name' => 'Servizio spento']);
    Service::factory()->for(Shop::factory()->published())->create(['name' => 'Servizio altrui']);

    $this->get(route('shops.show', $shop))
        ->assertSeeInOrder(['Capelli', 'Taglio uomo', '30 min', '€ 1.234,56', 'Barba', 'Rifinitura barba', '15 min', __('public.shop.price_on_request'), __('public.shop.services_other'), 'Consulenza'])
        ->assertDontSee('Servizio spento')
        ->assertDontSee('Servizio altrui');
});

it('shows only active, bookable staff', function () {
    $shop = shopPageShop();
    ShopMember::factory()->for($shop)->staff()->create(['display_name' => 'Anna', 'sort_order' => 2]);
    ShopMember::factory()->for($shop)->staff()->create(['display_name' => 'Bruno', 'sort_order' => 1]);
    ShopMember::factory()->for($shop)->staff()->inactive()->create(['display_name' => 'Carla']);
    ShopMember::factory()->for($shop)->staff()->create(['display_name' => 'Dario', 'is_bookable' => false]);

    $this->get(route('shops.show', $shop))
        ->assertSee(__('public.shop.staff'))
        ->assertSeeInOrder(['Bruno', 'Anna'])
        ->assertDontSee('Carla')
        ->assertDontSee('Dario');
});

it('shows the gallery with a lightbox', function () {
    $shop = shopPageShop();
    ShopPhoto::factory()->for($shop)->count(3)->create();

    $this->get(route('shops.show', $shop))
        ->assertSee(__('public.shop.gallery'))
        ->assertSee(__('public.shop.open_photo', ['position' => 3, 'total' => 3]))
        ->assertSee('role="dialog"', false);
});

it('applies the accent colour only when it is accessible', function () {
    $dark = shopPageShop(['accent_color' => '#1E5AA8']);
    $light = shopPageShop(['slug' => 'giallo', 'name' => 'Giallo', 'accent_color' => '#FFE66D']);

    $this->get(route('shops.show', $dark))->assertSee('style="--accent: #1E5AA8"', false);
    $this->get(route('shops.show', $light))->assertSee('style="--accent: '.AccentColor::FALLBACK.'"', false);
});

it('links the main Prenota button and every service to the booking wizard', function () {
    $shop = shopPageShop();
    $service = Service::factory()->for($shop)->create(['name' => 'Taglio uomo']);

    $this->get(route('shops.show', $shop))
        ->assertSee('data-book-main', false)
        ->assertSee('href="'.route('booking.create', ['shop' => $shop]).'"', false)
        ->assertSee('href="'.e(route('booking.create', ['shop' => $shop, 'servizio' => $service->id])).'"', false)
        ->assertSee(__('public.shop.book_service', ['service' => 'Taglio uomo']));
});

it('renders the page with a bounded number of queries', function () {
    $shop = shopPageShop();
    ServiceCategory::factory()->for($shop)->count(3)->create();
    Service::factory()->for($shop)->count(10)->create();
    ShopMember::factory()->for($shop)->staff()->count(5)->create();
    ShopPhoto::factory()->for($shop)->count(10)->create();

    $queries = 0;
    DB::listen(function () use (&$queries): void {
        $queries++;
    });

    $this->get(route('shops.show', $shop))->assertOk();

    expect($queries)->toBeLessThanOrEqual(12);
});

it('shows the hours of a time-range closure', function () {
    $shop = shopPageShop();
    Closure::factory()->for($shop)->between(CarbonImmutable::now('Europe/Rome')->addDays(3)->toDateString(), CarbonImmutable::now('Europe/Rome')->addDays(3)->toDateString())
        ->hours('14:00', '16:00')->create(['reason' => 'Corso']);

    $this->get(route('shops.show', $shop))->assertOk()
        ->assertSee(__('public.shop.closure_hours', ['range' => '14:00–16:00']))
        ->assertSee('Corso');
});
