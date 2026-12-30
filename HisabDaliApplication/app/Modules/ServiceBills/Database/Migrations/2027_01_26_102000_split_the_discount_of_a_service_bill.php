<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M81.16 How much of the discount of a service bill (less_paisa) is off the
 * parts: a yearly contract may give one on parts too. Bills already written
 * had none, so they stay as they are. Added by hand (batch 51).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('service_bills', fn (Blueprint $table) => $table->bigInteger('less_parts_paisa')->default(0));

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE service_bills ADD CONSTRAINT service_bills_less_parts_check CHECK (less_parts_paisa >= 0 AND less_parts_paisa <= less_paisa AND less_parts_paisa <= parts_paisa)');
        }
    }

    public function down(): void
    {
        Schema::table('service_bills', fn (Blueprint $table) => $table->dropColumn('less_parts_paisa'));
    }
};
