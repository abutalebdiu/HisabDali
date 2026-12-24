<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M31.01 The association and cooperative (M49, batch 30) reaches every
 * district in a database that had it as "coming", like a new install, unless
 * an admin set its rollout. Loans to members (M49.03) stay shut until an
 * admin opens them for a business (App\Modules\CoopLoans). Added by hand
 * (batch 30).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('modules')) {
            DB::table('modules')->where('key', 'M49')->where('rollout', 'off')->whereNull('rollout_changed_at')
                ->update(['rollout' => 'all', 'status' => 'built', 'updated_at' => now()]);
        }
    }

    public function down(): void
    {
        // Nothing to take back: the rollout is the admin's.
    }
};
