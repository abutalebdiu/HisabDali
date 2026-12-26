<?php

namespace App\Modules\Serials\Support;

use App\Models\Business;
use App\Models\Voucher;
use App\Modules\Items\Models\Item;
use App\Modules\PhoneGoods\Models\PhoneGood;
use App\Modules\Serials\Models\SerialUnit;
use Illuminate\Support\Facades\DB;

/**
 * M63.01 What the stock says beside the numbers that are written: "stock 5,
 * numbers 4". missing: pieces whose number is still to be written, those of
 * sales that wait for one too; over: more numbers than pieces (a paper of the
 * stock took a piece off without saying which). Reckoned each time. Added by
 * hand (batch 38).
 */
final class StockCount
{
    /**
     * What does not match first.
     *
     * @param  list<string>|null  $itemIds  null: all goods with a number
     * @return array<string, array{name: string, kind: string, stock: float, numbers: int, waits: int, missing: int, over: int}> by item
     */
    public static function of(Business $b, ?array $itemIds = null): array
    {
        $goods = PhoneGood::query()->withoutGlobalScope('business')->join('items', 'items.id', '=', 'phone_goods.item_id')->where('phone_goods.business_id', $b->getKey())->where('phone_goods.number_kind', '!=', 'none')
            ->when($itemIds !== null, fn ($q) => $q->whereIn('phone_goods.item_id', $itemIds))->when($itemIds === null, fn ($q) => $q->where('items.status', Item::ACTIVE))
            ->orderByRaw('lower(items.name)')->toBase()->get(['phone_goods.item_id', 'phone_goods.number_kind', 'items.name', DB::raw(Item::onHandSql().' as stock')]);

        if ($goods->isEmpty()) {
            return [];
        }

        $numbers = SerialUnit::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->where('state', SerialUnit::IN_STOCK)->groupBy('item_id')->selectRaw('item_id, count(*) as n')->pluck('n', 'item_id');
        $waits = [];

        foreach (Missing::ofSales($b, most: 5000) as $row) {
            $waits[$row['item_id']] = ($waits[$row['item_id']] ?? 0) + $row['missing'];
        }

        $rows = [];

        foreach ($goods as $g) {
            $id = (string) $g->item_id;
            $stock = (float) $g->stock;
            $n = (int) ($numbers[$id] ?? 0);
            $w = $waits[$id] ?? 0;
            $open = (int) floor(max(0, $stock)) + $w - $n;
            $rows[$id] = ['name' => $g->name, 'kind' => $g->number_kind, 'stock' => $stock, 'numbers' => $n, 'waits' => $w, 'missing' => max(0, $open), 'over' => max(0, -$open)];
        }

        uasort($rows, fn (array $x, array $y) => ($y['missing'] + $y['over'] <=> $x['missing'] + $x['over']));

        return $rows;
    }

    /** Pieces without a number, by item. @param list<string> $itemIds @return array<string, int> */
    public static function missing(Business $b, array $itemIds): array
    {
        return $itemIds === [] ? [] : array_map(fn (array $r) => $r['missing'], self::of($b, $itemIds));
    }

    /**
     * Purchases whose goods still have numbers to write, the latest first.
     *
     * @return list<array{id: string, number: string, day: string, missing: int}>
     */
    public static function purchases(Business $b, int $most = 30): array
    {
        $open = array_filter(array_map(fn (array $r) => $r['missing'], self::of($b)));

        if ($open === []) {
            return [];
        }

        $rows = DB::table('voucher_lines as l')->join('vouchers as v', 'v.id', '=', 'l.voucher_id')->where('v.business_id', $b->getKey())->where('v.voucher_type', 'purchase')->where('v.status', Voucher::POSTED)->where('l.line_kind', 'item')->whereIn('l.item_id', array_keys($open))
            ->groupBy('v.id', 'v.number', 'v.voucher_date', 'v.created_at', 'l.item_id')->orderByDesc('v.voucher_date')->orderByDesc('v.created_at')
            ->selectRaw("v.id, v.number, v.voucher_date, l.item_id, sum(l.qty_base) as bought,
                (select coalesce(sum(r.qty_base), 0) from voucher_lines r join vouchers rv on rv.id = r.voucher_id where rv.ref_voucher_id = v.id and rv.voucher_type = 'purchase_return' and rv.status = 'posted' and r.item_id = l.item_id and r.line_kind = 'item') as back,
                (select count(*) from serial_units u where u.purchase_voucher_id = v.id and u.item_id = l.item_id and u.state not in ('dropped', 'with_supplier')) as written")->limit(500)->get();
        $out = [];

        foreach ($rows as $r) {
            // Newest first: an old purchase whose pieces are sold long since is not asked for again.
            $n = min(max(0, (int) floor((float) $r->bought - (float) $r->back) - (int) $r->written), $open[(string) $r->item_id] ?? 0);

            if ($n > 0) {
                $open[(string) $r->item_id] -= $n;
                $out[(string) $r->id] ??= ['id' => (string) $r->id, 'number' => $r->number, 'day' => substr((string) $r->voucher_date, 0, 10), 'missing' => 0];
                $out[(string) $r->id]['missing'] += $n;
            }
        }

        return array_slice(array_values($out), 0, $most);
    }
}
