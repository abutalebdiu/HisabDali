<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M35.04 May people write to the owner from the page of a code? On the code
 * itself: null = as set for the kind. Stickers that hang somewhere already
 * stay as they were, so theirs is off until the owner switches it on. Added
 * by hand (batch 23).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('qr_codes', fn (Blueprint $table) => $table->boolean('messages')->nullable());
        Schema::table('qr_show_settings', fn (Blueprint $table) => $table->boolean('messages')->nullable());
        DB::table('qr_codes')->update(['messages' => false]);
    }

    public function down(): void
    {
        Schema::table('qr_show_settings', fn (Blueprint $table) => $table->dropColumn('messages'));
        Schema::table('qr_codes', fn (Blueprint $table) => $table->dropColumn('messages'));
    }
};
