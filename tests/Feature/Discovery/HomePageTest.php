<?php

declare(strict_types=1);

use App\Http\Controllers\HomeController;
use App\Models\Category;
use App\Models\Shop;
use App\Models\User;
use Illuminate\Support\Facades\DB;

it('renders the hero, the search form, the categories in order, how it works and the business CTA', function () {
    Category::factory()->create(['name' => 'Zeta', 'slug' => 'zeta', 'sort_order' => 20]);
    Category::factory()->create(['name' => 'Barbiere', 'slug' => 'barbiere', 'sort_order' => 10]);

    $this->get(route('home'))
        ->assertOk()
        ->assertSee(__('public.home.title'))
        ->assertSee('action="'.route('search').'"', false)
        ->assertSee('name="q"', false)
        ->assertSee('name="citta"', false)
        ->assertSeeInOrder(['Barbiere', 'Zeta'])
        ->assertSee(route('search', ['categoria' => 'barbiere']), false)
        ->assertSee(__('public.home.how_title'))
        ->assertSee(__('public.home.steps.choose.title'))
        ->assertSee(__('onboarding.home.cta_button'))
        ->assertSee(route('register'), false)
        ->assertDontSee('public.home.')
        ->assertDontSee('search.fields.');
});

it('links businesses to the shop sign-up when logged in', function () {
    $this->actingAs(User::factory()->create())
        ->get(route('home'))
        ->assertOk()
        ->assertSee(route('shops.create'), false);
});

it('has the search link in the header', function () {
    $this->get(route('home'))
        ->assertSee('href="'.route('search').'"', false)
        ->assertSee(__('public.nav.search'));
});

describe('favourites', function () {
    $save = function (User $user, Shop $shop, string $at): void {
        DB::table('favourites')->insert(['user_id' => $user->id, 'shop_id' => $shop->id, 'created_at' => $at]);
    };

    it('shows the user\'s own bookable favourites, most recently saved first', function () use ($save) {
        $user = User::factory()->create();
        $older = Shop::factory()->published()->create(['name' => 'Barberia Vecchia', 'city' => 'Foggia']);
        $newer = Shop::factory()->published()->create(['name' => 'Salone Nuovo']);
        $offline = Shop::factory()->published()->create(['name' => 'Studio Offline']);
        $deleted = Shop::factory()->published()->create(['name' => 'Centro Cancellato']);
        $othersOnly = Shop::factory()->published()->create(['name' => 'Preferito Altrui']);

        $save($user, $older, '2026-11-01 10:00:00');
        $save($user, $newer, '2026-11-02 10:00:00');
        $save($user, $offline, '2026-11-03 10:00:00');
        $save($user, $deleted, '2026-11-04 10:00:00');
        $save(User::factory()->create(), $othersOnly, '2026-11-05 10:00:00');
        $offline->forceFill(['is_published' => false])->save();
        $deleted->delete();

        $this->actingAs($user)
            ->get(route('home'))
            ->assertOk()
            ->assertSee(__('public.home.favourites_title'))
            ->assertSeeInOrder(['Salone Nuovo', 'Barberia Vecchia', __('public.home.categories_title')])
            ->assertSee('Foggia')
            ->assertSee(route('shops.show', $older), false)
            ->assertSee(route('booking.create', ['shop' => $older]), false)
            ->assertDontSee('Studio Offline')
            ->assertDontSee('Centro Cancellato')
            ->assertDontSee('Preferito Altrui')
            ->assertDontSee(__('public.home.favourites_all'))
            ->assertDontSee('public.home.');
    });

    it('shows at most six favourites and links to the full list', function () use ($save) {
        $user = User::factory()->create();
        foreach (range(1, HomeController::FAVOURITES_LIMIT + 1) as $i) {
            $save($user, Shop::factory()->published()->create(['name' => "Negozio Preferito {$i}"]), "2026-11-0{$i} 10:00:00");
        }

        $this->actingAs($user)
            ->get(route('home'))
            ->assertOk()
            ->assertSee('Negozio Preferito 7')
            ->assertSee('Negozio Preferito 2')
            ->assertDontSee('Negozio Preferito 1<', false)
            ->assertSee(__('public.home.favourites_all'))
            ->assertSee(route('account.favourites'), false);
    });

    it('has no favourites section for guests or users without favourites', function () {
        $this->get(route('home'))->assertOk()->assertDontSee('data-home-favourites', false);

        $this->actingAs(User::factory()->create())
            ->get(route('home'))
            ->assertOk()
            ->assertDontSee('data-home-favourites', false)
            ->assertDontSee(__('public.home.favourites_title'));
    });
});
