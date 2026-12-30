<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * M31.03 The settings of a module of one business and the number that goes up
 * with every switch or setting (businesses.config_version), so that two people
 * who change at once are noticed.
 *
 * From this batch "off" really hides purchases, sales, assets and papers.
 * Until today their pages were there whatever the switch said, so a business
 * that exists now keeps them: its rows go on and the owner may switch them
 * off. Land and stock (M05, M09) had no menu line where they were off, so
 * they go on only where something is written there and the owner never turned
 * the switch. A part the admin has put a price on (M32.11) is not switched on behind
 * the owner's back: it waits at /panel/modules with its price. Managers get
 * the right to look at that page.
 *
 * Added by hand (batch 49).
 */
return new class extends Migration
{
    private const VIEW = 'core.registry.module.view';

    public function up(): void
    {
        Schema::table('businesses', fn (Blueprint $table) => $table->unsignedInteger('config_version')->default(1));
        Schema::table('business_modules', fn (Blueprint $table) => $table->jsonb('settings')->nullable());

        $priced = DB::table('billing_price_rules')->where('kind', 'module')->whereNull('cancelled_at')->where('price_paisa', '>', 0)->pluck('module_key')->all();
        $parts = array_diff_key(['core.purchase' => 'M11', 'core.sales' => 'M12', 'core.asset' => 'M33', 'core.document' => 'M34'], array_flip($priced));
        DB::table('business_modules')->whereIn('module', array_values($parts))->where('enabled', false)->update(['enabled' => true, 'updated_at' => now()]);

        foreach (array_diff_key(['agri.farm' => ['M05', 'assets'], 'core.inventory' => ['M09', 'items']], array_flip($priced)) as [$module, $table]) {
            DB::table('business_modules')->where('module', $module)->where('enabled', false)->whereColumn('updated_at', 'created_at')
                ->whereExists(fn ($q) => $q->selectRaw('1')->from($table.' as r')->whereColumn('r.business_id', 'business_modules.business_id')->when($module === 'M05', fn ($q) => $q->where('r.asset_type', 'land')))
                ->update(['enabled' => true, 'updated_at' => now()]);
        }

        DB::table('roles')->where('key', 'manager')->where('is_system', true)
            ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('role_permissions as p')->whereColumn('p.role_id', 'roles.id')->where('p.permission', self::VIEW))
            ->select('id')->chunkById(500, fn ($roles) => DB::table('role_permissions')->insert(
                $roles->map(fn ($r) => ['id' => (string) Str::uuid7(), 'role_id' => $r->id, 'permission' => self::VIEW])->all()));
    }

    public function down(): void
    {
        // The switches stay as they are; nobody loses a page by going back.
        DB::table('role_permissions')->where('permission', self::VIEW)->delete();
        Schema::table('business_modules', fn (Blueprint $table) => $table->dropColumn('settings'));
        Schema::table('businesses', fn (Blueprint $table) => $table->dropColumn('config_version'));
    }
};
