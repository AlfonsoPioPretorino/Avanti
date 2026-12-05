<?php

declare(strict_types=1);

use App\Domain\Discovery\ShopSearch;
use App\Domain\Ratings\RatingScore;
use App\Enums\AppointmentStatus;
use App\Livewire\Account\Appointments\AppointmentShow;
use App\Livewire\Account\Ratings;
use App\Livewire\Public\RateShop;
use App\Livewire\Public\Search;
use App\Livewire\Public\ShopRatings;
use App\Models\RatingReport;
use App\Models\Shop;
use App\Models\ShopRating;
use App\Models\User;
use App\Notifications\Ratings\RatingInvitation;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\Support\RatingFixtures;

beforeEach(function () {
    CarbonImmutable::setTestNow(CarbonImmutable::parse('2027-01-10 11:00', 'UTC'));
    $this->shop = RatingFixtures::shop();
    $this->user = User::factory()->create(['first_name' => 'Giulia', 'last_name' => 'Bianchi']);
});

afterEach(fn () => CarbonImmutable::setTestNow());

describe('rating form /s/{slug}/valuta', function () {
    it('needs a verified login and a public shop', function () {
        $this->get(route('ratings.create', $this->shop))->assertRedirect(route('login'));
        $this->actingAs(User::factory()->unverified()->create())->get(route('ratings.create', $this->shop))->assertRedirect(route('verification.notice'));
        $this->actingAs($this->user)->get('/s/'.Shop::factory()->create()->slug.'/valuta')->assertNotFound();
    });

    it('explains why a user without a completed visit cannot rate', function () {
        $this->actingAs($this->user)->get(route('ratings.create', $this->shop))
            ->assertOk()
            ->assertSee('data-not-eligible="no_visit"', false)
            ->assertSee(__('ratings.eligibility.no_visit'))
            ->assertDontSee(__('ratings.form.submit'));
    });

    it('publishes a rating and sends the user to "Le mie valutazioni"', function () {
        RatingFixtures::visit($this->shop, $this->user, '2027-01-08 09:00');

        $this->actingAs($this->user)->get(route('ratings.create', $this->shop))
            ->assertOk()
            ->assertSee(__('ratings.form.body_warning'))
            ->assertSee(__('ratings.form.until', ['date' => '09/03/2027']));

        Livewire::actingAs($this->user)
            ->test(RateShop::class, ['shop' => $this->shop->slug])
            ->call('save')
            ->assertHasErrors('stars')
            ->set('stars', 5)
            ->set('body', 'Bravissimi')
            ->call('save')
            ->assertRedirect(route('account.ratings'));

        expect(ShopRating::query()->withoutGlobalScopes()->sole())->stars->toBe(5)->body->toBe('Bravissimi');
    });

    it('is prefilled for an edit and can delete', function () {
        RatingFixtures::visit($this->shop, $this->user, '2027-01-08 09:00');
        ShopRating::factory()->for($this->shop)->for($this->user)->stars(2)->create(['body' => 'Così così']);

        Livewire::actingAs($this->user)
            ->test(RateShop::class, ['shop' => $this->shop->slug])
            ->assertSet('stars', 2)
            ->assertSet('body', 'Così così')
            ->assertSee(__('ratings.form.title_edit'))
            ->call('delete')
            ->assertRedirect(route('account.ratings'));

        expect(ShopRating::query()->withoutGlobalScopes()->count())->toBe(0);
    });

    it('offers stars only in a health category', function () {
        $clinic = RatingFixtures::shop(health: true);
        RatingFixtures::visit($clinic, $this->user, '2027-01-08 09:00');

        Livewire::actingAs($this->user)
            ->test(RateShop::class, ['shop' => $clinic->slug])
            ->assertSee(__('ratings.form.health_note'))
            ->assertDontSee('id="rating-body"', false)
            ->set('stars', 4)
            ->set('body', 'Testo sanitario forzato dal client')
            ->call('save')
            ->assertHasNoErrors();

        expect(ShopRating::query()->withoutGlobalScopes()->sole()->body)->toBeNull();
    });
});

describe('"Le mie valutazioni"', function () {
    it('lists the user’s ratings, with the moderation reason when hidden', function () {
        ShopRating::factory()->for($this->shop)->for($this->user)->hidden('Contiene dati personali')->create(['body' => 'Il mio testo']);

        $this->actingAs($this->user)->get(route('account.ratings'))
            ->assertOk()
            ->assertSee($this->shop->name)
            ->assertSee('Il mio testo')
            ->assertSee(__('ratings.account.hidden'))
            ->assertSee('Contiene dati personali')
            ->assertSee(__('ratings.account.closed'));
    });

    it('deletes only the user’s own ratings', function () {
        $mine = ShopRating::factory()->for($this->shop)->for($this->user)->create();
        $other = ShopRating::factory()->for($this->shop)->create();

        Livewire::actingAs($this->user)->test(Ratings::class)
            ->call('confirmDelete', $other->ulid)
            ->assertSet('deleting', null)
            ->call('confirmDelete', $mine->ulid)
            ->call('delete')
            ->assertDispatched('toast');

        expect(ShopRating::query()->withoutGlobalScopes()->pluck('id')->all())->toBe([$other->id]);
    });
});

describe('public shop page', function () {
    it('shows "Nuovo su Avanti" under 3 ratings and the average from 3', function () {
        RatingFixtures::ratings($this->shop, [5, 4]);

        $this->get(route('shops.show', $this->shop))
            ->assertOk()
            ->assertSee('Nuovo su Avanti')
            ->assertDontSee('aggregateRating');

        RatingFixtures::ratings($this->shop, [4]);

        $this->get(route('shops.show', $this->shop))
            ->assertSee('Valutazione 4,3 su 5, 3 valutazioni')
            ->assertSee('"aggregateRating":{"@type":"AggregateRating","ratingValue":4.3,"ratingCount":3', false);
    });

    it('shows first name and last initial, plain text only, never hidden ratings', function () {
        ShopRating::factory()->for($this->shop)->for($this->user)->create(['body' => "<script>alert(1)</script> visita https://spam.test\nseconda riga"]);
        ShopRating::factory()->for($this->shop)->hidden()->create(['body' => 'Testo nascosto']);
        RatingFixtures::sync($this->shop);

        $this->get(route('shops.show', $this->shop))
            ->assertSee('Giulia B.')
            ->assertDontSee('Bianchi')
            ->assertSee('&lt;script&gt;', false)
            ->assertDontSee('<script>alert(1)</script>', false)
            ->assertDontSee('href="https://spam.test', false)
            ->assertDontSee('Testo nascosto');
    });

    it('never shows names, texts or replies in a health category', function () {
        $clinic = RatingFixtures::shop(health: true);
        ShopRating::factory()->for($clinic)->for($this->user)->withReply('Risposta del medico')->create(['body' => 'Testo rimasto da prima']);
        RatingFixtures::sync($clinic);

        $this->get(route('shops.show', $clinic))
            ->assertSee('Paziente verificato')
            ->assertDontSee('Giulia B.')
            ->assertDontSee('Testo rimasto da prima')
            ->assertDontSee('Risposta del medico');
    });

    it('adds a fixed number of queries to the shop page, however many ratings', function () {
        $count = function (): int {
            $queries = 0;
            DB::listen(function () use (&$queries): void {
                $queries++;
            });
            $this->get(route('shops.show', $this->shop))->assertOk();

            return $queries;
        };

        $empty = $count();
        ShopRating::factory()->count(25)->for($this->shop)->withReply()->create();
        RatingFixtures::sync($this->shop);

        // Ratings list + their authors (one eager-load query) + distribution, whatever the number of ratings.
        expect($count())->toBeLessThanOrEqual($empty + 3);
    });

    it('loads 10 ratings at a time', function () {
        ShopRating::factory()->count(12)->for($this->shop)->create();
        RatingFixtures::sync($this->shop);

        Livewire::test(ShopRatings::class, ['shop' => $this->shop])
            ->assertViewHas('ratings', fn ($ratings) => $ratings->count() === 10)
            ->assertSee(__('ratings.public.more'))
            ->call('more')
            ->assertViewHas('ratings', fn ($ratings) => $ratings->count() === 12)
            ->assertDontSee(__('ratings.public.more'));
    });

    it('sends guests to the login to report, and files a report for logged-in users', function () {
        $rating = ShopRating::factory()->for($this->shop)->create();
        RatingFixtures::sync($this->shop);

        Livewire::test(ShopRatings::class, ['shop' => $this->shop])
            ->call('startReport', $rating->ulid)
            ->assertRedirect(route('login'));

        Livewire::actingAs($this->user)->test(ShopRatings::class, ['shop' => $this->shop])
            ->call('startReport', $rating->ulid)
            ->assertSet('reporting', $rating->ulid)
            ->set('reason', 'spam')
            ->call('report')
            ->assertHasNoErrors()
            ->assertSee(__('ratings.public.reported'));

        expect(RatingReport::query()->sole()->reporter_user_id)->toBe($this->user->id);
    });

    it('ignores a report of another shop’s rating', function () {
        $foreign = ShopRating::factory()->for(RatingFixtures::shop())->create();

        Livewire::actingAs($this->user)->test(ShopRatings::class, ['shop' => $this->shop])
            ->call('startReport', $foreign->ulid)
            ->assertSet('reporting', null);
    });

    it('invites an eligible visitor to rate', function () {
        RatingFixtures::visit($this->shop, $this->user, '2027-01-08 09:00');

        $this->actingAs($this->user)->get(route('shops.show', $this->shop))->assertSee(__('ratings.cta.rate'));
        $this->actingAs(User::factory()->create())->get(route('shops.show', $this->shop))->assertDontSee(__('ratings.cta.rate'));
    });
});

describe('search', function () {
    it('shows the rating on the cards and sorts by "Più votati"', function () {
        $many = Shop::factory()->published()->create(['name' => 'A Molto votato']);
        $few = Shop::factory()->published()->create(['name' => 'B Pochi ma perfetti']);
        $new = Shop::factory()->published()->create(['name' => 'C Nuovo']);
        // The spec's case (docs/09-RATINGS.md §4): 4,8 from 200 beats 5,0 from 3; under 3 ratings last, by name.
        DB::table('shops')->where('id', $many->id)->update(['rating_count' => 200, 'rating_avg' => 4.8]);
        DB::table('shops')->where('id', $few->id)->update(['rating_count' => 3, 'rating_avg' => 5]);
        DB::table('shops')->where('id', $new->id)->update(['rating_count' => 1, 'rating_avg' => 5]);
        Cache::put(RatingScore::CACHE_KEY, 4.2);

        Livewire::test(Search::class)
            ->assertSee('4,8')
            ->set('ordine', ShopSearch::SORT_TOP_RATED)
            ->assertSeeInOrder(['A Molto votato', 'B Pochi ma perfetti', 'C Nuovo', $this->shop->name]);
    });

    it('falls back to the default order for a tampered sort', function () {
        $this->get('/cerca?ordine=drop')->assertOk();

        Livewire::withQueryParams(['ordine' => 'drop'])->test(Search::class)->assertSet('ordine', '');
    });

    it('includes the rating in the map card', function () {
        RatingFixtures::ratings($this->shop, [5, 4, 3]);

        $card = Livewire::test(Search::class)->instance()->mapCard($this->shop->slug);

        expect($card['rating'])->toMatchArray(['average' => '4,0', 'count' => '3 valutazioni', 'stars' => 4.0]);
    });
});

describe('appointments and preferences', function () {
    it('shows "Valuta" on a completed appointment while the user may rate', function () {
        $visit = RatingFixtures::visit($this->shop, $this->user, '2027-01-08 09:00');
        $confirmed = RatingFixtures::visit($this->shop, $this->user, '2027-01-20 09:00', AppointmentStatus::Confirmed);

        Livewire::actingAs($this->user)->test(AppointmentShow::class, ['appointment' => $visit])->assertSee(__('ratings.cta.appointment'));
        Livewire::actingAs($this->user)->test(AppointmentShow::class, ['appointment' => $confirmed])->assertDontSee(__('ratings.cta.appointment'));
    });

    it('saves the rating e-mails preference from the profile and keeps it when the field is absent', function () {
        $this->actingAs($this->user)->put(route('user-profile-information.update'), [
            'first_name' => 'Giulia', 'last_name' => 'Bianchi', 'email' => $this->user->email,
            'notify_reminders' => '1', 'notify_rating_invitations' => '0',
        ])->assertSessionHasNoErrors();

        expect($this->user->fresh()->notify_rating_invitations)->toBeFalse();

        $this->user->forceFill(['notify_rating_invitations' => true])->save();
        $this->actingAs($this->user)->put(route('user-profile-information.update'), [
            'first_name' => 'Giulia', 'last_name' => 'Bianchi', 'email' => $this->user->email,
        ])->assertSessionHasNoErrors();

        expect($this->user->fresh()->notify_rating_invitations)->toBeTrue();
    });

    it('turns the rating e-mails off from the signed link, only after a click', function () {
        $url = RatingInvitation::unsubscribeUrl($this->user);

        $this->get($url)->assertOk()->assertSee(__('ratings.unsubscribe.confirm'));
        expect($this->user->fresh()->notify_rating_invitations)->toBeTrue();

        $this->post($url)->assertOk()->assertSee(__('ratings.unsubscribe.done'));
        expect($this->user->fresh()->notify_rating_invitations)->toBeFalse();

        $this->get($url.'x')->assertForbidden();
        $this->post(route('ratings.unsubscribe.store', ['user' => $this->user->id]))->assertForbidden();
    });
});
