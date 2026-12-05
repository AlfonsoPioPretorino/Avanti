<?php

declare(strict_types=1);

use App\Domain\Analytics\AnalyticsPeriod;
use App\Domain\Analytics\ShopAnalytics;
use App\Domain\Inventory\LowStock;
use App\Enums\AppointmentStatus;
use App\Models\Appointment;
use App\Models\Product;
use App\Models\RatingReport;
use App\Models\Sale;
use App\Models\Service;
use App\Models\Shop;
use App\Models\ShopMember;
use App\Models\ShopRating;
use App\Models\StockMovement;
use App\Models\User;
use App\Models\WorkingHour;
use Carbon\CarbonImmutable;
use Database\Seeders\DemoSeeder;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;

afterEach(function () {
    CarbonImmutable::setTestNow();
    DemoSeeder::$imagesPath = null;
});

/** A small PNG made with GD (no binary fixtures in the repo). */
function demoPng(string $path, int $width, int $height): void
{
    $image = imagecreatetruecolor($width, $height);
    imagefill($image, 0, 0, (int) imagecolorallocate($image, 194, 55, 46));
    imagepng($image, $path);
    imagedestroy($image);
}

it('seeds 2 customers without a shop and the demo shops with an owner and a collaborator, booked this week and next', function () {
    CarbonImmutable::setTestNow(CarbonImmutable::parse('2027-03-10 08:00', 'UTC')); // Wednesday
    Notification::fake();
    Storage::fake('public');

    // Images for one shop only: logo, cover, 2 gallery photos, the owner's photo (no collaborator photo).
    $images = sys_get_temp_dir().'/avanti-demo-images-'.uniqid();
    mkdir($images.'/barberia-garganica', 0777, true);
    demoPng($images.'/barberia-garganica/logo.png', 300, 300);
    demoPng($images.'/barberia-garganica/cover.png', 1200, 500);
    demoPng($images.'/barberia-garganica/gallery-1.png', 800, 600);
    demoPng($images.'/barberia-garganica/gallery-2.png', 800, 600);
    demoPng($images.'/barberia-garganica/staff-owner.png', 400, 400);
    DemoSeeder::$imagesPath = $images;
    $shopCount = count(DemoSeeder::shops());

    $this->seed(DemoSeeder::class);

    $users = User::query()->where('email', 'like', '%@'.DemoSeeder::EMAIL_DOMAIN)->get();
    $members = $users->filter(fn (User $user): bool => ShopMember::query()->withoutGlobalScopes()->where('user_id', $user->id)->exists());
    $raters = array_map(fn (array $person): string => $person[2].'@'.DemoSeeder::EMAIL_DOMAIN, DemoSeeder::RATERS);
    expect($users)->toHaveCount(2 + count($raters) + 2 * $shopCount)
        ->and($members)->toHaveCount(2 * $shopCount)
        ->and($users->diff($members)->pluck('email')->sort()->values()->all())
        ->toBe(collect(['giulia.bianchi@demo.avanti.test', 'luca.verdi@demo.avanti.test', ...$raters])->sort()->values()->all());

    $shops = Shop::query()->withoutGlobalScopes()->get();
    expect($shops)->toHaveCount($shopCount)
        ->and($shops->every(fn (Shop $shop): bool => $shop->is_published && $shop->latitude !== null))->toBeTrue()
        ->and($shops->where('city', 'San Nicandro Garganico'))->toHaveCount(4);

    // Images: stored through the upload actions for the shop that has a folder, nothing for the others.
    $garganica = $shops->firstWhere('slug', 'barberia-garganica');
    expect($garganica->logo_path)->not->toBeNull()
        ->and($garganica->cover_path)->not->toBeNull()
        ->and($garganica->photos()->count())->toBe(2)
        ->and($garganica->owners()->first()->photo_path)->not->toBeNull()
        ->and($garganica->members()->where('role', 'staff')->first()->photo_path)->toBeNull()
        ->and($shops->where('slug', '!=', 'barberia-garganica')->every(fn (Shop $shop): bool => $shop->logo_path === null))->toBeTrue();
    Storage::disk('public')->assertExists($garganica->logo_path);
    foreach ($members as $member) {
        expect(ShopMember::query()->withoutGlobalScopes()->where('user_id', $member->id)->count())->toBe(1);
    }

    // Each shop: an owner and a collaborator (staff, own hours, only some services), both booked.
    foreach ($shops as $shop) {
        $staff = ShopMember::query()->withoutGlobalScopes()->where('shop_id', $shop->id)->get();
        expect($staff->pluck('role')->map->value->sort()->values()->all())->toBe(['owner', 'staff']);

        $collaborator = $staff->firstWhere('role.value', 'staff');
        expect(Appointment::query()->withoutGlobalScopes()->where('shop_member_id', $collaborator->id)->count())->toBeGreaterThan(0)
            ->and(WorkingHour::query()->withoutGlobalScopes()->where('shop_member_id', $collaborator->id)->exists())->toBeTrue()
            ->and(Service::query()->withoutGlobalScopes()->where('shop_id', $shop->id)->whereDoesntHave('staff', fn ($q) => $q->whereKey($collaborator->id))->exists())->toBeTrue();
    }

    $appointments = Appointment::query()->withoutGlobalScopes()->get();
    // History: HISTORY_WEEKS (16) weeks before Monday of this week, for the statistics page.
    $historyStart = CarbonImmutable::parse('2026-11-16', 'Europe/Rome')->utc();
    $monday = CarbonImmutable::parse('2027-03-08', 'Europe/Rome')->utc();
    $sundayEnd = CarbonImmutable::parse('2027-03-22', 'Europe/Rome')->utc();
    expect($appointments->every(fn (Appointment $a): bool => $a->starts_at->greaterThanOrEqualTo($historyStart) && $a->starts_at->lessThan($sundayEnd)))->toBeTrue()
        ->and($appointments->filter(fn (Appointment $a): bool => $a->starts_at->lessThan($monday))->every(fn (Appointment $a): bool => ! $a->status->isActive()))->toBeTrue()
        ->and($appointments->filter(fn (Appointment $a): bool => $a->starts_at->isPast())->count())->toBeGreaterThan(0)
        ->and($appointments->filter(fn (Appointment $a): bool => $a->starts_at->isFuture())->count())->toBeGreaterThan(10)
        ->and($appointments->contains(fn (Appointment $a): bool => $a->status === AppointmentStatus::Pending))->toBeTrue();

    foreach ($shops as $shop) {
        expect($appointments->where('shop_id', $shop->id)->count())->toBeGreaterThan(10);

        // The statistics page has something in every section: last 90 days and lapsed customers (60 days).
        $report = (new ShopAnalytics($shop, AnalyticsPeriod::preset('90', 'Europe/Rome')))->compute();
        expect($report['summary']['visits'])->toBeGreaterThan(50)
            ->and($report['summary']['new_customers'])->toBeGreaterThan(0)
            ->and($report['summary']['returning_customers'])->toBeGreaterThan(0)
            ->and($report['summary']['no_shows'])->toBeGreaterThan(0)
            ->and($report['summary']['average_interval_days'])->not->toBeNull()
            ->and(count($report['top_by_value']))->toBeGreaterThan(5)
            ->and($report['services'])->not->toBeEmpty()
            ->and($report['lapsed']['total'])->toBeGreaterThan(0);
    }

    // Demo accounts can still book online: below the shop's max future bookings.
    foreach ($shops as $shop) {
        $limit = $shop->booking_settings->maxFutureBookingsPerCustomer;
        $perCustomer = Appointment::query()->withoutGlobalScopes()->where('shop_id', $shop->id)
            ->whereIn('status', [AppointmentStatus::Pending->value, AppointmentStatus::Confirmed->value])
            ->where('starts_at', '>', now())
            ->whereHas('customer', fn ($q) => $q->withoutGlobalScopes()->whereNotNull('user_id'))
            ->selectRaw('customer_id, count(*) as n')->groupBy('customer_id')->pluck('n');
        expect($perCustomer->max() ?? 0)->toBeLessThan($limit);
    }

    // Inventory: products with a consistent ledger, sales (some linked to appointments), a low-stock product.
    $assertInventory = function () use ($shops): void {
        foreach ($shops as $shop) {
            $products = Product::query()->withoutGlobalScopes()->where('shop_id', $shop->id)->get();
            expect($products)->toHaveCount(count(DemoSeeder::PRODUCTS[$shop->slug]))
                ->and(Sale::query()->withoutGlobalScopes()->where('shop_id', $shop->id)->whereNotNull('appointment_id')->exists())->toBeTrue()
                ->and(LowStock::for($shop)->isEmpty())->toBeFalse();

            foreach ($products as $product) {
                expect((int) StockMovement::query()->withoutGlobalScopes()->where('product_id', $product->id)->sum('quantity'))->toBe($product->stock_quantity);
            }
        }
    };
    $assertInventory();
    $sales = Sale::query()->withoutGlobalScopes()->count();

    // Ratings (docs/09-RATINGS.md): aggregates match, health shops stars only, one reply, one report.
    $assertRatings = function () use ($shops): void {
        foreach ($shops as $shop) {
            $expected = DemoSeeder::RATINGS[$shop->slug] ?? [];
            $shop->refresh();

            expect($shop->rating_count)->toBe(count($expected), $shop->slug);
        }

        $clinic = $shops->firstWhere('slug', 'fisioterapia-del-gargano');
        expect(ShopRating::query()->withoutGlobalScopes()->where('shop_id', $clinic->id)->whereNotNull('body')->exists())->toBeFalse()
            ->and(ShopRating::query()->withoutGlobalScopes()->whereNotNull('reply_body')->count())->toBe(3)
            ->and(RatingReport::query()->count())->toBe(1)
            ->and($shops->firstWhere('slug', 'barberia-garganica')->fresh()->rating_avg)->toBe('4.25');
    };
    $assertRatings();

    // Re-runnable: same users and shops, appointments and inventory history rebuilt.
    $this->seed(DemoSeeder::class);

    expect(User::query()->count())->toBe($users->count())
        ->and(Shop::query()->withoutGlobalScopes()->count())->toBe($shopCount)
        ->and($garganica->photos()->count())->toBe(2)   // images are not added twice
        ->and(Sale::query()->withoutGlobalScopes()->count())->toBe($sales);
    $assertInventory();
    $assertRatings();
    Notification::assertNothingSent();

    File::deleteDirectory($images);
});
