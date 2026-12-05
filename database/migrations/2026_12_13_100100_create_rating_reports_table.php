<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * "Segnala" on a rating (docs/09-RATINGS.md §6). Platform table (not tenant-owned): reports come from
 * owners and from any logged-in user, and only the Super Admin resolves them.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('rating_reports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('shop_rating_id')->constrained()->cascadeOnDelete();
            $table->foreignId('reporter_user_id')->constrained('users')->cascadeOnDelete();
            $table->string('reason', 32);
            $table->string('note', 255)->nullable();
            $table->dateTime('resolved_at')->nullable();
            $table->foreignId('resolved_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('created_at')->nullable();

            $table->unique(['shop_rating_id', 'reporter_user_id']);
            $table->index(['reporter_user_id', 'created_at']);
            $table->index(['resolved_at', 'shop_rating_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('rating_reports');
    }
};
