<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Products sold by a shop (inventory). Money in integer cents, price VAT included.
        Schema::create('products', function (Blueprint $table) {
            $table->id();
            $table->ulid('ulid')->unique();
            $table->foreignId('shop_id')->constrained()->cascadeOnDelete();
            $table->string('name', 120);
            $table->string('category', 80)->nullable();
            $table->string('sku', 64)->nullable();
            $table->string('barcode', 64)->nullable();
            // Purchase cost (owner only, never shown to staff) and selling price incl. VAT.
            $table->unsignedInteger('cost_cents')->nullable();
            $table->unsignedInteger('price_cents');
            $table->decimal('vat_rate', 4, 2)->default(22.00);
            // Kept in step with the stock_movements ledger by App\Domain\Inventory\StockLedger only.
            // Unsigned: stock never goes below zero (sales beyond the stock are refused).
            $table->unsignedInteger('stock_quantity')->default(0);
            // Null = no low-stock alert for this product.
            $table->unsignedInteger('low_stock_threshold')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            // Soft delete: sale lines and movements keep referencing the product.
            $table->softDeletes();

            // MySQL allows many NULLs under these unique indexes (products without SKU/barcode).
            $table->unique(['shop_id', 'sku']);
            $table->unique(['shop_id', 'barcode']);
            $table->index(['shop_id', 'is_active', 'name']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('products');
    }
};
