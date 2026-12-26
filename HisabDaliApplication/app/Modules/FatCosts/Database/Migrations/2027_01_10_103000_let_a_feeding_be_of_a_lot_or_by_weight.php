<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M59.02 The feed of a fattening farm is kept where a dairy farm keeps it
 * (dairy_feedings, M58.04): it can be of all animals of one lot, and shared
 * by weight. Added by hand (batch 36).
 */
return new class extends Migration
{
    private const REST = "source IN ('none', 'stock', 'bought') AND coalesce(qty, 1) > 0 AND coalesce(paid_paisa, 1) > 0";

    public function up(): void
    {
        Schema::table('dairy_feedings', function (Blueprint $table) {
            $table->foreignUuid('fat_lot_id')->nullable()->constrained('fat_lots')->nullOnDelete();
            $table->boolean('by_weight')->default(false);
        });
        $this->check("who IN ('all', 'milking', 'chosen', 'lot')");
    }

    public function down(): void
    {
        // A lot becomes its animals; what each one got stands in livestock_records.
        DB::table('dairy_feedings')->where('who', 'lot')->update(['who' => 'chosen']);
        $this->check("who IN ('all', 'milking', 'chosen')");
        Schema::table('dairy_feedings', function (Blueprint $table) {
            $table->dropConstrainedForeignId('fat_lot_id');
            $table->dropColumn('by_weight');
        });
    }

    private function check(string $who): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE dairy_feedings DROP CONSTRAINT IF EXISTS dairy_feedings_check');
            DB::statement('ALTER TABLE dairy_feedings ADD CONSTRAINT dairy_feedings_check CHECK ('.$who.' AND '.self::REST.')');
        }
    }
};
