<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M26.04 (batch 49): when a person said whether they are 18. Empty = never
 * asked: is_minor was false for everybody without a question, so false alone
 * says nothing. Who is marked as under 18 already has said so. Added by hand.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->timestampTz('age_asked_at')->nullable();
        });

        DB::table('users')->where('is_minor', true)->update(['age_asked_at' => DB::raw('created_at')]);
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('age_asked_at');
        });
    }
};
