<?php

namespace App\Modules\EduFees\Support;

use App\Models\Business;
use App\Modules\EduStudents\Support\Houses;
use App\Support\Audit\Audit;
use Illuminate\Support\Facades\DB;

/** M73.02, M74.02 Limits of the fees (config hisabdali.edu_fees over these) and what a business chose for a house. No fee is proposed by the software. Added by hand (batch 43). */
final class FeeSettings
{
    private const FIXED = [
        // The most for one fee and one receipt, in taka: a guard against a slip of the finger.
        'money_max' => 1000000,
        // Months paid ahead at most, months back a month can be set, days back money can be written.
        'ahead_max' => 12,
        'back_months' => 12,
        // Students one press can ask for a single fee.
        'ask_max' => 3000,
        'per_page' => 30,
        // Students found by a search at most.
        'found_max' => 40,
        // Rows of one receipt.
        'lines_max' => 200,
    ];

    /** due_day: until which day of the month the fees of that month are expected; auto: the first of the month sets them by itself. */
    private const OWN = ['due_day' => 10, 'auto' => true];

    public static function get(string $key): mixed
    {
        return config('hisabdali.edu_fees.'.$key, self::FIXED[$key] ?? null);
    }

    /** @return array{due_day: int, auto: bool} */
    public static function of(Business $business, string $house): array
    {
        $saved = array_intersect_key((array) (($business->settings ?? [])['edu_fees'][$house] ?? []), self::OWN);
        $all = array_replace(self::OWN, (array) config('hisabdali.edu_fees.start', []), $saved);

        return ['due_day' => max(1, min(28, (int) $all['due_day'])), 'auto' => (bool) $all['auto']];
    }

    /** @param array{due_day?: int, auto?: bool} $values */
    public static function save(Business $business, string $house, array $values): void
    {
        DB::transaction(function () use ($business, $house, $values) {
            $row = Business::query()->whereKey($business->getKey())->lockForUpdate()->firstOrFail();
            $old = self::of($row, $house);
            $all = (array) ($row->settings ?? []);
            $mine = (array) ($all['edu_fees'] ?? []);
            $mine[$house] = array_replace($old, array_intersect_key($values, self::OWN));
            $row->forceFill(['settings' => ['edu_fees' => $mine] + $all])->save();
            $business->setRawAttributes($row->getAttributes(), true);
            $changes = Audit::compare($old, self::of($row, $house));

            if ($changes !== []) {
                Audit::record(Houses::key($house, 'fee.settings'), $row, summary: __('edu_fees.audit.settings', [], 'bn'), changes: $changes, business: $row);
            }
        });
    }
}
