<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M39.02 How a rented vehicle was when it was given and when it came back:
 * one standing row for each side of a booking. One undone with a reason
 * stays, so that what was written first can still be read. The pictures lie
 * on the private disk and go some months after the end. Written only by
 * App\Modules\RentalHandovers\Support. Added by hand (batch 24).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('rental_handovers', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('operation_id')->constrained('rentals', 'operation_id')->cascadeOnDelete();
            $table->foreignUuid('business_id')->constrained('businesses')->cascadeOnDelete();
            $table->foreignUuid('asset_id')->constrained('assets');
            // out: given to the customer; back: taken back.
            $table->string('side', 4);
            $table->timestampTz('at');
            // What the meter showed; null = it has none or it does not work. km_total also counts what an earlier meter had run (asset_readings.total).
            $table->decimal('km', 12, 1)->nullable();
            $table->decimal('km_total', 14, 1)->nullable();
            $table->uuid('asset_reading_id')->nullable();
            // Eighths of a tank (or of the charge), 0 to 8; null = not looked at.
            $table->smallInteger('fuel')->nullable();
            // [{key, label (own things of the business), state: ok|missing|damaged, note}], as the list was on that day.
            $table->jsonb('things')->default('[]');
            $table->string('marks', 500)->nullable();
            $table->string('note', 500)->nullable();
            // Who gave it and who took it, by name.
            $table->string('giver', 100);
            $table->string('taker', 100);
            // The customer looked at the list and said it is right; a typed name and no signature.
            $table->string('confirmed_name', 100)->nullable();
            // Papers of the vehicle that were over on that day; created_by gave it out all the same.
            $table->jsonb('papers_over')->default('[]');
            // Of the back side: when the extra charges were looked at, and what was typed then (key => paisa).
            $table->timestampTz('extras_at')->nullable();
            $table->jsonb('extras')->nullable();
            $table->uuid('form_key')->nullable();
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('undone_at')->nullable();
            $table->foreignUuid('undone_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('undo_reason', 200)->nullable();
            $table->timestamps();

            $table->unique(['business_id', 'form_key']);
            $table->index(['asset_id', 'at']);
        });

        Schema::create('rental_handover_photos', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('rental_handover_id')->constrained('rental_handovers')->cascadeOnDelete();
            $table->foreignUuid('business_id')->constrained('businesses')->cascadeOnDelete();
            // front, back, left, right, inside, meter, other.
            $table->string('place', 6)->default('other');
            $table->smallInteger('sort')->default(0);
            $table->string('path', 200);
            $table->string('thumb_path', 200);
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('created_at')->nullable();

            $table->index(['rental_handover_id', 'sort']);
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE rental_handovers ADD CONSTRAINT rental_handovers_check CHECK (side IN ('out', 'back') AND (fuel IS NULL OR fuel BETWEEN 0 AND 8) AND (km IS NULL OR km >= 0))");
            // Two people pressing at once: one standing row for each side.
            DB::statement('CREATE UNIQUE INDEX rental_handovers_one_side ON rental_handovers (operation_id, side) WHERE undone_at IS NULL');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('rental_handover_photos');
        Schema::dropIfExists('rental_handovers');
    }
};
