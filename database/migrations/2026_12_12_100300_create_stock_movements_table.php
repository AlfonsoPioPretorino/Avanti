<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Append-only stock ledger: products.stock_quantity always equals the sum of `quantity` per product,
        // and `stock_after` is the stock right after the movement (written under the product row lock).
        Schema::create('stock_movements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('shop_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->constrained()->restrictOnDelete();
            $table->string('type', 16);
            // Signed delta: positive for loads and returns, negative for sales, either for adjustments.
            $table->integer('quantity');
            $table->unsignedInteger('stock_after');
            // Purchase cost per unit for loads (owner only).
            $table->unsignedInteger('unit_cost_cents')->nullable();
            $table->foreignId('sale_item_id')->nullable()->constrained()->nullOnDelete();
            $table->string('note', 255)->nullable();
            $table->foreignId('created_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('created_at');

            $table->index(['product_id', 'id']);
            $table->index(['shop_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('stock_movements');
    }
};
