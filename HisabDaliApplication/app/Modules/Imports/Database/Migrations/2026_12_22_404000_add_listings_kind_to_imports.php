<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * M15.10 Online products can be brought in from Excel or CSV as well: a new
 * kind of import, "listings". Added by hand (batch 12).
 */
return new class extends Migration
{
    private const BEFORE = ['items_opening_stock', 'parties_opening_dues', 'account_opening_balances'];

    public function up(): void
    {
        $this->allow([...self::BEFORE, 'listings']);
    }

    public function down(): void
    {
        DB::table('imports')->where('kind', 'listings')->delete();
        $this->allow(self::BEFORE);
    }

    /** @param  list<string>  $kinds */
    private function allow(array $kinds): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE imports DROP CONSTRAINT IF EXISTS imports_kind_check');
            DB::statement("ALTER TABLE imports ADD CONSTRAINT imports_kind_check CHECK (kind IN ('".implode("', '", $kinds)."'))");
        }
    }
};
