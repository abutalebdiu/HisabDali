<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M71 Furniture workshop and M72 Brick kiln (batch 42)
 * reach every district in a database that had them as "coming", like a new
 * install, unless an admin set their rollout. A business of these types had
 * its module on from its first day, so its pages open by themselves. Added
 * by hand (batch 42).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('modules')) {
            DB::table('modules')->whereIn('key', ['M71', 'M72'])->where('rollout', 'off')->whereNull('rollout_changed_at')
                ->update(['rollout' => 'all', 'status' => 'built', 'updated_at' => now()]);
        }
    }

    public function down(): void
    {
        // The rollout is the admin's: it stays.
    }
};
