<?php

namespace App\Modules\BakeSupplies\Support;

use App\Models\Business;
use App\Models\Voucher;
use App\Models\VoucherLine;
use App\Modules\BakeSupplies\Models\BakeOutlet;
use App\Modules\BakeSupplies\Models\BakeSupply;
use App\Modules\BakeSupplies\Models\BakeSupplyPaper;
use App\Modules\Items\Models\Item;
use App\Modules\Ledger\Support\Money;
use App\Modules\Sales\Support\SalesBook;
use App\Modules\Sales\Support\SalesService;
use App\Modules\SchoolOrders\Support\Goods;
use App\Modules\Stock\Support\Adjustments;
use App\Modules\Stock\Support\Num;
use App\Support\Audit\Audit;
use App\Support\Display;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * M67.04 The only writer of the round. One stop is one transaction and one
 * form:
 *
 *  - a shop: what came back is ordinary returns against his earlier sales of
 *    that good, the newest first, at the price they were sold for; what is
 *    given is one ordinary sale on credit;
 *  - an own outlet: ordinary transfers home and out; no sale, no debt;
 *  - what came back spoiled goes on to waste (damage, 5230) at once.
 *
 * Returns come before the sale, so today's goods are never the ones that come
 * back. The row of the outlet is locked first. Nothing of the papers is copied
 * here: SupplyBook reads them. Added by hand (batch 40).
 */
final class Supplies
{
    /** @return Builder<BakeSupply> */
    public static function query(Business $b): Builder
    {
        return BakeSupply::query()->withoutGlobalScope('business')->where('bake_supplies.business_id', $b->getKey());
    }

    /** One, or 404. */
    public static function find(Business $b, string $id): BakeSupply
    {
        Str::isUuid($id) || abort(404);

        return self::query($b)->with(['outlet.party', 'outlet.store', 'papers.voucher', 'papers.entry', 'creator'])->find($id) ?? abort(404);
    }

    /**
     * $data: form_key, day, note, override_reason, goods: item id => [give, back (typed, in the unit of the good), waste (bool: all that came back is spoiled)].
     *
     * @param  array<string, mixed>  $data
     *
     * @throws SupplyException closed, nothing, goods, no_price, back_over; \App\Modules\Sales\Support\SalesException, \App\Modules\Stock\Support\StockException
     */
    public static function save(Business $b, BakeOutlet $outlet, array $data, string $userId): BakeSupply
    {
        return DB::transaction(function () use ($b, $outlet, $data, $userId) {
            $at = Outlets::lock($b, $outlet);
            // Then the business, as every paper does, before anything is written: two shops at once wait for each other in one order.
            Business::query()->whereKey($b->getKey())->lockForUpdate()->first();

            if (($again = self::query($b)->where('form_key', $data['form_key'])->first()) !== null) {
                return $again->setRelation('outlet', $at);
            }

            $at->isOpen() || throw new SupplyException('closed', ['name' => $at->label()]);
            $give = $back = [];

            foreach ((array) $data['goods'] as $id => $row) {
                ($n = self::milli($row['give'] ?? null)) > 0 && $give[(string) $id] = $n;
                ($n = self::milli($row['back'] ?? null)) > 0 && $back[(string) $id] = $n;
            }

            $give === [] && $back === [] && throw new SupplyException('nothing', [], 'goods');
            $items = Goods::items($b, $ids = array_map(strval(...), array_keys($give + $back)));
            array_diff($ids, $items->keys()->all()) === [] || throw new SupplyException('goods', [], 'goods');
            $day = (string) $data['day'];
            $supply = new BakeSupply;
            $supply->forceFill(['business_id' => $b->getKey(), 'bake_outlet_id' => $at->getKey(), 'day' => $day, 'note' => ($data['note'] ?? null) ?: null, 'form_key' => $data['form_key'], 'created_by' => $userId])->save();
            $supply->setRelation('outlet', $at);
            $main = Goods::store($b);
            $said = (string) __('bake_supplies.papers.note', ['name' => $at->label()], 'bn');

            $at->isShop() ? self::back($b, $supply, $items, $back, $day, $main, $said, $userId) : self::move($b, $supply, BakeSupplyPaper::HOME, $items, $back, (string) $at->stock_location_id, $main, $day, $userId);

            foreach ($back as $id => $n) {
                if (! empty($data['goods'][$id]['waste'])) {
                    $entry = Adjustments::create($b, 'damage', ['item_id' => $id, 'store_id' => $main, 'qty' => Num::format($n, 3), 'unit_id' => (string) $items[$id]->base_unit_id, 'reason' => (string) __('bake_supplies.papers.waste', ['name' => $at->label()], 'bn'), 'date' => $day], userId: $userId);
                    self::paper($supply, BakeSupplyPaper::WASTE, entryId: (string) $entry->getKey());
                }
            }

            $at->isShop() ? self::sell($b, $supply, $items, $give, $day, $main, $said, $data['override_reason'] ?? null, $userId) : self::move($b, $supply, BakeSupplyPaper::OUT, $items, $give, $main, (string) $at->stock_location_id, $day, $userId);
            Audit::record('commerce.bakery.supply.created', $supply, summary: (string) __('bake_supplies.audit.saved', ['name' => $at->label(), 'day' => Display::date($supply->day)], 'bn'), meta: ['given' => count($give), 'back' => count($back)], business: $b);

            return $supply;
        });
    }

    /**
     * Written by mistake: all its papers that still stand are taken back, the last first. Refused by the common rules when goods given then came back later, or are not there any more.
     *
     * @throws SupplyException undone; \App\Modules\Sales\Support\SalesException, \App\Modules\Stock\Support\StockException, \App\Modules\Vouchers\Support\VoucherException
     */
    public static function undo(Business $b, BakeSupply $supply, string $word, string $userId): void
    {
        DB::transaction(function () use ($b, $supply, $word, $userId) {
            Outlets::lock($b, $supply->outlet);
            $row = self::query($b)->lockForUpdate()->findOrFail($supply->getKey())->load(['outlet.party', 'outlet.store', 'papers.voucher', 'papers.entry']);
            $row->isUndone() && throw new SupplyException('undone', ['name' => $row->outlet->label()]);
            $why = mb_substr((string) __('bake_supplies.papers.undone', ['name' => $row->outlet->label(), 'word' => trim($word)], 'bn'), 0, 200);
            $order = array_flip([BakeSupplyPaper::SALE, BakeSupplyPaper::OUT, BakeSupplyPaper::WASTE, BakeSupplyPaper::RETURN, BakeSupplyPaper::HOME]);

            foreach ($row->papers->sortBy(fn (BakeSupplyPaper $p) => $order[$p->kind]) as $p) {
                if (! $p->stands()) {
                    continue;
                }

                match ($p->kind) {
                    BakeSupplyPaper::SALE => SalesService::reverseSale($p->voucher, $why, $userId),
                    BakeSupplyPaper::RETURN => SalesService::reverseReturn($p->voucher, $why, $userId),
                    default => Adjustments::reverse($p->entry, $why, userId: $userId),
                };
            }

            $row->forceFill(['undone_at' => now(), 'undone_word' => trim($word)])->save();
            Audit::record('commerce.bakery.supply.undone', $row, summary: (string) __('bake_supplies.audit.undone', ['name' => $row->outlet->label(), 'day' => Display::date($row->day)], 'bn'), meta: ['reason' => trim($word)], business: $b);
        });
    }

    // ------------------------------------------------------------------ steps

    /** @param Collection<string, Item> $items @param array<string, int> $give @throws SupplyException no_price */
    private static function sell(Business $b, BakeSupply $supply, Collection $items, array $give, string $day, string $store, string $said, ?string $over, string $userId): void
    {
        if ($give === []) {
            return;
        }

        $at = $supply->outlet;
        $rates = Outlets::rates($b, $at, $items, Outlets::terms($b, [(string) $at->getKey()], $day)[(string) $at->getKey()], $day);
        $rows = [];

        foreach ($give as $id => $n) {
            ($rates[$id] ?? 0) > 0 || throw new SupplyException('no_price', ['item' => $items[$id]->name], 'goods.'.$id.'.give');
            $rows[] = ['item_id' => $id, 'unit_id' => (string) $items[$id]->base_unit_id, 'qty' => Num::format($n, 3), 'rate' => Money::toTaka($rates[$id]), 'stock_location_id' => $store];
        }

        [$sale] = SalesService::createSale($b, ['voucher_date' => $day, 'party_id' => (string) $at->party_id, 'items' => $rows, 'payments' => [], 'notes' => $said, 'override_reason' => ($over ?? null) ?: null], $userId);
        self::paper($supply, BakeSupplyPaper::SALE, voucherId: (string) $sale->getKey());
    }

    /**
     * Goods a shop gives back, shared over his sales of them, the newest first; one return for each sale. They come home to the main store, also when they were sold out of another one.
     *
     * @param  Collection<string, Item>  $items
     * @param  array<string, int>  $back
     *
     * @throws SupplyException back_over
     */
    private static function back(Business $b, BakeSupply $supply, Collection $items, array $back, string $day, string $store, string $said, string $userId): void
    {
        if ($back === []) {
            return;
        }

        $lines = VoucherLine::query()->withoutGlobalScope('business')->select('voucher_lines.*')->join('vouchers as v', 'v.id', '=', 'voucher_lines.voucher_id')->where('v.business_id', $b->getKey())->where('v.party_id', $supply->outlet->party_id)->where('v.voucher_type', 'sale')->where('v.status', Voucher::POSTED)->where('v.voucher_date', '<=', $day)
            ->where('voucher_lines.line_kind', 'item')->whereIn('voucher_lines.item_id', array_keys($back))->orderByDesc('v.voucher_date')->orderByDesc('v.created_at')->orderBy('voucher_lines.line_no')->limit((int) SupplySettings::get('sales_back') * count($back))->get();
        $done = SalesBook::returned($lines->map(fn (VoucherLine $l) => (string) $l->getKey())->all());
        $of = [];

        foreach ($back as $id => $want) {
            $left = $want;

            foreach ($lines->where('item_id', $id) as $l) {
                if ($left <= 0) {
                    break;
                }

                // In the unit of that sale; a dozen that does not come out even is left alone.
                $factor = Num::parse((string) $l->factor, Num::FACTOR);
                $open = Num::parse((string) $l->qty, Num::QTY) - ($done[(string) $l->getKey()]['qty'] ?? 0);
                $take = min($open, intdiv($left * 1000000, max(1, $factor)));

                if ($take > 0 && Num::toBase($take, $factor) * 1000000 === $take * $factor) {
                    $of[(string) $l->voucher_id][(string) $l->getKey()] = ['qty' => Num::format($take, 3), 'stock_location_id' => $store];
                    $left -= Num::toBase($take, $factor);
                }
            }

            $left > 0 && throw new SupplyException('back_over', ['item' => $items[$id]->name, 'n' => Display::quantity(Num::format($want - $left, 3)).' '.$items[$id]->unitSymbol()], 'goods.'.$id.'.back');
        }

        foreach ($of as $saleId => $rows) {
            $sale = Voucher::query()->withoutGlobalScope('business')->findOrFail($saleId);
            $return = SalesService::createReturn($b, $sale, ['voucher_date' => $day, 'return_reason' => (string) __('bake_supplies.papers.back', [], 'bn'), 'notes' => $said, 'lines' => $rows, 'refunds' => []], $userId);
            self::paper($supply, BakeSupplyPaper::RETURN, voucherId: (string) $return->getKey());
        }
    }

    /** @param Collection<string, Item> $items @param array<string, int> $goods */
    private static function move(Business $b, BakeSupply $supply, string $kind, Collection $items, array $goods, string $from, string $to, string $day, string $userId): void
    {
        foreach ($goods as $id => $n) {
            $entry = Adjustments::create($b, 'transfer', ['item_id' => $id, 'store_id' => $from, 'to_store_id' => $to, 'qty' => Num::format($n, 3), 'unit_id' => (string) $items[$id]->base_unit_id, 'date' => $day], userId: $userId);
            self::paper($supply, $kind, entryId: (string) $entry->getKey());
        }
    }

    private static function paper(BakeSupply $supply, string $kind, ?string $voucherId = null, ?string $entryId = null): void
    {
        (new BakeSupplyPaper)->forceFill(['business_id' => $supply->business_id, 'bake_supply_id' => $supply->getKey(), 'kind' => $kind, 'voucher_id' => $voucherId, 'stock_entry_id' => $entryId])->save();
    }

    private static function milli(mixed $n): int
    {
        return filled($n) ? Num::parse((string) $n, Num::QTY) : 0;
    }
}
