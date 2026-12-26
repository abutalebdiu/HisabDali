<?php

namespace App\Modules\Serials\Support;

use App\Models\Business;
use App\Models\Voucher;
use App\Models\VoucherLine;
use App\Modules\Serials\Models\SerialUnit;
use App\Modules\Stock\Support\StockService;
use Illuminate\Support\Facades\DB;

/**
 * M63.01 How many numbers are not written yet: of a purchase, of a sale, of
 * what stands in the stock. Reckoned from the papers each time, nothing is
 * kept. Added by hand (batch 38).
 */
final class Missing
{
    /**
     * Goods of a purchase that have a number, less what went back.
     *
     * @return array<string, array{name: string, kind: string, two: bool, bought: int, written: int, missing: int}> by item
     */
    public static function ofPurchase(Voucher $purchase): array
    {
        if ($purchase->voucher_type !== 'purchase' || $purchase->status !== Voucher::POSTED) {
            return [];
        }

        $rows = DB::table('voucher_lines as l')->join('phone_goods as g', 'g.item_id', '=', 'l.item_id')->join('items as i', 'i.id', '=', 'l.item_id')
            ->where('l.voucher_id', $purchase->getKey())->where('l.line_kind', 'item')->where('g.number_kind', '!=', 'none')
            ->groupBy('l.item_id', 'i.name', 'g.number_kind', 'g.two_numbers')->orderBy('i.name')
            ->selectRaw("l.item_id, i.name, g.number_kind, g.two_numbers, sum(l.qty_base) as bought, (select coalesce(sum(r.qty_base), 0) from voucher_lines r join vouchers rv on rv.id = r.voucher_id where rv.ref_voucher_id = ? and rv.voucher_type = 'purchase_return' and rv.status = 'posted' and r.item_id = l.item_id and r.line_kind = 'item') as back,
                (select count(*) from serial_units u where u.purchase_voucher_id = ? and u.item_id = l.item_id and u.state <> 'dropped') as written, (select count(*) from serial_units u where u.purchase_voucher_id = ? and u.item_id = l.item_id and u.state = 'with_supplier') as sent", [$purchase->getKey(), $purchase->getKey(), $purchase->getKey()])->get();

        $out = [];

        foreach ($rows as $r) {
            $bought = (int) floor((float) $r->bought);
            // Went back without a number having been written: nobody writes those any more.
            $unknown = max(0, (int) floor((float) $r->back) - (int) $r->sent);
            $out[(string) $r->item_id] = ['name' => $r->name, 'kind' => $r->number_kind, 'two' => (bool) $r->two_numbers, 'bought' => $bought, 'written' => (int) $r->written, 'missing' => max(0, $bought - $unknown - (int) $r->written)];
        }

        return $out;
    }

    /** Pieces of an item in the stock (or sold without a number) that have none yet. */
    public static function inStock(Business $b, string $itemId): int
    {
        $hand = intdiv(max(0, StockService::onHand($itemId)), 1000);
        $written = SerialUnit::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->where('item_id', $itemId)->where('state', SerialUnit::IN_STOCK)->count();

        return max(0, $hand + array_sum(array_column(self::ofSales($b, $itemId), 'missing')) - $written);
    }

    /**
     * Lines of a sale that went out without all their numbers.
     *
     * @return array<string, array{line: VoucherLine, missing: int}> by line
     */
    public static function ofSale(Voucher $sale): array
    {
        $rows = collect(self::ofSales(null, null, (string) $sale->getKey()))->keyBy('line_id');

        return $rows->isEmpty() ? [] : VoucherLine::withoutGlobalScope('business')->whereIn('id', $rows->keys())->with('item')->orderBy('line_no')->get()
            ->mapWithKeys(fn (VoucherLine $l) => [(string) $l->id => ['line' => $l, 'missing' => $rows[(string) $l->id]['missing']]])->all();
    }

    /** All sales of a business, of an item or one sale, with numbers to write. @return list<array{line_id: string, voucher_id: string, item_id: string, name: string, number: string, day: string, missing: int}> */
    public static function ofSales(?Business $b, ?string $itemId = null, ?string $saleId = null, int $most = 500): array
    {
        return DB::table('voucher_lines as l')->join('vouchers as v', 'v.id', '=', 'l.voucher_id')->join('phone_goods as g', 'g.item_id', '=', 'l.item_id')->join('items as i', 'i.id', '=', 'l.item_id')
            ->where('v.voucher_type', 'sale')->where('v.status', Voucher::POSTED)->where('l.line_kind', 'item')->where('g.number_kind', '!=', 'none')
            // Went out without all its numbers. What was sold before the good had numbers at all is not asked for.
            ->whereRaw("(l.meta->>'serials_late') is not null")
            ->when($b !== null, fn ($q) => $q->where('v.business_id', $b->getKey()))->when($itemId !== null, fn ($q) => $q->where('l.item_id', $itemId))->when($saleId !== null, fn ($q) => $q->where('v.id', $saleId))
            ->selectRaw("l.id as line_id, v.id as voucher_id, l.item_id, i.name, v.number, v.voucher_date as day, l.qty_base
                - (select coalesce(sum(r.qty_base), 0) from voucher_lines r join vouchers rv on rv.id = r.voucher_id where r.ref_line_id = l.id and rv.voucher_type = 'sale_return' and rv.status = 'posted')
                + (select count(distinct m.serial_unit_id) from serial_moves m where m.kind = 'came_back' and m.undone_at is null and m.voucher_line_id in (select r2.id from voucher_lines r2 where r2.ref_line_id = l.id))
                - (select count(distinct m2.serial_unit_id) from serial_moves m2 where m2.kind = 'sold' and m2.undone_at is null and m2.voucher_line_id = l.id) as missing")
            ->orderBy('v.voucher_date')->orderBy('v.number')->limit($most)->get()
            ->filter(fn ($r) => (float) $r->missing >= 1)->map(fn ($r) => ['line_id' => (string) $r->line_id, 'voucher_id' => (string) $r->voucher_id, 'item_id' => (string) $r->item_id, 'name' => $r->name, 'number' => $r->number, 'day' => substr((string) $r->day, 0, 10), 'missing' => (int) $r->missing])->values()->all();
    }
}
