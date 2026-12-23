<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M31.01 The modules built in batch 25 (M27 farm advice, M28 weather, M29
 * market prices, M30 animals and fish, M40 fleet) reach every district in a
 * database that had them as "coming", like a new install, unless an admin
 * set their rollout. A business still switches them on itself
 * (/panel/modules). Added by hand (batch 25).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('modules')) {
            DB::table('modules')->whereIn('key', ['M27', 'M28', 'M29', 'M30', 'M40'])->where('rollout', 'off')->whereNull('rollout_changed_at')
                ->update(['rollout' => 'all', 'status' => 'built', 'updated_at' => now()]);
        }
    }

    public function down(): void
    {
        // Nothing to take back: the rollout is the admin's.
    }
};
