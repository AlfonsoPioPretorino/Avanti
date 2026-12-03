<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Per-shop customer profile. user_id null = guest created by the shop (no account).
        Schema::create('customers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('shop_id')->constrained()->cascadeOnDelete();
            $table->ulid('ulid')->unique();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('first_name', 80);
            $table->string('last_name', 80)->nullable();
            $table->string('email')->nullable();
            $table->string('phone', 20)->nullable();
            // Private to the shop. Never clinical data (UI shows a warning for health categories).
            $table->text('notes')->nullable();
            $table->unsignedInteger('no_show_count')->default(0);
            $table->timestamps();
            $table->softDeletes();

            // MySQL allows many NULL user_id rows (guests) under this unique index.
            $table->unique(['shop_id', 'user_id']);
            $table->index(['shop_id', 'last_name', 'first_name']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('customers');
    }
};
