<?php

namespace App\Modules\ChamberPatients\Support;

use App\Models\Business;
use App\Support\Audit\Audit;
use App\Support\Display;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * M76.01 What a chamber sets for its serials and their SMS, kept as
 * businesses.settings "chamber". Every SMS costs the chamber, so the three
 * switches are off at the start, and none can be on before the chamber has
 * written the name that stands in an SMS. Fixed limits are
 * config('hisabdali.chamber'). Added by hand (batch 44).
 */
final class ChamberSettings
{
    private const START = [
        // The name of the chamber in an SMS, in its own words; empty = no SMS at all.
        'sms_name' => null,
        // By itself: the number when it is given; "soon your turn" when so many are before him; the evening before.
        'sms_given' => false, 'sms_near' => false, 'near' => 3, 'sms_before' => false,
        // The screen of the waiting room is refreshed after so many seconds.
        'screen_seconds' => 20,
    ];

    private const FIXED = [
        // Which text of the consent is shown and kept beside each yes (lang chamber_patients.consent). A new text = a new version.
        'consent_version' => '2026-12-1',
        // Batch 45: the text of a diagnostic centre (lang diag_patients.consent), where the tests of a bill stand beside the name.
        'diag_consent_version' => '2026-12-2',
        // The most months a super admin can write in the gate: a guard against a slip, not a rule of the law.
        'keep_months_max' => 240,
        'name_max' => 80, 'sms_name_max' => 25, 'per_page' => 50, 'search_max' => 5000, 'found_max' => 50,
        'near_min' => 1, 'near_max' => 10, 'screen_min' => 10, 'screen_max' => 120,
        // Days ahead and back that a serial can be given for; how many a day can have.
        'ahead_days' => 180, 'back_days' => 31, 'day_max' => 500,
        'sittings_max' => 20, 'max_max' => 500, 'minutes_max' => 120, 'book_days' => 14, 'coming_days' => 90,
        // The hours in which SMS go, and those of the evening before.
        'sms_hours' => [8, 22], 'evening_hours' => [18, 21], 'sms_max' => 300,
    ];

    /** A fixed limit. */
    public static function get(string $key): mixed
    {
        return config('hisabdali.chamber.'.$key, self::FIXED[$key] ?? null);
    }

    /** @return array{sms_name: ?string, sms_given: bool, sms_near: bool, near: int, sms_before: bool, screen_seconds: int} */
    public static function of(Business $business): array
    {
        return array_replace(self::START, array_intersect_key((array) (($business->settings ?? [])['chamber'] ?? []), self::START));
    }

    /** @param array<string, mixed> $values @throws ChamberException sms_name */
    public static function save(Business $business, array $values): void
    {
        DB::transaction(function () use ($business, $values) {
            $row = Business::query()->whereKey($business->getKey())->lockForUpdate()->firstOrFail();
            $old = self::of($row);
            $new = array_replace($old, array_intersect_key($values, self::START));
            blank($new['sms_name']) && ($new['sms_given'] || $new['sms_near'] || $new['sms_before']) && throw new ChamberException('sms_name', [], 'sms_name', 'chamber_hours');
            $row->forceFill(['settings' => ['chamber' => $new] + (array) ($row->settings ?? [])])->save();
            $business->setRawAttributes($row->getAttributes(), true);
            $changes = Audit::compare($old, $new);
            $changes === [] || Audit::record('health.chamber.hours.settings', $row, summary: __('chamber_hours.audit.settings', ['count' => Display::number(count($changes))], 'bn'), changes: $changes, business: $row);
        });
    }

    public static function today(): string
    {
        return CarbonImmutable::now('Asia/Dhaka')->toDateString();
    }

    /** "17:05" now in Dhaka. */
    public static function clock(): string
    {
        return CarbonImmutable::now('Asia/Dhaka')->format('H:i');
    }

    /** One writer at a time for the patients, hours and serials of a chamber; inside the caller's transaction, before any row is locked. */
    public static function lock(Business|string $business): void
    {
        DB::select('select pg_advisory_xact_lock(hashtext(?))', ['chamber:'.($business instanceof Business ? $business->getKey() : $business)]);
    }

    /** "১২" for a Bangla text, "12" for an English one, whatever the page speaks. */
    public static function num(int|string|null $n, ?string $locale = null): string
    {
        $n = strtr((string) $n, ['০' => '0', '১' => '1', '২' => '2', '৩' => '3', '৪' => '4', '৫' => '5', '৬' => '6', '৭' => '7', '৮' => '8', '৯' => '9']);

        return ($locale ?? app()->getLocale()) === 'bn' ? strtr($n, ['0' => '০', '1' => '১', '2' => '২', '3' => '৩', '4' => '৪', '5' => '৫', '6' => '৬', '7' => '৭', '8' => '৮', '9' => '৯']) : $n;
    }
}
