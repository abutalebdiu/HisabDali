<?php

namespace App\Modules\BrickGoods\Support;

use App\Models\Account;
use App\Models\Business;
use App\Models\Voucher;
use App\Models\VoucherLine;
use App\Modules\BrickCosts\Support\KilnCosts;
use App\Modules\BrickGoods\Models\BrickSorting;
use App\Modules\BrickSeasons\Models\BrickSeason;
use App\Modules\Items\Models\Item;
use App\Modules\Ledger\Support\BooksLock;
use App\Modules\Ledger\Support\SystemAccounts;
use App\Modules\Stock\Models\CostAdjustment;
use App\Modules\Stock\Models\StockEntry;
use App\Modules\Stock\Support\Num;
use App\Modules\Stock\Support\StockAccounts;
use App\Modules\Stock\Support\StockService;
use App\Modules\Stock\Support\ValueReplay;
use App\Modules\Vouchers\Support\Vouchers;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * M72.04 A cost of the season is taken back, or put right to less, after its
 * bricks were sorted: they lose the share of it that went into their worth, as
 * if it had never been written.
 *
 *  - A sorting whose worth came out of the season keeps its basis (cost of the
 *    season and ready good bricks on that day). A cost that was in it goes out
 *    of it, and the worth is worked out once more.
 *  - Whatever a sorting keeps, all of them together are never worth more than
 *    the season has cost now; what is too much goes from the newest first, as
 *    Worth would have stopped there. That also holds for the kiln's own figure
 *    and for bricks sorted before batch 44.
 *  - A cost written anew by "ঠিক করুন" takes the place of the old one in the
 *    bricks, up to what the old one was; anything above it stays a cost of the
 *    season until bricks are sorted again, as with every cost written later.
 *    So a slip of the pen in a date or a note changes nothing.
 *
 * How much of the change is still in the store and how much went with sold
 * bricks is asked of the stock engine (ValueReplay). One voucher brick_worth,
 * dated today, in the transaction of the taking back; the season is locked by
 * the caller (WorthKeeper, SortingKeeper). Added by hand (batch 44).
 */
final class PutRight
{
    /** A cost of this season was taken back; it had cost $paisa. */
    public static function gone(Voucher $cost, BrickSeason $season, int $paisa, ?string $userId): void
    {
        $id = (string) $cost->getKey();

        self::settle($season, $cost, $userId, function (BrickSorting $s, int $now) use ($cost, $id, $paisa) {
            $basis = $s->basis;

            if (! isset($basis['total']) || $paisa <= 0) {
                return $now;
            }

            $in = (int) ($basis['late'][$id] ?? (self::before($cost, $s->voucher) ? $paisa : 0));

            if ($in <= 0) {
                return $now;
            }

            $basis['total'] = (int) $basis['total'] - $in;
            $basis['gone'][$id] = ['paisa' => $in, 'worth' => $now];
            unset($basis['late'][$id]);
            $s->basis = $basis;

            return min($now, self::full($basis, $s->good));
        }, mark: true);
    }

    /** A cost of this season was written in the place of $old, which was taken back in this transaction. */
    public static function anew(Voucher $cost, Voucher $old, BrickSeason $season, int $paisa, ?string $userId): void
    {
        [$id, $was] = [(string) $cost->getKey(), (string) $old->getKey()];

        self::settle($season, $cost, $userId, function (BrickSorting $s, int $now) use ($id, $was, $paisa) {
            $basis = $s->basis ?? [];
            $gone = $basis['gone'][$was] ?? null;

            if ($gone === null || $paisa <= 0) {
                return $now;
            }

            unset($basis['gone'][$was]);

            if (! isset($basis['total'])) {
                $s->basis = array_filter($basis) ?: null;

                return (int) $gone['worth']; // the kiln's own figure: only the cost of the season holds it back
            }

            $in = min($paisa, (int) $gone['paisa']);
            $basis['total'] += $in;
            $basis['late'][$id] = $in;
            $s->basis = $basis;

            return min((int) $gone['worth'], self::full($basis, $s->good));
        });
    }

    /** A cost became less without one being taken back (goods given back, money returned): only the rule of the whole season. */
    public static function hold(Voucher $why, BrickSeason $season, ?string $userId): void
    {
        self::settle($season, $why, $userId, fn (BrickSorting $s, int $now) => $now);
    }

    /**
     * The sorting itself is taken back: the stock will take out what the bricks
     * came in with, so what was put right on them since comes back in first, and
     * nothing is left of it. Before and not after, or the few bricks beside them
     * would be worth less than nothing for a moment, which the stock refuses.
     * What sold bricks gave back stays with them.
     */
    public static function sortingGone(BrickSorting $row, ?string $userId): void
    {
        if ($row->put_right_paisa === 0) {
            return;
        }

        $all = (int) $row->voucher->total_paisa;
        [$was, $now] = [self::byItem($row, $all), self::byItem($row, $all + $row->put_right_paisa)];
        $back = [];

        foreach ($was as $item => $paisa) {
            $back[$item] = $paisa - $now[$item];
        }

        self::write($row->season, $row->voucher, $back, $back, $userId);
    }

    /**
     * Bricks came back into the store (goods returned) that were sold before
     * their worth was put right: the engine takes them in at the cost of that
     * day, though the books gave a part of it back since. That part leaves the
     * stock again.
     */
    public static function cameBack(Voucher $why, ?string $userId): void
    {
        $b = (string) $why->business_id;
        [$worth, $season] = self::worths($b);

        if ($worth === []) {
            return;
        }

        $new = DB::table('stock_movements')->where('business_id', $b)->where('source_type', $why->getMorphClass())->where('source_id', (string) $why->getKey())->whereIn('item_id', array_keys($worth))->where('movement_type', 'sale_return_in')->get(['id', 'item_id', 'total_cost_paisa']);

        foreach (self::off($b, $new, $worth) as $item => $paisa) {
            self::write($season[$item], $why, [$item => 0], [$item => $paisa], $userId);
        }
    }

    /**
     * The same for a paper of the stock (damaged, counted less or more) or a
     * voucher (a sale, a return, bricks used in the kiln or given back to who
     * sold them) that is taken back, for the engine moves its goods at the cost
     * of the day it was written. Asked twice: before, for what makes the goods
     * worth more, or the few that stay would be worth less than nothing for a
     * moment; and afterwards, for what makes them worth less. When a cost is
     * taken back the share of damaged bricks goes to cost of goods sold, as of
     * all that is not in the store any more, so that is the other side here too
     * and nothing is left on any account. Goods moved from store to store keep
     * their worth.
     * Batch 45.
     */
    public static function paper(StockEntry|Voucher $entry, bool $before, ?string $userId): void
    {
        $b = (string) $entry->business_id;
        [$worth, $season] = self::worths($b);

        if ($worth === []) {
            return;
        }

        $own = DB::table('stock_movements')->where('business_id', $b)->where('source_type', $entry->getMorphClass())->where('source_id', (string) $entry->getKey())->whereIn('item_id', array_keys($worth))->whereNull('reverses_movement_id')->whereNull('transfer_group_id')->get(['id', 'item_id', 'total_cost_paisa']);

        foreach (self::off($b, $own, $worth) as $item => $paisa) {
            ($before ? $paisa < 0 : $paisa > 0) && self::write($season[$item], $entry, [$item => 0], [$item => -$paisa], $userId);
        }
    }

    /** What sorted bricks are worth in the books now, those taken back since too, when anything was ever put right. @return array{0: array<string, array<string, int>>, 1: array<string, BrickSeason>} by item: voucher => paisa, and a season to write under */
    private static function worths(string $businessId): array
    {
        $worth = $season = [];

        foreach (BrickSorting::query()->withoutGlobalScope('business')->where('business_id', $businessId)->where('put_right_paisa', '!=', 0)->with(['voucher', 'season'])->orderBy('id')->get() as $s) {
            foreach (self::byItem($s, self::worth($s)) as $item => $paisa) {
                $worth[$item][(string) $s->voucher_id] = $paisa;
                $season[$item] = $s->season;
            }
        }

        return [$worth, $season];
    }

    /** By how much these movements would cost more had the bricks come in at what they are worth now. @param Collection<int, object> $rows id, item_id and total_cost_paisa @param array<string, array<string, int>> $worth @return array<string, int> by item, no zeros */
    private static function off(string $businessId, Collection $rows, array $worth): array
    {
        $change = [];
        $last = $rows->isEmpty() ? '' : (string) DB::table('vouchers')->where('business_id', $businessId)->where('voucher_type', 'brick_worth')->max(DB::raw('journal_entry_id::text'));

        $rows->isEmpty() || BooksLock::take($businessId);

        foreach ($rows->groupBy('item_id')->sortKeys() as $item => $some) {
            DB::table('item_costs')->where('item_id', $item)->lockForUpdate()->first();
            $moves = ValueReplay::moves($businessId, (string) $item);
            $totals = ValueReplay::run($moves, $worth[$item])['totals'];

            foreach ($some as $r) {
                // Gone after the last time anything was put right: its cost is right already.
                if (strcmp(self::firstOf($moves, (string) $r->id), $last) < 0) {
                    $change[$item] = ($change[$item] ?? 0) + $totals[$r->id] - (int) $r->total_cost_paisa;
                }
            }
        }

        return array_filter($change);
    }

    /** The movement a movement goes back to: the sale of a return, what a reversal took back. @param list<object> $moves */
    private static function firstOf(array $moves, string $id): string
    {
        $by = array_column($moves, null, 'id');
        $m = $by[$id];

        while ($m->reverses_movement_id !== null && isset($by[$m->reverses_movement_id])) {
            $m = $by[$m->reverses_movement_id];
        }

        return $m->ref_voucher_id === null ? (string) $m->id : (string) (collect($moves)->first(fn ($x) => $x->movement_type === 'sale_out' && $x->source_id === (string) $m->ref_voucher_id)?->id ?? $m->id);
    }

    /** What a sorting is worth in the books now. */
    public static function worth(BrickSorting $s): int
    {
        return (int) $s->voucher->total_paisa + $s->put_right_paisa;
    }

    // ------------------------------------------------------------------ steps

    /** @param callable(BrickSorting, int): int $target what a sorting shall be worth, from what it is worth now; may change its basis */
    private static function settle(BrickSeason $season, Voucher $why, ?string $userId, callable $target, bool $mark = false): void
    {
        // Those taken back since too: they are worth nothing now, but bricks sold while they lay there took a part of their cost along.
        /** @var Collection<int, BrickSorting> $rows */
        $rows = BrickSorting::query()->withoutGlobalScope('business')->where('season_id', $season->getKey())->with('voucher')->orderBy('id')->lockForUpdate()->get();

        if ($rows->isEmpty()) {
            return;
        }

        $now = $new = [];

        foreach ($rows as $i => $s) {
            $now[$i] = self::worth($s);
            $new[$i] = $target($s, $now[$i]);
        }

        $stand = $rows->filter(fn (BrickSorting $s) => $s->stands())->keys()->all();
        $over = array_sum(array_intersect_key($new, array_flip($stand))) - max(0, KilnCosts::total(self::business($season), $season));

        foreach (array_reverse($stand) as $i) {
            $cut = max(0, min($over, $new[$i]));
            $new[$i] -= $cut;
            $over -= $cut;
        }

        $changed = array_filter(array_keys($new), fn (int $i) => $new[$i] !== $now[$i]);
        $changed === [] || self::move($season, $why, $rows, $now, $new, $changed, $userId);

        foreach ($rows as $i => $s) {
            if ($mark && $new[$i] !== $now[$i] && ! isset($s->basis['gone'][(string) $why->getKey()])) {
                // Held back by the season alone: a cost written anew may give it back.
                $basis = $s->basis ?? [];
                $basis['gone'][(string) $why->getKey()] = ['paisa' => 0, 'worth' => $now[$i]];
                $s->basis = $basis;
            }

            $s->put_right_paisa += $new[$i] - $now[$i];
            $s->isDirty() && $s->save();
        }
    }

    /** @param Collection<int, BrickSorting> $rows @param array<int, int> $now @param array<int, int> $new @param list<int> $changed */
    private static function move(BrickSeason $season, Voucher $why, Collection $rows, array $now, array $new, array $changed, ?string $userId): void
    {
        $change = $old = $right = [];

        foreach ($changed as $i) {
            [$was, $is] = [self::byItem($rows[$i], $now[$i]), self::byItem($rows[$i], $new[$i])];

            foreach ($was as $item => $paisa) {
                $change[$item] = ($change[$item] ?? 0) + ($rows[$i]->stands() ? $is[$item] - $paisa : 0);
                $right[$item][(string) $rows[$i]->voucher_id] = $is[$item];
            }
        }

        ksort($change);
        BooksLock::take((string) $season->business_id);
        $left = array_map(fn ($r) => ['qty' => Num::parse((string) $r->qty_on_hand, Num::QTY), 'value' => (int) $r->value_paisa], DB::table('item_costs')->whereIn('item_id', array_keys($change))->orderBy('item_id')->lockForUpdate()->get()->keyBy('item_id')->all());
        $stock = [];

        // All that was ever put right on bricks of these classes, those taken back since too.
        foreach (BrickSorting::query()->withoutGlobalScope('business')->where('business_id', $season->business_id)->where('put_right_paisa', '!=', 0)->with('voucher')->get() as $s) {
            foreach (self::byItem($s, self::worth($s)) as $item => $paisa) {
                $old[$item][(string) $s->voucher_id] = $paisa;
            }
        }

        foreach ($change as $item => $paisa) {
            if (($left[$item]['qty'] ?? 0) <= 0) {
                $stock[$item] = 0;

                continue;
            }

            $moves = ValueReplay::moves((string) $season->business_id, (string) $item);
            $there = ValueReplay::value($moves, $right[$item] + ($old[$item] ?? [])) - ValueReplay::value($moves, $old[$item] ?? []);
            // Never less than nothing is left of what lies there.
            $stock[$item] = max($there, -max(0, $left[$item]['value']));
        }

        self::write($season, $why, $change, $stock, $userId);
    }

    /** @param array<string, int> $change by item @param array<string, int> $stock the part of it that is still in the store; the rest is cost of goods sold */
    private static function write(BrickSeason $season, Voucher|StockEntry $why, array $change, array $stock, ?string $userId): void
    {
        $b = self::business($season);
        $items = Item::query()->withoutGlobalScope('business')->whereIn('id', array_keys($change))->get()->keyBy('id');
        $moved = SystemAccounts::ensure($b, BrickStockType::MOVED)->code;
        $by = [];

        // Debit above nothing: the goods are worth more, or sold bricks cost more.
        foreach ($change as $item => $paisa) {
            $account = (string) StockAccounts::stockAccount($b, $items[$item]);
            $by[$account] = ($by[$account] ?? 0) + $stock[$item];
            $by[BrickWorthType::sold()] = ($by[BrickWorthType::sold()] ?? 0) + $paisa - $stock[$item];
            $by[$moved] = ($by[$moved] ?? 0) - $paisa;
        }

        $by = array_filter($by);

        if ($by === []) {
            return;
        }

        $ids = Account::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->whereIn('code', array_map(strval(...), array_keys($by)))->pluck('id', 'code');
        $day = now('Asia/Dhaka')->toDateString();
        $voucher = Vouchers::create($b, 'brick_worth', [
            'voucher_date' => $day, 'operation_id' => (string) $season->operation_id, 'notes' => (string) __('brick_goods.worth_right.note', ['number' => $why->number], 'bn'), 'meta' => ['brick_worth' => ['of' => (string) $why->getKey()]],
        ], array_values(array_map(fn (int $paisa, $code) => ['line_kind' => VoucherLine::ACCOUNT, 'account_id' => (string) $ids[$code], 'side' => $paisa > 0 ? 'debit' : 'credit', 'amount_paisa' => abs($paisa)], $by, array_keys($by))), $userId, 'system');

        StockService::revalue($b, $stock, CostAdjustment::PUT_RIGHT, $voucher->voucher_date->toDateString(), (string) $voucher->journal_entry_id, (string) $season->operation_id, ['voucher' => (string) $voucher->getKey()]);
    }

    /** The worth of a sorting over its good classes, as Sortings shared it. @return array<string, int> by item */
    private static function byItem(BrickSorting $s, int $paisa): array
    {
        $good = [];
        $n = 0;

        // The good ones stand first on the voucher.
        foreach ($s->voucher->lines as $line) {
            if ($n >= $s->good) {
                break;
            }

            $good[(string) $line->item_id] = intdiv(Num::parse((string) $line->qty_base, Num::QTY), 1000);
            $n += $good[(string) $line->item_id];
        }

        return Worth::share($paisa, $good);
    }

    /** @param array<string, mixed> $basis */
    private static function full(array $basis, int $good): int
    {
        return $basis['total'] > 0 && $basis['good'] > 0 ? Num::mulDiv((int) $basis['total'], $good, (int) $basis['good']) : 0;
    }

    /** Was the cost in the books when these bricks were sorted? Entries of a business are written one after the other, and their ids say in what order. */
    private static function before(Voucher $cost, Voucher $sorting): bool
    {
        return $cost->journal_entry_id !== null && $sorting->journal_entry_id !== null && strcmp((string) $cost->journal_entry_id, (string) $sorting->journal_entry_id) < 0;
    }

    private static function business(BrickSeason $season): Business
    {
        return Business::query()->findOrFail($season->business_id);
    }
}
