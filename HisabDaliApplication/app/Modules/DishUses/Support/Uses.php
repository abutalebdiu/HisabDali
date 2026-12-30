<?php

namespace App\Modules\DishUses\Support;

use App\Models\Business;
use App\Models\Voucher;
use App\Models\VoucherLine;
use App\Modules\DishUses\Models\RestUse;
use App\Modules\DishUses\Models\RestUseLine;
use App\Modules\InputUse\Support\OutCosts;
use App\Modules\Items\Models\Item;
use App\Modules\Ledger\Support\BooksLock;
use App\Modules\Ledger\Support\PostingException;
use App\Modules\Ledger\Support\SystemAccounts;
use App\Modules\Lots\Support\LotException;
use App\Modules\Pos\Models\Outlet;
use App\Modules\RestMenu\Support\Menu;
use App\Modules\RestMenu\Support\MenuSettings;
use App\Modules\RestRecipes\Support\DishRecipes;
use App\Modules\Stock\Support\Num;
use App\Modules\Stock\Support\StockException;
use App\Modules\Stock\Support\Stores;
use App\Modules\Vouchers\Support\VoucherException;
use App\Modules\Vouchers\Support\Vouchers;
use App\Support\Audit\Audit;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * M82.03 The only writer of rest_uses, rest_use_lines and rest_use_crumbs: the
 * raw material of food that was sold (Dr 5945) or thrown away (Dr 5230), out
 * of the stock by the recipe, in one voucher dish_use (RU) for a sale.
 *
 *  - sold(): told of every sale of a restaurant by UseWatcher, inside the
 *    transaction of the sale. A bill is never stopped by its raw material:
 *    what the stock does not have waits with a reason and goes out later by
 *    cut(), and nothing here takes a store below zero, also where the
 *    business lets its sales do so. Day of the sale, store of its outlet.
 *  - unsold(): the sale was taken back or put right, from whatever page: what
 *    left the stock comes back and what waited is gone (UseKeeper).
 *  - waste(), undoWaste(): behind Support\Wasted.
 *  - cut(), leave(): the owner's press on the page of what waits.
 *
 * A sale RETURN gives nothing back to the stock: the food was cooked, its raw
 * material is gone.
 *
 * Quantities are worked out to a millionth and the stock keeps thousandths:
 * the crumbs of rounding of each material are carried into its next use, so
 * that a pinch of 0.4 gram a plate is 4 gram for ten bills, not 0 or 10.
 *
 * Added by hand (batch 46).
 */
final class Uses
{
    public const ACCOUNT = '5945';

    public static function sold(Business $b, Voucher $sale): void
    {
        $plates = [];

        foreach ($sale->lines as $l) {
            if ($l->line_kind === VoucherLine::ITEM && $l->item_id !== null) {
                $plates[(string) $l->item_id] = ($plates[(string) $l->item_id] ?? 0) + Num::parse((string) ($l->qty_base ?? $l->qty), Num::QTY);
            }
        }

        $need = DishRecipes::need($b, $plates);

        if ($need['materials'] === [] && $need['broken'] === []) {
            return;
        }

        $use = new RestUse;
        $use->forceFill(['business_id' => $b->getKey(), 'kind' => RestUse::SALE, 'sale_voucher_id' => $sale->getKey(), 'day' => $sale->voucher_date->toDateString(), 'stock_location_id' => self::store($b, $sale), 'created_by' => $sale->created_by])->save();
        self::plan($b, $use, $need);
        self::take($b, $use, $sale->created_by === null ? null : (string) $sale->created_by);
    }

    /** The sale is taken back. */
    public static function unsold(Voucher $sale): void
    {
        $use = RestUse::query()->withoutGlobalScope('business')->where('sale_voucher_id', $sale->getKey())->lockForUpdate()->first();
        $use === null || self::undo($use, (string) __('dish_uses.reason_sale', ['number' => $sale->number], 'bn'), auth()->id() === null ? null : (string) auth()->id());
    }

    /** @param array<string, int|float|string> $rows */
    public static function waste(Business $b, array $rows, string $day, string $reason, string $userId, ?string $formKey): ?Voucher
    {
        return DB::transaction(function () use ($b, $rows, $day, $reason, $userId, $formKey) {
            if ($formKey !== null) {
                DB::select('select pg_advisory_xact_lock(hashtext(?))', ['rest_uses.'.$b->getKey().'.'.$formKey]);
                $have = RestUse::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->where('form_key', $formKey)->first();

                if ($have !== null) {
                    return self::voucherOf($have);
                }
            }

            $need = CutSetting::on($b) ? DishRecipes::need($b, array_map(fn ($q) => Num::parse((string) $q, Num::QTY), $rows)) : ['materials' => [], 'broken' => []];

            if ($need['materials'] === [] && $need['broken'] === []) {
                return null;
            }

            $use = new RestUse;
            $use->forceFill(['business_id' => $b->getKey(), 'kind' => RestUse::WASTE, 'form_key' => $formKey, 'day' => $day, 'stock_location_id' => Stores::ensureDefault($b)->getKey(), 'note' => mb_substr($reason, 0, 160), 'created_by' => $userId])->save();
            self::plan($b, $use, $need);
            self::take($b, $use, $userId);

            return self::voucherOf($use);
        });
    }

    public static function undoWaste(Business $b, string $formKey, string $reason, ?string $userId): void
    {
        DB::transaction(function () use ($b, $formKey, $reason, $userId) {
            $use = Str::isUuid($formKey) ? RestUse::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->where('kind', RestUse::WASTE)->where('form_key', $formKey)->lockForUpdate()->first() : null;
            // A reason of one word is enough on the page of waste; that of a voucher is longer.
            $use === null || self::undo($use, mb_substr((string) __('dish_uses.reason_waste', ['reason' => $reason], 'bn'), 0, 250), $userId);
        });
    }

    /** The voucher of a waste was taken back on the page of vouchers: the rest of it goes too. */
    public static function voucherGone(Voucher $voucher): void
    {
        $id = RestUseLine::query()->withoutGlobalScope('business')->where('voucher_id', $voucher->getKey())->where('state', 'taken')->value('use_id');
        $use = $id === null ? null : RestUse::query()->withoutGlobalScope('business')->whereKey($id)->lockForUpdate()->first();
        $use === null || self::undo($use, (string) __('dish_uses.reason_voucher', ['number' => $voucher->number], 'bn'), auth()->id() === null ? null : (string) auth()->id());
    }

    /**
     * "এখন কাটুন": what waits goes out as far as the stock has it, the oldest
     * first, at most cut_max bills by one press.
     *
     * @param  string|null  $itemId  only this material
     * @return array{done: int, waiting: int} lines that went out, and lines that still wait
     */
    public static function cut(Business $b, ?string $itemId, string $userId): array
    {
        $waiting = fn () => RestUseLine::query()->withoutGlobalScope('business')->where('rest_use_lines.business_id', $b->getKey())->where('rest_use_lines.state', 'wait')->when($itemId !== null, fn ($q) => $q->where('rest_use_lines.item_id', $itemId));
        $before = $waiting()->count();
        // Only bills with something the stock has now, or with a recipe to be read again: the others would only be looked at in vain.
        $ids = $waiting()->where(fn ($q) => $q->where('rest_use_lines.why', 'recipe')->orWhereExists(fn ($e) => $e->selectRaw('1')->from('item_costs as c')->whereColumn('c.item_id', 'rest_use_lines.item_id')->where('c.qty_on_hand', '>', 0)))
            ->join('rest_uses as u', 'u.id', '=', 'rest_use_lines.use_id')->groupBy('u.id', 'u.day', 'u.created_at')->orderBy('u.day')->orderBy('u.created_at')->limit((int) MenuSettings::get('cut_max'))->pluck('u.id');

        foreach ($ids as $id) {
            DB::transaction(function () use ($b, $id, $itemId, $userId) {
                // As a sale does it: the business before the stock, or the two wait for each other.
                Business::query()->whereKey($b->getKey())->lockForUpdate()->first(['id']);
                $use = RestUse::query()->withoutGlobalScope('business')->whereKey($id)->where('state', 'stands')->lockForUpdate()->first();

                if ($use !== null) {
                    self::again($b, $use, $itemId);
                    self::take($b, $use, $userId, $itemId);
                }
            });
        }

        $after = $waiting()->count();

        return ['done' => max(0, $before - $after), 'waiting' => $after];
    }

    /** "আর কাটতে হবে না": it was used up from something that is not in the stock's book. */
    public static function leave(Business $b, string $itemId): int
    {
        return DB::transaction(function () use ($b, $itemId) {
            $ids = RestUseLine::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->where('item_id', $itemId)->where('state', 'wait')->orderBy('use_id')->lockForUpdate()->pluck('id');
            $n = $ids->isEmpty() ? 0 : RestUseLine::query()->withoutGlobalScope('business')->whereIn('id', $ids)->where('state', 'wait')->update(['state' => 'off']);
            $n > 0 && Audit::record('service.restaurant.dish.left', $b, summary: (string) __('dish_uses.audit.left', [], 'bn'), meta: ['lines' => $n], business: $b);

            return $n;
        });
    }

    // ------------------------------------------------------------------ steps

    /** What is needed as waiting lines. @param array{materials: array<string, int>, broken: array<string, int>} $need */
    private static function plan(Business $b, RestUse $use, array $need): void
    {
        $rows = [];
        $row = fn (string $item, int $base, int $micro, ?string $why) => ['id' => (string) Str::uuid7(), 'business_id' => $b->getKey(), 'use_id' => $use->getKey(), 'item_id' => $item, 'qty_base' => Num::format($base, Num::QTY), 'qty_exact' => Num::format($micro, 6),
            // Less than the stock can count: nothing to take now, the crumb is kept.
            'state' => $base > 0 ? 'wait' : 'taken', 'why' => $why];

        foreach (self::crumbs($b, $need['materials']) as $item => $base) {
            $rows[] = $row($item, $base, $need['materials'][$item], null);
        }

        foreach ($need['broken'] as $item => $plates) {
            $rows[] = $row((string) $item, $plates, 0, 'recipe');
        }

        RestUseLine::query()->withoutGlobalScope('business')->insert($rows);
    }

    /** Millionths to thousandths, with what was left over before; the rest is kept for the next time. @param array<string, int> $micros by item id @return array<string, int> */
    private static function crumbs(Business $b, array $micros): array
    {
        if ($micros === []) {
            return [];
        }

        ksort($micros);
        DB::table('rest_use_crumbs')->insertOrIgnore(array_map(fn (string $id) => ['item_id' => $id, 'business_id' => $b->getKey(), 'micro' => 0], array_map(strval(...), array_keys($micros))));
        $have = DB::table('rest_use_crumbs')->whereIn('item_id', array_keys($micros))->orderBy('item_id')->lockForUpdate()->pluck('micro', 'item_id');
        $out = $set = [];

        foreach ($micros as $id => $micro) {
            $all = $micro + (int) ($have[$id] ?? 0);
            $out[$id] = max(0, intdiv($all, 1000));
            $set[] = ['item_id' => $id, 'business_id' => $b->getKey(), 'micro' => $all - $out[$id] * 1000];
        }

        DB::table('rest_use_crumbs')->upsert($set, ['item_id'], ['micro']);

        return $out;
    }

    /** A recipe that could not be read is tried once more. */
    private static function again(Business $b, RestUse $use, ?string $itemId): void
    {
        $lines = $use->lines()->where('state', 'wait')->where('why', 'recipe')->when($itemId !== null, fn ($q) => $q->where('item_id', $itemId))->get();
        $need = $lines->isEmpty() ? null : DishRecipes::need($b, $lines->mapWithKeys(fn (RestUseLine $l) => [(string) $l->item_id => Num::parse((string) $l->qty_base, Num::QTY)])->all());

        if ($need === null) {
            return;
        }

        // What cannot be read still, or has no recipe any more, keeps waiting as it is.
        $stay = [...array_map(strval(...), array_keys($need['broken'])), ...$need['without']];
        $gone = $lines->reject(fn (RestUseLine $l) => in_array((string) $l->item_id, $stay, true));
        $gone->isEmpty() || RestUseLine::query()->withoutGlobalScope('business')->whereKey($gone->modelKeys())->delete();
        self::plan($b, $use, ['materials' => $need['materials'], 'broken' => []]);
    }

    /** Takes out what is there; the rest waits. */
    private static function take(Business $b, RestUse $use, ?string $userId, ?string $itemId = null): void
    {
        $lines = $use->lines()->where('state', 'wait')->where(fn ($q) => $q->whereNull('why')->orWhere('why', '!=', 'recipe'))->when($itemId !== null, fn ($q) => $q->where('item_id', $itemId))->get();

        if ($lines->isEmpty()) {
            return;
        }

        $store = (string) ($use->stock_location_id ?? Stores::ensureDefault($b)->getKey());
        $ids = $lines->map(fn (RestUseLine $l) => (string) $l->item_id)->unique()->sort()->values();
        BooksLock::take((string) $b->getKey());
        // Locked first, then counted: two bills at once do not both take the last kilo.
        DB::table('item_costs')->where('business_id', $b->getKey())->whereIn('item_id', $ids)->orderBy('item_id')->lockForUpdate()->get(['item_id']);
        $held = DB::table('stock_balances')->where('business_id', $b->getKey())->where('stock_location_id', $store)->whereIn('item_id', $ids)->groupBy('item_id')->selectRaw('item_id, sum(qty_base) as qty')->pluck('qty', 'item_id')->map(fn ($q) => Num::parse((string) $q, Num::QTY))->all();
        $fit = collect();

        foreach ($lines as $l) {
            $id = (string) $l->item_id;
            $base = Num::parse((string) $l->qty_base, Num::QTY);

            if (($held[$id] ?? 0) >= $base) {
                $held[$id] -= $base;
                $fit->push($l);
            } elseif ($l->why !== 'stock') {
                self::wait($l, 'stock');
            }
        }

        foreach ($fit->chunk(200) as $part) {
            $why = self::attempt($b, $use, $part->values(), $store, $userId);

            if ($why === null || $why === 'books' || $part->count() === 1) {
                $why === null || $part->each(fn (RestUseLine $l) => self::wait($l, $why));

                continue;
            }

            // One of them cannot go (a lot that is out of date, kept for an online order): each by itself.
            foreach ($part as $l) {
                $one = self::attempt($b, $use, collect([$l]), $store, $userId);
                $one === null || self::wait($l, $one);
            }
        }
    }

    private static function wait(RestUseLine $l, string $why): void
    {
        $l->refresh()->forceFill(['state' => 'wait', 'why' => $why])->save();
    }

    /** One voucher; null when it went, or why not. @param Collection<int, RestUseLine> $lines */
    private static function attempt(Business $b, RestUse $use, Collection $lines, string $store, ?string $userId): ?string
    {
        $today = Menu::today();

        // The day of the sale; where the books of that day are closed since, today.
        foreach (array_unique([$use->day->toDateString(), $today]) as $day) {
            try {
                DB::transaction(fn () => self::voucher($b, $use, $lines, $store, $day, $userId));

                return null;
            } catch (LotException) {
                return 'lot';
            } catch (StockException) {
                return 'stock';
            } catch (PostingException|VoucherException) {
                $lines->each(fn (RestUseLine $l) => $l->refresh());
            }
        }

        return 'books';
    }

    /** @param Collection<int, RestUseLine> $lines */
    private static function voucher(Business $b, RestUse $use, Collection $lines, string $store, string $day, ?string $userId): void
    {
        $code = $use->kind === RestUse::WASTE ? Wasted::ACCOUNT : self::ACCOUNT;
        $code === self::ACCOUNT && SystemAccounts::ensure($b, $code);
        $lines = $lines->values();
        $items = Item::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->whereIn('id', $lines->pluck('item_id'))->pluck('base_unit_id', 'id');
        $costs = OutCosts::preview($b, $lines->map(fn (RestUseLine $l) => ['item_id' => (string) $l->item_id, 'qty_base' => Num::parse((string) $l->qty_base, Num::QTY)])->all());
        $number = $use->sale_voucher_id === null ? null : DB::table('vouchers')->where('id', $use->sale_voucher_id)->value('number');

        $voucher = Vouchers::create($b, 'dish_use', [
            'voucher_date' => $day, 'notes' => $number !== null ? (string) __('dish_uses.for_sale', ['number' => $number], 'bn') : $use->note, 'meta' => ['rest_use_id' => (string) $use->getKey()] + ($use->sale_voucher_id === null ? [] : ['sale_voucher_id' => (string) $use->sale_voucher_id]),
        ], $lines->map(fn (RestUseLine $l, int $i) => [
            'line_kind' => VoucherLine::ITEM, 'item_id' => (string) $l->item_id, 'stock_location_id' => $store, 'qty' => (string) $l->qty_base, 'unit_id' => (string) $items[(string) $l->item_id], 'factor' => '1', 'qty_base' => (string) $l->qty_base,
            'amount_paisa' => $costs[$i], 'rate_paisa' => OutCosts::rate($costs[$i], Num::parse((string) $l->qty_base, Num::QTY)), 'meta' => ['expense_code' => $code],
        ])->all(), $userId);
        $moves = collect($voucher->getRelation('movements') ?? [])->values();

        foreach ($lines as $i => $l) {
            $l->forceFill(['state' => 'taken', 'why' => null, 'voucher_id' => $voucher->getKey(), 'cost_paisa' => isset($moves[$i]) ? abs((int) $moves[$i]->total_cost_paisa) : $costs[$i]])->save();
        }
    }

    /** The use row is locked by the caller. */
    private static function undo(RestUse $use, string $reason, ?string $userId): void
    {
        if ($use->state === 'undone') {
            return;
        }

        $lines = $use->lines()->get();
        // First the mark: UseKeeper lets a voucher go only when nothing says "taken" with it.
        $use->forceFill(['state' => 'undone'])->save();
        RestUseLine::query()->withoutGlobalScope('business')->where('use_id', $use->getKey())->update(['state' => 'undone', 'why' => null]);

        // The crumbs as if it had never been; a line of a broken recipe has none.
        foreach ($lines->filter(fn (RestUseLine $l) => $l->why !== 'recipe')->sortBy('item_id') as $l) {
            DB::table('rest_use_crumbs')->where('item_id', $l->item_id)->increment('micro', Num::parse((string) $l->qty_base, Num::QTY) * 1000 - Num::parse((string) $l->qty_exact, 6));
        }

        foreach (Voucher::query()->withoutGlobalScope('business')->whereIn('id', $lines->pluck('voucher_id')->filter()->unique())->orderBy('created_at')->orderBy('id')->get() as $voucher) {
            $voucher->isPosted() && Vouchers::reverse($voucher, $reason, $userId);
        }
    }

    private static function voucherOf(RestUse $use): ?Voucher
    {
        $id = $use->lines()->whereNotNull('voucher_id')->value('voucher_id');

        return $id === null ? null : Voucher::query()->withoutGlobalScope('business')->find($id);
    }

    /** The store of the counter that sold it, or the main one. */
    private static function store(Business $b, Voucher $sale): string
    {
        $outlet = data_get($sale->meta, 'outlet_id');
        $store = is_string($outlet) && Str::isUuid($outlet) ? Outlet::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->whereKey($outlet)->value('stock_location_id') : null;

        return (string) ($store ?? $sale->lines->pluck('stock_location_id')->filter()->first() ?? Stores::ensureDefault($b)->getKey());
    }
}
