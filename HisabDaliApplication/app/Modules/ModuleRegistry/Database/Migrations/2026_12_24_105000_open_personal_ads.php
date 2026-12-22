<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M31.01 Personal ads (M80), whose first part was built in batch 19, show as
 * built in a database that had them as "coming", like a new install, unless an
 * admin set their rollout. Added by hand (batch 19).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('modules')) {
            DB::table('modules')->where('key', 'M80')->where('rollout', 'off')->whereNull('rollout_changed_at')
                ->update(['rollout' => 'all', 'status' => 'built', 'updated_at' => now()]);
        }
    }

    public function down(): void
    {
        // Nothing to take back: the rollout is the admin's.
    }
};
