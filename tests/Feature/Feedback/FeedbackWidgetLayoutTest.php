<?php

declare(strict_types=1);

use App\Models\Shop;
use App\Models\ShopMember;

it('shows the button in the public and shop layouts when enabled', function () {
    config(['avanti.feedback.enabled' => true]);
    $owner = ShopMember::factory()->owner()->for($shop = Shop::factory()->active()->create())->create()->user;

    $this->get(route('search'))->assertOk()
        ->assertSee('data-feedback-widget', false)
        ->assertSee(__('feedback.fab'));

    $this->actingAs($owner)->get(route('shop.dashboard', $shop))->assertOk()
        ->assertSee('data-feedback-widget', false)
        ->assertSee('data-feedback-avoid', false);
});

it('has no button while disabled', function () {
    config(['avanti.feedback.enabled' => false]);
    $owner = ShopMember::factory()->owner()->for($shop = Shop::factory()->active()->create())->create()->user;

    $this->get(route('search'))->assertOk()->assertDontSee('data-feedback-widget', false);
    $this->actingAs($owner)->get(route('shop.dashboard', $shop))->assertOk()->assertDontSee('data-feedback-widget', false);
});

it('has no button on error pages', function () {
    config(['avanti.feedback.enabled' => true]);

    $this->get(route('shops.show', 'non-esiste'))->assertNotFound()->assertDontSee('data-feedback-widget', false);
});

it('explains the button with a one-time spotlight', function () {
    config(['avanti.feedback.enabled' => true]);

    $this->get(route('search'))->assertOk()
        ->assertSee('data-feedback-intro', false)
        ->assertSee(__('feedback.intro.title'))
        ->assertSee(__('feedback.intro.report_now'))
        ->assertSee(__('feedback.intro.ok'));
});
