<?php

namespace App\Modules\DiagReady\Support;

use App\Models\Business;
use App\Modules\ChamberPatients\Support\ChamberException;
use App\Support\Audit\Audit;
use App\Support\Display;
use Illuminate\Support\Facades\DB;

/**
 * M77.05 What a centre sets for the SMS "your papers are ready", kept as
 * businesses.settings "diag_ready". Every SMS costs the centre, so all is off
 * at the start, and nothing goes before the centre has written the name that
 * stands in an SMS. Fixed limits are config('hisabdali.diag_ready'). Added by
 * hand (batch 45).
 */
final class ReadySettings
{
    private const START = [
        // By itself, some minutes after the last tick.
        'sms' => false,
        // The name in an SMS, in the centre's own words; empty = no SMS at all.
        'sms_name' => null,
        // "সকাল ৯টা থেকে রাত ৯টা", in own words; empty = left out.
        'hours' => null,
        // "কিছু টাকা বাকি আছে", never how much.
        'owed' => false,
        // Once more when it was not collected after so many days; 0 = off.
        'again' => 0,
    ];

    public const AGAIN = [0, 3, 7];

    private const FIXED = [
        'per_page' => 30, 'by_test_max' => 500,
        // Days for which papers that were handed over stay in the list.
        'handed_days' => 7,
        // Minutes between the last tick and the SMS, so that a slip can be put right; what was ready longer ago than so many days gets none by itself.
        'wait_minutes' => 30, 'fresh_days' => 2,
        'sms_name_max' => 25, 'hours_max' => 40, 'sms_hours' => [9, 21], 'sms_max' => 300,
    ];

    /** A fixed limit. */
    public static function get(string $key): mixed
    {
        return config('hisabdali.diag_ready.'.$key, self::FIXED[$key] ?? null);
    }

    /** @return array{sms: bool, sms_name: ?string, hours: ?string, owed: bool, again: int} */
    public static function of(Business $business): array
    {
        return array_replace(self::START, array_intersect_key((array) (($business->settings ?? [])['diag_ready'] ?? []), self::START));
    }

    /** @param array<string, mixed> $values @throws ChamberException sms_name, words */
    public static function save(Business $business, array $values): void
    {
        DB::transaction(function () use ($business, $values) {
            $row = Business::query()->whereKey($business->getKey())->lockForUpdate()->firstOrFail();
            $old = self::of($row);
            $new = array_replace($old, array_intersect_key($values, self::START));
            blank($new['sms_name']) && ($new['sms'] || $new['again'] > 0) && throw new ChamberException('sms_name', [], 'sms_name', 'diag_ready');
            // An SMS never says that there was a test or a report.
            preg_match('/রিপোর্ট|টেস্ট|পরীক্ষা|রেজাল্ট|ফলাফল|report|test|result/iu', (string) $new['hours']) === 1 && throw new ChamberException('words', [], 'hours', 'diag_ready');
            $row->forceFill(['settings' => ['diag_ready' => $new] + (array) ($row->settings ?? [])])->save();
            $business->setRawAttributes($row->getAttributes(), true);
            $changes = Audit::compare($old, $new);
            $changes === [] || Audit::record('health.diagnostic.papers.settings', $row, summary: __('diag_ready.audit.settings', ['count' => Display::number(count($changes))], 'bn'), changes: $changes, business: $row);
        });
    }
}
