<?php

namespace App\Modules\DiagReagents\Support;

use App\Models\Business;
use App\Models\Voucher;
use App\Models\VoucherLine;
use App\Modules\DiagBills\Models\DiagBill;
use App\Modules\DiagBills\Models\DiagBillLine;
use App\Modules\DiagReagents\Models\ReagentUse;
use App\Modules\DiagReagents\Models\ReagentUseLine;
use App\Modules\InputUse\Support\OutCosts;
use App\Modules\Ledger\Support\PostingException;
use App\Modules\Ledger\Support\SystemAccounts;
use App\Modules\SalonSupplies\Support\Recipes;
use App\Modules\SalonSupplies\Support\SupplyException;
use App\Modules\Stock\Support\ItemUnits;
use App\Modules\Stock\Support\Num;
use App\Modules\Stock\Support\StockException;
use App\Modules\Stock\Support\Stores;
use App\Modules\Vouchers\Support\VoucherException;
use App\Modules\Vouchers\Support\Vouchers;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * M77.04 The only writer of diag_reagent_uses and diag_reagent_use_lines,
 * the way of SalonSupplies\Support\Usage.
 *
 *  - ready(): DiagReady calls it after papers were marked ready, or not ready
 *    after all; it brings the use in line with the bill. By the setting the
 *    usual quantities leave the stock at once (auto), wait for a yes (ask,
 *    the start), or nothing is written (off). What a test used that is not
 *    ready any more comes back.
 *  - confirm(), confirmMany(), skip(): the yes, or no.
 *  - hand(): used without a bill (opened, spoilt, a control run).
 *  - undo(): taken back; that of a bill waits again.
 *
 * Out of the stock goes only what was not out of date on the day of the use, the lot that ends
 * first (Lots); what is missing stays on the list. Each time one voucher
 * diag_reagent is made (DV: Dr 5949 / Cr stock). It says neither the bill
 * nor the test. Locks: lock() for the business, then the use.
 *
 * Added by hand (batch 45).
 */
final class Uses
{
    /** The papers of a bill changed. */
    public static function ready(DiagBill $bill): void
    {
        DB::transaction(function () use ($bill) {
            $business = Business::query()->findOrFail($bill->business_id);
            self::lock($business);
            $by = auth('web')->id() === null ? null : (string) auth('web')->id();
            $ready = $bill->isOpen() ? $bill->lines()->where('state', DiagBillLine::ON)->whereNotNull('ready_at')->get() : collect();
            $uses = self::of($business)->where('bill_id', $bill->getKey())->lockForUpdate()->with('lines')->get();

            foreach ($uses as $use) {
                try {
                    DB::transaction(fn () => self::without($business, $use, $use->lines->whereNotIn('bill_line_id', $ready->pluck('id')->all()), $by));
                } catch (VoucherException|PostingException|StockException) {
                    // Of a month that is closed: what was written stays, the other tests go on.
                    $use->refresh()->load('lines');
                }
            }

            $mode = ReagentSettings::mode($business);
            $have = $uses->flatMap(fn (ReagentUse $u) => $u->lines->pluck('bill_line_id'))->all();
            $planned = $mode === 'off' ? [] : self::plan($business, $ready->whereNotIn('id', $have));

            if ($planned === []) {
                return;
            }

            $day = Reagents::today();
            $use = self::of($business)->where('bill_id', $bill->getKey())->where('day', $day)->first();

            if ($use === null) {
                $use = new ReagentUse;
                $use->forceFill(['business_id' => $business->getKey(), 'bill_id' => $bill->getKey(), 'day' => $day, 'created_by' => $by]);
            }

            $use->forceFill(['state' => ReagentUse::ASK])->save();
            $no = (int) $use->lines()->max('line_no');
            $new = [];

            foreach ($planned as $line) {
                $new[] = $made = (new ReagentUseLine)->forceFill($line + ['business_id' => $business->getKey(), 'use_id' => $use->getKey(), 'state' => 'wait', 'line_no' => ++$no]);
                $made->save();
            }

            if ($mode === 'auto') {
                try {
                    // Only these: what was taken back by hand still waits for a yes.
                    DB::transaction(fn () => self::take($business, $use, $by, array_map(fn (ReagentUseLine $l) => (string) $l->getKey(), $new)));
                } catch (VoucherException|PostingException|StockException) {
                    // It waits on the list, as if somebody had to be asked.
                    $use->refresh();
                }
            }
        });
    }

    /**
     * Yes, this was used.
     *
     * @param  array<string, string>  $qtys  line id => quantity in the unit of the line; a line without one keeps what is usual, 0 leaves it out
     *
     * @throws ReagentException|VoucherException|PostingException settled, unit_gone, too_little
     */
    public static function confirm(ReagentUse $use, array $qtys, string $userId): ReagentUse
    {
        return self::under($use, function (ReagentUse $row, Business $business) use ($qtys, $userId) {
            foreach ($row->lines()->whereIn('state', ['wait', 'short'])->with(['item.baseUnit', 'item.packUnit'])->get() as $line) {
                $id = (string) $line->getKey();

                if (! array_key_exists($id, $qtys)) {
                    continue;
                }

                $qty = Num::parse((string) $qtys[$id], Num::QTY);
                $base = $qty === 0 ? 0 : Num::toBase($qty, ItemUnits::factor($line->item, $business, (string) $line->unit_id) ?? throw new ReagentException('unit_gone', ['item' => $line->item->name]));
                $qty > 0 && $base <= 0 && throw new ReagentException('too_little', ['item' => $line->item->name], 'qty.'.$id);
                $line->forceFill(['qty' => Num::format($qty, Num::QTY), 'qty_base' => Num::format($base, Num::QTY), 'state' => $qty === 0 ? 'off' : 'wait', 'why' => null])->save();
            }

            self::take($business, $row, $userId);
        });
    }

    /** Yes to the usual quantities of several bills at once; one that cannot be written (its month is closed) never stops the others. @param list<string> $ids @return array{done: int, short: int} */
    public static function confirmMany(Business $business, array $ids, string $userId): array
    {
        $out = ['done' => 0, 'short' => 0];

        foreach (self::of($business)->whereIn('id', $ids)->where('state', ReagentUse::ASK)->orderBy('day')->orderBy('id')->limit((int) ReagentSettings::get('confirm_max'))->get() as $use) {
            try {
                $out[self::confirm($use, [], $userId)->state === ReagentUse::SHORT ? 'short' : 'done']++;
            } catch (ReagentException) {
                // Somebody was quicker.
            } catch (VoucherException|PostingException|StockException) {
                $out['short']++;
            }
        }

        return $out;
    }

    /** Nothing more of it was used, or it is not to be written. @throws ReagentException settled */
    public static function skip(ReagentUse $use, string $userId): ReagentUse
    {
        return self::under($use, function (ReagentUse $row) use ($userId) {
            $row->lines()->whereIn('state', ['wait', 'short'])->get()->each(fn (ReagentUseLine $l) => $l->forceFill(['state' => 'off', 'qty' => 0, 'qty_base' => 0, 'why' => null])->save());
            self::settle($row, $userId);
        });
    }

    /**
     * Used without a bill.
     *
     * @param  array{day: string, why: string, rows: array<int, array{item_id: ?string, qty: string, unit_id: ?string}>, key: string}  $data
     *
     * @throws ReagentException|SupplyException|VoucherException|PostingException|StockException why, no_rows, not_enough, over
     */
    public static function hand(Business $business, array $data, string $userId): ReagentUse
    {
        return DB::transaction(function () use ($business, $data, $userId) {
            self::lock($business);
            $have = self::of($business)->where('form_key', $data['key'])->first();

            if ($have !== null) {
                return $have;
            }

            in_array($data['why'], ReagentUse::WHY, true) || throw new ReagentException('why', [], 'why');
            $data['rows'] === [] && throw new ReagentException('no_rows', [], 'rows');
            $use = new ReagentUse;
            $use->forceFill(['business_id' => $business->getKey(), 'day' => $data['day'], 'state' => ReagentUse::ASK, 'why' => $data['why'], 'form_key' => $data['key'], 'created_by' => $userId])->save();
            $no = 0;

            foreach ($data['rows'] as $i => $row) {
                [$item, $unitId, , $base] = Recipes::resolve($business, $row, 'rows.'.$i);
                (new ReagentUseLine)->forceFill(['business_id' => $business->getKey(), 'use_id' => $use->getKey(), 'item_id' => $item->getKey(), 'unit_id' => $unitId, 'qty' => $row['qty'], 'qty_base' => Num::format($base, Num::QTY), 'state' => 'wait', 'line_no' => ++$no])->save();
            }

            // Somebody is at the form: what is missing is said at once, nothing is half written.
            $lines = $use->lines()->with('item')->get();
            [, $missing] = self::share($business, $use, $lines);
            $missing->isEmpty() || throw new ReagentException($missing->first()->why === 'lot' ? 'over' : 'not_enough', ['item' => $missing->first()->item->name], 'rows');
            self::voucher($business, $use, $lines, $userId);
            self::settle($use, $userId);

            return $use;
        });
    }

    /** Written wrongly: the stock comes back. What belongs to a bill waits again for the right quantities. @throws ReagentException undone */
    public static function undo(ReagentUse $use, string $reason, string $userId): ReagentUse
    {
        return DB::transaction(function () use ($use, $reason, $userId) {
            self::lock(Business::query()->findOrFail($use->business_id));
            $row = ReagentUse::query()->withoutGlobalScope('business')->whereKey($use->getKey())->lockForUpdate()->firstOrFail();
            in_array($row->state, [ReagentUse::UNDONE, ReagentUse::ASK], true) && throw new ReagentException('undone', [], 'reason');
            $again = $row->bill_id !== null;
            $lines = $row->lines()->get();
            $vouchers = $lines->pluck('voucher_id')->filter()->unique()->all();

            foreach ($lines as $line) {
                // First the mark: UseKeeper lets a voucher go only when nothing says "taken" with it. What was left out by hand comes back to be asked too.
                $line->forceFill(['state' => $again ? 'wait' : 'undone', 'why' => null, 'cost_paisa' => 0, 'voucher_id' => null] + ($again && Num::parse((string) $line->qty, Num::QTY) === 0 ? ['qty' => $line->planned_qty, 'qty_base' => $line->planned_base] : []))->save();
            }

            self::reverse($vouchers, $reason, $userId);
            $row->forceFill(['state' => $again ? ReagentUse::ASK : ReagentUse::UNDONE, 'settled_by' => $userId])->save();
            $use->setRawAttributes($row->getAttributes(), true);

            return $use;
        });
    }

    /** @return Builder<ReagentUse> */
    public static function of(Business $business): Builder
    {
        return ReagentUse::query()->withoutGlobalScope('business')->where('business_id', $business->getKey());
    }

    // --------------------------------------------------------------- steps

    /** One at a time for a centre: two bills never share the last bit of a lot. */
    private static function lock(Business $business): void
    {
        DB::select('select pg_advisory_xact_lock(hashtext(?))', ['diag_reagent_uses:'.$business->getKey()]);
    }

    /** What the usual lists say for these tests. @param Collection<int, DiagBillLine> $lines @return list<array<string, mixed>> */
    private static function plan(Business $business, Collection $lines): array
    {
        $supplies = $lines->isEmpty() ? collect() : TestSupplies::many($business, $lines->pluck('test_id')->map(strval(...))->unique()->values()->all());
        $out = [];

        foreach ($lines as $line) {
            foreach ($supplies[(string) $line->test_id] ?? [] as $s) {
                // An item that is no stock any more, or a unit that no longer fits it: nothing can be taken.
                if (($base = TestSupplies::base($business, $s)) > 0) {
                    $out[] = ['bill_line_id' => (string) $line->getKey(), 'test_id' => (string) $line->test_id, 'item_id' => (string) $s->item_id, 'unit_id' => (string) $s->unit_id, 'planned_qty' => (string) $s->qty, 'planned_base' => Num::format($base, Num::QTY), 'qty' => (string) $s->qty, 'qty_base' => Num::format($base, Num::QTY)];
                }
            }
        }

        return $out;
    }

    /** These tests are not ready after all: what they took comes back, the rest of their vouchers is taken anew. @param Collection<int, ReagentUseLine> $gone */
    private static function without(Business $business, ReagentUse $use, Collection $gone, ?string $userId): void
    {
        if ($gone->isEmpty()) {
            return;
        }

        $vouchers = $gone->pluck('voucher_id')->filter()->unique()->values()->all();
        $stay = $use->lines->whereNotIn('id', $gone->pluck('id')->all())->whereIn('voucher_id', $vouchers);
        $stay->each(fn (ReagentUseLine $l) => $l->forceFill(['state' => 'wait', 'voucher_id' => null, 'cost_paisa' => 0])->save());
        ReagentUseLine::query()->withoutGlobalScope('business')->whereKey($gone->pluck('id')->all())->delete();
        self::reverse($vouchers, (string) __('diag_reagents.reason_bill', [], 'bn'), $userId);
        $use->unsetRelation('lines');

        if (! $use->lines()->exists()) {
            $use->delete();
        } elseif ($stay->isNotEmpty()) {
            self::take($business, $use, $userId, $stay->pluck('id')->map(strval(...))->values()->all());
        } else {
            self::settle($use, $userId);
        }

        $use->load('lines');
    }

    /** Take out what is there; the rest stays on the list. @param ?list<string> $only ids of lines; null = all that wait */
    private static function take(Business $business, ReagentUse $use, ?string $userId, ?array $only = null): void
    {
        [$fit, $missing] = self::share($business, $use, $use->lines()->whereIn('state', ['wait', 'short'])->when($only !== null, fn ($q) => $q->whereKey($only))->with('item')->get());
        $missing->each(fn (ReagentUseLine $l) => $l->forceFill(['state' => 'short'])->save());
        $fit->isEmpty() || self::voucher($business, $use, $fit, $userId);
        self::settle($use, $userId);
    }

    /**
     * Which of these the store has, counting only what is not out of date on the day of the use.
     *
     * @param  Collection<int, ReagentUseLine>  $lines
     * @return array{0: Collection<int, ReagentUseLine>, 1: Collection<int, ReagentUseLine>} there, and missing (with why: stock or lot)
     */
    private static function share(Business $business, ReagentUse $use, Collection $lines): array
    {
        $store = (string) Stores::ensureDefault($business)->getKey();
        $ids = $lines->pluck('item_id')->map(strval(...))->unique()->values()->all();
        $all = DB::table('stock_balances')->where('business_id', $business->getKey())->where('stock_location_id', $store)->whereIn('item_id', $ids)->pluck('qty_base', 'item_id');
        $old = DB::table('lot_allocations as a')->join('lots as l', 'l.id', '=', 'a.lot_id')->where('l.business_id', $business->getKey())->where('a.stock_location_id', $store)->whereIn('l.item_id', $ids)->where('l.expires_on', '<', $use->day->toDateString())->groupBy('l.item_id')->selectRaw('l.item_id, sum(a.qty_base) as n')->pluck('n', 'item_id');
        [$fit, $missing, $left] = [collect(), collect(), []];

        foreach ($lines as $line) {
            $id = (string) $line->item_id;
            $over = max(0, Num::parse((string) ($old[$id] ?? '0'), Num::QTY));
            $left[$id] ??= Num::parse((string) ($all[$id] ?? '0'), Num::QTY) - $over;
            $need = Num::parse((string) $line->qty_base, Num::QTY);

            if ($left[$id] >= $need) {
                $left[$id] -= $need;
                $fit->push($line);
            } else {
                $missing->push($line->forceFill(['why' => $need <= $left[$id] + $over ? 'lot' : 'stock']));
            }
        }

        return [$fit, $missing];
    }

    /** One voucher for these lines. @param Collection<int, ReagentUseLine> $lines */
    private static function voucher(Business $business, ReagentUse $use, Collection $lines, ?string $userId): void
    {
        SystemAccounts::ensure($business, ReagentSettings::ACCOUNT);
        $lines = $lines->values();
        $store = (string) Stores::ensureDefault($business)->getKey();
        $costs = OutCosts::preview($business, $lines->map(fn (ReagentUseLine $l) => ['item_id' => (string) $l->item_id, 'qty_base' => Num::parse((string) $l->qty_base, Num::QTY)])->all());
        // The name of a kit can tell the test, so the number of the bill never stands beside it in the books.
        $voucher = Vouchers::create($business, 'diag_reagent', ['voucher_date' => $use->day->toDateString(), 'notes' => $use->bill_id === null ? $use->label('bn') : null, 'meta' => ['diag_reagent_use_id' => (string) $use->getKey()]],
            $lines->map(fn (ReagentUseLine $l, int $i) => [
                'line_kind' => VoucherLine::ITEM, 'item_id' => (string) $l->item_id, 'stock_location_id' => $store, 'qty' => (string) $l->qty, 'unit_id' => (string) $l->unit_id,
                'factor' => Num::format(self::factor($business, $l), Num::FACTOR), 'qty_base' => (string) $l->qty_base, 'amount_paisa' => $costs[$i], 'rate_paisa' => OutCosts::rate($costs[$i], Num::parse((string) $l->qty, Num::QTY)),
                'meta' => ['expense_code' => ReagentSettings::ACCOUNT],
            ])->all(), $userId);
        $moves = collect($voucher->getRelation('movements') ?? [])->values();

        foreach ($lines as $i => $line) {
            $line->forceFill(['state' => 'taken', 'why' => null, 'voucher_id' => $voucher->getKey(), 'cost_paisa' => isset($moves[$i]) ? abs((int) $moves[$i]->total_cost_paisa) : $costs[$i]])->save();
        }
    }

    /** @param list<string> $vouchers */
    private static function reverse(array $vouchers, string $reason, ?string $userId): void
    {
        foreach (Voucher::withoutGlobalScope('business')->whereKey($vouchers)->where('status', Voucher::POSTED)->orderBy('number')->get() as $voucher) {
            Vouchers::reverse($voucher, $reason, $userId);
        }
    }

    /** The state of a use follows its lines. */
    private static function settle(ReagentUse $use, ?string $userId): void
    {
        $states = $use->lines()->pluck('state')->all();
        $use->forceFill(['state' => match (true) {
            in_array('wait', $states, true) => ReagentUse::ASK,
            in_array('short', $states, true) => ReagentUse::SHORT,
            in_array('taken', $states, true) => ReagentUse::DONE,
            default => ReagentUse::SKIPPED,
        }, 'settled_by' => $userId])->save();
    }

    /** @param \Closure(ReagentUse, Business): void $do */
    private static function under(ReagentUse $use, \Closure $do): ReagentUse
    {
        return DB::transaction(function () use ($use, $do) {
            $business = Business::query()->findOrFail($use->business_id);
            self::lock($business);
            $row = ReagentUse::query()->withoutGlobalScope('business')->whereKey($use->getKey())->lockForUpdate()->first();
            $row !== null && $row->isOpen() || throw new ReagentException('settled');
            $do($row, $business);
            $use->setRawAttributes($row->getAttributes(), true);
            $use->unsetRelations();

            return $use;
        });
    }

    private static function factor(Business $business, ReagentUseLine $line): int
    {
        return ItemUnits::factor($line->item, $business, (string) $line->unit_id) ?? intdiv(Num::parse((string) $line->qty_base, Num::QTY) * 1000000, max(1, Num::parse((string) $line->qty, Num::QTY)));
    }
}
