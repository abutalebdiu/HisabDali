<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/** M50.04 A fund may be the reserve fund of a building (kind "reserve"). Added by hand (batch 31). */
return new class extends Migration
{
    public function up(): void
    {
        $this->allow("'building', 'zakat', 'orphan', 'reserve', 'other'");
    }

    public function down(): void
    {
        DB::table('funds')->where('kind', 'reserve')->update(['kind' => 'other']);
        $this->allow("'building', 'zakat', 'orphan', 'other'");
    }

    private function allow(string $kinds): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE funds DROP CONSTRAINT IF EXISTS funds_kind_check');
            DB::statement("ALTER TABLE funds ADD CONSTRAINT funds_kind_check CHECK (kind IN ({$kinds}))");
        }
    }
};
