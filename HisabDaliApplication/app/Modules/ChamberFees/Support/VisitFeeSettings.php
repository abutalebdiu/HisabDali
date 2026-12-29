<?php

namespace App\Modules\ChamberFees\Support;

use App\Models\Business;
use App\Modules\ChamberPatients\Support\ChamberSettings;
use App\Support\Audit\Audit;
use Illuminate\Support\Facades\DB;

/** M76.02 Limits of the visit fees (config hisabdali.chamber_fees over these), and how much less the desk may take by itself: nothing at the start (businesses.settings "chamber_fees"). Added by hand (batch 44). */
final class VisitFeeSettings
{
    private const FIXED = [
        // The most for one visit, in taka: a guard against a slip of the finger.
        'money_max' => 100000,
        // Days back that the list "not taken yet" looks.
        'unpaid_days' => 7,
        'within_max' => 365,
        'per_page' => 50,
    ];

    public static function get(string $key): int
    {
        return (int) config('hisabdali.chamber_fees.'.$key, self::FIXED[$key] ?? 0);
    }

    /** Percent of a fee that whoever takes it may let go without fee.manage. */
    public static function lessPercent(Business $business): int
    {
        return max(0, min(100, (int) ((($business->settings ?? [])['chamber_fees'] ?? [])['less_percent'] ?? 0)));
    }

    public static function save(Business $business, int $percent): void
    {
        DB::transaction(function () use ($business, $percent) {
            ChamberSettings::lock($business);
            $row = Business::query()->whereKey($business->getKey())->lockForUpdate()->firstOrFail();
            $old = ['less_percent' => self::lessPercent($row)];
            $row->forceFill(['settings' => ['chamber_fees' => ['less_percent' => $percent]] + (array) ($row->settings ?? [])])->save();
            $business->setRawAttributes($row->getAttributes(), true);
            $changes = Audit::compare($old, ['less_percent' => $percent]);
            $changes === [] || Audit::record('health.chamber.fee.settings', $row, summary: __('chamber_fees.audit.settings', [], 'bn'), changes: $changes, business: $row);
        });
    }
}
