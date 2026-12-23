<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/** M42.04 The commission of a pay structure (M79.04) can come from the services of the salon too. Added by hand (batch 26). */
return new class extends Migration
{
    public function up(): void
    {
        $this->ways("'sales', 'hand', 'salon'");
    }

    public function down(): void
    {
        // Rows that would not fit any more: the amount is typed each month, as before.
        DB::table('pay_structures')->where('commission_from', 'salon')->update(['commission_from' => 'hand']);
        $this->ways("'sales', 'hand'");
    }

    private function ways(string $from): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        DB::statement('ALTER TABLE pay_structures DROP CONSTRAINT IF EXISTS pay_structures_ways_check');
        DB::statement("ALTER TABLE pay_structures ADD CONSTRAINT pay_structures_ways_check CHECK (over_way IN ('none', 'times', 'fixed') AND commission_from IN ({$from}) AND (absence_by IS NULL OR absence_by IN ('calendar', 'thirty', 'working', 'none')))");
    }
};
