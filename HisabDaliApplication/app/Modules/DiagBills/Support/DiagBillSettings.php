<?php

namespace App\Modules\DiagBills\Support;

use App\Models\Business;
use App\Modules\ChamberPatients\Support\ChamberSettings;
use App\Support\Audit\Audit;
use Illuminate\Support\Facades\DB;

/**
 * M77.02 Limits of the bills of a centre (config hisabdali.diag_bills over
 * these), and what its owner sets (businesses.settings "diag_bills"): how
 * much less the desk may take by itself (nothing at the start), and whether
 * the desk is told when papers are handed over with something owed. Added by
 * hand (batch 45).
 */
final class DiagBillSettings
{
    private const START = ['less_percent' => 0, 'owed' => 'warn'];

    /** warn = the desk is told that something is owed; off = it is not. */
    public const OWED = ['warn', 'off'];

    private const FIXED = [
        // Tests of one bill.
        'tests_max' => 50,
        // Days that papers can be promised ahead.
        'ready_days' => 90,
        'per_page' => 50,
    ];

    public static function get(string $key): int
    {
        return (int) config('hisabdali.diag_bills.'.$key, self::FIXED[$key] ?? 0);
    }

    /** @return array{less_percent: int, owed: string} */
    public static function of(Business $business): array
    {
        $kept = array_replace(self::START, array_intersect_key((array) (($business->settings ?? [])['diag_bills'] ?? []), self::START));

        return ['less_percent' => max(0, min(100, (int) $kept['less_percent'])), 'owed' => in_array($kept['owed'], self::OWED, true) ? $kept['owed'] : 'warn'];
    }

    /** Percent of a bill that the desk may let go without bill.manage. */
    public static function lessPercent(Business $business): int
    {
        return self::of($business)['less_percent'];
    }

    /** "Money first, papers after": is the desk told when something is owed? */
    public static function warnsOwed(Business $business): bool
    {
        return self::of($business)['owed'] === 'warn';
    }

    /** @param array{less_percent?: int, owed?: string} $values */
    public static function save(Business $business, array $values): void
    {
        DB::transaction(function () use ($business, $values) {
            ChamberSettings::lock($business);
            $row = Business::query()->whereKey($business->getKey())->lockForUpdate()->firstOrFail();
            $old = self::of($row);
            $new = array_replace($old, array_intersect_key($values, self::START));
            $row->forceFill(['settings' => ['diag_bills' => $new] + (array) ($row->settings ?? [])])->save();
            $business->setRawAttributes($row->getAttributes(), true);
            $changes = Audit::compare($old, $new);
            $changes === [] || Audit::record('health.diagnostic.bill.settings', $row, summary: __('diag_bills.audit.settings', [], 'bn'), changes: $changes, business: $row);
        });
    }
}
