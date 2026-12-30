<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M54.05 From which month a seat costs what. A seat without a line here cost
 * the rent on the seat itself all the time, so nothing old changes; the first
 * change of a rent writes the old one down too. Added by hand (batch 51).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('mess_seat_rents', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('seat_id')->constrained('mess_seats')->cascadeOnDelete();
            // "2026-12"; "2000-01" = what it was before the first change.
            $table->string('from_month', 7);
            $table->bigInteger('rent_paisa')->nullable();
            $table->timestamps();
            $table->unique(['seat_id', 'from_month']);
            $table->index('business_id');
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE mess_seat_rents ADD CONSTRAINT mess_seat_rents_month_check CHECK (from_month ~ '^[0-9]{4}-(0[1-9]|1[0-2])$')");
            DB::statement('ALTER TABLE mess_seat_rents ADD CONSTRAINT mess_seat_rents_rent_check CHECK (rent_paisa IS NULL OR rent_paisa >= 0)');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('mess_seat_rents');
    }
};
