<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * M13.01 Lock date of a business (SRS R1 Part 1 §5.3 "businesses.lock_date",
 * Part 2b M13.01). The posting service refuses online postings dated on or
 * before it and moves sync and system postings to the next day
 * (BR-M13.11-04). Empty = nothing locked. The page that sets it (PG-A61
 * "হিসাব বন্ধ", owner only) is not built in this batch.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('businesses', function (Blueprint $table) {
            $table->date('lock_date')->nullable()->after('status');
        });
    }

    public function down(): void
    {
        Schema::table('businesses', function (Blueprint $table) {
            $table->dropColumn('lock_date');
        });
    }
};
