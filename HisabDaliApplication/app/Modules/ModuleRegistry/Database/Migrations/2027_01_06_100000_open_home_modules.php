<?php

use App\Models\Business;
use App\Modules\Ledger\Support\BusinessBooks;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M31.01 Personal finance (M52) and the family (M53, both batch 32) reach
 * every district in a database that had them as "coming", like a new
 * install, unless an admin set their rollout. The chart of accounts of a home
 * becomes a template of its own, and homes that exist get its missing
 * headings; what they have stays as it is. Added by hand (batch 32).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('modules')) {
            DB::table('modules')->whereIn('key', ['M52', 'M53'])->where('rollout', 'off')->whereNull('rollout_changed_at')
                ->update(['rollout' => 'all', 'status' => 'built', 'updated_at' => now()]);
        }

        $this->templates(['farm', 'shop', 'service', 'general', 'home']);

        Business::query()->whereIn('type', ['personal', 'family'])->eachById(fn (Business $b) => BusinessBooks::setUp($b, 'home'));
    }

    public function down(): void
    {
        // The rollout is the admin's, and headings may have entries: both stay. Headings an admin set for homes cannot.
        if (Schema::hasTable('default_heads')) {
            DB::table('default_heads')->where('template_key', 'home')->delete();
        }

        $this->templates(['farm', 'shop', 'service', 'general']);
    }

    /** @param list<string> $keys */
    private function templates(array $keys): void
    {
        if (DB::getDriverName() === 'pgsql' && Schema::hasTable('default_heads')) {
            DB::statement('ALTER TABLE default_heads DROP CONSTRAINT IF EXISTS default_heads_template_key_check');
            DB::statement("ALTER TABLE default_heads ADD CONSTRAINT default_heads_template_key_check CHECK (template_key IN ('".implode("', '", $keys)."'))");
        }
    }
};
