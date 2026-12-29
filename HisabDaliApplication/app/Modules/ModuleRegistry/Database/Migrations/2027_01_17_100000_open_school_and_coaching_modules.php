<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M73 School and madrasa and M74 Coaching centre (batch 43)
 * reach every district in a database that had them as "coming", like a new
 * install, unless an admin set their rollout. A business of these types had
 * its module on from its first day, so its pages open by themselves. Added
 * by hand (batch 43).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('modules')) {
            DB::table('modules')->whereIn('key', ['M73', 'M74'])->where('rollout', 'off')->whereNull('rollout_changed_at')
                ->update(['rollout' => 'all', 'status' => 'built', 'updated_at' => now()]);
        }
    }

    public function down(): void
    {
        // The rollout is the admin's: it stays.
    }
};
