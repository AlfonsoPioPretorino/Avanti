<?php

declare(strict_types=1);

use App\Models\Category;
use App\Models\Customer;
use App\Models\OpeningHour;
use App\Models\Service;
use App\Models\Shop;
use App\Models\ShopMember;
use App\Models\User;
use Carbon\CarbonImmutable;
use Tests\Support\A11yAudit;

/*
 * Accessibility pass (WCAG 2.1 AA, docs/06-UI-GUIDELINES.md): static checks on the rendered HTML of the
 * main pages (lang, title, single h1, skip link, labelled controls, named buttons/links, img alt, unique
 * ids, valid aria references) and the empty states.
 */

beforeEach(function () {
    CarbonImmutable::setTestNow(CarbonImmutable::parse('2027-03-10 09:00', 'UTC'));

    $this->category = Category::factory()->create(['name' => 'Barbiere', 'slug' => 'barbiere']);
    $this->shop = Shop::factory()->active()->create([
        'name' => 'Barberia Rossi',
        'category_id' => $this->category->id,
        'city' => 'Roma',
        'is_published' => true,
        'timezone' => 'Europe/Rome',
    ]);
    $this->ownerMember = ShopMember::factory()->for($this->shop)->owner()->create(['display_name' => 'Anna']);
    $this->owner = $this->ownerMember->user;
    foreach (range(1, 6) as $day) {
        OpeningHour::factory()->for($this->shop)->on($day, '09:00:00', '18:00:00')->create();
    }
    $this->service = Service::factory()->for($this->shop)->create(['name' => 'Taglio', 'duration_minutes' => 30, 'is_active' => true]);
    $this->service->staff()->attach($this->ownerMember->id, ['shop_id' => $this->shop->id]);
    $this->customerUser = User::factory()->create(['first_name' => 'Giulia']);
});

afterEach(fn () => CarbonImmutable::setTestNow());

function expectAccessiblePage(string $html): void
{
    expect(A11yAudit::page($html))->toBe([]);
}

describe('customer pages', function () {
    it('pass the static audit for guests', function (string $url) {
        expectAccessiblePage($this->get(url($url))->assertOk()->getContent());
    })->with([
        'home' => '/',
        'search' => '/cerca',
        'search without results' => '/cerca?q=zzzzzz',
        'login' => '/accedi',
        'register' => '/registrati',
        'forgot password' => '/password-dimenticata',
        'privacy' => '/privacy',
    ]);

    it('pass the static audit on the shop page and booking wizard', function () {
        expectAccessiblePage($this->get(route('shops.show', $this->shop))->assertOk()->getContent());
        expectAccessiblePage($this->get(route('booking.create', $this->shop))->assertOk()->getContent());
    });

    it('pass the static audit in the customer area', function (string $route) {
        $this->actingAs($this->customerUser);

        expectAccessiblePage($this->get(route($route))->assertOk()->getContent());
    })->with(['account.profile', 'account.password', 'account.privacy', 'account.appointments.index', 'account.favourites']);
});

describe('shop dashboard', function () {
    it('passes the static audit', function (string $path) {
        $this->actingAs($this->owner);

        expectAccessiblePage($this->get('/gestione/'.$this->shop->slug.$path)->assertOk()->getContent());
    })->with([
        'dashboard' => '',
        'calendar' => '/calendario',
        'customers' => '/clienti',
        'services' => '/servizi',
        'staff' => '/staff',
        'hours' => '/orari',
        'closures' => '/chiusure',
        'profile settings' => '/impostazioni/profilo',
        'branding settings' => '/impostazioni/aspetto',
        'booking settings' => '/impostazioni/prenotazioni',
    ]);
});

describe('forms', function () {
    it('links auth errors to their fields', function () {
        $this->from('/accedi')->post(route('login.store'), ['email' => 'nobody@example.com', 'password' => 'wrong-password'])
            ->assertRedirect('/accedi');

        $html = $this->get('/accedi')->getContent();

        expect($html)->toContain('aria-invalid="true"')
            ->and($html)->toContain('aria-describedby="field-email-error"')
            ->and($html)->toContain('id="field-email-error"')
            ->and(A11yAudit::page($html))->toBe([]);
    });

    it('links register errors and keeps autocomplete hints', function () {
        $this->from('/registrati')->post(route('register.store'), [])->assertRedirect('/registrati');

        $html = $this->get('/registrati')->getContent();

        expect($html)->toContain('aria-describedby="field-first-name-error"')
            ->and($html)->toContain('autocomplete="given-name"')
            ->and($html)->toContain('autocomplete="new-password"')
            ->and($html)->toContain('aria-describedby="field-accept-terms-error"')
            ->and(A11yAudit::page($html))->toBe([]);
    });
});

describe('empty states', function () {
    it('are shown in the customer area', function (string $route, string $title) {
        $this->actingAs($this->customerUser)->get(route($route))
            ->assertOk()
            ->assertSee('data-empty-state', false)
            ->assertSee(__($title));
    })->with([
        'upcoming appointments' => ['account.appointments.index', 'appointments.index.no_upcoming'],
        'history' => ['account.appointments.index', 'appointments.index.no_history'],
        'favourites' => ['account.favourites', 'account.favourites.empty'],
    ]);

    it('is shown when the search finds nothing, with a way out', function () {
        $this->get('/cerca?q=zzzzzz')
            ->assertSee('data-empty-state', false)
            ->assertSee(__('search.empty.title'))
            ->assertSee(__('search.empty.clear'));
    });

    it('are shown on the shop dashboard pages', function (string $path, string $title) {
        $this->actingAs($this->owner)->get('/gestione/'.$this->shop->slug.$path)
            ->assertOk()
            ->assertSee('data-empty-state', false)
            ->assertSee(__($title));
    })->with([
        'today' => ['', 'shop.dashboard.today.empty'],
        'next appointment' => ['', 'shop.dashboard.next.empty'],
        'customers' => ['/clienti', 'customers.index.empty'],
        'closures' => ['/chiusure', 'hours.closures.empty'],
        'gallery' => ['/impostazioni/aspetto', 'settings.branding.gallery_empty'],
    ]);

    it('is shown when the shop has no services', function () {
        Service::query()->delete();

        $this->actingAs($this->owner)->get('/gestione/'.$this->shop->slug.'/servizi')
            ->assertSee('data-empty-state', false)
            ->assertSee(__('services.index.empty_title'))
            ->assertSee(__('services.index.add'));
    });

    it('lists customers in a captioned, keyboard-scrollable table once there are some', function () {
        Customer::factory()->for($this->shop)->create(['first_name' => 'Mario']);

        $this->actingAs($this->owner)->get('/gestione/'.$this->shop->slug.'/clienti')
            ->assertDontSee('data-empty-state', false)
            ->assertSee('<caption class="sr-only">'.__('customers.index.caption').'</caption>', false)
            ->assertSee('role="region" tabindex="0"', false);
    });
});

describe('audit helper', function () {
    it('flags the problems it is meant to catch', function () {
        $problems = A11yAudit::fragment(<<<'HTML'
            <button type="button"><svg aria-hidden="true"></svg></button>
            <input type="text" id="lonely">
            <img src="x.png">
            <p id="twice"></p><p id="twice"></p>
            <input type="email" id="ok" aria-describedby="missing"><label for="ok">Email</label>
            HTML);

        expect($problems)->toHaveCount(5)
            ->and(implode("\n", $problems))->toContain('no accessible name')
            ->toContain('unlabelled control')
            ->toContain('img without alt')
            ->toContain('duplicate id "twice"')
            ->toContain('points to missing #missing');
    });

    it('accepts labelled and named controls', function () {
        expect(A11yAudit::fragment(<<<'HTML'
            <button type="button" aria-label="Chiudi"><svg aria-hidden="true"></svg></button>
            <button type="button"><span class="sr-only">Giorni successivi</span></button>
            <label>Nome <input type="text"></label>
            <label for="q">Cerca</label><input id="q" type="search">
            <img src="x.png" alt="">
            HTML))->toBe([]);
    });
});
