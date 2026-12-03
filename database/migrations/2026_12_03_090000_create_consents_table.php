<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Append-only GDPR consent log: a withdrawal is a new row with granted = false.
 *
 * user_id cascades on delete: users are soft-deleted and anonymised (the row stays, so the
 * consent history stays too); a hard delete only happens when the person must be erased
 * completely, and then their consent rows must go with them.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('consents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('type', 20);
            $table->boolean('granted');
            $table->string('document_version', 32);
            $table->string('ip', 45)->nullable();
            $table->string('user_agent')->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['user_id', 'type', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('consents');
    }
};
