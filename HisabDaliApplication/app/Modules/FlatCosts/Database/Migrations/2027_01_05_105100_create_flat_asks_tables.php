<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M50.03, M50.04 What was asked from the flats (batch 31, by hand). The due
 * itself is a levy of FlatCharges (Levies, by levy_id); here stands what it was
 * for, so a reading of a meter is asked for once.
 * flat_asks: money for a big repair from all flats. flat_meter_dues: what the
 * sub-meter of a flat used. Written by App\Modules\FlatCosts\Support\FlatAsks
 * only.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('flat_asks', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            // The big repair (community_works, whose id is that of the operation); empty = something else.
            $table->foreignUuid('operation_id')->nullable()->constrained('operations')->nullOnDelete();
            $table->string('title', 120);
            // equal, size
            $table->string('way', 10);
            // The key of the form, too: a form sent twice asks once.
            $table->uuid('levy_id');
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['business_id', 'levy_id']);
            $table->index('operation_id');
        });

        Schema::create('flat_meter_dues', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('meter_id')->constrained('meters')->cascadeOnDelete();
            // Emptied when the reading is deleted; the due stays until somebody takes it back.
            $table->foreignUuid('meter_reading_id')->nullable()->unique()->constrained('meter_readings')->nullOnDelete();
            $table->foreignUuid('asset_id')->constrained('assets')->cascadeOnDelete();
            $table->uuid('levy_id');
            $table->bigInteger('amount_paisa');
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['business_id', 'meter_id']);
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE flat_asks ADD CONSTRAINT flat_asks_way_check CHECK (way IN ('equal', 'size'))");
            DB::statement('ALTER TABLE flat_meter_dues ADD CONSTRAINT flat_meter_dues_amount_check CHECK (amount_paisa > 0)');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('flat_meter_dues');
        Schema::dropIfExists('flat_asks');
    }
};
