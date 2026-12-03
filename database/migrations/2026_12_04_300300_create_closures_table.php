<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Whole-day shop closures: shop-local dates, both ends inclusive. `source` = App\Enums\ClosureSource.
        Schema::create('closures', function (Blueprint $table) {
            $table->id();
            $table->foreignId('shop_id')->constrained()->cascadeOnDelete();
            $table->date('starts_on');
            $table->date('ends_on');
            $table->string('reason')->nullable();
            $table->string('source', 20)->default('manual');
            $table->timestamps();

            $table->index(['shop_id', 'ends_on', 'starts_on']);
            $table->index(['shop_id', 'source', 'starts_on']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('closures');
    }
};
