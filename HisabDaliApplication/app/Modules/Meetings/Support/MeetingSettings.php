<?php

namespace App\Modules\Meetings\Support;

use App\Models\Business;
use App\Modules\CommunityPeople\Support\CommunityAccess;
use App\Support\Audit\Audit;
use App\Support\Display;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * M49.06 What a business sets for its meetings, kept as businesses.settings
 * "meetings" over config('hisabdali.meetings.defaults'); fixed limits are
 * config only. SMS costs the business its balance and starts off; the notice
 * in the app costs nothing and starts on. Added by hand (batch 31).
 */
final class MeetingSettings
{
    private const START = [
        'sms' => false,
        'decision_news' => true,
        // How many of a hundred must come, by the own rules; null = no rule. A registered cooperative goes by section 17 for its general meetings.
        'quorum_general' => null,
        'quorum_committee' => null,
    ];

    private const FIXED = [
        'per_page' => 30,
        // Names on one page to tick; a longer list is written as numbers.
        'list_max' => 800,
        'points_max' => 40,
        'decisions_max' => 100,
        'number_max' => 99999,
        'sms_hours' => [9, 20],
        'news_hours' => [7, 12],
        // A decision whose last day passed while the server was off is told this many days later at most.
        'news_back_days' => 3,
        // Section 17 of the Cooperative Societies Act 2001 as read in a summary, to be confirmed by a lawyer: up to so many members, one of so many must come.
        'quorum_law' => [[100, 3], [999, 4], [null, 5]],
    ];

    /** @return array<string, mixed> */
    public static function defaults(): array
    {
        return array_replace(self::START, (array) config('hisabdali.meetings.defaults'));
    }

    /** @return array<string, mixed> */
    public static function of(Business $business): array
    {
        $start = self::defaults();

        return array_replace($start, array_intersect_key((array) (($business->settings ?? [])['meetings'] ?? []), $start));
    }

    /** A fixed limit or list. */
    public static function get(string $key): mixed
    {
        return config('hisabdali.meetings.'.$key, self::FIXED[$key] ?? null);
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

            $saved = array_replace((array) (($row->settings ?? [])['meetings'] ?? []), $given);
            $row->forceFill(['settings' => ['meetings' => $saved] + (array) ($row->settings ?? [])])->save();
            $business->setRawAttributes($row->getAttributes(), true);
            $changes = Audit::compare($old, self::of($row));

            if ($changes !== []) {
                Audit::record(CommunityAccess::start($row).'.meeting.settings', $row, summary: __('meetings.audit.settings', ['count' => Display::number(count($changes))], 'bn'), changes: $changes, business: $row);
            }
        });
    }
}
