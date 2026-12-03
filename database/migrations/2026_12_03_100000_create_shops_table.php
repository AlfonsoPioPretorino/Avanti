<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('shops', function (Blueprint $table) {
            $table->id();
            $table->ulid('ulid')->unique();
            $table->foreignId('category_id')->constrained()->restrictOnDelete();
            $table->string('name');
            $table->string('slug')->unique();
            $table->text('description')->nullable();
            $table->string('status', 20)->default('draft')->index();
            $table->boolean('is_published')->default(false);

            $table->string('address_line')->nullable();
            $table->string('postal_code', 10)->nullable();
            $table->string('city')->nullable();
            $table->char('province', 2)->nullable();
            $table->char('country', 2)->default('IT');
            $table->decimal('latitude', 10, 7)->nullable();
            $table->decimal('longitude', 10, 7)->nullable();

            $table->string('phone', 20)->nullable();
            $table->string('email')->nullable();
            $table->string('website')->nullable();
            $table->json('social_links')->nullable();

            $table->string('logo_path')->nullable();
            $table->string('cover_path')->nullable();
            $table->char('accent_color', 7)->nullable();
            $table->string('timezone')->default('Europe/Rome');

            $table->string('legal_name')->nullable();
            $table->string('vat_number', 11)->nullable();
            $table->string('tax_code', 16)->nullable();
            $table->string('pec')->nullable();
            $table->string('sdi_code', 7)->nullable();

            $table->json('booking_settings');
            $table->string('plan_code')->default('free');

            $table->timestamps();
            $table->softDeletes();

            // Public search: published + active shops filtered by city.
            $table->index(['is_published', 'status', 'city']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('shops');
    }
};
