<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M31.01 The salon and beauty parlour (M42, batch 26) reaches every district
 * in a database that had it as "coming", like a new install, unless an admin
 * set its rollout. A salon has it on from the day it was made. Added by hand
 * (batch 26).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('modules')) {
            DB::table('modules')->where('key', 'M42')->where('rollout', 'off')->whereNull('rollout_changed_at')
                ->update(['rollout' => 'all', 'status' => 'built', 'updated_at' => now()]);
        }
    }

    public function down(): void
    {
        // Nothing to take back: the rollout is the admin's.
    }
};
