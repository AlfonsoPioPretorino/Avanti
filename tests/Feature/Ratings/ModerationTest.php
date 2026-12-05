<?php

declare(strict_types=1);

use App\Actions\Rating\HideRating;
use App\Actions\Rating\ReportRating;
use App\Actions\Rating\RestoreRating;
use App\Domain\Ratings\RatingSummary;
use App\Domain\Ratings\ShopRatingAggregate;
use App\Enums\RatingReportReason;
use App\Enums\RatingStatus;
use App\Filament\Resources\Ratings\Pages\ListRatings;
use App\Filament\Resources\Ratings\Pages\ViewRating;
use App\Models\AuditLog;
use App\Models\RatingReport;
use App\Models\ShopRating;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\Support\RatingFixtures;

beforeEach(function () {
    $this->shop = RatingFixtures::shop();
    RatingFixtures::ratings($this->shop, [5, 4, 3]);
    $this->rating = ShopRating::query()->withoutGlobalScopes()->where('stars', 3)->sole();
    $this->admin = User::factory()->superAdmin()->create();
});

describe('reports', function () {
    it('files one report per user per rating, without hiding it', function () {
        $reporter = User::factory()->create();

        $report = app(ReportRating::class)->handle($reporter, $this->rating, 'offensive', '  parolacce   nel testo ');

        expect($report->reason)->toBe(RatingReportReason::Offensive)
            ->and($report->note)->toBe('parolacce nel testo')
            ->and($this->rating->fresh()->status)->toBe(RatingStatus::Published)
            ->and(fn () => app(ReportRating::class)->handle($reporter, $this->rating, 'spam', null))
            ->toThrow(ValidationException::class, __('ratings.errors.already_reported'));
    });

    it('refuses unknown reasons, long notes, the author and unverified users', function () {
        $reporter = User::factory()->create();

        expect(fn () => app(ReportRating::class)->handle($reporter, $this->rating, 'boring', null))->toThrow(ValidationException::class)
            ->and(fn () => app(ReportRating::class)->handle($reporter, $this->rating, 'other', str_repeat('x', 256)))->toThrow(ValidationException::class)
            ->and(fn () => app(ReportRating::class)->handle($this->rating->user, $this->rating, 'spam', null))->toThrow(AuthorizationException::class)
            ->and(fn () => app(ReportRating::class)->handle(User::factory()->unverified()->create(), $this->rating, 'spam', null))->toThrow(AuthorizationException::class);
    });

    it('limits reports per user and day', function () {
        $reporter = User::factory()->create();
        $ratings = ShopRating::factory()->count(11)->for($this->shop)->create();

        foreach ($ratings->take(10) as $rating) {
            app(ReportRating::class)->handle($reporter, $rating, 'spam', null);
        }

        expect(fn () => app(ReportRating::class)->handle($reporter, $ratings->last(), 'spam', null))
            ->toThrow(ValidationException::class, __('ratings.errors.too_many_reports'));

        RateLimiter::clear('rating-report:'.$reporter->id);
    });
});

describe('moderation', function () {
    it('hides with a reason: no longer counted, open reports resolved, audited', function () {
        RatingReport::factory()->count(2)->create(['shop_rating_id' => $this->rating->id]);

        expect(app(HideRating::class)->handle($this->admin, $this->rating, 'Linguaggio offensivo'))->toBeTrue();

        $shop = $this->shop->fresh();
        $log = AuditLog::query()->where('action', 'rating.hidden')->sole();

        expect($this->rating->status)->toBe(RatingStatus::Hidden)
            ->and($this->rating->hidden_reason)->toBe('Linguaggio offensivo')
            ->and($this->rating->hidden_by_user_id)->toBe($this->admin->id)
            ->and($shop->rating_count)->toBe(2)
            ->and($shop->rating_avg)->toBe('4.50')
            ->and(RatingReport::query()->whereNull('resolved_at')->count())->toBe(0)
            ->and($log->subject_id)->toBe($this->rating->id)
            ->and($log->changes)->toMatchArray(['reason' => 'Linguaggio offensivo', 'resolved_reports' => 2]);
    });

    it('restores a hidden rating and recounts it', function () {
        app(HideRating::class)->handle($this->admin, $this->rating, 'Errore');
        app(RestoreRating::class)->handle($this->admin, $this->rating, 'Verificata, è legittima');

        expect($this->rating->status)->toBe(RatingStatus::Published)
            ->and($this->rating->hidden_reason)->toBeNull()
            ->and($this->shop->fresh()->rating_count)->toBe(3)
            ->and(AuditLog::query()->where('action', 'rating.restored')->exists())->toBeTrue();
    });

    it('requires a reason and a Super Admin', function () {
        expect(fn () => app(HideRating::class)->handle($this->admin, $this->rating, '  '))->toThrow(ValidationException::class)
            ->and(fn () => app(HideRating::class)->handle(User::factory()->create(), $this->rating, 'x'))->toThrow(AuthorizationException::class)
            ->and(fn () => app(HideRating::class)->handle(User::factory()->superAdmin()->blocked()->create(), $this->rating, 'x'))->toThrow(AuthorizationException::class);
    });

    it('is a no-op when the rating already has the status', function () {
        expect(app(RestoreRating::class)->handle($this->admin, $this->rating, 'x'))->toBeFalse()
            ->and(AuditLog::query()->count())->toBe(0);
    });
});

describe('aggregate', function () {
    it('shows no average below 3 published ratings and excludes hidden ones', function () {
        $shop = RatingFixtures::shop();
        RatingFixtures::ratings($shop, [5, 5]);
        ShopRating::factory()->for($shop)->hidden()->stars(1)->create();
        ShopRatingAggregate::recalculate($shop->id);

        expect($shop->fresh()->rating_count)->toBe(2)
            ->and(RatingSummary::for($shop->fresh())->showsAverage())->toBeFalse();
    });
});

describe('Filament resource', function () {
    beforeEach(fn () => $this->actingAs($this->admin));

    it('is for Super Admins only', function () {
        $this->get('/admin/ratings')->assertOk()->assertSee('Valutazioni');
        $this->get('/admin/ratings/'.$this->rating->ulid)->assertOk();

        $this->actingAs(User::factory()->create())->get('/admin/ratings')->assertForbidden();
        $this->actingAs(User::factory()->superAdmin()->blocked()->create())->get('/admin/ratings')->assertForbidden();
    });

    it('filters the reported ratings', function () {
        RatingReport::factory()->create(['shop_rating_id' => $this->rating->id]);
        $others = ShopRating::query()->withoutGlobalScopes()->whereKeyNot($this->rating->id)->get();

        Livewire::test(ListRatings::class)
            ->filterTable('reported', true)
            ->assertCanSeeTableRecords([$this->rating])
            ->assertCanNotSeeTableRecords($others);
    });

    it('hides and restores from the view page with a required reason', function () {
        Livewire::test(ViewRating::class, ['record' => $this->rating->ulid])
            ->assertActionHidden('restore')
            ->callAction('hide', ['reason' => ''])
            ->assertHasActionErrors(['reason' => 'required']);

        Livewire::test(ViewRating::class, ['record' => $this->rating->ulid])
            ->callAction('hide', ['reason' => 'Dati personali nel testo'])
            ->assertHasNoActionErrors()
            ->assertNotified(__('admin.ratings.hide.done'));

        expect($this->rating->fresh()->status)->toBe(RatingStatus::Hidden);

        Livewire::test(ViewRating::class, ['record' => $this->rating->ulid])
            ->assertActionHidden('hide')
            ->callAction('restore', ['reason' => 'Testo corretto dall’autore'])
            ->assertNotified(__('admin.ratings.restore.done'));

        expect($this->rating->fresh()->status)->toBe(RatingStatus::Published);
    });

    it('dismisses the open reports and keeps the rating published', function () {
        RatingReport::factory()->create(['shop_rating_id' => $this->rating->id]);

        Livewire::test(ViewRating::class, ['record' => $this->rating->ulid])
            ->callAction('dismissReports')
            ->assertNotified(__('admin.ratings.dismiss.done'));

        expect(RatingReport::query()->whereNull('resolved_at')->count())->toBe(0)
            ->and($this->rating->fresh()->status)->toBe(RatingStatus::Published)
            ->and(AuditLog::query()->where('action', 'rating.reports_dismissed')->exists())->toBeTrue();
    });
});
