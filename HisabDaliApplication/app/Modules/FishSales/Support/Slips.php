<?php

namespace App\Modules\FishSales\Support;

use App\Models\Business;
use App\Modules\FishSales\Models\FishSale;
use App\Modules\FishSales\Models\FishSaleRow;
use App\Modules\FishSales\Models\FishSaleSlip;
use App\Modules\FishSales\Models\FishSaleSlipRow;
use App\Modules\FishSales\Models\FishSaleTrade;
use App\Modules\Ledger\Support\Money;
use App\Modules\LivestockBooks\Models\LivestockTrade;
use App\Modules\LivestockBooks\Models\LivestockTradeLine;
use App\Modules\LivestockBooks\Support\LivestockBooksException;
use App\Modules\LivestockBooks\Support\Trades;
use App\Modules\Stock\Support\Num;
use App\Support\Audit\Audit;
use App\Support\Display;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * M85.04 The price of a harvest: the slip of the arotdar, or of a sale by
 * hand. The only writer of fish_sale_slips, _slip_rows and _trades.
 *
 *  - The money is in LivestockBooks\Support\Trades: one sale for each cycle,
 *    at the whole price. Commission, what else was taken off and what was
 *    paid are shared over the cycles by worth, exact to the paisa.
 *  - Several slips may come for one harvest. The last one closes it: kilos
 *    that are missing then are loss of weight, no cost.
 *  - One slip is one thing: taking back one of its sales, from whatever page,
 *    takes back all (follow()). A slip of an arot leaves the fish sent; a sale
 *    by hand goes as a whole.
 *
 * Added by hand (batch 47).
 */
final class Slips
{
    /** For which kinds a price is a must. */
    private const PRICED = [FishSale::AROT, FishSale::WHOLESALE, FishSale::RETAIL];

    /**
     * The slip of an arot. $data: form_key, sold_on, slip_no, rows [row id =>
     * kg, rate_paisa, rate_by (kg|maund|all), amount_paisa], total_paisa (for
     * all rows, shared by kilos), commission_paisa or commission_pct, kept
     * [ice|labour|toll|carriage|other => paisa], kept_note, pay (now|part|due),
     * paid_paisa, payment_account_id, last, more_ok, note.
     *
     * @param  array<string, mixed>  $data
     *
     * @throws FishSaleException
     * @throws LivestockBooksException
     */
    public static function write(FishSale $sale, array $data, ?string $userId): FishSaleSlip
    {
        return DB::transaction(function () use ($sale, $data, $userId) {
            $row = FishSales::hold($sale);
            $again = FishSaleSlip::query()->withoutGlobalScope('business')->where('business_id', $row->business_id)->where('form_key', $data['form_key'])->first();

            if ($again !== null) {
                return $again;
            }

            $row->isArot() || throw new FishSaleException('no_arot');
            $row->isUndone() && throw new FishSaleException('undone');
            $row->state === FishSale::SENT || throw new FishSaleException('closed');

            if ($data['sold_on'] < $row->done_on->toDateString()) {
                throw new FishSaleException('before_sent', ['day' => Display::date($row->done_on)], 'sold_on');
            }

            self::kilosFit($row, (array) $data['rows'], ! empty($data['more_ok']));
            $slip = self::put(Business::query()->findOrFail($row->business_id), $row, (array) $data['rows'], $data, $userId);
            $slip->last && $row->forceFill(['state' => FishSale::SOLD])->save();
            Audit::record('agri.fishery.slip.created', $slip, summary: (string) __('fish_sales.audit.slip', ['n' => $row->serial, 'total' => Money::show($slip->total_paisa)], 'bn'), meta: ['total_paisa' => $slip->total_paisa, 'day' => $data['sold_on'], 'last' => $slip->last], business: (string) $row->business_id);
            $sale->refresh();

            return $slip;
        });
    }

    /** The price of a sale by hand, of fish eaten at home (may be empty) or given away (none). For FishSales::write(). @param array<string, array<string, mixed>> $rows by row id @param array<string, mixed> $data */
    public static function direct(Business $business, FishSale $sale, array $rows, array $data, ?string $userId): FishSaleSlip
    {
        $given = $sale->kind === FishSale::GIVEN;
        $only = array_intersect_key($data, array_flip(['form_key', 'pay', 'paid_paisa', 'payment_account_id', 'total_paisa']));

        return self::put($business, $sale, $given ? array_map(fn (array $r) => ['kg' => $r['kg']], $rows) : $rows, ['sold_on' => $data['done_on'], 'last' => true] + ($given ? ['total_paisa' => 0] : []) + $only, $userId);
    }

    /** @throws FishSaleException undone, direct */
    public static function undo(FishSaleSlip $slip, string $reason, ?string $userId): void
    {
        DB::transaction(function () use ($slip, $reason, $userId) {
            $sale = FishSales::hold($slip->sale);
            $row = FishSaleSlip::query()->withoutGlobalScope('business')->whereKey($slip->getKey())->lockForUpdate()->firstOrFail();
            $row->isUndone() && throw new FishSaleException('undone', [], 'reason');
            $sale->isArot() || throw new FishSaleException('direct', [], 'reason');
            self::release($row, $reason, $userId);
            $sale->forceFill(['state' => FishSale::SENT])->save();
            $slip->refresh();
        });
    }

    /** Undone first, then its sales one by one: follow() finds nothing left to do. Inside a transaction. */
    public static function release(FishSaleSlip $slip, string $reason, ?string $userId): void
    {
        if ($slip->isUndone()) {
            return;
        }

        $slip->forceFill(['undone_at' => now(), 'undone_by' => $userId, 'undo_reason' => mb_substr($reason, 0, 300)])->save();

        foreach ($slip->trades()->with('trade')->get() as $one) {
            $one->trade->refresh()->isUndone() || Trades::undo($one->trade, $reason, $userId);
        }

        Audit::record('agri.fishery.slip.undone', $slip, summary: (string) __('fish_sales.audit.slip_undone', ['n' => $slip->sale->serial], 'bn'), meta: ['total_paisa' => $slip->total_paisa, 'reason' => $reason], business: (string) $slip->business_id);
    }

    /** One sale of a slip was taken back from another page: the rest of it follows. */
    public static function follow(LivestockTrade $trade, string $reason, ?string $userId): void
    {
        $slip = FishSaleTrade::query()->withoutGlobalScope('business')->where('livestock_trade_id', $trade->getKey())->first()?->slip;

        if ($slip === null || $slip->isUndone()) {
            return;
        }

        $sale = $slip->sale;

        if ($sale->isArot()) {
            self::release($slip, $reason, $userId);
            $sale->isUndone() || $sale->forceFill(['state' => FishSale::SENT])->save();
        } else {
            FishSales::release($sale, $reason, $userId);
        }
    }

    /** Kilos still without a price, by row. @param Collection<int, FishSaleRow> $rows @return array<string, float> */
    public static function left(FishSale $sale, ?Collection $rows = null): array
    {
        $rows ??= $sale->rows;
        $sold = FishSaleSlipRow::query()->withoutGlobalScope('business')->whereIn('fish_sale_row_id', $rows->pluck('id'))->whereIn('fish_sale_slip_id', FishSaleSlip::query()->withoutGlobalScope('business')->standing()->where('fish_sale_id', $sale->getKey())->select('id'))
            ->groupBy('fish_sale_row_id')->selectRaw('fish_sale_row_id, sum(kg) as kg')->pluck('kg', 'fish_sale_row_id');

        return $rows->mapWithKeys(fn (FishSaleRow $r) => [(string) $r->getKey() => round($r->kg - (float) ($sold[(string) $r->getKey()] ?? 0), 3)])->all();
    }

    // ------------------------------------------------------------------ steps

    /** More kilos on the slips than were sent need a tick. @param array<string, array<string, mixed>> $rows @throws FishSaleException kg_more */
    private static function kilosFit(FishSale $sale, array $rows, bool $moreOk): void
    {
        $left = self::left($sale);

        if (array_diff_key($rows, $left) !== []) {
            throw new FishSaleException('rows', [], 'rows');
        }

        $over = round(array_sum(array_map(fn (array $r) => (float) ($r['kg'] ?? 0), $rows)) - array_sum($left), 3);

        if ($over > 0 && ! $moreOk) {
            throw new FishSaleException('kg_more', ['kg' => Display::quantity($over)], 'more_ok');
        }
    }

    /** @param array<string, array<string, mixed>> $rows by row id @param array<string, mixed> $data @throws FishSaleException */
    private static function put(Business $business, FishSale $sale, array $rows, array $data, ?string $userId): FishSaleSlip
    {
        $priced = in_array($sale->kind, self::PRICED, true);
        $amounts = self::amounts($rows, $data, $priced);
        $total = array_sum($amounts);
        $commission = isset($data['commission_paisa']) ? (int) $data['commission_paisa'] : (filled($data['commission_pct'] ?? null) ? Num::mulDiv($total, Money::toPaisa((string) $data['commission_pct']), 10000) : 0);
        $kept = array_filter(array_map('intval', array_intersect_key((array) ($data['kept'] ?? []), array_flip(LivestockTrade::KEPT))), fn (int $p) => $p > 0);
        $net = $total - $commission - array_sum($kept);

        if ($net < 0) {
            throw new FishSaleException('kept', ['total' => Money::show($total)], 'commission');
        }

        $paid = ! $priced ? 0 : match ($sale->kind === FishSale::RETAIL ? 'now' : ($data['pay'] ?? 'now')) {
            'due' => 0, 'part' => (int) ($data['paid_paisa'] ?? 0), default => $net
        };

        if ($paid > $net) {
            throw new FishSaleException('paid', ['total' => Money::show($net)], 'paid');
        }
        if ($priced && $paid < $net && $sale->party_id === null) {
            throw new FishSaleException('party', [], 'party_id');
        }
        if ($paid > 0 && blank($data['payment_account_id'] ?? null)) {
            throw new FishSaleException('account', [], 'payment_account_id');
        }

        $slip = new FishSaleSlip;
        $slip->forceFill([
            'business_id' => $business->getKey(), 'fish_sale_id' => $sale->getKey(), 'form_key' => $data['form_key'], 'slip_no' => ($data['slip_no'] ?? null) ?: null, 'sold_on' => $data['sold_on'], 'total_paisa' => $total,
            'commission_pct' => isset($data['commission_paisa']) ? null : (($data['commission_pct'] ?? null) ?: null), 'commission_paisa' => $commission, 'kept' => (object) $kept, 'kept_paisa' => array_sum($kept), 'kept_note' => ($data['kept_note'] ?? null) ?: null,
            'paid_paisa' => $paid, 'last' => (bool) ($data['last'] ?? true), 'note' => ($data['note'] ?? null) ?: null, 'created_by' => $userId,
        ])->save();

        foreach ($amounts as $id => $paisa) {
            (new FishSaleSlipRow)->forceFill([
                'business_id' => $business->getKey(), 'fish_sale_slip_id' => $slip->getKey(), 'fish_sale_row_id' => $id, 'kg' => $rows[$id]['kg'], 'rate_paisa' => ((int) ($rows[$id]['rate_paisa'] ?? 0)) ?: null,
                'rate_by' => ((int) ($rows[$id]['rate_paisa'] ?? 0)) > 0 ? ($rows[$id]['rate_by'] ?? 'kg') : 'all', 'amount_paisa' => $paisa,
            ])->save();
        }

        self::books($business, $sale, $slip, $rows, $amounts, ['commission' => $commission] + $kept + ['paid' => $paid], $data['payment_account_id'] ?? null, $userId);

        return $slip;
    }

    /**
     * What each row brought: its rate, its sum, or its part of one sum for all by kilos. Rows that are not on this slip fall out.
     *
     * @param  array<string, array<string, mixed>>  $rows
     * @param  array<string, mixed>  $data
     * @return array<string, int>
     *
     * @throws FishSaleException nothing, amount, both
     */
    private static function amounts(array $rows, array $data, bool $priced): array
    {
        $rows = array_filter($rows, fn (array $r) => (float) ($r['kg'] ?? 0) > 0);
        $rows === [] && throw new FishSaleException('nothing', [], 'rows');
        $out = array_map(self::amount(...), $rows);
        $all = ((int) ($data['total_paisa'] ?? 0)) ?: null;
        $sum = array_sum($out);

        if ($all !== null && $sum === 0) {
            return Parts::split($all, array_map(fn (array $r) => Num::parse((string) $r['kg'], Num::QTY), $rows));
        }
        // A few poisha of rounding are no mistake; a taka is.
        if ($all !== null && abs($all - $sum) >= 100) {
            throw new FishSaleException('both', ['sum' => Money::show($sum)], 'total');
        }

        foreach ($out as $id => $paisa) {
            if ($priced && $paisa <= 0) {
                throw new FishSaleException('amount', [], 'total');
            }
        }

        return $out;
    }

    /** Rate x kilos, for a kilo or a maund of 40 kilos, else the sum that was typed. @param array<string, mixed> $row */
    public static function amount(array $row): int
    {
        $rate = (int) ($row['rate_paisa'] ?? 0);

        return $rate > 0 ? Num::mulDiv(Num::parse((string) $row['kg'], Num::QTY), $rate, 1000 * (($row['rate_by'] ?? 'kg') === 'maund' ? (int) FishSaleSettings::get('maund_kg') : 1)) : (int) ($row['amount_paisa'] ?? 0);
    }

    /** One sale in the books for each cycle. @param array<string, array<string, mixed>> $rows @param array<string, int> $amounts @param array<string, int> $sums commission, kept and paid of all @throws LivestockBooksException */
    private static function books(Business $business, FishSale $sale, FishSaleSlip $slip, array $rows, array $amounts, array $sums, ?string $account, ?string $userId): void
    {
        $mine = $sale->rows()->with(['batch.operation', 'batch.unit.asset'])->whereIn('id', array_keys($amounts))->get()->groupBy(fn (FishSaleRow $r) => (string) $r->livestock_batch_id);
        $worth = $mine->map(fn (Collection $of) => $of->sum(fn (FishSaleRow $r) => $amounts[(string) $r->getKey()]))->all();
        $parts = Parts::out($sums, $worth);

        foreach ($mine as $batchId => $of) {
            $paid = $parts[$batchId]['paid'];
            $trade = Trades::write($business, $of->first()->batch, [
                'form_key' => (string) Str::uuid(), 'kind' => match ($sale->kind) {
                    FishSale::HOME => LivestockTrade::HOME, FishSale::GIVEN => LivestockTrade::GIVE, default => LivestockTrade::SALE
                },
                'what' => LivestockTradeLine::HEADS, 'done_on' => $slip->sold_on->toDateString(), 'gone' => true, 'wait_asked' => true, 'party_id' => $sale->party_id,
                'lines' => $of->map(fn (FishSaleRow $r) => ['kind_id' => $r->livestock_batch_kind_id, 'name' => FishWords::fish($r, 'bn'), 'qty' => (string) $rows[(string) $r->getKey()]['kg'], 'amount_paisa' => $amounts[(string) $r->getKey()]])->values()->all(),
                'pay' => $paid > 0 ? 'part' : 'due', 'paid_paisa' => $paid, 'payment_account_id' => $account, 'commission_paisa' => $parts[$batchId]['commission'],
                'kept_paisa' => array_diff_key($parts[$batchId], ['commission' => 1, 'paid' => 1]), 'note' => (string) __('fish_sales.voucher_note', ['n' => $sale->serial], 'bn'),
            ], $userId);
            (new FishSaleTrade)->forceFill(['business_id' => $business->getKey(), 'fish_sale_slip_id' => $slip->getKey(), 'livestock_batch_id' => $batchId, 'livestock_trade_id' => $trade->getKey()])->save();
        }
    }
}
