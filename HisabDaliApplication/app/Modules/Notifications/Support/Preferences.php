<?php

namespace App\Modules\Notifications\Support;

use App\Models\Business;
use App\Models\User;
use App\Modules\Notifications\Models\NotificationPreference;
use App\Support\Audit\Audit;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * M22.03 Push choices of one person (FR-M22.03-07, -08). Added by hand.
 *
 *     Preferences::pushOn($user, $business, 'reminders');   // business row, else all-business row, else on
 *     Preferences::matrix($user);                            // the GET /me/notification-preferences shape
 *     Preferences::save($user, $businessId, ['reminders' => false]);
 *
 * Only push is a choice: in-app rows are always written, and the security
 * group is always on (a change to it is refused with MSG-M22.03-08).
 */
final class Preferences
{
    /** Is push on for this person, business (null = platform event) and group? */
    public static function pushOn(User|string $user, Business|string|null $business, string $group): bool
    {
        if (in_array($group, (array) NotifySettings::get('locked_groups'), true)) {
            return true;
        }

        $userId = $user instanceof User ? (string) $user->getKey() : $user;
        $businessId = $business instanceof Business ? (string) $business->getKey() : $business;

        $rows = NotificationPreference::query()->where('user_id', $userId)->where('group_key', $group)->where('channel', 'push')
            ->where(fn ($q) => $q->whereNull('business_id')->when($businessId !== null, fn ($q) => $q->orWhere('business_id', $businessId)))
            ->get(['business_id', 'enabled']);

        $own = $businessId !== null ? $rows->first(fn ($r) => (string) $r->business_id === $businessId) : null;
        $all = $rows->first(fn ($r) => $r->business_id === null);

        return (bool) ($own?->enabled ?? $all?->enabled ?? true);
    }

    /**
     * Every group's switch for all businesses, and the business rows that
     * differ (FR-M22.03-07).
     *
     * @return array{all: array<string, bool>, businesses: array<string, array<string, bool>>}
     */
    public static function matrix(User $user): array
    {
        $all = array_fill_keys(NotifySettings::groups(), true);
        $businesses = [];

        foreach (NotificationPreference::query()->where('user_id', $user->getKey())->where('channel', 'push')->get() as $row) {
            if (! array_key_exists($row->group_key, $all) || in_array($row->group_key, (array) NotifySettings::get('locked_groups'), true)) {
                continue;
            }

            if ($row->business_id === null) {
                $all[$row->group_key] = (bool) $row->enabled;
            } else {
                $businesses[(string) $row->business_id][$row->group_key] = (bool) $row->enabled;
            }
        }

        return ['all' => $all, 'businesses' => $businesses];
    }

    /** The switches shown for one scope (null = all businesses). @return array<string, bool> */
    public static function forScope(User $user, ?string $businessId): array
    {
        $matrix = self::matrix($user);

        return $businessId === null ? $matrix['all'] : array_replace($matrix['all'], $matrix['businesses'][$businessId] ?? []);
    }

    /**
     * Save push switches for one scope. $groups: group => bool; a locked group
     * is refused (InvalidArgumentException with MSG-M22.03-08), an unknown one
     * too. A business must be one of the person's active businesses. A
     * business switch that equals the all-business one is removed, so the
     * all-business choice keeps applying. Audited when something changed.
     *
     * @param  array<string, bool>  $groups
     */
    public static function save(User $user, ?string $businessId, array $groups): void
    {
        foreach (array_keys($groups) as $group) {
            if (in_array($group, (array) NotifySettings::get('locked_groups'), true)) {
                throw new InvalidArgumentException(__('notifications.msg.security_locked'));
            }
            if (! in_array($group, NotifySettings::groups(), true)) {
                throw new InvalidArgumentException(__('notifications.msg.unknown_group'));
            }
        }

        if ($businessId !== null && ! $user->activeMemberships()->where('business_id', $businessId)->exists()) {
            throw new InvalidArgumentException(__('notifications.msg.not_your_business'));
        }

        $before = self::forScope($user, $businessId);
        $all = self::forScope($user, null);

        DB::transaction(function () use ($user, $businessId, $groups, $all) {
            foreach ($groups as $group => $on) {
                $query = NotificationPreference::query()->where('user_id', $user->getKey())->where('group_key', $group)->where('channel', 'push')
                    ->when($businessId === null, fn ($q) => $q->whereNull('business_id'), fn ($q) => $q->where('business_id', $businessId));

                // A business row equal to the all-business choice is not needed.
                if ($businessId !== null && (bool) $on === ($all[$group] ?? true)) {
                    $query->delete();

                    continue;
                }

                $row = $query->first() ?? new NotificationPreference(['group_key' => $group, 'channel' => 'push']);
                $row->forceFill(['user_id' => $user->getKey(), 'business_id' => $businessId, 'enabled' => (bool) $on])->save();
            }
        });

        $after = self::forScope($user, $businessId);
        $changed = array_filter($after, fn ($on, $group) => ($before[$group] ?? true) !== $on, ARRAY_FILTER_USE_BOTH);

        if ($changed !== []) {
            $changes = [];
            foreach ($changed as $group => $on) {
                $changes[$group] = [$before[$group] ?? true, $on];
            }

            Audit::record('core.notification.preference.updated', null, null, $changes,
                ['user_id' => (string) $user->getKey(), 'scope' => $businessId ?? 'all'],
                $businessId ?? false, $user);
        }
    }
}
