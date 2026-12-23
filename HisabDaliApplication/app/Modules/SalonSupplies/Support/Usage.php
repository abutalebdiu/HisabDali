<?php

namespace App\Modules\SalonSupplies\Support;

use App\Models\Business;
use App\Models\Voucher;
use App\Models\VoucherLine;
use App\Modules\InputUse\Support\OutCosts;
use App\Modules\Items\Models\Item;
use App\Modules\Ledger\Support\PostingException;
use App\Modules\Ledger\Support\SystemAccounts;
use App\Modules\Lots\Support\LotException;
use App\Modules\Pos\Models\Outlet;
use App\Modules\SalonBills\Models\SalonBill;
use App\Modules\SalonServices\Models\SalonService;
use App\Modules\SalonServices\Models\SalonStaff;
use App\Modules\SalonServices\Support\Services;
use App\Modules\SalonSupplies\Models\SalonUse;
use App\Modules\SalonSupplies\Models\SalonUseLine;
use App\Modules\Stock\Support\ItemUnits;
use App\Modules\Stock\Support\Num;
use App\Modules\Stock\Support\StockException;
use App\Modules\Stock\Support\StockSettings;
use App\Modules\Stock\Support\Stores;
use App\Modules\Vouchers\Support\VoucherException;
use App\Modules\Vouchers\Support\Vouchers;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * M42.05 The only writer of salon_uses and salon_use_lines: what the services
 * of a bill use up, and what was used without a bill.
 *
 *  - billed(): SalonBills calls it inside its transaction. By the setting the
 *    usual quantities are taken out of the stock at once (auto), wait for a
 *    yes (ask, the start), or nothing is written (off). A bill is never
 *    stopped by its cosmetics: what the stock does not have stays on the
 *    list "match the stock".
 *  - confirm(), skip(): the yes, with other quantities if need be, or no.
 *  - hand(): used without a bill (a bottle was opened).
 *  - undo(): taken back; of a bill that stands it can be written again.
 *  - unbilled(): the bill was reversed, the stock comes back.
 *
 * Each time things leave the stock one voucher salon_use is made (SU: Dr 5989
 * / Cr stock, at the moving average), so one use may have more than one when
 * something was missing first.
 *
 * Added by hand (batch 26).
 */
final class Usage
{
    /** A bill was written. */
    public static function billed(SalonBill $bill): void
    {
        $business = Business::query()->findOrFail($bill->business_id);
        $mode = SupplySettings::mode($business);

        if ($mode === 'off' || SalonUse::query()->withoutGlobalScope('business')->where('salon_bill_id', $bill->getKey())->exists()) {
            return;
        }

        $planned = self::plan($business, $bill);

        if ($planned === []) {
            return;
        }

        $use = new SalonUse;
        $use->forceFill(['business_id' => $business->getKey(), 'salon_bill_id' => $bill->getKey(), 'day' => $bill->day->toDateString(), 'state' => SalonUse::ASK, 'created_by' => $bill->created_by])->save();

        foreach ($planned as $i => $line) {
            (new SalonUseLine)->forceFill($line + ['business_id' => $business->getKey(), 'use_id' => $use->getKey(), 'state' => 'wait', 'line_no' => $i + 1])->save();
        }

        if ($mode === 'auto') {
            try {
                DB::transaction(fn () => self::take($business, $use, $bill->created_by === null ? null : (string) $bill->created_by));
            } catch (VoucherException|PostingException) {
                // It waits on the list, as if somebody had to be asked; the bill goes on.
                $use->refresh();
            }
        }
    }

    /** A bill was reversed. */
    public static function unbilled(SalonBill $bill): void
    {
        $use = SalonUse::query()->withoutGlobalScope('business')->where('salon_bill_id', $bill->getKey())->lockForUpdate()->first();

        if ($use === null || $use->state === SalonUse::UNDONE) {
            return;
        }

        self::giveBack($use, (string) __('salon_supplies.reason_bill', ['number' => $bill->voucher?->number], 'bn'), auth()->id() === null ? null : (string) auth()->id(), SalonUse::UNDONE);
    }

    /**
     * Yes, this was used.
     *
     * @param  array<string, string>  $qtys  line id => quantity in the unit of the line; a line without one keeps what is usual, 0 leaves it out
     *
     * @throws SupplyException|VoucherException|PostingException settled, bill_gone
     */
    public static function confirm(SalonUse $use, array $qtys, string $userId): SalonUse
    {
        return self::under($use, function (SalonUse $row, Business $business) use ($qtys, $userId) {
            foreach ($row->lines()->whereIn('state', ['wait', 'short'])->get() as $line) {
                $qty = array_key_exists((string) $line->getKey(), $qtys) ? Num::parse((string) $qtys[(string) $line->getKey()], Num::QTY) : null;

                if ($qty === null) {
                    continue;
                }

                $factor = $qty === 0 ? 0 : (ItemUnits::factor($line->item()->with(['baseUnit', 'packUnit'])->firstOrFail(), $business, (string) $line->unit_id) ?? throw new SupplyException('unit_gone', ['item' => $line->item->name]));
                $base = $qty === 0 ? 0 : Num::toBase($qty, $factor);

                if ($qty > 0 && $base <= 0) {
                    throw new SupplyException('too_little', ['item' => $line->item->name], 'qty.'.$line->getKey());
                }

                $line->forceFill(['qty' => Num::format($qty, Num::QTY), 'qty_base' => Num::format($base, Num::QTY), 'state' => $qty === 0 ? 'off' : 'wait', 'why' => null])->save();
            }

            self::take($business, $row, $userId);

            return $row;
        });
    }

    /** Nothing more of it was used, or it is not to be written. @throws SupplyException settled */
    public static function skip(SalonUse $use, string $userId): SalonUse
    {
        return self::under($use, function (SalonUse $row) use ($userId) {
            $row->lines()->whereIn('state', ['wait', 'short'])->get()->each(fn (SalonUseLine $l) => $l->forceFill(['state' => 'off', 'qty' => 0, 'qty_base' => 0, 'why' => null])->save());
            self::settle($row, $userId);

            return $row;
        });
    }

    /**
     * Used without a bill.
     *
     * @param  array{day: string, rows: array<int, array{item_id: ?string, qty: string, unit_id: ?string}>, service_id?: ?string, staff_id?: ?string, note?: ?string, key: string}  $data
     *
     * @throws SupplyException|VoucherException|PostingException|StockException
     */
    public static function hand(Business $business, array $data, string $userId): SalonUse
    {
        return DB::transaction(function () use ($business, $data, $userId) {
            DB::select('select pg_advisory_xact_lock(hashtext(?))', ['salon_uses.'.$data['key']]);
            $have = SalonUse::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('form_key', $data['key'])->first();

            if ($have !== null) {
                return $have;
            }
            if ($data['rows'] === []) {
                throw new SupplyException('no_rows', [], 'rows');
            }

            $id = (string) $business->getKey();
            $service = blank($data['service_id'] ?? null) ? null : SalonService::query()->withoutGlobalScope('business')->where('business_id', $id)->findOrFail($data['service_id']);
            $staff = blank($data['staff_id'] ?? null) ? null : SalonStaff::query()->withoutGlobalScope('business')->where('business_id', $id)->findOrFail($data['staff_id']);
            $use = new SalonUse;
            $use->forceFill(['business_id' => $id, 'day' => $data['day'], 'state' => SalonUse::ASK, 'note' => $data['note'] ?? null, 'form_key' => $data['key'], 'created_by' => $userId])->save();

            foreach ($data['rows'] as $i => $row) {
                [$item, $unitId, , $base] = Recipes::resolve($business, $row, 'rows.'.$i);
                (new SalonUseLine)->forceFill(['business_id' => $id, 'use_id' => $use->getKey(), 'service_id' => $service?->getKey(), 'staff_id' => $staff?->getKey(), 'item_id' => $item->getKey(), 'unit_id' => $unitId, 'qty' => $row['qty'], 'qty_base' => Num::format($base, Num::QTY), 'state' => 'wait', 'line_no' => $i + 1])->save();
            }

            // Somebody is at the form: what is missing is said at once, nothing is half written.
            self::voucher($business, $use, $use->lines()->with('item')->get(), $userId);
            self::settle($use, $userId);

            return $use;
        });
    }

    /** Written wrongly: the stock comes back. What belongs to a bill that stands waits again for the right quantities. @throws SupplyException undone */
    public static function undo(SalonUse $use, string $reason, string $userId): SalonUse
    {
        return DB::transaction(function () use ($use, $reason, $userId) {
            $row = SalonUse::query()->withoutGlobalScope('business')->whereKey($use->getKey())->lockForUpdate()->firstOrFail();

            if ($row->state === SalonUse::UNDONE || $row->state === SalonUse::ASK) {
                throw new SupplyException('undone', [], 'reason');
            }

            self::giveBack($row, $reason, $userId, $row->salon_bill_id === null ? SalonUse::UNDONE : SalonUse::ASK);
            $use->setRawAttributes($row->getAttributes(), true);

            return $use;
        });
    }

    // ------------------------------------------------------------------ steps

    /** What the services of a bill use up on average: a package has its own list, or that of the services in it. @return list<array<string, mixed>> */
    private static function plan(Business $business, SalonBill $bill): array
    {
        $lines = $bill->lines()->where('kind', 'service')->get();
        $services = SalonService::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->whereKey($lines->pluck('service_id')->filter()->unique()->all())->with('parts')->get()->keyBy(fn (SalonService $s) => (string) $s->getKey());
        $recipes = Recipes::many($business, $services->flatMap(fn (SalonService $s) => [(string) $s->getKey(), ...$s->parts->map(fn ($p) => (string) $p->getKey())->all()])->unique()->values()->all());
        $out = [];

        foreach ($lines as $line) {
            $service = $services[(string) $line->service_id] ?? null;

            if ($service === null) {
                continue;
            }

            $from = isset($recipes[(string) $service->getKey()]) || ! $service->is_package ? [$service] : array_column(Services::parts($service), 'service');

            foreach ($from as $of) {
                foreach ($recipes[(string) $of->getKey()] ?? [] as $supply) {
                    $item = $supply->item;
                    $factor = $item === null || ! $item->track_stock ? null : ItemUnits::factor($item, $business, (string) $supply->unit_id);
                    $qty = Num::mulDiv(Num::parse((string) $supply->qty, Num::QTY), Num::parse((string) $line->qty, Num::QTY), 1000);
                    $base = $factor === null ? 0 : Num::toBase($qty, $factor);

                    // An item that is no stock any more, or a unit that no longer fits it: nothing can be taken.
                    if ($base <= 0) {
                        continue;
                    }

                    $out[] = [
                        'salon_bill_line_id' => (string) $line->getKey(), 'service_id' => (string) $line->service_id, 'staff_id' => $line->staff_id, 'item_id' => (string) $item->getKey(), 'unit_id' => (string) $supply->unit_id,
                        'planned_qty' => Num::format($qty, Num::QTY), 'planned_base' => Num::format($base, Num::QTY), 'qty' => Num::format($qty, Num::QTY), 'qty_base' => Num::format($base, Num::QTY),
                    ];
                }
            }
        }

        return $out;
    }

    /** Take out what is there; the rest stays on the list. */
    private static function take(Business $business, SalonUse $use, ?string $userId): void
    {
        $lines = $use->lines()->whereIn('state', ['wait', 'short'])->with('item')->get();
        $store = self::store($business, $use);
        $any = StockSettings::allowsNegative($business);
        $held = [];
        $fit = collect();

        foreach ($lines as $line) {
            $item = (string) $line->item_id;
            $held[$item] ??= Num::parse((string) (DB::table('stock_balances')->where('business_id', $business->getKey())->where('stock_location_id', $store)->where('item_id', $item)->sum('qty_base') ?: '0'), Num::QTY);
            $need = Num::parse((string) $line->qty_base, Num::QTY);

            if ($any || $held[$item] >= $need) {
                $held[$item] -= $need;
                $fit->push($line);
            } else {
                $line->forceFill(['state' => 'short', 'why' => 'stock'])->save();
            }
        }

        if ($fit->isNotEmpty()) {
            try {
                DB::transaction(fn () => self::voucher($business, $use, $fit, $userId));
            } catch (StockException) {
                // One of them cannot go (a lot that is past its date, somebody was quicker): each by itself.
                foreach ($fit as $line) {
                    $line->refresh()->load('item');

                    try {
                        DB::transaction(fn () => self::voucher($business, $use, collect([$line]), $userId));
                    } catch (StockException $e) {
                        $line->refresh()->forceFill(['state' => 'short', 'why' => $e instanceof LotException ? 'lot' : 'stock'])->save();
                    }
                }
            }
        }

        self::settle($use, $userId);
    }

    /** One voucher for these lines. @param Collection<int, SalonUseLine> $lines */
    private static function voucher(Business $business, SalonUse $use, Collection $lines, ?string $userId): Voucher
    {
        SystemAccounts::ensure($business, SupplySettings::ACCOUNT);
        $lines = $lines->values();
        $store = self::store($business, $use);
        $costs = OutCosts::preview($business, $lines->map(fn (SalonUseLine $l) => ['item_id' => (string) $l->item_id, 'qty_base' => Num::parse((string) $l->qty_base, Num::QTY)])->all());
        $bill = $use->salon_bill_id === null ? null : $use->bill()->with('voucher:id,number')->first();

        $voucher = Vouchers::create($business, 'salon_use', [
            'voucher_date' => $use->day->toDateString(), 'notes' => $bill !== null ? __('salon_supplies.for_bill', ['number' => $bill->voucher?->number], 'bn') : $use->note, 'meta' => ['salon_use_id' => (string) $use->getKey()],
        ], $lines->map(fn (SalonUseLine $l, int $i) => [
            'line_kind' => VoucherLine::ITEM, 'item_id' => (string) $l->item_id, 'stock_location_id' => $store, 'qty' => (string) $l->qty, 'unit_id' => (string) $l->unit_id,
            'factor' => Num::format(self::factor($business, $l), Num::FACTOR), 'qty_base' => (string) $l->qty_base, 'amount_paisa' => $costs[$i], 'rate_paisa' => OutCosts::rate($costs[$i], Num::parse((string) $l->qty, Num::QTY)),
            'meta' => ['expense_code' => SupplySettings::ACCOUNT],
        ])->all(), $userId);

        $moves = collect($voucher->getRelation('movements') ?? [])->values();

        foreach ($lines as $i => $line) {
            $line->forceFill(['state' => 'taken', 'why' => null, 'voucher_id' => $voucher->getKey(), 'cost_paisa' => isset($moves[$i]) ? abs((int) $moves[$i]->total_cost_paisa) : $costs[$i]])->save();
        }

        return $voucher;
    }

    /** The state of a use follows its lines. */
    private static function settle(SalonUse $use, ?string $userId): void
    {
        $states = $use->lines()->pluck('state')->all();
        $use->forceFill(['state' => match (true) {
            in_array('wait', $states, true) => SalonUse::ASK,
            in_array('short', $states, true) => SalonUse::SHORT,
            in_array('taken', $states, true) => SalonUse::DONE,
            default => SalonUse::SKIPPED,
        }, 'settled_by' => $userId])->save();
    }

    private static function giveBack(SalonUse $use, string $reason, ?string $userId, string $state): void
    {
        $lines = $use->lines()->get();
        $vouchers = $lines->pluck('voucher_id')->filter()->unique()->all();
        $again = $state === SalonUse::ASK;

        foreach ($lines as $line) {
            // First the mark: SupplyKeeper lets a voucher go only when nothing says "taken" with it. What was left out by hand comes back to be asked too.
            $line->forceFill(['state' => $again ? 'wait' : 'undone', 'why' => null, 'cost_paisa' => 0, 'voucher_id' => null] + ($again && Num::parse((string) $line->qty, Num::QTY) === 0 ? ['qty' => $line->planned_qty, 'qty_base' => $line->planned_base] : []))->save();
        }

        foreach (Voucher::withoutGlobalScope('business')->whereKey($vouchers)->where('status', Voucher::POSTED)->orderBy('number')->get() as $voucher) {
            Vouchers::reverse($voucher, $reason, $userId);
        }

        $use->forceFill(['state' => $state, 'settled_by' => $userId])->save();
    }

    /** @param \Closure(SalonUse, Business): SalonUse $do */
    private static function under(SalonUse $use, \Closure $do): SalonUse
    {
        return DB::transaction(function () use ($use, $do) {
            $row = SalonUse::query()->withoutGlobalScope('business')->whereKey($use->getKey())->lockForUpdate()->firstOrFail();

            if (! $row->isOpen()) {
                throw new SupplyException('settled');
            }

            $do($row, Business::query()->findOrFail($row->business_id));
            $use->setRawAttributes($row->getAttributes(), true);
            $use->unsetRelations();

            return $use;
        });
    }

    /** The store the counter of the bill sells from, else the main store. */
    private static function store(Business $business, SalonUse $use): string
    {
        $outlet = $use->salon_bill_id === null ? null : DB::table('salon_bills')->where('id', $use->salon_bill_id)->value('outlet_id');
        $store = $outlet === null ? null : Outlet::query()->withoutGlobalScope('business')->whereKey($outlet)->value('stock_location_id');

        return (string) ($store ?? Stores::ensureDefault($business)->getKey());
    }

    private static function factor(Business $business, SalonUseLine $line): int
    {
        return ItemUnits::factor($line->item, $business, (string) $line->unit_id) ?? intdiv(Num::parse((string) $line->qty_base, Num::QTY) * 1000000, max(1, Num::parse((string) $line->qty, Num::QTY)));
    }
}
