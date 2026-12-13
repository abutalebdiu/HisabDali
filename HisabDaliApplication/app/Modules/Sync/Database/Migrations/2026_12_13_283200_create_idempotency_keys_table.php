<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * M25.03 / FR-ID-04 Web Idempotency-Key answers (SRS R1 Part 1
 * "idempotency_keys"). Added by hand. One row per (user, key): the hash of
 * the request body and the answer given, kept web_key_hours (24) hours.
 * Written by App\Modules\Sync\Middleware\IdempotentRequest: a repeat with the
 * same body gets the stored answer (meta.replayed); a different body gets
 * ID_CONFLICT (FR-M25.03-06). status_code NULL = the first request is still
 * running (a double click arriving meanwhile waits for it).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('idempotency_keys', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('key');
            $table->foreignUuid('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignUuid('business_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('method', 8);
            $table->string('path', 250);
            $table->char('request_hash', 64);
            $table->unsignedSmallInteger('status_code')->nullable();
            $table->jsonb('response')->nullable();
            $table->timestamp('expires_at');
            $table->timestamps();

            $table->unique(['user_id', 'key']);
            $table->index(['expires_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('idempotency_keys');
    }
};
