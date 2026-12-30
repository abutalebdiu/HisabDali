<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * M07.03 The roles businesses had before get the two new keys as the
 * templates have them: whoever may pay wages may give an advance, whoever may
 * reverse a wage payment may reverse one (SRS M07.03 section 7). What an owner
 * took away stays away. Added by hand (batch 50).
 */
return new class extends Migration
{
    private const KEYS = ['agri.labor.wage.pay' => 'agri.labor.advance.create', 'agri.labor.wage.reverse' => 'agri.labor.advance.reverse'];

    public function up(): void
    {
        foreach (self::KEYS as $have => $get) {
            DB::statement('insert into role_permissions (id, role_id, permission) select gen_random_uuid(), p.role_id, ? from role_permissions p join roles r on r.id = p.role_id where r.is_system and p.permission = ? on conflict (role_id, permission) do nothing', [$get, $have]);
        }
    }

    public function down(): void
    {
        DB::table('role_permissions')->whereIn('permission', array_values(self::KEYS))->delete();
    }
};
