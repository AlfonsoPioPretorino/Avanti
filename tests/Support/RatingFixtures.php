<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Domain\Ratings\ShopRatingAggregate;
use App\Enums\AppointmentStatus;
use App\Models\Appointment;
use App\Models\Category;
use App\Models\Customer;
use App\Models\Shop;
use App\Models\ShopRating;
use App\Models\User;
use Carbon\CarbonImmutable;

/** Builders for the ratings tests (docs/09-RATINGS.md). */
final class RatingFixtures
{
    /** A completed visit of the user at the shop (their customer profile there is created or reused). */
    public static function visit(Shop $shop, User $user, CarbonImmutable|string $start, AppointmentStatus $status = AppointmentStatus::Completed): Appointment
    {
        $customer = Customer::query()->withoutGlobalScopes()->where('shop_id', $shop->id)->where('user_id', $user->id)->first()
            ?? Customer::factory()->for($shop)->forUser($user)->create();

        return Appointment::factory()
            ->forCustomer($customer)
            ->at(is_string($start) ? CarbonImmutable::parse($start, 'UTC') : $start)
            ->status($status)
            ->create();
    }

    /** A public shop (published + active), optionally in a health category. */
    public static function shop(bool $health = false): Shop
    {
        $factory = Shop::factory()->published();

        return $health
            ? $factory->for(Category::factory()->health())->create()
            : $factory->create();
    }

    /**
     * Published ratings with the given stars (one new user each), aggregate recalculated.
     *
     * @param  list<int>  $stars
     */
    public static function ratings(Shop $shop, array $stars): void
    {
        foreach ($stars as $value) {
            ShopRating::factory()->for($shop)->stars($value)->create();
        }

        ShopRatingAggregate::recalculate($shop->id);
        $shop->refresh();
    }

    /** Aggregate recalculated after ratings were made with the factory (the actions always keep it in step). */
    public static function sync(Shop $shop): Shop
    {
        ShopRatingAggregate::recalculate($shop->id);

        return $shop->refresh();
    }
}
