<?php

namespace App\Modules\PriceChanges\Support;

use App\Models\Business;
use App\Modules\Items\Models\Item;
use App\Modules\Ledger\Support\Money;
use App\Modules\Parties\Models\Party;
use App\Modules\PriceChanges\Models\PriceChange;
use App\Modules\PriceChanges\Models\PriceChangeLine;
use App\Modules\PriceLists\Models\PriceList;
use App\Modules\PriceLists\Models\PriceListLine;
use App\Modules\PriceLists\Support\PriceLists;
use App\Modules\PriceLists\Support\PriceListSettings;
use App\Modules\Stock\Support\ItemUnits;
use App\Modules\Stock\Support\Num;
use App\Support\Audit\Audit;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * M64.04 The only writer of price_changes and their lines. On its day the new
 * selling price goes on the item and, where the usual price list of the shop
 * has a price for it, on that list too (the sale form and the counter ask the
 * list first); the new buying price goes on the item as a note for the next
 * purchase. What stock cost, old bills and quotations are never touched.
 * Added by hand (batch 39).
 */
final class PriceChanges
{
    /** @return Builder<PriceChange> */
    public static function query(Business $b): Builder
    {
        return PriceChange::query()->withoutGlobalScope('business')->where('price_changes.business_id', $b->getKey());
    }

    /** One, or 404. */
    public static function find(Business $b, string $id): PriceChange
    {
        Str::isUuid($id) || abort(404);

        return self::query($b)->with(['party', 'lines.unit', 'lines.item.baseUnit', 'lines.item.packUnit', 'lines.item.stockCost'])->find($id) ?? abort(404);
    }

    /**
     * Written, or a planned one changed; for today or earlier it holds at once.
     * $data: form_key, party_id, brand, holds_from, words, lines (item id =>
     * unit, old_buy, new_buy, new_sell in taka). Without the right to see
     * buying prices ($costs false) those of a planned one stay as they are.
     *
     * @param  array<string, mixed>  $data
     *
     * @throws ChangeException company, party, nothing, item, unit, not_planned
     */
    public static function save(Business $b, ?PriceChange $given, array $data, bool $costs, ?string $userId): PriceChange
    {
        return DB::transaction(function () use ($b, $given, $data, $costs, $userId) {
            // Two presses of one form, or two people at the same goods: the second waits here.
            Business::query()->whereKey($b->getKey())->lockForUpdate()->first();

            if ($given === null && ($again = self::query($b)->where('form_key', $data['form_key'])->first()) !== null) {
                return $again;
            }

            $row = $given === null ? new PriceChange : self::lock($b, $given);
            $given === null || $row->isPlanned() || throw new ChangeException('not_planned');
            $party = blank($data['party_id'] ?? null) ? null : (Party::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->find($data['party_id']) ?? throw new ChangeException('party', [], 'party_id'));
            $brand = trim((string) ($data['brand'] ?? '')) ?: null;
            $party !== null || $brand !== null || throw new ChangeException('company', [], 'party_id');
            $lines = self::lines($b, (array) ($data['lines'] ?? []), $costs, $given === null ? null : $row->lines()->get());

            $row->forceFill(['business_id' => $b->getKey(), 'party_id' => $party?->getKey(), 'brand' => $brand, 'holds_from' => $data['holds_from'], 'words' => ($data['words'] ?? null) ?: null] + ($given === null ? ['form_key' => $data['form_key'], 'created_by' => $userId] : []))->save();
            $row->setRelation('party', $party);
            PriceChangeLine::query()->withoutGlobalScope('business')->where('price_change_id', $row->getKey())->delete();

            foreach ($lines as $n => $line) {
                (new PriceChangeLine)->forceFill($line + ['business_id' => $b->getKey(), 'price_change_id' => $row->getKey(), 'line_no' => $n + 1])->save();
            }

            self::audit($given === null ? 'created' : 'updated', $row, $b, ['goods' => count($lines), 'from' => (string) $data['holds_from']]);
            $row->unsetRelation('lines');
            (string) $data['holds_from'] <= self::today() && self::put($b, $row);

            return $row;
        });
    }

    /** Its day has come. False when somebody was there first. */
    public static function comeTrue(Business $b, PriceChange $given): bool
    {
        return DB::transaction(function () use ($b, $given) {
            Business::query()->whereKey($b->getKey())->lockForUpdate()->first();
            $row = self::query($b)->whereKey($given->getKey())->lockForUpdate()->first();

            if ($row === null || ! $row->isPlanned() || $row->holds_from->toDateString() > self::today()) {
                return false;
            }

            $row->forceFill(['by_itself' => true]);
            self::put($b, $row);

            return true;
        });
    }

    /** A planned one is dropped as if it had never been written. @throws ChangeException not_planned */
    public static function drop(Business $b, PriceChange $given): void
    {
        DB::transaction(function () use ($b, $given) {
            $row = self::lock($b, $given);
            $row->isPlanned() || throw new ChangeException('not_planned');
            self::audit('dropped', $row, $b);
            $row->delete();
        });
    }

    /**
     * Taken back: a price goes back only where nobody changed it since.
     *
     * @return list<string> names of goods whose price stayed
     *
     * @throws ChangeException not_applied
     */
    public static function undo(Business $b, PriceChange $given): array
    {
        return DB::transaction(function () use ($b, $given) {
            Business::query()->whereKey($b->getKey())->lockForUpdate()->first();
            $row = self::lock($b, $given);
            $row->isApplied() || throw new ChangeException('not_applied');
            $lines = $row->lines()->where('skipped', false)->get();
            $ids = $lines->pluck('item_id')->map(strval(...))->all();
            $items = self::lockItems($b, $ids);
            [$sells, $buys] = [PriceNow::lines($b, $ids), PriceNow::lines($b, $ids, 'buy')];
            $under = self::undoneUnder($b, $row, $ids);
            $same = fn (mixed $x, mixed $y) => $x !== null && $y !== null && Num::parse((string) $x, 2) === Num::parse((string) $y, 2);
            $stayed = [];
            $lists = [];

            foreach ($lines as $line) {
                $id = (string) $line->item_id;
                $item = $items->get($id);
                $sell = $line->set_sell !== null && $same($item->sell_price, $line->set_sell) && $sells->get($id)?->is($line);
                $buy = $line->set_buy !== null && $same($item->buy_price, $line->set_buy) && $buys->get($id)?->is($line);
                $back = function (string $of) use ($under, $id, $line, $same): mixed {
                    $was = $line->{'was_'.$of};
                    // An older change that was taken back while this one stood over it does not come up again.
                    foreach ($under->get($id, collect()) as $u) {
                        $same($was, $u->{'set_'.$of}) && $was = $u->{'was_'.$of};
                    }

                    return $was;
                };
                $item->forceFill(($sell ? ['sell_price' => $back('sell')] : []) + ($buy ? ['buy_price' => $back('buy')] : []))->save();
                $kept = ($line->set_sell !== null && ! $sell) || ($line->set_buy !== null && ! $buy);

                foreach ((array) $line->lists as $one) {
                    if ($sells->get($id)?->is($line)) {
                        foreach ($under->get($id, collect()) as $u) {
                            foreach ((array) $u->lists as $old) {
                                [$old['list'], $old['unit'], (int) $old['set']] === [$one['list'], $one['unit'], (int) $one['was']] && $one['was'] = $old['was'];
                            }
                        }

                        $lists[$one['list']][] = ['item_id' => $id] + $one;
                    }
                }

                $line->forceFill(['kept' => $kept])->save();
                // Whoever may not see buying prices is told of selling prices only.
                $line->set_sell !== null && ! $sell && $stayed[] = $item->name;
            }

            foreach ($lists as $listId => $rates) {
                $list = PriceList::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->find($listId);
                $list === null || PriceLists::setRates($b, $list, array_map(fn (array $r) => ['item_id' => $r['item_id'], 'unit_id' => $r['unit'], 'rate_paisa' => (int) $r['was'], 'only_if' => (int) $r['set']], $rates));
            }

            $row->forceFill(['state' => PriceChange::UNDONE, 'undone_at' => now()])->save();
            self::audit('undone', $row, $b, ['goods' => $lines->count(), 'stayed' => count($stayed)]);

            return $stayed;
        });
    }

    public static function today(): string
    {
        return CarbonImmutable::now('Asia/Dhaka')->toDateString();
    }

    /** The price list the sale form and the counter ask when nobody says which; null when the shop has none. */
    public static function usualList(Business $b, ?string $day = null): ?PriceList
    {
        return PriceList::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->validOn($day ?? self::today())->where('kind', (string) PriceListSettings::get('default_kind'))->where('is_default', true)->first();
    }

    // ------------------------------------------------------------------ steps

    /** The new prices are put on the goods; inside a transaction with the business locked. */
    private static function put(Business $b, PriceChange $row): void
    {
        $lines = $row->lines()->get();
        $ids = $lines->pluck('item_id')->map(strval(...))->all();
        $items = self::lockItems($b, $ids);
        // A letter written down late does not go over the price of a later one.
        $newer = PriceChangeLine::query()->withoutGlobalScope('business')->whereIn('item_id', $ids)->whereIn('price_change_id', self::query($b)->where('state', PriceChange::APPLIED)->where('holds_from', '>', $row->holds_from->toDateString())->select('id'))->get(['item_id', 'new_sell_paisa', 'new_buy_paisa']);
        $later = array_map(fn (string $of) => $newer->whereNotNull('new_'.$of.'_paisa')->pluck('item_id')->map(strval(...))->flip(), ['sell' => 'sell', 'buy' => 'buy']);
        $ask = PriceNow::asker($b, $ids);
        $list = self::usualList($b);
        $there = $list === null ? collect() : PriceListLine::query()->withoutGlobalScope('business')->where('price_list_id', $list->getKey())->whereIn('item_id', $ids)->get()->groupBy(fn (PriceListLine $l) => (string) $l->item_id);
        $rates = [];

        foreach ($lines as $line) {
            $id = (string) $line->item_id;
            $item = $items->get($id);
            $units = ItemUnits::options($item, $b);
            $factor = $units[(string) $line->unit_id]['factor'] ?? $line->factorSteps();
            $line->forceFill(['factor' => Num::format($factor, Num::FACTOR), 'stock_qty' => number_format($item->stockQty(), 3, '.', ''), 'skipped' => ($line->new_sell_paisa === null || $later['sell']->has($id)) && ($line->new_buy_paisa === null || $later['buy']->has($id))]);

            if (! $line->skipped) {
                $each = fn (int $paisa) => Num::taka(Num::mulDiv($paisa, 1000000, $factor));

                if ($line->new_sell_paisa !== null && ! $later['sell']->has($id)) {
                    $line->forceFill(['old_sell_paisa' => $ask($item, (string) $line->unit_id, $units), 'was_sell' => $item->sell_price, 'set_sell' => $each($line->new_sell_paisa), 'lists' => null]);
                    $item->sell_price = $line->set_sell;
                    $on = [];

                    foreach ($there->get($id, collect()) as $l) {
                        if (isset($units[(string) $l->unit_id]) && ($new = Num::mulDiv($line->new_sell_paisa, $units[(string) $l->unit_id]['factor'], $factor)) > 0) {
                            $on[] = ['list' => (string) $list->getKey(), 'unit' => (string) $l->unit_id, 'was' => (int) $l->rate_paisa, 'set' => $new];
                            $rates[] = ['item_id' => $id, 'unit_id' => (string) $l->unit_id, 'rate_paisa' => $new];
                        }
                    }

                    $on === [] || $line->lists = $on;
                }
                if ($line->new_buy_paisa !== null && ! $later['buy']->has($id)) {
                    $line->forceFill(['was_buy' => $item->buy_price, 'set_buy' => $each($line->new_buy_paisa)]);
                    $item->buy_price = $line->set_buy;
                }

                $item->save();
            }

            $line->save();
        }

        $rates === [] || PriceLists::setRates($b, $list, $rates);
        $row->forceFill(['state' => PriceChange::APPLIED, 'applied_at' => now()])->save();
        self::audit('applied', $row, $b, ['goods' => $lines->count(), 'skipped' => $lines->where('skipped', true)->count()]);
    }

    /**
     * Lines of changes put on before this one and taken back while it stood, the
     * newest first, by item.
     *
     * @param  list<string>  $ids
     * @return \Illuminate\Support\Collection<string, \Illuminate\Support\Collection<int, PriceChangeLine>>
     */
    private static function undoneUnder(Business $b, PriceChange $row, array $ids): \Illuminate\Support\Collection
    {
        return PriceChangeLine::query()->withoutGlobalScope('business')->select('price_change_lines.*')->join('price_changes as c', 'c.id', '=', 'price_change_lines.price_change_id')->where('price_change_lines.business_id', $b->getKey())->whereIn('price_change_lines.item_id', $ids)
            ->where('c.state', PriceChange::UNDONE)->where('c.id', '!=', $row->getKey())->where('c.applied_at', '<=', $row->applied_at)->where('c.undone_at', '>=', $row->applied_at)->where('price_change_lines.skipped', false)
            ->orderByDesc('c.applied_at')->orderByDesc('price_change_lines.id')->toBase()->get()->map(fn (object $l) => (new PriceChangeLine)->newFromBuilder($l))->groupBy(fn (PriceChangeLine $l) => (string) $l->item_id);
    }

    /**
     * Lines with a new price, as they are kept.
     *
     * @param  array<string, array<string, mixed>>  $typed
     * @param  Collection<int, PriceChangeLine>|null  $before
     * @return list<array<string, mixed>>
     *
     * @throws ChangeException nothing, item, unit, too_small
     */
    private static function lines(Business $b, array $typed, bool $costs, ?Collection $before): array
    {
        $old = $before?->keyBy(fn (PriceChangeLine $l) => (string) $l->item_id) ?? collect();
        $items = Item::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->whereIn('id', array_filter(array_keys($typed), Str::isUuid(...)))->with(['baseUnit', 'packUnit'])->get()->keyBy(fn (Item $i) => (string) $i->getKey());
        $ask = PriceNow::asker($b, $items->keys()->all());
        $out = [];
        $paisa = fn (mixed $taka) => filled($taka) && (float) $taka > 0 ? Money::toPaisa((string) $taka) : null;

        foreach ($typed as $id => $l) {
            $was = $old->get((string) $id);
            // Not his to see: what stands there about buying stays.
            [$newBuy, $oldBuy] = $costs ? [$paisa($l['new_buy'] ?? null), $paisa($l['old_buy'] ?? null)] : [$was?->new_buy_paisa, $was?->old_buy_paisa];
            $newSell = $paisa($l['new_sell'] ?? null);

            if ($newBuy === null && $newSell === null) {
                continue;
            }

            $item = $items->get((string) $id) ?? throw new ChangeException('item');
            $units = ItemUnits::options($item, $b);
            $factor = $units[is_string($l['unit'] ?? null) ? $l['unit'] : '']['factor'] ?? throw new ChangeException('unit', ['name' => $item->name], 'lines.'.$id.'.new_sell');

            foreach (['new_sell' => $newSell, 'new_buy' => $newBuy] as $field => $sum) {
                // One kilo or piece would cost less than a paisa: a slip of the finger.
                $sum !== null && Num::mulDiv($sum, 1000000, $factor) < 1 && throw new ChangeException('too_small', ['name' => $item->name], 'lines.'.$id.'.'.$field);
            }

            $out[] = ['item_id' => $id, 'unit_id' => $l['unit'], 'factor' => Num::format($factor, Num::FACTOR), 'old_buy_paisa' => $oldBuy, 'new_buy_paisa' => $newBuy, 'old_sell_paisa' => $ask($item, $l['unit'], $units), 'new_sell_paisa' => $newSell];
        }

        return $out === [] ? throw new ChangeException('nothing', [], 'lines') : $out;
    }

    /** @throws ChangeException gone */
    private static function lock(Business $b, PriceChange $given): PriceChange
    {
        return self::query($b)->whereKey($given->getKey())->lockForUpdate()->with('party')->first() ?? throw new ChangeException('gone');
    }

    /** @param list<string> $ids @return Collection<string, Item> */
    private static function lockItems(Business $b, array $ids): Collection
    {
        return Item::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->whereIn('id', $ids)->orderBy('id')->lockForUpdate()->get()->load(['baseUnit', 'packUnit', 'stockCost'])->keyBy(fn (Item $i) => (string) $i->getKey());
    }

    /** @param array<string, mixed> $meta */
    private static function audit(string $what, PriceChange $row, Business $b, array $meta = []): void
    {
        Audit::record('commerce.hardware.price.'.$what, $row, summary: (string) __('price_changes.audit.'.$what, ['name' => $row->company()], 'bn'), meta: $meta, business: $b, actorType: $row->by_itself && $what === 'applied' ? 'system' : null);
    }
}
