<?php

use App\Models\Business;
use App\Modules\Ledger\Support\BusinessBooks;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M31.01 A mess (M54) and a landlord (M55, both batch 33) reach every
 * district in a database that had them as "coming", like a new install,
 * unless an admin set their rollout. Those that exist get the headings of a
 * home that they miss; what they have stays as it is. Added by hand (batch 33).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('modules')) {
            DB::table('modules')->whereIn('key', ['M54', 'M55'])->where('rollout', 'off')->whereNull('rollout_changed_at')
                ->update(['rollout' => 'all', 'status' => 'built', 'updated_at' => now()]);
        }

        Business::query()->whereIn('type', ['mess', 'landlord'])->eachById(fn (Business $b) => BusinessBooks::setUp($b, 'home'));
    }

    public function down(): void
    {
        // The rollout is the admin's, and headings may have entries: both stay.
    }
};
