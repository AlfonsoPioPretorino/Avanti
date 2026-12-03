<?php

declare(strict_types=1);

use App\Domain\Shop\PublicUrl;
use App\Http\Controllers\SitemapController;
use App\Models\Category;
use App\Models\Shop;
use App\Models\User;
use App\Support\Seo;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;

it('renders default SEO tags on public pages', function () {
    $this->get(route('home'))
        ->assertOk()
        ->assertSee('<title>Avanti</title>', false)
        ->assertSee('<meta name="description" content="'.e(__('public.home.meta_description')).'">', false)
        ->assertSee('<link rel="canonical" href="'.route('home').'">', false)
        ->assertSee('<meta property="og:image" content="'.asset(Seo::DEFAULT_IMAGE).'">', false)
        ->assertSee('<meta property="og:type" content="website">', false)
        ->assertSee('<meta name="twitter:card" content="summary_large_image">', false)
        ->assertDontSee('name="robots"', false);

    expect(public_path(Seo::DEFAULT_IMAGE))->toBeFile();
});

it('uses the shop data for title, description and the cover as og:image', function () {
    Storage::fake('public');
    $shop = Shop::factory()->published()->create([
        'name' => 'Barberia Centrale',
        'city' => 'Milano',
        'description' => 'Taglio e barba dal 1980.',
        'cover_path' => 'shops/x/cover.webp',
    ]);

    $this->get(PublicUrl::for($shop, ['utm_source' => 'qr']))
        ->assertSee('<title>Barberia Centrale a Milano · Avanti</title>', false)
        ->assertSee('<meta name="description" content="Taglio e barba dal 1980.">', false)
        ->assertSee('<meta property="og:image" content="'.Storage::disk('public')->url('shops/x/cover.webp').'">', false)
        ->assertSee('<meta property="og:url" content="'.PublicUrl::for($shop).'">', false)
        ->assertSee('application/ld+json', false)
        ->assertSee('"@type":"LocalBusiness"', false);
});

it('falls back to the brand image without cover or logo', function () {
    $shop = Shop::factory()->published()->create(['description' => null]);

    $this->get(route('shops.show', $shop))
        ->assertSee('<meta property="og:image" content="'.asset(Seo::DEFAULT_IMAGE).'">', false)
        ->assertSee(e(__('public.shop.meta_description', ['shop' => $shop->name, 'category' => mb_strtolower($shop->category->name)])), false);
});

it('truncates long descriptions to 160 characters on a single line', function () {
    $text = Seo::description(str_repeat("parola <b>lunga</b>\n", 40));

    expect(mb_strlen($text))->toBeLessThanOrEqual(160)
        ->and($text)->not->toContain("\n")
        ->and($text)->not->toContain('<b>');
});

it('marks private areas as noindex', function () {
    $user = User::factory()->create();

    $this->actingAs($user)->get(route('account.profile'))
        ->assertSee('<meta name="robots" content="noindex, nofollow">', false);
});

it('lists home, search, categories and only public shops in the sitemap', function () {
    $category = Category::factory()->create(['slug' => 'barbiere']);
    $public = Shop::factory()->published()->create(['slug' => 'pubblico', 'updated_at' => '2027-01-02 10:00:00']);
    Shop::factory()->create(['slug' => 'bozza']);
    Shop::factory()->active()->create(['slug' => 'non-pubblicato']);
    tap(Shop::factory()->published()->create(['slug' => 'eliminato']))->delete();

    $response = $this->get(route('sitemap'))->assertOk();

    expect($response->headers->get('Content-Type'))->toStartWith('application/xml');

    $xml = simplexml_load_string($response->getContent());
    expect($xml)->not->toBeFalse();

    $locs = array_map('strval', $xml->xpath('//*[local-name()="loc"]'));
    expect($locs)->toContain(route('home'), route('search'), route('categories.show', $category->slug), PublicUrl::for($public))
        ->not->toContain(url('/s/bozza'))
        ->not->toContain(url('/s/non-pubblicato'))
        ->not->toContain(url('/s/eliminato'));

    expect($response->getContent())->toContain('<lastmod>'.$public->fresh()->updated_at->toAtomString().'</lastmod>');
});

it('caches the sitemap for an hour', function () {
    $this->get(route('sitemap'))->assertOk();
    Shop::factory()->published()->create(['slug' => 'nuovo-arrivo']);

    $this->get(route('sitemap'))->assertDontSee('nuovo-arrivo');

    Cache::forget(SitemapController::CACHE_KEY);
    $this->get(route('sitemap'))->assertSee('nuovo-arrivo');
});

it('serves robots.txt pointing to the sitemap', function () {
    $response = $this->get('/robots.txt')->assertOk();

    expect($response->headers->get('Content-Type'))->toStartWith('text/plain')
        ->and($response->getContent())->toContain('Sitemap: '.route('sitemap'))
        ->toContain('Disallow: /gestione')
        ->toContain('Disallow: /account')
        ->toContain('Disallow: /admin');
});
