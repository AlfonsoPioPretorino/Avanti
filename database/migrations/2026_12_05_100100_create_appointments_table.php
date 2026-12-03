<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('appointments', function (Blueprint $table) {
            $table->id();
            $table->ulid('ulid')->unique();
            $table->foreignId('shop_id')->constrained()->cascadeOnDelete();
            $table->foreignId('customer_id')->constrained()->restrictOnDelete();
            // Services and members are soft-deleted / deactivated, never removed while referenced.
            $table->foreignId('service_id')->constrained()->restrictOnDelete();
            $table->foreignId('shop_member_id')->constrained()->restrictOnDelete();
            // UTC. starts/ends = service time; blocked_* include buffers and drive overlap checks.
            $table->dateTime('starts_at');
            $table->dateTime('ends_at');
            $table->dateTime('blocked_starts_at');
            $table->dateTime('blocked_ends_at');
            $table->string('status', 32);
            $table->string('source', 16);
            $table->text('customer_note')->nullable();
            $table->text('internal_note')->nullable();
            // Snapshots taken at booking time (money in integer cents, VAT included).
            $table->unsignedInteger('price_cents')->nullable();
            $table->decimal('vat_rate', 4, 2);
            $table->string('service_name', 120);
            $table->unsignedSmallInteger('duration_minutes');
            $table->string('cancellation_reason')->nullable();
            $table->dateTime('reminder_sent_at')->nullable();
            $table->foreignId('created_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['shop_member_id', 'blocked_starts_at', 'blocked_ends_at'], 'appointments_member_blocked_index');
            $table->index(['shop_id', 'starts_at']);
            $table->index(['customer_id', 'starts_at']);
            $table->index(['status', 'starts_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('appointments');
    }
};
