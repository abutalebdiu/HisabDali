<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M59 Cattle fattening and M60 Feed and vet medicine shop (batch 36) reach
 * every district in a database that had them as "coming", like a new install,
 * unless an admin set their rollout. A business of these types had its module
 * on from its first day, so its pages open by themselves. Added by hand (batch 36).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('modules')) {
            DB::table('modules')->whereIn('key', ['M59', 'M60'])->where('rollout', 'off')->whereNull('rollout_changed_at')
                ->update(['rollout' => 'all', 'status' => 'built', 'updated_at' => now()]);
        }
    }

    public function down(): void
    {
        // The rollout is the admin's: it stays.
    }
};
