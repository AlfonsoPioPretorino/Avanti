<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Preference for the "Com'è andata?" e-mail after a visit and for the owner-reply e-mail
 * (docs/09-RATINGS.md §5). On by default: a service message tied to the visit, with an opt-out.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->boolean('notify_rating_invitations')->default(true)->after('notify_reminders');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('notify_rating_invitations');
        });
    }
};
