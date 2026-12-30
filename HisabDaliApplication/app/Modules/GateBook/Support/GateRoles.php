<?php

namespace App\Modules\GateBook\Support;

use App\Models\Business;
use App\Models\Role;
use App\Support\Audit\Audit;

/**
 * M50.06 The role "গেটের দায়িত্ব": writes the gate book and opens no other
 * page, above all none with money. The template roles are the same for every
 * kind of business, so this one is made when a building switches the book on,
 * like the roles of a mess (MessRoles). The owner gives it to a person; it is
 * not the role "worker". Added by hand (batch 51).
 */
final class GateRoles
{
    public const GUARD = 'gate_guard';

    public const KEYS = ['community.building.visit.create'];

    /** Inside a transaction that holds the row of the business (GateBook::open). */
    public static function guard(Business $business): Role
    {
        $mine = fn () => Role::query()->withoutGlobalScope('business')->where('business_id', $business->getKey());

        if (($have = $mine()->where('key', self::GUARD)->first()) !== null) {
            return $have;
        }

        [$bn, $en] = [(string) __('gate_book.role', [], 'bn'), (string) __('gate_book.role', [], 'en')];
        $role = new Role(['name_bn' => $mine()->where('name_bn', $bn)->exists() ? $bn.' (২)' : $bn, 'name_en' => $en]);
        $role->forceFill(['business_id' => $business->getKey(), 'key' => self::GUARD, 'is_system' => true])->save();
        $role->syncPermissions(self::KEYS);
        Audit::record('community.building.gate.role_made', $role, summary: __('gate_book.audit.role_made', [], 'bn'), business: $business);

        return $role;
    }
}
