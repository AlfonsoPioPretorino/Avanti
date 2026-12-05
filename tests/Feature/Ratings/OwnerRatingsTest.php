<?php

declare(strict_types=1);

use App\Actions\Shop\UpdateShopProfile;
use App\Filament\Resources\Categories\Pages\EditCategory;
use App\Livewire\Shop\Ratings\RatingIndex;
use App\Models\Category;
use App\Models\RatingReport;
use App\Models\ShopMember;
use App\Models\ShopRating;
use App\Models\User;
use App\Notifications\Ratings\RatingReplied;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use Tests\Support\RatingFixtures;

beforeEach(function () {
    $this->shop = RatingFixtures::shop();
    $this->owner = ShopMember::factory()->for($this->shop)->owner()->create()->user;
    $this->author = User::factory()->create(['first_name' => 'Luca', 'last_name' => 'Verdi']);
    $this->rating = ShopRating::factory()->for($this->shop)->for($this->author)->create(['body' => 'Servizio rapido']);
});

it('is for owners only', function () {
    $staff = ShopMember::factory()->for($this->shop)->create()->user;

    $this->actingAs($this->owner)->get(route('shop.ratings.index', $this->shop))
        ->assertOk()
        ->assertSee('Luca V.')
        ->assertSee('Servizio rapido');

    $this->actingAs($staff)->get(route('shop.ratings.index', $this->shop))->assertForbidden();
});

it('lets the owner reply, edit and delete the reply; the author is e-mailed once', function () {
    Notification::fake();

    Livewire::actingAs($this->owner)->test(RatingIndex::class, ['shop' => $this->shop])
        ->call('startReply', $this->rating->ulid)
        ->set('reply', '')
        ->call('saveReply')
        ->assertHasErrors('reply')
        ->set('reply', 'Grazie Luca, a presto!')
        ->call('saveReply')
        ->assertHasNoErrors()
        ->assertSee('Grazie Luca, a presto!');

    Livewire::actingAs($this->owner)->test(RatingIndex::class, ['shop' => $this->shop])
        ->call('startReply', $this->rating->ulid)
        ->assertSet('reply', 'Grazie Luca, a presto!')
        ->set('reply', 'Grazie Luca!')
        ->call('saveReply');

    $rating = $this->rating->fresh();
    expect($rating->reply_body)->toBe('Grazie Luca!')
        ->and($rating->reply_by_user_id)->toBe($this->owner->id)
        ->and($rating->reply_edited_at)->not->toBeNull();

    Notification::assertSentToTimes($this->author, RatingReplied::class, 1);

    Livewire::actingAs($this->owner)->test(RatingIndex::class, ['shop' => $this->shop])
        ->call('deleteReply', $this->rating->ulid);

    expect($this->rating->fresh()->reply_body)->toBeNull();
});

it('respects the author’s preference for the reply e-mail', function () {
    Notification::fake();
    $this->author->forceFill(['notify_rating_invitations' => false])->save();

    Livewire::actingAs($this->owner)->test(RatingIndex::class, ['shop' => $this->shop])
        ->call('startReply', $this->rating->ulid)
        ->set('reply', 'Grazie')
        ->call('saveReply');

    Notification::assertNothingSent();
});

it('filters the ratings without a reply', function () {
    $answered = ShopRating::factory()->for($this->shop)->withReply('Grazie')->create(['body' => 'Già risposta']);

    Livewire::actingAs($this->owner)->test(RatingIndex::class, ['shop' => $this->shop])
        ->set('filter', RatingIndex::FILTER_UNANSWERED)
        ->assertSee('Servizio rapido')
        ->assertDontSee('Già risposta');

    expect($answered->exists)->toBeTrue();
});

it('lets the owner report a rating once', function () {
    Livewire::actingAs($this->owner)->test(RatingIndex::class, ['shop' => $this->shop])
        ->call('startReport', $this->rating->ulid)
        ->set('reason', 'fake')
        ->set('note', 'Non è mai stato qui')
        ->call('report')
        ->assertHasNoErrors()
        ->assertSee(__('ratings.public.reported'));

    expect(RatingReport::query()->sole())->reporter_user_id->toBe($this->owner->id)->note->toBe('Non è mai stato qui');
});

it('offers no replies in a health category', function () {
    $clinic = RatingFixtures::shop(health: true);
    $owner = ShopMember::factory()->for($clinic)->owner()->create()->user;
    $rating = ShopRating::factory()->for($clinic)->create(['body' => null]);

    Livewire::actingAs($owner)->test(RatingIndex::class, ['shop' => $clinic])
        ->assertSee(__('ratings.owner.health_intro'))
        ->assertDontSee(__('ratings.owner.reply'))
        ->call('startReply', $rating->ulid)
        ->assertForbidden();
});

it('clears texts and replies when the shop moves to a health category', function () {
    $this->rating->forceFill(['reply_body' => 'Grazie', 'replied_at' => now()])->save();
    $health = Category::factory()->health()->create();

    app(UpdateShopProfile::class)->handle($this->shop, ['name' => $this->shop->name, 'category_id' => $health->id]);

    expect($this->rating->fresh())
        ->body->toBeNull()
        ->reply_body->toBeNull()
        ->stars->toBe($this->rating->stars);
});

it('clears texts and replies when a category becomes a health one', function () {
    $this->actingAs(User::factory()->superAdmin()->create());

    Livewire::test(EditCategory::class, ['record' => $this->shop->category_id])
        ->fillForm(['is_health' => true])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($this->rating->fresh()->body)->toBeNull();
});
