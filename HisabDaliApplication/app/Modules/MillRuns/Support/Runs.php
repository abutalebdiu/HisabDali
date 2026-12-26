<?php

namespace App\Modules\MillRuns\Support;

use App\Models\Business;
use App\Models\Operation;
use App\Models\Voucher;
use App\Models\VoucherLine;
use App\Modules\InputUse\Support\OutCosts;
use App\Modules\MillRuns\Models\MillGood;
use App\Modules\MillRuns\Models\MillRun;
use App\Modules\Operations\Support\Operations;
use App\Modules\Stock\Models\StockLocation;
use App\Modules\Stock\Support\Num;
use App\Modules\Stock\Support\StockAccounts;
use App\Modules\Stock\Support\StockService;
use App\Modules\Stock\Support\Stores;
use App\Modules\Vouchers\Support\Vouchers;
use App\Support\Audit\Audit;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * M61.01 The only writer of mill_runs. A run is written when it is done: one
 * operation (mill_run) and one voucher (mill_run, MN) that takes the paddy out
 * of the store and puts in what came of it, both in one go. A planned run is
 * only a note with a day and a quantity.
 *
 *  - What came out weighs at most what went in.
 *  - Dried paddy is worth what the wet paddy was. Of milled paddy bran, broken
 *    rice and husk are worth the price typed for a kilo, and the rice the rest
 *    of what the paddy cost, never below zero. Together it is what the paddy
 *    cost, to the paisa.
 *  - Locks: the numbers of the mill, the run, then the stock in the order of
 *    StockService.
 *
 * Added by hand (batch 37).
 */
final class Runs
{
    /**
     * $data: form_key, kind, day, item_id (the paddy), qty (thousandths of a
     * kilo), store_id, out_item_id and out_qty (dried paddy, or rice), beside:
     * list of item_id, qty, price_paisa (of a kilo), days, moisture_from,
     * moisture_to, way, note, run_id (a planned one that is done now).
     *
     * @param  array<string, mixed>  $data
     *
     * @throws MillException good, more_out, beside, day_ahead, planned, store, twice; and those of Stock and Vouchers
     */
    public static function write(Business $b, array $data, ?string $userId): MillRun
    {
        return DB::transaction(function () use ($b, $data, $userId) {
            self::numbers($b);
            $again = self::query($b)->where('form_key', $data['form_key'])->first();

            if ($again !== null) {
                return $again;
            }
            if ((string) $data['day'] > MillSettings::today()) {
                throw new MillException('day_ahead', [], 'day');
            }

            $kind = (string) $data['kind'];
            $in = MillGoods::need($b, $data['item_id'], MillGood::PADDY, 'item_id');
            $qty = (int) $data['qty'];
            $outs = self::outs($b, $kind, $data);
            $sum = array_sum(array_column($outs, 'qty'));

            if ($sum > $qty) {
                throw new MillException('more_out', ['in' => Kilos::kg($qty), 'out' => Kilos::kg($sum)], 'out_qty');
            }

            $store = self::store($b, $data['store_id'] ?? null);
            $run = self::planned($b, $data['run_id'] ?? null, $kind) ?? new MillRun;
            $fields = self::fields($data);

            if (! $run->exists) {
                $run->forceFill(['business_id' => $b->getKey(), 'operation_id' => self::operation($b, $kind, $data, $in->label(), $userId)->getKey(), 'created_by' => $userId]);
            }

            $run->forceFill(['form_key' => $data['form_key'], 'kind' => $kind, 'item_id' => $in->item_id, 'day' => $data['day'], 'qty' => Num::format($qty, Num::QTY)] + $fields)->save();
            $voucher = self::voucher($b, $run, $in, $outs, $store, $userId);
            $run->forceFill(['voucher_id' => $voucher->getKey(), 'state' => MillRun::DONE])->save();
            $operation = Operation::query()->withoutGlobalScope('business')->findOrFail($run->operation_id);
            Operations::transition($operation, 'completed', (string) $data['day']);
            Audit::record('agri.rice_mill.mill.done', $run->setRelation('operation', $operation), summary: (string) __('mill_runs.audit.'.$kind, ['code' => $operation->code, 'in' => Kilos::plain($qty), 'out' => Kilos::plain($sum)], 'bn'), business: $b);

            return $run->setRelation('voucher', $voucher)->setRelation('item', $in->item);
        });
    }

    /** Only a note: this paddy, about so much, on that day. @param array<string, mixed> $data @throws MillException good */
    public static function plan(Business $b, array $data, ?string $userId): MillRun
    {
        return DB::transaction(function () use ($b, $data, $userId) {
            self::numbers($b);
            $again = self::query($b)->where('form_key', $data['form_key'])->first();

            if ($again !== null) {
                return $again;
            }

            $in = MillGoods::need($b, $data['item_id'], MillGood::PADDY, 'item_id');
            $run = new MillRun;
            $run->forceFill(['business_id' => $b->getKey(), 'operation_id' => self::operation($b, (string) $data['kind'], $data, $in->label(), $userId)->getKey(), 'kind' => $data['kind'], 'state' => MillRun::PLANNED, 'day' => $data['day'], 'item_id' => $in->item_id,
                'qty' => Num::format((int) $data['qty'], Num::QTY), 'note' => $data['note'] ?? null, 'form_key' => $data['form_key'], 'created_by' => $userId])->save();

            return $run;
        });
    }

    /** Planned, and it will not be done. @throws MillException planned */
    public static function drop(MillRun $given, ?string $userId): void
    {
        DB::transaction(function () use ($given, $userId) {
            $run = self::lock($given);
            $run->isPlanned() || throw new MillException('planned');
            $run->forceFill(['state' => MillRun::DROPPED, 'undone_at' => now(), 'undone_by' => $userId])->save();
            self::cancel($run, (string) __('mill_runs.dropped', [], 'bn'));
            $given->setRawAttributes($run->getAttributes(), true);
        });
    }

    /** Written wrongly: the paddy goes back into the store and what came out of it goes out again. @throws MillException undone; and those of Stock and Vouchers */
    public static function undo(MillRun $given, string $reason, ?string $userId): void
    {
        DB::transaction(function () use ($given, $reason, $userId) {
            $run = self::lock($given);
            $run->isDone() || throw new MillException('undone', [], 'reason');
            // First the mark: then RunKeeper has nothing left to do.
            self::cross($run, $reason, $userId);
            $voucher = $run->voucher;
            $voucher !== null && $voucher->isPosted() && Vouchers::reverse($voucher, $reason, $userId);
            $given->setRawAttributes($run->getAttributes(), true);
            $given->unsetRelations();
        });
    }

    /** The voucher was reversed on the general page: its run follows. */
    public static function voucherGone(Voucher $voucher): void
    {
        $run = MillRun::query()->withoutGlobalScope('business')->where('voucher_id', $voucher->getKey())->where('state', MillRun::DONE)->first();
        $run && self::cross($run, (string) $voucher->reversal_reason, $voucher->reversed_by === null ? null : (string) $voucher->reversed_by);
    }

    public static function lock(MillRun $run): MillRun
    {
        return MillRun::query()->withoutGlobalScope('business')->with(['voucher', 'operation'])->whereKey($run->getKey())->lockForUpdate()->firstOrFail();
    }

    /** @return Builder<MillRun> */
    public static function query(Business $b): Builder
    {
        return MillRun::query()->withoutGlobalScope('business')->where('mill_runs.business_id', $b->getKey());
    }

    /** One of this mill, or 404. */
    public static function find(Business $b, string $id): MillRun
    {
        abort_unless(Str::isUuid($id), 404);

        return self::query($b)->with(['item.baseUnit', 'voucher', 'operation', 'creator'])->findOrFail($id);
    }

    /** The owner deletes the account: words of the closed mills go, the figures stay in the books. */
    public static function forget(string $userId): void
    {
        DB::table('mill_runs')->whereIn('business_id', DB::table('businesses')->where('owner_id', $userId)->select('id'))->update(['note' => null, 'undo_reason' => null, 'updated_at' => now()]);
    }

    /** By-product => price of a kilo of the last run that had one, to stand in the form. @return array<string, string> item id => taka */
    public static function lastPrices(Business $b): array
    {
        return DB::table('voucher_lines as l')->join('mill_runs as r', 'r.voucher_id', '=', 'l.voucher_id')->where('r.business_id', $b->getKey())->where('r.state', MillRun::DONE)->whereNotNull(DB::raw("l.meta->>'kilo_paisa'"))
            ->orderBy('r.day')->orderBy('r.created_at')->selectRaw("l.item_id, l.meta->>'kilo_paisa' as paisa")->get()->mapWithKeys(fn ($r) => [(string) $r->item_id => \App\Modules\Ledger\Support\Money::toTaka((int) $r->paisa)])->all();
    }

    // ------------------------------------------------------------------ steps

    /** One at a time for a mill: two forms sent at once, and the same form twice. */
    private static function numbers(Business $b): void
    {
        DB::select('select pg_advisory_xact_lock(hashtext(?))', ['mill_runs:'.$b->getKey()]);
    }

    /**
     * What came out: the first is the dried paddy or the rice and has no price
     * of its own.
     *
     * @param  array<string, mixed>  $data
     * @return list<array{good: MillGood, qty: int, price: ?int}>
     */
    private static function outs(Business $b, string $kind, array $data): array
    {
        $first = MillGoods::need($b, $data['out_item_id'], $kind === MillRun::DRY ? MillGood::PADDY : ['rice'], 'out_item_id');
        $outs = [['good' => $first, 'qty' => (int) $data['out_qty'], 'price' => null]];
        $seen = [(string) $first->item_id];

        foreach ($kind === MillRun::DRY ? [] : (array) ($data['beside'] ?? []) as $i => $r) {
            if ((int) ($r['qty'] ?? 0) <= 0) {
                continue;
            }

            $good = MillGoods::need($b, $r['item_id'], MillGood::BESIDE, 'beside.'.$i.'.qty');
            in_array((string) $good->item_id, $seen, true) && throw new MillException('twice', ['name' => $good->label()], 'beside.'.$i.'.qty');
            $seen[] = (string) $good->item_id;
            $outs[] = ['good' => $good, 'qty' => (int) $r['qty'], 'price' => (int) ($r['price_paisa'] ?? 0)];
        }

        return $outs;
    }

    /** @param list<array{good: MillGood, qty: int, price: ?int}> $outs */
    private static function voucher(Business $b, MillRun $run, MillGood $in, array $outs, StockLocation $store, ?string $userId): Voucher
    {
        StockAccounts::ensureBooks($b);
        $at = (string) $store->getKey();
        $qty = Num::parse((string) $run->qty, Num::QTY);
        StockService::lockBalances($b, array_map(fn (string $id) => [$id, $at], array_values(array_unique([(string) $in->item_id, ...array_map(fn (array $o) => (string) $o['good']->item_id, $outs)]))));
        [$cost] = OutCosts::preview($b, [['item_id' => (string) $in->item_id, 'qty_base' => $qty]]);
        $worth = array_map(fn (array $o) => $o['price'] === null ? 0 : Num::mulDiv($o['price'], $o['qty'], 1000), $outs);
        $rest = $cost - array_sum($worth);

        if ($rest < 0) {
            throw new MillException('beside', [], 'beside');
        }

        $worth[0] = $rest;
        $line = fn (MillGood $good, int $milli, int $paisa, array $meta) => [
            'line_kind' => VoucherLine::ITEM, 'item_id' => (string) $good->item_id, 'stock_location_id' => $at, 'description' => mb_substr($good->item->name, 0, 200), 'qty' => Num::format($milli, Num::QTY), 'unit_id' => (string) $good->item->base_unit_id, 'factor' => '1',
            'qty_base' => Num::format($milli, Num::QTY), 'amount_paisa' => $paisa, 'rate_paisa' => OutCosts::rate($paisa, $milli), 'meta' => $meta + ['mill_kind' => $good->kind],
        ];

        return Vouchers::create($b, 'mill_run', [
            'voucher_date' => $run->day->toDateString(), 'operation_id' => $run->operation_id, 'notes' => $run->note === null ? null : mb_substr((string) $run->note, 0, 200), 'meta' => ['mill_run_id' => (string) $run->getKey(), 'mill_run_kind' => $run->kind],
        ], [
            $line($in, $qty, $cost, ['side' => MillRunType::OUT]),
            ...array_map(fn (array $o, int $i) => $line($o['good'], $o['qty'], $worth[$i], ['side' => MillRunType::IN] + ($o['price'] === null ? [] : ['kilo_paisa' => $o['price']])), $outs, array_keys($outs)),
        ], $userId);
    }

    /** @param array<string, mixed> $data */
    private static function operation(Business $b, string $kind, array $data, string $name, ?string $userId): Operation
    {
        return Operations::create($b, Operation::MILL_RUN, ['title' => mb_substr(__('mill_runs.kinds.'.$kind, [], 'bn').': '.$name, 0, 100), 'planned_start_on' => $data['day']], $userId);
    }

    /** @throws MillException planned */
    private static function planned(Business $b, mixed $id, string $kind): ?MillRun
    {
        if (blank($id)) {
            return null;
        }

        $run = Str::isUuid($id) ? self::query($b)->whereKey($id)->lockForUpdate()->first() : null;

        return $run !== null && $run->isPlanned() && $run->kind === $kind ? $run : throw new MillException('planned');
    }

    /** @param array<string, mixed> $data @return array<string, mixed> */
    private static function fields(array $data): array
    {
        return ['days' => $data['days'] ?? null, 'moisture_from' => $data['moisture_from'] ?? null, 'moisture_to' => $data['moisture_to'] ?? null, 'way' => ($data['way'] ?? null) ?: null, 'note' => ($data['note'] ?? null) ?: null];
    }

    private static function store(Business $b, mixed $id): StockLocation
    {
        if (blank($id)) {
            return Stores::ensureDefault($b);
        }

        return (Str::isUuid($id) ? StockLocation::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->active()->find($id) : null) ?? throw new MillException('store', [], 'store_id');
    }

    private static function cross(MillRun $run, string $reason, ?string $userId): void
    {
        $run->forceFill(['state' => MillRun::UNDONE, 'undo_reason' => mb_substr($reason, 0, 300), 'undone_at' => now(), 'undone_by' => $userId])->save();
        self::cancel($run, $reason);
        Audit::record('agri.rice_mill.mill.undone', $run, summary: (string) __('mill_runs.audit.undone', ['code' => $run->operation->code, 'reason' => $reason], 'bn'), business: (string) $run->business_id);
    }

    private static function cancel(MillRun $run, string $reason): void
    {
        $run->operation !== null && $run->operation->status !== 'cancelled' && Operations::transition($run->operation, 'cancelled', reason: mb_substr($reason, 0, 200), system: true);
    }
}
