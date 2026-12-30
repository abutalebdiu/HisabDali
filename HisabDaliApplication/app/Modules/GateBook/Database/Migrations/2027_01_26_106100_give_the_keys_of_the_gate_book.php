<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * M50.06 Managers of businesses that are there already get the keys of the
 * gate book as the template has them, where they may write the flats of the
 * building. Not the key to a whole mobile: that only the owner gives. The role
 * of the guard is made when a book is switched on (GateRoles). Added by hand
 * (batch 51).
 */
return new class extends Migration
{
    private const HAVE = 'community.building.flat.manage';

    private const KEYS = ['community.building.visit.create', 'community.building.visit.view', 'community.building.visit.update', 'community.building.gate.setting'];

    public function up(): void
    {
        foreach (self::KEYS as $get) {
            DB::statement("insert into role_permissions (id, role_id, permission) select gen_random_uuid(), p.role_id, ? from role_permissions p join roles r on r.id = p.role_id where r.is_system and r.key = 'manager' and p.permission = ? on conflict (role_id, permission) do nothing", [$get, self::HAVE]);
        }

        // A guard who is there already lost his one key on the way back (down).
        DB::statement("insert into role_permissions (id, role_id, permission) select gen_random_uuid(), id, ? from roles where is_system and key = 'gate_guard' on conflict (role_id, permission) do nothing", [self::KEYS[0]]);
    }

    public function down(): void
    {
        DB::table('role_permissions')->whereIn('permission', self::KEYS)->delete();
    }
};
