<?php

namespace App\Modules\CommunityPeople\Support;

use App\Models\Business;
use App\Support\Audit\Audit;
use App\Support\Display;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * M48 What a mosque (later an association, a building or a club) sets for
 * itself, kept as businesses.settings "community" over the starting values of
 * config('hisabdali.community.defaults'); fixed limits and lists are config
 * only (config('hisabdali.community')). Keys without a starting value are not
 * kept. Added by hand (batch 29).
 */
final class CommunitySettings
{
    private const START = [
        // One notice in the app before the planned end of a committee, and how many days before.
        'end_notice' => true,
        'end_days' => 30,
    ];

    private const FIXED = [
        'per_page' => 50,
        'bulk_max' => 200,
        'number_max' => 999999,
        'end_days_max' => 180,
        'seats_max' => 100,
        // People offered at once when somebody is put into a committee; more are found by searching.
        'pick_max' => 200,
        'news_hours' => [7, 12],
        // Posts to choose from (names: lang committees.posts), and those that one person usually holds.
        'posts' => ['president', 'vice_president', 'secretary', 'joint_secretary', 'treasurer', 'member'],
        'single_posts' => ['president', 'secretary', 'treasurer'],
        // How many people the policy of 2025 names; a hint on the page, never a check. null = no hint.
        'usual_people' => 15,
    ];

    /** @return array<string, mixed> */
    public static function defaults(): array
    {
        return array_replace(self::START, (array) config('hisabdali.community.defaults'));
    }

    /** @return array<string, mixed> */
    public static function of(Business $business): array
    {
        $start = self::defaults();

        return array_replace($start, array_intersect_key((array) (($business->settings ?? [])['community'] ?? []), $start));
    }

    /** A fixed limit or list. */
    public static function get(string $key): mixed
    {
        return config('hisabdali.community.'.$key, self::FIXED[$key] ?? null);
    }

    public static function today(): string
    {
        return CarbonImmutable::now('Asia/Dhaka')->toDateString();
    }

    /** Only keys with a starting value are taken; the rest of the settings stays. @param array<string, mixed> $values */
    public static function save(Business $business, array $values): void
    {
        DB::transaction(function () use ($business, $values) {
            $row = Business::query()->whereKey($business->getKey())->lockForUpdate()->firstOrFail();
            $old = self::of($row);
            $given = array_intersect_key($values, $old);

            if ($given === []) {
                return;
            }

            $saved = array_replace((array) (($row->settings ?? [])['community'] ?? []), $given);
            $row->forceFill(['settings' => ['community' => $saved] + (array) ($row->settings ?? [])])->save();
            $business->setRawAttributes($row->getAttributes(), true);
            $changes = Audit::compare($old, self::of($row));

            if ($changes !== []) {
                Audit::record(CommunityAccess::start($row).'.settings.updated', $row, summary: __('committees.audit.settings', ['count' => Display::number(count($changes))], 'bn'), changes: $changes, business: $row);
            }
        });
    }
}
