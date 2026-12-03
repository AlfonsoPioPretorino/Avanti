<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Weekly shop opening hours as local wall-clock TIME in the shop timezone (docs/03-DATA-MODEL.md).
        // Several rows per day are allowed (e.g. 09:00–13:00 and 15:00–19:30); no row = closed that day.
        Schema::create('opening_hours', function (Blueprint $table) {
            $table->id();
            $table->foreignId('shop_id')->constrained()->cascadeOnDelete();
            $table->unsignedTinyInteger('day_of_week'); // ISO: 1 = Monday … 7 = Sunday
            $table->time('opens_at');
            $table->time('closes_at');
            $table->timestamps();

            $table->index(['shop_id', 'day_of_week']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('opening_hours');
    }
};
