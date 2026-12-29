<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M77 (batch 45) The patients of a diagnostic centre stand in the table of
 * those of a chamber, each house with an opinion of a lawyer of its own: in a
 * centre the names of the tests stand beside the name. Old rows are of a
 * chamber. One open opinion for each house. Added by hand.
 */
return new class extends Migration
{
    public function up(): void
    {
        foreach (['chamber_patient_gates', 'chamber_patients'] as $name) {
            Schema::table($name, fn (Blueprint $table) => $table->string('house', 12)->default('chamber'));
            DB::getDriverName() === 'pgsql' && DB::statement("ALTER TABLE {$name} ADD CONSTRAINT {$name}_house_check CHECK (house IN ('chamber', 'diagnostic'))");
        }

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('DROP INDEX chamber_patient_gates_open_unique');
            DB::statement('CREATE UNIQUE INDEX chamber_patient_gates_open_unique ON chamber_patient_gates (house) WHERE shut_at IS NULL');
        }

        Schema::table('chamber_patients', fn (Blueprint $table) => $table->index(['business_id', 'house', 'last_on']));
    }

    public function down(): void
    {
        // Without the house nobody could tell an opinion on centres from one on chambers: theirs go, and so do the names that were kept on them.
        DB::table('chamber_patients')->where('house', 'diagnostic')->whereNull('wiped_at')->update(['data_enc' => null, 'mobile_hash' => null, 'wiped_at' => now()]);
        DB::table('chamber_patient_gates')->where('house', 'diagnostic')->delete();

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('DROP INDEX chamber_patient_gates_open_unique');
            DB::statement('CREATE UNIQUE INDEX chamber_patient_gates_open_unique ON chamber_patient_gates ((1)) WHERE shut_at IS NULL');
        }

        Schema::table('chamber_patients', fn (Blueprint $table) => $table->dropIndex(['business_id', 'house', 'last_on']));

        foreach (['chamber_patient_gates', 'chamber_patients'] as $name) {
            Schema::table($name, fn (Blueprint $table) => $table->dropColumn('house'));
        }
    }
};
