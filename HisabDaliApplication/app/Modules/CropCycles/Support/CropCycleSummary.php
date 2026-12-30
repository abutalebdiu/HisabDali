<?php

namespace App\Modules\CropCycles\Support;

use App\Models\Activity;
use App\Models\Business;
use App\Models\Operation;
use App\Modules\Assets\Support\AreaUnits;
use App\Modules\ModuleRegistry\Support\ModuleSettings;
use App\Support\Access\CurrentBusiness;
use Illuminate\Support\Facades\DB;

/**
 * M06.01 / M06.02 The figures of a cycle's detail page (FR-M06.01-10,
 * BR-M06.01-05, -06, BR-M06.02-03, -06). Added by hand. Everything is read
 * from the ledger and the activities when the page opens; nothing is stored.
 *
 *  - cost(): production cost to date C = Σ (debit − credit) of expense
 *    accounts on ledger lines with the cycle's operation_id, except 5900;
 *    moved to stock M = credit − debit on 5900; left on the cycle = C − M;
 *    by account; budget used = round(C ÷ budget × 100) (amber at
 *    budget_warn_pct, red at 100). Only shown to holders of the report key;
 *  - activityCounts(): per type "{type}: {count} বার, মোট {qty}" (done only);
 *  - sownArea(): Σ sowing and transplanting on the cycle's own plot, in শতাংশ.
 *
 * STAND-IN: harvested quantity and the borga share due (BR-M06.01-04) need
 * the harvest module (M08.01, another agent); the page shows the share
 * percentage only until then.
 */
final class CropCycleSummary
{
    public const MOVED_TO_STOCK = '5900';

    /** @return array{total: int, moved: int, left: int, by_account: list<array{code: string, name: string, amount: int}>, budget: ?int, used_pct: ?int, tone: string} */
    public static function cost(Operation $cycle): array
    {
        $rows = DB::table('ledger_lines as l')
            ->join('accounts as a', 'a.id', '=', 'l.account_id')
            ->where('l.business_id', $cycle->business_id)
            ->where('l.operation_id', $cycle->getKey())
            ->where('l.is_closing', false) // M13.20
            ->where('a.account_type', 'expense')
            ->groupBy('a.id', 'a.code', 'a.name_bn', 'a.name_en')
            ->orderBy('a.code')
            ->get(['a.code', 'a.name_bn', 'a.name_en', DB::raw('sum(l.debit) as debit'), DB::raw('sum(l.credit) as credit')]);

        $en = app()->getLocale() === 'en';
        $total = 0;
        $moved = 0;
        $by = [];

        foreach ($rows as $r) {
            $net = (int) $r->debit - (int) $r->credit;

            if ((string) $r->code === self::MOVED_TO_STOCK) {
                $moved += -$net;

                continue;
            }

            if ($net === 0) {
                continue;
            }

            $total += $net;
            $by[] = ['code' => (string) $r->code, 'name' => (string) ($en ? $r->name_en : $r->name_bn), 'amount' => $net];
        }

        $budget = $cycle->planned_amount_paisa !== null && $cycle->planned_amount_paisa > 0 ? (int) $cycle->planned_amount_paisa : null;
        $pct = $budget ? (int) floor($total * 100 / $budget + 0.5) : null;
        $warn = (int) ModuleSettings::get(CurrentBusiness::get(), 'M06', 'budget_warn_pct');

        return [
            'total' => $total,
            'moved' => $moved,
            'left' => $total - $moved,
            'by_account' => $by,
            'budget' => $budget,
            'used_pct' => $pct,
            'tone' => $pct === null ? 'none' : ($pct >= 100 ? 'red' : ($pct >= $warn ? 'amber' : 'plain')),
        ];
    }

    /** Cost written on activities but not posted (information only). */
    public static function unpostedActivityCost(Operation $cycle): int
    {
        return (int) Activity::withoutGlobalScope('business')->where('operation_id', $cycle->getKey())
            ->where('status', Activity::DONE)->whereNull('entry_id')->sum('cost_paisa');
    }

    /** @return list<array{type: string, count: int, qty: ?float, unit: ?string}> */
    public static function activityCounts(Operation $cycle): array
    {
        $rows = Activity::withoutGlobalScope('business')
            ->where('operation_id', $cycle->getKey())->where('status', Activity::DONE)
            ->groupBy('activity_type', 'unit')
            ->orderBy('activity_type')
            ->get(['activity_type', 'unit', DB::raw('count(*) as n'), DB::raw('sum(qty) as qty')]);

        $out = [];

        foreach ($rows as $r) {
            $out[] = ['type' => (string) $r->activity_type, 'count' => (int) $r->n, 'qty' => $r->qty !== null ? (float) $r->qty : null, 'unit' => $r->unit];
        }

        return $out;
    }

    /** Area sown or transplanted on the cycle's plot, in শতাংশ (null when a unit has no value). */
    public static function sownArea(Business $business, Operation $cycle): ?float
    {
        $rows = Activity::withoutGlobalScope('business')
            ->where('operation_id', $cycle->getKey())->where('status', Activity::DONE)
            ->whereIn('activity_type', ['sowing', 'transplanting'])
            ->where(fn ($q) => $q->where('asset_id', $cycle->asset_id)->orWhereNull('asset_id'))
            ->whereNotNull('qty')
            ->get(['qty', 'unit', 'done_on']);

        $total = 0.0;

        foreach ($rows as $r) {
            $factor = AreaUnits::factor((string) ($r->unit ?: AreaUnits::base()), $business, $r->done_on?->toDateString());

            if ($factor === null) {
                return null;
            }

            $total += AreaUnits::toDecimal((float) $r->qty, $factor);
        }

        return round($total, 4);
    }
}
