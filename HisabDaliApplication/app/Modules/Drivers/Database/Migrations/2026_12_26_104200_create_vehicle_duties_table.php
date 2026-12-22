<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M37.03 Who drives which vehicle: shift, week days, from and to. A
 * substitute is a row of its own that points to the regular one
 * (replaces_id), who is off on those days. Written only by
 * App\Modules\Drivers\Support\Duties. Added by hand (batch 21).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('vehicle_duties', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('asset_id')->constrained('assets');
            $table->foreignUuid('driver_id')->constrained('drivers');
            $table->string('shift', 5)->default('full');
            // A night shift ends on the next day (ends_at <= starts_at).
            $table->time('starts_at')->nullable();
            $table->time('ends_at')->nullable();
            // [0, 1, 6]: 0 = Sunday … 6 = Saturday (as Carbon's dayOfWeek); null = every day.
            $table->jsonb('weekdays')->nullable();
            $table->date('from_on');
            $table->date('to_on')->nullable();
            $table->boolean('is_substitute')->default(false);
            $table->uuid('replaces_id')->nullable();
            $table->string('note', 200)->nullable();
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            // The same row twice is a button pressed twice; what overlaps is refused by Duties, on locked rows.
            $table->unique(['asset_id', 'driver_id', 'shift', 'from_on', 'is_substitute'], 'vehicle_duties_once');
            $table->index(['business_id', 'from_on', 'to_on']);
            $table->index(['driver_id', 'from_on']);
            $table->index('replaces_id');
        });

        Schema::table('vehicle_duties', fn (Blueprint $table) => $table->foreign('replaces_id')->references('id')->on('vehicle_duties')->cascadeOnDelete());

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE vehicle_duties ADD CONSTRAINT vehicle_duties_shift_check CHECK (shift IN ('full', 'day', 'night'))");
            DB::statement('ALTER TABLE vehicle_duties ADD CONSTRAINT vehicle_duties_days_check CHECK (to_on IS NULL OR to_on >= from_on)');
            DB::statement('ALTER TABLE vehicle_duties ADD CONSTRAINT vehicle_duties_substitute_check CHECK (is_substitute = (replaces_id IS NOT NULL) AND (NOT is_substitute OR to_on IS NOT NULL))');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('vehicle_duties');
    }
};
