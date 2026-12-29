<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M76.04 At which chamber a serial, a fee of the list and an assistant
 * belong. Empty for a doctor with one chamber, whose rows stay as they are.
 * Numbers of serials run by day, sitting and chamber. The hours keep their
 * chamber in schedules.attributes "place". Added by hand (batch 45).
 */
return new class extends Migration
{
    private const NONE = "'00000000-0000-0000-0000-000000000000'::uuid";

    public function up(): void
    {
        foreach (['chamber_serials' => 'restrict', 'chamber_fee_rates' => 'cascade', 'mosque_staff' => 'null'] as $name => $on) {
            Schema::table($name, function (Blueprint $table) use ($on) {
                $key = $table->foreignUuid('place_id')->nullable()->constrained('chamber_places');
                match ($on) {
                    'cascade' => $key->cascadeOnDelete(), 'null' => $key->nullOnDelete(), default => $key->restrictOnDelete(),
                };
                $table->index('place_id');
            });
        }

        Schema::table('chamber_serials', fn (Blueprint $table) => $table->dropUnique('chamber_serials_number_unique'));
        Schema::table('chamber_fee_rates', fn (Blueprint $table) => $table->dropUnique('chamber_fee_rates_once'));
        DB::statement('CREATE UNIQUE INDEX chamber_serials_number_unique ON chamber_serials (business_id, day, from_time, coalesce(place_id, '.self::NONE.'), number)');
        DB::statement('CREATE UNIQUE INDEX chamber_fee_rates_once ON chamber_fee_rates (business_id, kind, starts_on, coalesce(place_id, '.self::NONE.'))');
    }

    public function down(): void
    {
        DB::statement('DROP INDEX IF EXISTS chamber_serials_number_unique');
        DB::statement('DROP INDEX IF EXISTS chamber_fee_rates_once');
        // Two chambers may have the same number at the same time: those of the later chambers get numbers after the others.
        DB::statement('UPDATE chamber_serials s SET number = x.number + 100000 * (x.nth - 1) FROM (SELECT s2.id, s2.number, row_number() OVER (PARTITION BY s2.business_id, s2.day, s2.from_time, s2.number ORDER BY s2.created_at, s2.id) AS nth FROM chamber_serials s2) x WHERE x.id = s.id AND x.nth > 1');
        // Of two fees of the same kind and day one can stay: a fee that was taken keeps its own sum.
        DB::statement('DELETE FROM chamber_fee_rates r USING (SELECT id, row_number() OVER (PARTITION BY business_id, kind, starts_on ORDER BY (place_id IS NULL) DESC, created_at, id) AS nth FROM chamber_fee_rates) x WHERE x.id = r.id AND x.nth > 1');
        DB::statement("UPDATE schedules SET attributes = attributes - 'place' WHERE schedule_type = 'chamber_time' AND jsonb_exists(attributes, 'place')");

        foreach (['chamber_serials', 'chamber_fee_rates', 'mosque_staff'] as $name) {
            Schema::table($name, fn (Blueprint $table) => $table->dropConstrainedForeignId('place_id'));
        }

        Schema::table('chamber_serials', fn (Blueprint $table) => $table->unique(['business_id', 'day', 'from_time', 'number'], 'chamber_serials_number_unique'));
        Schema::table('chamber_fee_rates', fn (Blueprint $table) => $table->unique(['business_id', 'kind', 'starts_on'], 'chamber_fee_rates_once'));
    }
};
