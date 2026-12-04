<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Reassignments in the history: the member before and after (only when it changed).
        Schema::table('appointment_status_changes', function (Blueprint $table) {
            $table->foreignId('old_shop_member_id')->nullable()->after('new_starts_at')->constrained('shop_members')->nullOnDelete();
            $table->foreignId('new_shop_member_id')->nullable()->after('old_shop_member_id')->constrained('shop_members')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('appointment_status_changes', function (Blueprint $table) {
            $table->dropConstrainedForeignId('new_shop_member_id');
            $table->dropConstrainedForeignId('old_shop_member_id');
        });
    }
};
