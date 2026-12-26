<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M63 Mobile and electronics shop and M64 Hardware and building materials (batch 38)
 * reach every district in a database that had them as "coming", like a new
 * install, unless an admin set their rollout. A business of these types had
 * its module on from its first day, so its pages open by themselves. Added
 * by hand (batch 38).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('modules')) {
            DB::table('modules')->whereIn('key', ['M63', 'M64'])->where('rollout', 'off')->whereNull('rollout_changed_at')
                ->update(['rollout' => 'all', 'status' => 'built', 'updated_at' => now()]);
        }
    }

    public function down(): void
    {
        // The rollout is the admin's: it stays.
    }
};
