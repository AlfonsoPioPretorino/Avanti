<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Verified shop ratings (docs/09-RATINGS.md §8). Tenant-owned (`shop_id`), but the rating belongs to the
 * user's account: one per user per shop, deleted with the account (DeleteAccount), never by the shop.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('shop_ratings', function (Blueprint $table) {
            $table->id();
            $table->ulid('ulid')->unique();
            $table->foreignId('shop_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('customer_id')->nullable()->constrained()->nullOnDelete();
            // The last completed visit the rating refers to.
            $table->foreignId('appointment_id')->nullable()->constrained()->nullOnDelete();
            $table->dateTime('visited_at');
            $table->unsignedTinyInteger('stars');
            $table->text('body')->nullable();
            $table->dateTime('edited_at')->nullable();
            $table->string('status', 16)->default('published');
            $table->string('hidden_reason', 255)->nullable();
            $table->foreignId('hidden_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('hidden_at')->nullable();
            $table->text('reply_body')->nullable();
            $table->foreignId('reply_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('replied_at')->nullable();
            $table->dateTime('reply_edited_at')->nullable();
            $table->timestamps();

            $table->unique(['shop_id', 'user_id']);
            $table->index(['shop_id', 'status', 'created_at']);
            $table->index('user_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('shop_ratings');
    }
};
