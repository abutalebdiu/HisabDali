<?php

namespace App\Modules\RestMarket\Support;

use App\Models\Business;
use App\Modules\Items\Models\Item;
use App\Modules\RestMarket\Models\RestBuyRow;
use App\Modules\Stock\Support\StockQty;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * M82.04 The list to take to the market, one for the house: words and how
 * much, ticked when it is bought; no sum is guessed. The way of
 * EventCosts\Support\BuyList. What was ticked fills the form of the market and
 * leaves the list once that is written. The only writer of rest_buy_rows.
 * Added by hand (batch 46).
 */
final class BuyRows
{
    /** @return Collection<int, RestBuyRow> */
    public static function of(Business $b): Collection
    {
        return self::query($b)->orderBy('sort')->orderBy('created_at')->orderBy('id')->get();
    }

    /** At or below the level the owner set on the item, and not on the list yet. @return Collection<int, Item> */
    public static function low(Business $b): Collection
    {
        $on = self::query($b)->get(['item_id', 'words']);
        $words = $on->map(fn (RestBuyRow $r) => Item::normalizeName($r->words))->all();

        return Things::all($b)->filter(fn (Item $i) => $i->low_stock_qty !== null && in_array($i->stockState(), ['low', 'out'], true) && ! $on->contains('item_id', $i->getKey()) && ! in_array(Item::normalizeName($i->name), $words, true))->values();
    }

    /**
     * The list as it stands on the page: rows with their tick, new ones at the
     * end; a row whose words were emptied goes.
     *
     * @param  array<string, array{words?: ?string, qty?: ?string, bought?: mixed}>  $rows  row id => what is written
     * @param  list<array{words?: ?string, qty?: ?string}>  $new
     * @param  list<string>  $low  items out of low() that were chosen
     *
     * @throws MarketException list_full
     */
    public static function save(Business $b, array $rows, array $new, array $low, string $userId): void
    {
        DB::transaction(function () use ($b, $rows, $new, $low, $userId) {
            Business::query()->whereKey($b->getKey())->lockForUpdate()->first();

            foreach (self::of($b) as $row) {
                $said = $rows[(string) $row->getKey()] ?? null;

                if ($said === null) {
                    continue; // written by somebody else meanwhile
                }
                if (blank($said['words'] ?? null)) {
                    $row->delete();

                    continue;
                }

                $bought = ! empty($said['bought']);
                $words = Str::squish((string) $said['words']);
                $row->forceFill(['words' => $words, 'qty' => $said['qty'] ?? null] + ($words === $row->words ? [] : ['item_id' => null]) + ($bought === ($row->bought_at !== null) ? [] : ['bought_at' => $bought ? now() : null, 'bought_by' => $bought ? $userId : null]))->save();
            }

            self::add($b, [...self::low($b)->whereIn('id', $low)->map(fn (Item $i) => ['item_id' => (string) $i->getKey(), 'words' => $i->name])->all(), ...$new]);
        });
    }

    /** Written as bought: these leave the list. @param list<string> $ids */
    public static function done(Business $b, array $ids): void
    {
        $ids = array_filter($ids, fn ($id) => is_string($id) && Str::isUuid($id));
        $ids === [] || self::query($b)->whereIn('id', $ids)->delete();
    }

    /** To send to who goes: a line for each thing. @param Collection<int, RestBuyRow> $rows */
    public static function text(Collection $rows): string
    {
        return $rows->whereNull('bought_at')->map(fn (RestBuyRow $r) => $r->words.(filled($r->qty) ? ' - '.$r->qty : ''))->implode("\n");
    }

    /** "স্টকে আছে ২ কেজি" beside what runs low. */
    public static function left(Business $b, Item $item): string
    {
        return (string) __('rest_market.list.left', ['qty' => StockQty::text($item, (string) ($item->stockCost?->qty_on_hand ?? $item->opening_qty ?? 0), $b)]);
    }

    /** @param list<array{words?: ?string, qty?: ?string, item_id?: ?string}> $new */
    private static function add(Business $b, array $new): void
    {
        $new = array_values(array_filter($new, fn (array $r) => filled($r['words'] ?? null)));

        if ($new === []) {
            return;
        }

        $last = (int) self::query($b)->max('sort');
        self::query($b)->count() + count($new) > (int) MarketSettings::get('buy_max') && throw new MarketException('list_full', [], 'form');
        $byName = Things::all($b)->reverse()->keyBy(fn (Item $i) => Item::normalizeName($i->name));

        foreach ($new as $i => $r) {
            $words = mb_substr(Str::squish((string) $r['words']), 0, 80);
            (new RestBuyRow)->forceFill(['business_id' => $b->getKey(), 'item_id' => $r['item_id'] ?? $byName->get(Item::normalizeName($words))?->getKey(), 'sort' => min(65000, $last + $i + 1), 'words' => $words, 'qty' => filled($r['qty'] ?? null) ? mb_substr(Str::squish((string) $r['qty']), 0, 40) : null])->save();
        }
    }

    /** @return Builder<RestBuyRow> */
    private static function query(Business $b): Builder
    {
        return RestBuyRow::query()->withoutGlobalScope('business')->where('business_id', $b->getKey());
    }
}
