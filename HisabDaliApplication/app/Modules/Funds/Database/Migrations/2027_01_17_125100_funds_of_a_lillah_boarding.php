<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/** M73.05 A fund may be the one of the lillah boarding of a madrasa (kind "lillah"). Added by hand (batch 43). */
return new class extends Migration
{
    public function up(): void
    {
        $this->allow("'building', 'zakat', 'orphan', 'reserve', 'purpose', 'lillah', 'other'");
    }

    public function down(): void
    {
        DB::table('funds')->where('kind', 'lillah')->update(['kind' => 'other']);
        $this->allow("'building', 'zakat', 'orphan', 'reserve', 'purpose', 'other'");
    }

    private function allow(string $kinds): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE funds DROP CONSTRAINT IF EXISTS funds_kind_check');
            DB::statement("ALTER TABLE funds ADD CONSTRAINT funds_kind_check CHECK (kind IN ({$kinds}))");
        }
    }
};
