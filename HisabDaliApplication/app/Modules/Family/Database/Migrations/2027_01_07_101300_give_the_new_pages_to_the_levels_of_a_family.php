<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * M53.03 to M53.05 (batch 33): the roles of the four levels that families made
 * before get the keys of the new pages; nothing else of a role changes, so
 * what a head took away stays away. The two lower levels get the summary of a
 * month alone, which shows them their own part (FamilyRights).
 *
 * Added by hand (batch 33).
 */
return new class extends Migration
{
    private const FULL = ['home.family.year.view', 'home.family.year.manage', 'home.family.remit.view', 'home.family.remit.record', 'home.family.remit.manage', 'home.family.summary.view'];

    private const LOOK = ['home.family.year.view', 'home.family.remit.view', 'home.family.summary.view'];

    public function up(): void
    {
        foreach (['family_full' => self::FULL, 'family_look' => self::LOOK, 'family_own_shared' => ['home.family.summary.view'], 'family_own' => ['home.family.summary.view']] as $level => $keys) {
            DB::table('roles')->where('key', $level)->where('is_system', true)->orderBy('id')->select('id')->chunkById(500, function ($roles) use ($keys) {
                $have = DB::table('role_permissions')->whereIn('role_id', $roles->pluck('id'))->whereIn('permission', $keys)->get(['role_id', 'permission'])->map(fn ($r) => $r->role_id.' '.$r->permission)->flip();
                $rows = [];

                foreach ($roles as $role) {
                    foreach ($keys as $key) {
                        $have->has($role->id.' '.$key) || $rows[] = ['role_id' => $role->id, 'permission' => $key];
                    }
                }
                foreach (array_chunk($this->ready($rows), 500) as $some) {
                    DB::table('role_permissions')->insert($some);
                }
            });
        }
    }

    public function down(): void
    {
        // The keys go away with the pages; the roles stay.
        DB::table('role_permissions')->whereIn('permission', self::FULL)->whereIn('role_id', DB::table('roles')->whereIn('key', ['family_full', 'family_look', 'family_own_shared', 'family_own'])->select('id'))->delete();
    }

    /** @param list<array<string, string>> $rows @return list<array<string, mixed>> */
    private function ready(array $rows): array
    {
        return array_map(fn (array $r) => $r + ['id' => (string) Str::uuid7()], $rows);
    }
};
