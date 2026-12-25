<?php

namespace App\Modules\Family\Support;

use App\Models\Business;
use App\Models\Role;
use App\Support\Access\Permissions;
use App\Support\Audit\Audit;
use Illuminate\Support\Facades\DB;

/**
 * M53.01 The four levels of a member with a login. Each is a role of the
 * business, made when it is needed first, so the check on every route of the
 * panel (and of the phone) does the refusing: the two lower levels hold the
 * page of family costs and nothing else. What they see there is decided by
 * FamilyRights and FamilyBook.
 *
 * Full and look follow the keys of the manager for money, dues, reports,
 * reminders, papers and the own book (M52); never the tax papers, members,
 * roles, the change log or whatever is the head's alone. Batch 33: the year's
 * budget, money from abroad and the summary of a month too; the two lower
 * levels open that summary, which shows them their own part.
 *
 * Added by hand (batch 32).
 */
final class Levels
{
    public const FULL = 'family_full';

    public const LOOK = 'family_look';

    public const OWN_SHARED = 'family_own_shared';

    public const OWN = 'family_own';

    public const ALL = [self::FULL, self::LOOK, self::OWN_SHARED, self::OWN];

    private const PARTS = ['core.ledger.', 'core.report.', 'core.party.', 'core.operation.', 'core.document.', 'home.personal.', 'home.family.'];

    /** @return list<string> */
    public static function keys(string $level): array
    {
        $full = array_values(array_filter(Permissions::templates()['manager'], function (string $key) {
            foreach (self::PARTS as $part) {
                if (str_starts_with($key, $part)) {
                    return true;
                }
            }

            return false;
        }));

        return match ($level) {
            self::FULL => $full,
            self::LOOK => array_values(array_filter($full, fn (string $key) => str_ends_with($key, '.view') || str_ends_with($key, '.export'))),
            self::OWN_SHARED, self::OWN => ['home.family.spend.view', 'home.family.spend.record', 'home.family.summary.view'],
            default => throw new \InvalidArgumentException("No level {$level}"),
        };
    }

    /** The role of a level in this family, made at the first need. */
    public static function role(Business $business, string $level): Role
    {
        $find = fn () => Role::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('key', $level)->first();

        return $find() ?? DB::transaction(function () use ($business, $level, $find) {
            Business::query()->whereKey($business->getKey())->lockForUpdate()->first();

            if ($have = $find()) {
                return $have;
            }

            [$bn, $en] = [(string) __('family.levels.'.$level.'.name', [], 'bn'), (string) __('family.levels.'.$level.'.name', [], 'en')];
            $taken = Role::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('name_bn', $bn)->exists();
            $role = new Role(['name_bn' => $taken ? $bn.' (২)' : $bn, 'name_en' => $en]);
            $role->forceFill(['business_id' => $business->getKey(), 'key' => $level, 'is_system' => true])->save();
            $role->syncPermissions(self::keys($level));
            Audit::record('home.family.level.made', $role, summary: __('family.audit.level_made', ['level' => $bn], 'bn'), business: $business);

            return $role;
        });
    }

    public static function is(?string $key): bool
    {
        return in_array($key, self::ALL, true);
    }
}
