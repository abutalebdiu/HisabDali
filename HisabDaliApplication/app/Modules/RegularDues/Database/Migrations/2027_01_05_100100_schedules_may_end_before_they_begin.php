<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * M41.03 A regular due that began on a wrong day is ended on the day before
 * it began and written again (DuePlans::stop(), batch 30). The check of the
 * table refused that. Added by hand (batch 31).
 */
return new class extends Migration
{
    public function up(): void
    {
        $this->check('ends_on >= starts_on - 1');
    }

    public function down(): void
    {
        // Rows that ended before they began stay; the old rule counts for new ones.
        $this->check('ends_on >= starts_on', ' NOT VALID');
    }

    private function check(string $rule, string $how = ''): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE schedules DROP CONSTRAINT IF EXISTS schedules_dates_check');
            DB::statement("ALTER TABLE schedules ADD CONSTRAINT schedules_dates_check CHECK (ends_on IS NULL OR {$rule}){$how}");
        }
    }
};
