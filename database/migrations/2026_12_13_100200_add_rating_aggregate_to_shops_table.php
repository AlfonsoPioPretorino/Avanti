<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Denormalised aggregate of the shop's PUBLISHED ratings (docs/09-RATINGS.md §8), kept by
 * App\Domain\Ratings\ShopRatingAggregate under a shop row lock. Used by cards and the "Più votati" sort.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('shops', function (Blueprint $table) {
            $table->unsignedInteger('rating_count')->default(0)->after('booking_settings');
            $table->decimal('rating_avg', 3, 2)->nullable()->after('rating_count');
        });
    }

    public function down(): void
    {
        Schema::table('shops', function (Blueprint $table) {
            $table->dropColumn(['rating_count', 'rating_avg']);
        });
    }
};
