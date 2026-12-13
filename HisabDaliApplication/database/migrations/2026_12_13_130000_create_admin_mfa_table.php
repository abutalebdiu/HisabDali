<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * M24.01 The second sign-in step for admins: a time-based code from an
 * authenticator app (TOTP, RFC 6238) and 10 single-use recovery codes.
 * The secret is stored encrypted; recovery codes only as hashes.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('admin_mfa', function (Blueprint $table) {
            $table->foreignUuid('user_id')->primary()->constrained('users')->cascadeOnDelete();
            $table->text('secret');
            $table->timestamp('confirmed_at')->nullable();
            // The 30-second step of the last accepted code: a code is never accepted twice (FR-M24.01-02).
            $table->bigInteger('last_used_step')->nullable();
            $table->json('recovery_codes')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('admin_mfa');
    }
};
