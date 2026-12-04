<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Maps & "near me" (docs/03-DATA-MODEL.md): `latitude`/`longitude` already exist on shops. This adds where
 * the pin comes from (geocoded from the address or placed by the owner) and the index used by the
 * bounding-box prefilter of the distance search.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('shops', function (Blueprint $table) {
            $table->string('location_source', 10)->nullable()->after('longitude');
            $table->index(['latitude', 'longitude']);
        });
    }

    public function down(): void
    {
        Schema::table('shops', function (Blueprint $table) {
            $table->dropIndex(['latitude', 'longitude']);
            $table->dropColumn('location_source');
        });
    }
};
