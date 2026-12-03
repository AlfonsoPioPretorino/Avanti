<?php

declare(strict_types=1);

use App\Models\Category;
use App\Models\User;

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
