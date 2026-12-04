<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // A recorded product sale (no payment processing). Customer and appointment are optional, same shop.
        Schema::create('sales', function (Blueprint $table) {
            $table->id();
            $table->ulid('ulid')->unique();
            $table->foreignId('shop_id')->constrained()->cascadeOnDelete();
            $table->foreignId('customer_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('appointment_id')->nullable()->constrained()->nullOnDelete();
            // Seller; members are deactivated, never deleted. Null for an impersonating Super Admin.
            $table->foreignId('shop_member_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('created_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('payment_method', 16)->nullable();
            // Sum of the lines at sale time (integer cents, VAT included). Returns do not change it.
            $table->unsignedInteger('total_cents');
            $table->string('note', 255)->nullable();
            $table->dateTime('sold_at');
            $table->timestamps();

            $table->index(['shop_id', 'sold_at']);
            $table->index(['shop_member_id', 'sold_at']);
            $table->index(['customer_id', 'sold_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sales');
    }
};
