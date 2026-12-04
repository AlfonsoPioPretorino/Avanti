<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Customer analytics (App\Domain\Analytics\ShopAnalytics): first and last visit per customer of a shop
        // (`WHERE shop_id = ? AND status = 'completed' GROUP BY customer_id` with MIN/MAX(starts_at)) are read
        // from this index alone, without touching the rows. Period metrics use (shop_id, starts_at).
        Schema::table('appointments', function (Blueprint $table) {
            $table->index(['shop_id', 'status', 'customer_id', 'starts_at'], 'appointments_shop_status_customer_index');
        });
    }

    public function down(): void
    {
        Schema::table('appointments', function (Blueprint $table) {
            $table->dropIndex('appointments_shop_status_customer_index');
        });
    }
};
