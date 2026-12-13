<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * M02.01 Business profile: the business's own settings (document language,
 * owner approval for reversals, low-stock alert), kept as JSON like the
 * SRS `settings` keys (FR-M02.01-04). Only known keys are saved.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('businesses', function (Blueprint $table) {
            $table->json('settings')->nullable()->after('lng');
        });
    }

    public function down(): void
    {
        Schema::table('businesses', function (Blueprint $table) {
            $table->dropColumn('settings');
        });
    }
};
