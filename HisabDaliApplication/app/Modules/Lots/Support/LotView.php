<?php

namespace App\Modules\Lots\Support;

use App\Models\Business;
use App\Modules\Lots\Models\Lot;
use App\Modules\Stock\Support\Num;
use App\Modules\Stock\Support\StockQty;
use App\Support\Display;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * M09.03 How a lot is shown: its one-line label (BR-M08.02-03), status
 * chips (MSG-M09.03-09 / -10 / -15) and display value (balance × the item's
 * average cost). Added by hand (batch 7).
 */
final class LotView
{
    /** Today in Asia/Dhaka (Y-m-d). */
    public static function today(): string
    {
        return CarbonImmutable::now('Asia/Dhaka')->toDateString();
    }

    /** "{lot_no} · {item} · {cycle} · {lot date} · {grade} · {balance}" (BR-M08.02-03). */
    public static function label(Lot $lot, ?Business $business = null): string
    {
        $parts = [$lot->lot_no, $lot->item?->name];

        if ($lot->isHarvestLot() && $lot->operation) {
            $parts[] = $lot->operation->title;
        }

        $parts[] = $lot->lot_date ? Display::date($lot->lot_date) : null;

        if ($grade = $lot->grade()) {
            $parts[] = __('lots.options.grade.'.$grade);
        }

        if ($lot->item) {
            $parts[] = StockQty::text($lot->item, $lot->qty_balance, $business);
        }

        return implode(' · ', array_filter($parts, fn ($p) => $p !== null && $p !== ''));
    }

    /**
     * Chips of a lot: void, expired, expiring within the alert window,
     * expiry missing, depleted.
     *
     * @return list<array{text: string, tone: string}>
     */
    public static function chips(Lot $lot, ?int $alertDays = null, ?string $today = null): array
    {
        $today ??= self::today();
        $chips = [];

        if ($lot->isVoid()) {
            return [['text' => __('lots.chips.void'), 'tone' => 'gray']];
        }

        if ($lot->status === Lot::DEPLETED) {
            $chips[] = ['text' => __('lots.options.status.depleted'), 'tone' => 'gray'];
        }

        $days = $lot->daysLeft($today);

        if ($days !== null && $days < 0) {
            $chips[] = ['text' => __('lots.chips.expired'), 'tone' => 'rose'];
        } elseif ($days !== null && $alertDays !== null && $days <= $alertDays) {
            $chips[] = ['text' => __('lots.chips.expiring', ['days' => Display::number($days)]), 'tone' => 'amber'];
        }

        if (! empty(((array) $lot->meta)['expiry_missing']) && ! $lot->expires_on) {
            $chips[] = ['text' => __('lots.chips.expiry_missing'), 'tone' => 'amber'];
        }

        return $chips;
    }

    /** Tailwind classes of a chip tone. */
    public static function tone(string $tone): string
    {
        return match ($tone) {
            'rose' => 'bg-rose-50 text-rose-700',
            'amber' => 'bg-amber-50 text-amber-800',
            'emerald' => 'bg-emerald-50 text-emerald-700',
            default => 'bg-gray-100 text-gray-700',
        };
    }

    /** Display value (paisa) of a lot's balance at the item's moving average; null when no cost is known. */
    public static function value(Lot $lot): ?int
    {
        $avg = DB::table('item_costs')->where('item_id', $lot->item_id)->value('avg_unit_cost');

        if ($avg === null) {
            return null;
        }

        return Num::amount(Num::parse((string) $lot->qty_balance, Num::QTY), Num::parse((string) $avg, Num::RATE));
    }

    /** Source of a lot in words: "ফসল তোলা HV-26-…" / "কেনা PU-…" (FR-M09.03-16). */
    public static function source(Lot $lot): string
    {
        $type = in_array($lot->source_type, Lot::SOURCES, true) ? $lot->source_type : 'other';

        return trim(__('lots.options.source.'.$type).' '.($lot->source_number ?? ''));
    }

    /** Link to the record that made a lot, when that page exists. */
    public static function sourceUrl(Lot $lot): ?string
    {
        $route = match ($lot->source_type) {
            'harvest' => 'panel.harvests.show',
            'purchase' => 'panel.purchases.show',
            'return' => 'panel.vouchers.show',
            default => null,
        };

        if (! $route || ! $lot->source_ref_id || ! \Illuminate\Support\Facades\Route::has($route)) {
            return null;
        }

        // Batch 51: only for who may open that page.
        $may = match ($lot->source_type) {
            'harvest' => \App\Support\Access\Access::allows('agri.harvest.harvest.view'),
            'purchase' => \App\Support\Access\Access::allows('core.purchase.purchase.view'),
            default => \App\Modules\Vouchers\Support\VoucherAccess::mayOpen((string) $lot->source_ref_id),
        };

        if (! $may) {
            return null;
        }

        return route($route, $lot->source_ref_id);
    }
}
