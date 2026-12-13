<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Users sign in with a Bangladeshi mobile number and a password (SRS M01.01,
 * M01.02; OI-12). E-mail is optional. The number is stored as +8801XXXXXXXXX
 * (BR-TXT-04). District and upazila are taken once at sign-up (M03.10).
 * Primary key is a UUID like every other table (SRS Part 1 D-4).
 *
 * Changed on 13 December 2026 (before any deployment) from Laravel's e-mail
 * login: run "php artisan migrate:fresh" on a development database.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('users', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('name', 100);
            $table->string('mobile', 20)->unique();
            $table->timestamp('mobile_verified_at')->nullable();
            $table->string('email', 255)->nullable()->unique();
            $table->string('password');
            $table->string('district', 30)->nullable();
            $table->string('upazila', 60)->nullable();
            // active, locked (admin locked it, M24.02) or deleted (M01.05).
            $table->string('status', 20)->default('active');
            $table->string('locale', 2)->default('bn');
            // FR-UI-13: light or dark, and one main colour.
            $table->string('ui_theme', 10)->default('light');
            $table->string('ui_color', 20)->default('emerald');
            $table->timestamp('last_login_at')->nullable();
            $table->rememberToken();
            $table->timestamps();
        });

        Schema::create('password_reset_tokens', function (Blueprint $table) {
            $table->string('mobile', 20)->primary();
            $table->string('token');
            $table->timestamp('created_at')->nullable();
        });

        Schema::create('sessions', function (Blueprint $table) {
            $table->string('id')->primary();
            $table->foreignUuid('user_id')->nullable()->index();
            $table->string('ip_address', 45)->nullable();
            $table->text('user_agent')->nullable();
            $table->longText('payload');
            $table->integer('last_activity')->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('users');
        Schema::dropIfExists('password_reset_tokens');
        Schema::dropIfExists('sessions');
    }
};
