<?php

namespace App\Modules\Mess\Support;

use App\Models\Business;
use App\Models\Role;
use App\Support\Access\Permissions;
use App\Support\Audit\Audit;
use Illuminate\Support\Facades\DB;

/**
 * M54.01, M54.06 The two ways somebody with a login takes part in a mess,
 * each a role of the business made when it is needed first (like the levels
 * of a family): the manager of now, who runs meals, bazar and accounts, and a
 * member, who sees the own meals and the own account and nothing else.
 *
 * Added by hand (batch 33).
 */
final class MessRoles
{
    public const MANAGER = 'mess_manager';

    public const MEMBER = 'mess_member';

    public const ALL = [self::MANAGER, self::MEMBER];

    /** What the manager gets of the common pages: cash and bank, regular bills, papers, reminders, people. Never staff, roles, the log or the settings of the business. */
    private const PARTS = ['home.mess.', 'core.ledger.bill.', 'core.ledger.meter.', 'core.ledger.ledger.', 'core.ledger.transfer.', 'core.report.dashboard.', 'core.report.budget.', 'core.party.party.', 'core.document.', 'core.operation.'];

    /** @return list<string> */
    public static function keys(string $role): array
    {
        return match ($role) {
            self::MANAGER => array_values(array_filter(Permissions::templates()['manager'], fn (string $key) => \Illuminate\Support\Str::startsWith($key, self::PARTS))),
            self::MEMBER => ['home.mess.own.view', 'home.mess.own.record'],
            default => throw new \InvalidArgumentException("No role {$role}"),
        };
    }

    public static function role(Business $business, string $key): Role
    {
        $find = fn () => Role::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('key', $key)->first();

        return $find() ?? DB::transaction(function () use ($business, $key, $find) {
            Business::query()->whereKey($business->getKey())->lockForUpdate()->first();

            if ($have = $find()) {
                return $have;
            }

            [$bn, $en] = [(string) __('mess.roles.'.$key, [], 'bn'), (string) __('mess.roles.'.$key, [], 'en')];
            $taken = Role::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('name_bn', $bn)->exists();
            $role = new Role(['name_bn' => $taken ? $bn.' (২)' : $bn, 'name_en' => $en]);
            $role->forceFill(['business_id' => $business->getKey(), 'key' => $key, 'is_system' => true])->save();
            $role->syncPermissions(self::keys($key));
            Audit::record('home.mess.role.made', $role, summary: __('mess.audit.role_made', ['role' => $bn], 'bn'), business: $business);

            return $role;
        });
    }

    public static function is(?string $key): bool
    {
        return in_array($key, self::ALL, true);
    }
}
