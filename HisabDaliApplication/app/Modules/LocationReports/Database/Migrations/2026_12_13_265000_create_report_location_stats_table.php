<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M23.04 Platform figures by area (SRS R1 Part 5a, data dictionary
 * "report_location_stats"). Written by hand. No business_id and no business
 * name: only the nightly job (LocationStatsJob) writes it, replacing all
 * rows of a period in one transaction; only the admin page reads it.
 *
 * STAND-IN: the SRS keeps one "locations" table; here the tree is five
 * tables (divisions, districts, upazilas, unions, villages), so location_id
 * has no foreign key and location_type names the level (division, district,
 * upazila, union). business_type_key is businesses.type (no FK, so a
 * retired type keeps its old rows).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('report_location_stats', function (Blueprint $table) {
            $table->id();
            $table->string('period_kind', 10);
            $table->string('period_key', 16);
            $table->uuid('location_id');
            $table->string('location_type', 20);
            $table->string('business_type_key', 40);
            $table->string('metric', 60);
            $table->string('dimension', 80)->default('');
            $table->decimal('value', 18, 4);
            $table->integer('business_count');
            $table->timestampTz('computed_at');

            $table->unique(['period_kind', 'period_key', 'location_id', 'business_type_key', 'metric', 'dimension'], 'report_location_stats_unique');
            $table->index(['period_kind', 'period_key', 'location_type', 'metric'], 'report_location_stats_lookup');
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE report_location_stats ADD CONSTRAINT report_location_stats_kind_check CHECK (period_kind IN ('month', 'season', 'crop_year'))");
            DB::statement("ALTER TABLE report_location_stats ADD CONSTRAINT report_location_stats_type_check CHECK (location_type IN ('division', 'district', 'upazila', 'union'))");
            DB::statement('ALTER TABLE report_location_stats ADD CONSTRAINT report_location_stats_value_check CHECK (value >= 0 AND business_count >= 0)');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('report_location_stats');
    }
};
