<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** M68.05 Things of a decorator (batch 41): chairs, pandals, lights. One row and one asset for the whole lot; how many there are is the sum of event_gear_counts. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('event_gears', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained('businesses')->cascadeOnDelete();
            $table->string('name', 80);
            $table->string('kind', 10);
            $table->string('unit', 10)->default('piece');
            // Rent of one for a day, and for a whole event or hire; null = not typed.
            $table->bigInteger('day_paisa')->nullable();
            $table->bigInteger('event_paisa')->nullable();
            // What one costs a customer when it does not come back; null = said each time.
            $table->bigInteger('worth_paisa')->nullable();
            $table->foreignUuid('asset_id')->unique()->constrained('assets');
            $table->string('state', 10)->default('active');
            $table->unsignedSmallInteger('sort')->default(0);
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['business_id', 'state', 'sort']);
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE event_gears ADD CONSTRAINT event_gears_check CHECK (state IN ('active', 'away') AND unit IN ('piece', 'set') AND (day_paisa IS NULL OR day_paisa >= 0) AND (event_paisa IS NULL OR event_paisa >= 0) AND (worth_paisa IS NULL OR worth_paisa >= 0))");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('event_gears');
    }
};
