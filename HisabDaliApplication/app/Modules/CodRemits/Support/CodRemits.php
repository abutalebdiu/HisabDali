<?php

namespace App\Modules\CodRemits\Support;

use App\Models\Business;
use App\Models\Voucher;
use App\Modules\Agents\Support\AgentMoney;
use App\Modules\Cod\Support\CodRecords;
use App\Modules\CodRemits\Models\CodRemit;
use App\Modules\CodRemits\Models\CodRemitLine;
use App\Modules\IncomeExpense\Support\CategoryVouchers;
use App\Modules\Ledger\Support\Money;
use App\Modules\OrderReturns\Models\OrderReturn;
use App\Modules\Sales\Support\SalesService;
use App\Modules\SellerOrders\Models\SellerOrder;
use App\Modules\SellerOrders\Support\SellerOrders;
use App\Modules\Vouchers\Support\Vouchers;
use App\Support\Audit\Audit;
use Closure;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * M18.07 What a carrier hands over, checked against what they should: the
 * only place that writes cod_remits.
 *
 *  - A draft holds the orders this carrier still has money for, ticked or
 *    out of the courier's own file, with what came for each and the charge.
 *    Nothing is in the books yet.
 *  - confirm() does it in one step: an order that is paid in full is paid
 *    through SellerOrders::paid(); of one that is short the part that came
 *    is collected and the rest stays with the carrier, with the reason; the
 *    charge becomes an expense and money over what was expected an income,
 *    each under a heading the person chooses. The sum must agree with what
 *    really came into the account.
 *  - takeBack() undoes all of it, as long as nothing was built on it since.
 *
 * The orders' rows are locked first, in one order, then the remit. Added by
 * hand (batch 16).
 */
final class CodRemits
{
    /**
     * @param  array{carrier_kind: string, holder_name: ?string, remitted_on: string, account_id: string, reference: ?string}  $data
     * @param  list<string>  $orderIds  the ticked orders; what came is filled in as expected
     *
     * @throws CodRemitException
     */
    public static function create(Business $business, array $data, array $orderIds, ?string $userId): CodRemit
    {
        return DB::transaction(function () use ($business, $data, $orderIds, $userId) {
            $orders = CarriedMoney::orders($business, $data['carrier_kind'], $data['holder_name'])->whereIn('order_id', $orderIds)->values();

            return self::make($business, $data, $orders->mapWithKeys(fn ($o) => [$o->order_id => ['expected' => $o->left, 'handed' => $o->left, 'charge' => 0]])->all(), $userId);
        });
    }

    /** Out of the courier's own sheet: rows that fit no order are kept with the reason. @param array<int, list<string>> $rows (SheetReader::raw) */
    public static function fromFile(Business $business, array $data, array $rows, ?string $userId): CodRemit
    {
        return DB::transaction(function () use ($business, $data, $rows, $userId) {
            $orders = CarriedMoney::orders($business, $data['carrier_kind'], $data['holder_name'])->keyBy('order_id');
            $read = RemitReader::read($business, $rows, $orders->values());
            $lines = [];

            foreach ($read['lines'] as $id => $line) {
                $lines[$id] = $line + ['expected' => $orders[$id]->left];
            }

            if ($lines === []) {
                throw new CodRemitException('no_match', field: 'file');
            }

            return self::make($business, $data + ['left_out' => $read['left'], 'other_charge_paisa' => $read['other_charge']], $lines, $userId);
        });
    }

    /**
     * What the person typed on the draft: its own fields, the lines, orders added and taken off.
     *
     * @param  array<string, mixed>  $fields  remitted_on, reference, account_id, charge_category_id, extra_category_id, other_charge_paisa, came_paisa, note
     * @param  array<string, array{handed_paisa: int, charge_paisa: int, reason: ?string, note: ?string}>  $lines  line id => what came
     * @param  list<string>  $add  order ids
     * @param  list<string>  $drop  line ids
     */
    public static function update(Business $business, CodRemit $remit, array $fields, array $lines, array $add, array $drop, ?string $userId): CodRemit
    {
        return self::draft($business, $remit, function (CodRemit $row) use ($business, $fields, $lines, $add, $drop) {
            $row->forceFill(array_intersect_key($fields, array_flip(['remitted_on', 'reference', 'account_id', 'charge_category_id', 'extra_category_id', 'other_charge_paisa', 'came_paisa', 'note'])))->save();
            $orders = CarriedMoney::orders($business, $row->carrier_kind, $row->holder_name)->keyBy('order_id');

            foreach ($row->lines as $line) {
                if (in_array((string) $line->getKey(), $drop, true)) {
                    $line->delete();

                    continue;
                }

                $typed = $lines[(string) $line->getKey()] ?? [];
                // What is expected follows the order: goods may have come back, or a part came in, since the draft was made.
                $line->forceFill(array_intersect_key($typed, array_flip(['handed_paisa', 'charge_paisa', 'reason', 'note'])) + ['expected_paisa' => $orders[(string) $line->seller_order_id]->left ?? 0]);
                $line->forceFill(['reason' => $line->shortPaisa() > 0 ? $line->reason : null])->save();
            }

            $have = $row->lines()->pluck('seller_order_id')->map(strval(...))->all();
            self::addLines($row, $orders->only($add)->except($have)->map(fn ($o) => ['expected' => $o->left, 'handed' => $o->left, 'charge' => 0])->all());
        });
    }

    /** A draft that is not needed. */
    public static function delete(Business $business, CodRemit $remit): void
    {
        self::draft($business, $remit, function (CodRemit $row) {
            self::audit($row, 'deleted');
            $row->delete();
        }, refresh: false);
    }

    /**
     * Everything that stops the confirming, in words, so that the page can show it before the button is pressed.
     *
     * @return list<array{reason: string, values: array<string, mixed>, line: ?string}>
     */
    public static function problems(Business $business, CodRemit $remit): array
    {
        $out = [];
        $say = function (string $reason, array $values = [], ?string $line = null) use (&$out) {
            $out[] = compact('reason', 'values', 'line');
        };
        $sums = $remit->sums();
        $orders = CarriedMoney::orders($business, $remit->carrier_kind, $remit->holder_name)->keyBy('order_id');

        if ($remit->lines->isEmpty()) {
            $say('no_lines');
        }

        foreach ($remit->lines as $line) {
            $number = ['number' => (string) $line->order?->number];
            $now = $orders[(string) $line->seller_order_id]->left ?? null;

            match (true) {
                $now === null => $say('gone', $number, (string) $line->id),
                $now !== $line->expected_paisa => $say('changed', $number, (string) $line->id),
                $line->shortPaisa() > 0 && $line->reason === null => $say('why_short', $number, (string) $line->id),
                $line->extraPaisa() > 0 && blank($line->note) => $say('why_more', $number, (string) $line->id),
                default => null,
            };
        }

        if ($sums['handed'] === 0 && $sums['charge'] === 0 && $remit->lines->isNotEmpty()) {
            $say('nothing');
        }

        if ($sums['net'] < 0) {
            $say('charge_more');
        } elseif ($sums['net'] !== $remit->came_paisa) {
            $say('sum', ['net' => Money::show($sums['net']), 'came' => Money::show($remit->came_paisa)]);
        }

        if ($sums['charge'] > 0 && $remit->charge_category_id === null) {
            $say('charge_heading');
        }

        if ($sums['extra'] > 0 && $remit->extra_category_id === null) {
            $say('extra_heading');
        }

        return $out;
    }

    /** All of it into the books, in one step. @throws CodRemitException */
    public static function confirm(Business $business, CodRemit $remit, ?string $userId): CodRemit
    {
        return self::draft($business, $remit, function (CodRemit $row, Collection $orders) use ($business, $userId) {
            if (($problems = self::problems($business, $row)) !== []) {
                throw new CodRemitException($problems[0]['reason'], $problems[0]['values']);
            }

            $day = $row->remitted_on->toDateString();
            $account = (string) $row->account_id;

            foreach ($row->lines as $line) {
                $paisa = min($line->handed_paisa, $line->expected_paisa);

                if ($paisa < 1) {
                    continue;
                }

                $order = $orders[(string) $line->seller_order_id];
                $line->forceFill(['voucher_id' => $paisa === $line->expected_paisa
                    ? SellerOrders::paid($business, $order, $account, $userId, $day)->payment_voucher_id
                    : self::collect($business, $order, $paisa, $line->expected_paisa, $account, $day, $userId)->getKey()])->save();
            }

            $sums = $row->sums();
            $text = (string) __('cod_remit.books.note', ['number' => $row->number, 'who' => $row->holder_name ?: __('cod_remit.kinds.'.$row->carrier_kind, [], 'bn')], 'bn');
            $write = fn (string $type, ?string $category, int $paisa) => $paisa < 1 ? null : CategoryVouchers::record($business, $type, [
                'voucher_date' => $day, 'receipt_no' => $row->reference, 'notes' => $text,
                'lines' => [['account_id' => (string) $category, 'amount_paisa' => $paisa, 'description' => $text]], 'payments' => [['account_id' => $account, 'amount_paisa' => $paisa]],
            ], $userId)->getKey();
            $row->forceFill([
                'extra_voucher_id' => $write('income', $row->extra_category_id, $sums['extra']), 'charge_voucher_id' => $write('expense', $row->charge_category_id, $sums['charge']),
                'state' => CodRemit::CONFIRMED, 'confirmed_at' => now(), 'confirmed_by' => $userId,
            ])->save();
            self::audit($row, 'confirmed', ['handed_paisa' => $sums['handed'], 'charge_paisa' => $sums['charge'], 'short_paisa' => $sums['short']]);
        });
    }

    /** Why a confirmed remit cannot be undone any more (lang cod_remit.errors.*), or null when it can. @return array{reason: string, values: array<string, mixed>}|null */
    public static function whyNotBack(CodRemit $remit): ?array
    {
        if ($remit->state !== CodRemit::CONFIRMED) {
            return ['reason' => 'state', 'values' => ['number' => $remit->number, 'state' => $remit->stateLabel()]];
        }

        foreach ($remit->lines as $line) {
            $order = $line->order;

            if ($line->voucher_id === null || $order === null) {
                continue;
            }

            $values = ['number' => $order->number];
            $later = CodRemitLine::query()->withoutGlobalScope('business')->where('seller_order_id', $order->getKey())->whereKeyNot($line->getKey())->whereNotNull('voucher_id')
                ->whereHas('remit', fn ($q) => $q->where('state', CodRemit::CONFIRMED)->where('confirmed_at', '>=', $remit->confirmed_at))->with('remit')->get()
                // Within the same second the ids of the vouchers, made in order of time, say which came first.
                ->first(fn (CodRemitLine $l) => $l->remit->confirmed_at->gt($remit->confirmed_at) || strcmp((string) $l->voucher_id, (string) $line->voucher_id) > 0);

            if ($later !== null) {
                return ['reason' => 'later_remit', 'values' => $values + ['other' => $later->remit->number]];
            }

            // A part, and the rest was written on the order's own page since; or the order is paid by something else.
            if ($order->isPaid() && (string) $order->payment_voucher_id !== (string) $line->voucher_id) {
                return ['reason' => 'paid_since', 'values' => $values];
            }

            if (OrderReturn::query()->withoutGlobalScope('business')->where('seller_order_id', $order->getKey())->where('state', OrderReturn::DONE)->where('refund_paisa', '>', 0)->where('closed_at', '>=', $remit->confirmed_at)->exists()) {
                return ['reason' => 'returned_since', 'values' => $values];
            }
        }

        return null;
    }

    /** Written by mistake: the vouchers are reversed and the carrier has the money again. A closed month says no in its own words. */
    public static function takeBack(Business $business, CodRemit $remit, string $why, ?string $userId): CodRemit
    {
        return self::locked($business, $remit, function (CodRemit $row, Collection $orders) use ($business, $why, $userId) {
            if (($no = self::whyNotBack($row)) !== null) {
                throw new CodRemitException($no['reason'], $no['values']);
            }

            $reason = (string) __('cod_remit.books.back', ['number' => $row->number, 'why' => $why], 'bn');

            foreach ([$row->chargeVoucher, $row->extraVoucher] as $voucher) {
                $voucher === null || $voucher->isReversed() || Vouchers::reverse($voucher, $reason, $userId);
            }

            foreach ($row->lines->whereNotNull('voucher_id') as $line) {
                $order = $orders[(string) $line->seller_order_id];

                if ($order->isPaid()) {
                    SellerOrders::unpaid($business, $order, $reason, $userId);

                    continue;
                }

                $line->voucher->isReversed() || SalesService::reverseCollection($line->voucher, $reason, $userId);
                CodRecords::takenBack($order, (int) $line->voucher->total_paisa, $userId);
            }

            $row->forceFill(['state' => CodRemit::TAKEN_BACK, 'taken_back_at' => now(), 'taken_back_by' => $userId, 'taken_back_why' => $why])->save();
            // An agent's fees that were taken off it are due again (M19.07, batch 17).
            AgentMoney::remitTakenBack($row, $why);
            self::audit($row, 'taken_back', ['reason' => $why]);
        });
    }

    // -------------------------------------------------------------- inside

    /** @param array<string, array{expected: int, handed: int, charge: int}> $lines order id => figures */
    private static function make(Business $business, array $data, array $lines, ?string $userId): CodRemit
    {
        if ($lines === []) {
            throw new CodRemitException('no_lines', field: 'orders');
        }

        $remit = new CodRemit;
        $remit->forceFill([
            'business_id' => $business->getKey(), 'number' => self::nextNumber(), 'carrier_kind' => $data['carrier_kind'], 'holder_name' => filled($data['holder_name'] ?? null) ? $data['holder_name'] : null,
            'remitted_on' => $data['remitted_on'], 'reference' => ($data['reference'] ?? null) ?: null, 'account_id' => $data['account_id'], 'left_out' => ($data['left_out'] ?? []) ?: null,
            'other_charge_paisa' => (int) ($data['other_charge_paisa'] ?? 0), 'created_by' => $userId,
            // The first guess; the person writes what really came.
            'came_paisa' => max(0, array_sum(array_column($lines, 'handed')) - array_sum(array_column($lines, 'charge')) - (int) ($data['other_charge_paisa'] ?? 0)),
        ])->save();
        self::addLines($remit, $lines);
        self::audit($remit, 'made');

        return $remit->refresh();
    }

    /** @param array<string, array{expected: int, handed: int, charge: int}> $lines */
    private static function addLines(CodRemit $remit, array $lines): void
    {
        $max = (int) CodRemitSettings::get('max_lines');

        if ($remit->lines()->count() + count($lines) > $max) {
            throw new CodRemitException('too_many', ['max' => \App\Support\Display::number($max)], 'orders');
        }

        foreach ($lines as $id => $line) {
            (new CodRemitLine)->forceFill([
                'business_id' => $remit->business_id, 'cod_remit_id' => $remit->getKey(), 'seller_order_id' => $id, 'expected_paisa' => $line['expected'], 'handed_paisa' => $line['handed'], 'charge_paisa' => $line['charge'],
            ])->save();
        }
    }

    /** A part of an order's money: a collection against its sale first, what is over it is the delivery charge (as in SellerOrders::paid). */
    private static function collect(Business $business, SellerOrder $order, int $paisa, int $left, string $accountId, string $day, ?string $userId): Voucher
    {
        $sale = $order->sale;
        $voucher = SalesService::createCollection($business, [
            'party_id' => (string) $sale->party_id,
            'voucher_date' => $day,
            'payments' => [['account_id' => $accountId, 'amount' => Money::toTaka($paisa)]],
            'allocations' => [(string) $sale->getKey() => Money::toTaka(max(0, min($paisa, $left - (int) $order->delivery_paisa)))],
            'notes' => __('cod_remit.books.part', ['number' => $order->number], 'bn'),
        ], $userId);
        CodRecords::part($order, $paisa, $accountId, $userId);

        return $voucher;
    }

    private static function draft(Business $business, CodRemit $remit, Closure $do, bool $refresh = true): CodRemit
    {
        return self::locked($business, $remit, function (CodRemit $row, Collection $orders) use ($do) {
            if (! $row->isDraft()) {
                throw new CodRemitException('state', ['number' => $row->number, 'state' => $row->stateLabel()]);
            }

            $do($row, $orders);
        }, $refresh);
    }

    /** The orders of its lines are locked first, in the order of their ids, then the remit; the lines are read again under it. */
    private static function locked(Business $business, CodRemit $remit, Closure $do, bool $refresh = true): CodRemit
    {
        return DB::transaction(function () use ($business, $remit, $do, $refresh) {
            $ids = fn () => CodRemitLine::query()->withoutGlobalScope('business')->where('cod_remit_id', $remit->getKey())->pluck('seller_order_id')->map(strval(...))->sort()->values()->all();
            $before = $ids();
            $orders = SellerOrder::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->whereKey($before)->orderBy('id')->lockForUpdate()->get()->keyBy(fn (SellerOrder $o) => (string) $o->getKey());
            $row = CodRemit::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->whereKey($remit->getKey())->lockForUpdate()->firstOrFail();

            if ($ids() !== $before) {
                throw new CodRemitException('busy');
            }

            $row->load(['lines.order', 'lines.voucher']);
            $do($row, $orders);

            return $refresh ? $row->refresh() : $row;
        });
    }

    /** @param array<string, mixed> $meta */
    private static function audit(CodRemit $remit, string $action, array $meta = []): void
    {
        Audit::record('commerce.seller.remit.'.$action, $remit, summary: __('cod_remit.audit.'.$action, ['number' => $remit->number], 'bn'), meta: $meta, business: (string) $remit->business_id);
    }

    /** CR-26-000001. */
    private static function nextNumber(): string
    {
        $stem = CodRemitSettings::get('number_prefix').'-'.Carbon::now('Asia/Dhaka')->format('y').'-';
        DB::select("SELECT pg_advisory_xact_lock(hashtext('cod_remits.number'))");
        $last = DB::table('cod_remits')->where('number', 'like', $stem.'%')->orderByRaw('length(number) DESC, number DESC')->value('number');

        return $stem.str_pad((string) ((int) mb_substr((string) $last, mb_strlen($stem)) + 1), (int) CodRemitSettings::get('number_pad'), '0', STR_PAD_LEFT);
    }
}
