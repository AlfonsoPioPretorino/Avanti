<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('name');
        });

        Schema::table('users', function (Blueprint $table) {
            $table->string('first_name')->after('id');
            $table->string('last_name')->after('first_name');
            $table->string('phone', 20)->nullable()->after('email_verified_at');
            $table->boolean('is_super_admin')->default(false)->after('password');
            $table->string('locale', 5)->default('it')->after('is_super_admin');
            $table->boolean('notify_reminders')->default(true)->after('locale');
            $table->dateTime('blocked_at')->nullable()->after('notify_reminders');
            $table->softDeletes();
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropSoftDeletes();
            $table->dropColumn(['first_name', 'last_name', 'phone', 'is_super_admin', 'locale', 'notify_reminders', 'blocked_at']);
            $table->string('name')->after('id');
        });
    }
};
