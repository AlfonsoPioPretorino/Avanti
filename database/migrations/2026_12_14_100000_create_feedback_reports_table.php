<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Pilot feedback reports (docs/10-PILOT-FEEDBACK.md §9). Platform table, Super Admin only: no BelongsToShop,
 * `shop_id` is just the context the report was sent from. Pruned 180 days after creation.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('feedback_reports', function (Blueprint $table) {
            $table->id();
            $table->ulid('ulid')->unique();
            $table->string('type', 16);
            $table->string('status', 16)->default('new');
            $table->text('description');
            $table->string('reporter_name', 100)->nullable();
            $table->string('reporter_email', 255)->nullable();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('reporter_role', 10);
            $table->foreignId('shop_id')->nullable()->constrained()->nullOnDelete();
            $table->string('page_url', 2048)->nullable();
            $table->string('user_agent', 512)->nullable();
            $table->string('viewport', 20)->nullable();
            $table->string('language', 20)->nullable();
            $table->string('app_version', 40)->nullable();
            $table->boolean('include_trail')->default(true);
            $table->json('server_trail')->nullable();
            $table->json('browser_trail')->nullable();
            $table->string('screenshot_path')->nullable();
            $table->text('admin_notes')->nullable();
            $table->dateTime('status_changed_at')->nullable();
            $table->timestamps();

            $table->index(['status', 'created_at']);
            $table->index('created_at');
            $table->index('user_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('feedback_reports');
    }
};
