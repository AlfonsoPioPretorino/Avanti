<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Optional time range of a closure: shop-local wall clock, half-open [from_time, to_time), applied on
        // every day of starts_on … ends_on. Both null = closed all day (the original behaviour).
        Schema::table('closures', function (Blueprint $table) {
            $table->time('from_time')->nullable()->after('ends_on');
            $table->time('to_time')->nullable()->after('from_time');
        });
    }

    public function down(): void
    {
        Schema::table('closures', function (Blueprint $table) {
            $table->dropColumn(['from_time', 'to_time']);
        });
    }
};
