<?php

namespace App\Modules\Reports\Support;

use App\Models\Business;
use App\Models\Membership;
use App\Models\Role;
use App\Models\User;
use App\Modules\ModuleRegistry\Support\OldPapers;
use App\Support\Access\CurrentBusiness;

/**
 * FR-M23.06-03 / -06 / -07 Who may open, see the money of and export one
 * registry entry (a report or a card). Added by hand.
 *
 * The keys come from the person's active membership in that business (the
 * Owner holds every key, Role::permissionKeys), or, for platform entries,
 * from their admin roles (PlatformAdmin::permissionKeys). The route check
 * is the protection; hiding a link is only a convenience (FR-M02.03-R07).
 *
 *     $entry = ReportRegistry::find('core.report.sales');
 *     ReportAccess::authorize($business, $user, $entry);   // 403 with MODULE_DISABLED or FORBIDDEN text
 *     $money = ReportAccess::canSeeMoney($business, $user, $entry);
 */
final class ReportAccess
{
    public static function canView(Business $b, User $u, array $entry): bool
    {
        return self::denial($b, $u, $entry) === null;
    }

    /** null when the entry may be opened; else 'module_disabled' or 'forbidden' (FR-M23.06-06). */
    public static function denial(Business $b, User $u, array $entry): ?string
    {
        if (($entry['scope'] ?? 'business') === 'platform') {
            return self::adminHolds($u, (string) ($entry['permission'] ?? '')) ? null : 'forbidden';
        }

        $modules = array_values(array_filter([(string) ($entry['module'] ?? ''), ...(array) ($entry['requires_modules'] ?? [])]));

        // Batch 51: the VAT register of a side that is switched off stays while there are papers in it (while_written, OldPapers).
        if (! ModuleSwitch::allOn($b, $modules)
            && ! (($entry['while_written'] ?? false) && array_filter($modules, fn (string $m) => ! ModuleSwitch::on($b, $m) && ! OldPapers::written($b, (string) ModuleSwitch::code($m))) === [])) {
            return 'module_disabled';
        }

        $types = (array) ($entry['business_types'] ?? []);

        if ($types !== [] && ! in_array((string) $b->type, $types, true)) {
            return 'forbidden';
        }

        if (! self::member($b, $u)) {
            return 'forbidden';
        }

        $permission = $entry['permission'] ?? null;

        return $permission === null || self::holds($b, $u, (string) $permission) ? null : 'forbidden';
    }

    /** abort(403) with the Bangla/English reason when the entry may not be opened. */
    public static function authorize(Business $b, User $u, ?array $entry): void
    {
        abort_if($entry === null, 404);

        $denial = self::denial($b, $u, $entry);

        abort_if($denial !== null, 403, __('reports.msg.'.$denial));
    }

    public static function canSeeMoney(Business $b, User $u, array $entry): bool
    {
        $key = $entry['money_permission'] ?? null;

        if ($key === null || $key === '') {
            return true;
        }

        return ($entry['scope'] ?? 'business') === 'platform' ? self::adminHolds($u, (string) $key) : self::holds($b, $u, (string) $key);
    }

    public static function canExport(Business $b, User $u, array $entry, string $format): bool
    {
        $key = $entry['export_permission'] ?? null;

        if ($key === null || $key === '' || ! self::canView($b, $u, $entry)) {
            return false;
        }

        if (! in_array($format, self::formats($entry), true)) {
            return false;
        }

        return ($entry['scope'] ?? 'business') === 'platform' ? self::adminHolds($u, (string) $key) : self::holds($b, $u, (string) $key);
    }

    /** Formats of the entry this web build can make (FR-M23.06-04 export_formats before the permission check). @return list<string> */
    public static function formats(array $entry): array
    {
        return array_values(array_intersect((array) ($entry['formats'] ?? []), (array) ReportSettings::get('report.formats')));
    }

    /** Formats the person may export now, for the buttons. @return list<string> */
    public static function exportFormats(Business $b, User $u, array $entry): array
    {
        return array_values(array_filter(self::formats($entry), fn ($f) => self::canExport($b, $u, $entry, $f)));
    }

    /** The person holds the business permission key in that business (active membership). */
    public static function holds(Business $b, User $u, string $key): bool
    {
        return in_array($key, self::keys($b, $u), true);
    }

    /** The person is an active member of the business. */
    public static function member(Business $b, User $u): bool
    {
        return self::membership($b, $u) !== null;
    }

    /** @return list<string> business keys of the person in that business, cached for the request */
    public static function keys(Business $b, User $u): array
    {
        $cacheKey = $b->getKey().':'.$u->getKey();
        $attributes = request()->attributes;
        $cache = (array) $attributes->get('reports.access_keys', []);

        if (! array_key_exists($cacheKey, $cache)) {
            $membership = self::membership($b, $u);
            $role = $membership ? Role::query()->withoutGlobalScope('business')->find($membership->role_id) : null;
            $cache[$cacheKey] = $role ? array_values($role->permissionKeys()) : [];
            $attributes->set('reports.access_keys', $cache);
        }

        return $cache[$cacheKey];
    }

    /** The signed-in admin's platform keys. */
    public static function adminHolds(User $u, string $key): bool
    {
        if ($key === '' || ! str_starts_with($key, 'admin.') || ! $u->isPlatformAdmin()) {
            return false;
        }

        return in_array($key, (array) $u->platformAdmin->permissionKeys(), true);
    }

    public static function flush(): void
    {
        request()->attributes->remove('reports.access_keys');
    }

    private static function membership(Business $b, User $u): ?Membership
    {
        $current = CurrentBusiness::membership();

        if ($current && (string) $current->business_id === (string) $b->getKey() && (string) $current->user_id === (string) $u->getKey()) {
            return $current->status === Membership::ACTIVE ? $current : null;
        }

        return Membership::query()->withoutGlobalScope('business')
            ->where('business_id', $b->getKey())
            ->where('user_id', $u->getKey())
            ->where('status', Membership::ACTIVE)
            ->first();
    }
}
