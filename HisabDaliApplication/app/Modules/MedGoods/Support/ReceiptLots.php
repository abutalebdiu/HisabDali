<?php

namespace App\Modules\MedGoods\Support;

use App\Models\Business;
use App\Models\Voucher;
use App\Modules\Reports\Support\ModuleSwitch;
use Illuminate\Support\Facades\DB;

/** M83.03 Batch and expiry of what was sold, for the receipt of the counter; only when the shop has it on. Added by hand (batch 46). */
final class ReceiptLots
{
    /** @return array<string, list<array{no: string, expires: ?string}>> by item, the one that ends first on top */
    public static function of(Business $b, Voucher $sale): array
    {
        if (! ModuleSwitch::on($b, 'M83') || ! MedSettings::receiptLots($b)) {
            return [];
        }

        return DB::table('lot_allocations as a')->join('stock_movements as m', 'm.id', '=', 'a.stock_movement_id')->join('lots as l', 'l.id', '=', 'a.lot_id')
            ->join('med_details as d', 'd.item_id', '=', 'a.item_id')->where('m.business_id', $b->getKey())->where('m.source_id', (string) $sale->getKey())->where('m.movement_type', 'sale_out')
            ->orderByRaw('l.expires_on is null')->orderBy('l.expires_on')->orderBy('l.lot_no')->distinct()->get(['a.item_id', 'l.lot_no', 'l.expires_on', DB::raw('l.expires_on is null as none')])
            ->groupBy('item_id')->map(fn ($of) => $of->map(fn ($r) => ['no' => (string) $r->lot_no, 'expires' => $r->expires_on === null ? null : substr((string) $r->expires_on, 0, 10)])->values()->all())->all();
    }
}
