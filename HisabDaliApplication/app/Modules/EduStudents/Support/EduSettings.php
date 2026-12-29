<?php

namespace App\Modules\EduStudents\Support;

use App\Models\Business;
use App\Support\Audit\Audit;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * M73.01, M74.02 What a school or coaching centre sets for its students, kept
 * as businesses.settings "edu_students" over the starting values here and in
 * config('hisabdali.edu_students'); fixed limits are config only. Added by
 * hand (batch 43).
 */
final class EduSettings
{
    /** What a business may change itself. */
    private const START = [
        // Months after somebody left until his name is taken off by itself, once nothing is owed. An assumption, to be confirmed.
        'wipe_months' => 24,
    ];

    private const FIXED = [
        // Which text of the consent is shown and kept beside each yes (lang edu_students.consent). A new text = a new version.
        'consent_version' => '2026-12-2',
        // The text of a school did not change with batch 44: its yes of before stays the newest one.
        'consent_version_school' => '2026-12-1',
        'wipe_min' => 6,
        'wipe_max' => 120,
        // Names are encrypted, so a search reads the students of now; more than this many are not searched at once.
        'search_max' => 3000,
        'per_page' => 50,
        'bulk_max' => 100,
        'ahead_days' => 120,
        'back_days' => 9200,
        'seats_max' => 1000,
        'roll_max' => 99999,
        'groups_max' => 200,
        // Batches one student can be put into at once.
        'join_max' => 10,
        // The usual classes a button writes (lang edu_students.usual).
        'usual' => ['play', '1', '2', '3', '4', '5', '6', '7', '8', '9', '10'],
    ];

    /** A fixed limit or list. */
    public static function get(string $key): mixed
    {
        return config('hisabdali.edu_students.'.$key, self::FIXED[$key] ?? self::START[$key] ?? null);
    }

    /** @return array{wipe_months: int} */
    public static function of(Business $business): array
    {
        $start = ['wipe_months' => (int) self::get('wipe_months')];
        $own = array_intersect_key((array) (($business->settings ?? [])['edu_students'] ?? []), $start);

        return ['wipe_months' => max((int) self::get('wipe_min'), min((int) self::get('wipe_max'), (int) ($own['wipe_months'] ?? $start['wipe_months'])))];
    }

    /** @param array{wipe_months?: int} $values */
    public static function save(Business $business, array $values): void
    {
        DB::transaction(function () use ($business, $values) {
            $row = Business::query()->whereKey($business->getKey())->lockForUpdate()->firstOrFail();
            $old = self::of($row);
            $given = array_intersect_key($values, $old);

            if ($given === []) {
                return;
            }

            $row->forceFill(['settings' => ['edu_students' => array_replace((array) (($row->settings ?? [])['edu_students'] ?? []), $given)] + (array) ($row->settings ?? [])])->save();
            $business->setRawAttributes($row->getAttributes(), true);
            $changes = Audit::compare($old, self::of($row));
            $changes === [] || Audit::record('education.settings.updated', $row, summary: __('edu_students.audit.settings', [], 'bn'), changes: $changes, business: $row);
        });
    }

    public static function today(): string
    {
        return CarbonImmutable::now('Asia/Dhaka')->toDateString();
    }

    /** One writer at a time for the classes and students of a house; inside the caller's transaction, before any row is locked. */
    public static function lock(Business|string $business, string $house): void
    {
        DB::select('select pg_advisory_xact_lock(hashtext(?))', ['edu.'.$house.':'.($business instanceof Business ? $business->getKey() : $business)]);
    }

    /** "১২" for a Bangla text, "12" for an English one, whatever the page speaks. */
    public static function num(int|string|null $n, ?string $locale = null): string
    {
        $n = (string) $n;

        return ($locale ?? app()->getLocale()) === 'bn' ? strtr($n, ['0' => '০', '1' => '১', '2' => '২', '3' => '৩', '4' => '৪', '5' => '৫', '6' => '৬', '7' => '৭', '8' => '৮', '9' => '৯']) : $n;
    }
}
