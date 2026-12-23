<?php

namespace App\Modules\LaundryClaims\Support;

use App\Models\Business;
use App\Models\Voucher;
use App\Models\VoucherLine;
use App\Modules\LaundryBills\Models\LaundryBillLine;
use App\Modules\LaundryBills\Support\Bills;
use App\Modules\LaundryClaims\Models\LaundryClaim;
use App\Modules\LaundryClaims\Models\LaundryClaimPayment;
use App\Modules\LaundryClaims\Support\Types\LaundryClaimType;
use App\Modules\LaundryOrders\Models\LaundryLine;
use App\Modules\LaundryOrders\Models\LaundryOrder;
use App\Modules\LaundryOrders\Models\LaundryPiece;
use App\Modules\LaundryPrices\Models\LaundryWork;
use App\Modules\Ledger\Support\Money;
use App\Modules\Ledger\Support\SystemAccounts;
use App\Modules\Sales\Support\SaleBuilder;
use App\Modules\Sales\Support\SalesBook;
use App\Modules\Sales\Support\SalesService;
use App\Modules\Stock\Support\Num;
use App\Modules\Vouchers\Support\Vouchers;
use App\Support\Audit\Audit;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * M43.05 Clothes that cannot be found or were spoilt: the only writer of
 * laundry_claims and their payments.
 *
 *  - open: written down, nothing decided. One for a piece at a time.
 *  - agreed: a sum is agreed (0 is possible when only the washing is let
 *    off), with who agreed; settled: all of it is paid, in one or more parts,
 *    as money or on the customer's account (voucher LM).
 *  - refused with a reason; found: the piece turned up.
 *  - The charge for washing it: before the bill the bill leaves it out;
 *    after it, a return on the bill when the bill has a line of single
 *    pieces and the customer an account; else it is paid with the rest.
 *
 * Where the piece is stays the matter of the work (M43.03). The order is
 * locked first, then the claim. Added by hand (batch 27).
 */
final class Claims
{
    /**
     * @param  array<string, mixed>  $data  form_key, piece_id or line_id, kind, note, seen_on, worth_paisa, age_months, photo_path
     *
     * @throws ClaimException piece, there, seen_on
     */
    public static function open(Business $business, array $data, string $userId): LaundryClaim
    {
        return DB::transaction(function () use ($business, $data, $userId) {
            $key = strtolower((string) $data['form_key']);
            $piece = blank($data['piece_id'] ?? null) ? null : LaundryPiece::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->find($data['piece_id']);
            $lineId = $piece?->line_id ?? ($data['line_id'] ?? null);
            $line = blank($lineId) || (filled($data['piece_id'] ?? null) && $piece === null) ? null : LaundryLine::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->find($lineId);

            if ($line === null || ($piece === null && $line->unit !== LaundryWork::KG)) {
                throw new ClaimException('piece', [], 'piece_id');
            }

            $order = self::lockOrder((string) $line->order_id);

            if (($have = self::query($business)->where('form_key', $key)->first()) !== null) {
                return $have;
            }
            if ($order->state === LaundryOrder::CANCELLED && $piece?->state !== LaundryPiece::MISSING && $piece?->state !== LaundryPiece::DAMAGED) {
                throw new ClaimException('cancelled', [], 'piece_id');
            }
            if (($there = self::standingFor($line, $piece)) !== null) {
                throw new ClaimException('there', ['no' => $there->number()], 'piece_id');
            }
            if ((string) $data['seen_on'] < $order->taken_on->toDateString()) {
                throw new ClaimException('seen_on', [], 'seen_on');
            }

            $proposed = ClaimRules::propose($business, self::workPaisa($line), $data['worth_paisa'] ?? null, $data['age_months'] ?? null);
            DB::select('select pg_advisory_xact_lock(hashtext(?))', ['laundry.claim:'.$business->getKey()]);
            $claim = new LaundryClaim;
            $claim->forceFill([
                'business_id' => $business->getKey(), 'no' => 1 + (int) self::query($business)->max('no'), 'order_id' => $order->getKey(), 'line_id' => $line->getKey(), 'piece_id' => $piece?->getKey(), 'garment_id' => $piece?->garment_id ?? $line->garment_id,
                'party_id' => $order->party_id, 'kind' => $data['kind'], 'note' => $data['note'] ?? null, 'seen_on' => $data['seen_on'], 'photo_path' => $data['photo_path'] ?? null, 'worth_paisa' => $data['worth_paisa'] ?? null, 'age_months' => $data['age_months'] ?? null,
                'proposed_paisa' => $proposed['paisa'] ?? null, 'proposed_how' => $proposed['how'] ?? null, 'state' => LaundryClaim::OPEN, 'form_key' => $key, 'created_by' => $userId,
            ])->save();
            // M43.03: the board says the same, and the rest of the order goes on.
            $claim->kind === LaundryClaim::MISSING && $order->state !== LaundryOrder::CANCELLED && in_array($piece?->state, [LaundryPiece::IN, LaundryPiece::WORKING, LaundryPiece::DONE], true)
                && \App\Modules\LaundryWork\Support\Work::mark($piece, LaundryPiece::MISSING, null, $userId);
            self::log($claim, 'opened', $business, ['what' => (string) __('laundry_claims.kinds.'.$claim->kind, [], 'bn'), 'tag' => $piece?->tag ?? (string) $order->serial]);

            return $claim;
        });
    }

    /**
     * A sum is agreed, now or changed before anything is paid. $letOff: the charge for washing it is not asked for either.
     *
     * @throws ClaimException state, paid, nothing|\Throwable
     */
    public static function agree(LaundryClaim $claim, int $paisa, bool $letOff, string $userId): LaundryClaim
    {
        return self::within($claim, function (LaundryClaim $row, LaundryOrder $order, Business $business) use ($paisa, $letOff, $userId) {
            // Settled by the washing alone, with nothing paid, can still be put right.
            if (! $row->isOpen() && ! ($row->state === LaundryClaim::SETTLED && $row->agreed_paisa === 0)) {
                throw new ClaimException('state', ['state' => __('laundry_claims.states.'.$row->state)]);
            }
            if ($row->paid() > 0) {
                throw new ClaimException('paid');
            }
            if ($paisa <= 0 && ! $letOff) {
                throw new ClaimException('nothing');
            }

            $was = ['agreed' => $row->agreed_paisa, 'letoff' => $row->letoff_how];

            if (! $letOff || $row->letoff_how === null) {
                self::takeBackLetOff($row, $userId, true);
            }

            $row->forceFill(['agreed_paisa' => max(0, $paisa), 'state' => LaundryClaim::AGREED, 'party_id' => $order->party_id, 'decided_by' => $userId, 'decided_at' => now(), 'reason' => null])->save();

            if ($letOff && $row->letoff_how === null) {
                self::letOff($row, $order, $business, $userId);
            }

            self::follow($row);
            self::log($row, 'agreed', $business, ['sum' => Money::toTaka($row->agreed_paisa)], Audit::compare($was, ['agreed' => $row->agreed_paisa, 'letoff' => $row->letoff_how]));

            return $row;
        });
    }

    /**
     * Pays all or a part: money, or on the customer's account.
     *
     * @param  array<string, mixed>  $data  form_key, payments [account_id, amount], auto_pay (one line without a sum: all that is left), on_account (paisa)
     *
     * @throws ClaimException state, too_much, amount, credit_party|\Throwable
     */
    public static function pay(LaundryClaim $claim, array $data, string $userId): LaundryClaimPayment
    {
        return self::within($claim, function (LaundryClaim $row, LaundryOrder $order, Business $business) use ($data, $userId) {
            $key = strtolower((string) $data['form_key']);
            $have = LaundryClaimPayment::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('form_key', $key)->first();

            if ($have !== null) {
                return $have;
            }
            if ($row->state !== LaundryClaim::AGREED) {
                throw new ClaimException('state', ['state' => __('laundry_claims.states.'.$row->state)], 'payments');
            }

            $left = $row->left();
            $credit = (int) ($data['on_account'] ?? 0);
            $payments = array_values((array) ($data['payments'] ?? []));

            if (! empty($data['auto_pay']) && count($payments) === 1 && blank($payments[0]['amount'] ?? null)) {
                $payments[0]['amount'] = Money::toTaka(max(0, $left - $credit));
            }

            $payments = array_values(array_filter($payments, fn ($p) => filled($p['amount'] ?? null) && Money::toPaisa(SaleBuilder::taka($p['amount'])) > 0));
            $lines = SaleBuilder::moneyLines($business, $payments);
            $money = (int) array_sum(array_column($lines, 'amount_paisa'));

            if ($money + $credit <= 0) {
                throw new ClaimException('amount', [], 'payments');
            }
            if ($money + $credit > $left) {
                throw new ClaimException('too_much', ['left' => Money::show($left)], 'payments');
            }
            if ($credit > 0 && $order->party_id === null) {
                throw new ClaimException('credit_party', [], 'on_account');
            }

            $voucher = Vouchers::create($business, 'laundry_claim', [
                'voucher_date' => Bills::today(), 'party_id' => $order->party_id, 'notes' => __('laundry_claims.notes.paid', ['no' => $row->no, 'tag' => $row->piece?->tag ?? $order->serial], 'bn'),
                'meta' => ['laundry_claim_id' => (string) $row->getKey(), 'credit_paisa' => $credit, 'allocations' => $credit > 0 ? self::setAgainst($business, $order, $credit) : []],
            ], [['line_kind' => VoucherLine::ACCOUNT, 'account_id' => (string) SystemAccounts::ensure($business, LaundryClaimType::COST)->getKey(), 'side' => 'debit', 'amount_paisa' => $money + $credit], ...$lines], $userId);

            $payment = new LaundryClaimPayment;
            $payment->forceFill(['business_id' => $business->getKey(), 'claim_id' => $row->getKey(), 'voucher_id' => $voucher->getKey(), 'money_paisa' => $money, 'credit_paisa' => $credit, 'form_key' => $key, 'created_by' => $userId])->save();
            self::follow($row);

            return $payment;
        });
    }

    /** One payment is taken back: the customer hands the money back, or it is owed again. @throws \Throwable */
    public static function takeBack(LaundryClaimPayment $payment, string $reason, string $userId): void
    {
        self::within($payment->claim, fn () => Vouchers::reverse($payment->voucher, $reason, $userId));
    }

    /** @throws ClaimException state, paid */
    public static function refuse(LaundryClaim $claim, string $reason, string $userId): LaundryClaim
    {
        return self::within($claim, function (LaundryClaim $row, LaundryOrder $order, Business $business) use ($reason, $userId) {
            if (! $row->isOpen()) {
                throw new ClaimException('state', ['state' => __('laundry_claims.states.'.$row->state)], 'reason');
            }
            if ($row->paid() > 0) {
                throw new ClaimException('paid', [], 'reason');
            }

            self::takeBackLetOff($row, $userId, false);
            $row->forceFill(['state' => LaundryClaim::REFUSED, 'agreed_paisa' => 0, 'reason' => $reason, 'decided_by' => $userId, 'decided_at' => now(), 'closed_at' => now()])->save();
            self::log($row, 'refused', $business, []);

            return $row;
        });
    }

    /** Refused or found, and talked about again. @throws ClaimException state, there, paid */
    public static function reopen(LaundryClaim $claim, string $userId): LaundryClaim
    {
        return self::within($claim, function (LaundryClaim $row, LaundryOrder $order, Business $business) use ($userId) {
            if (! in_array($row->state, [LaundryClaim::REFUSED, LaundryClaim::FOUND], true)) {
                throw new ClaimException('state', ['state' => __('laundry_claims.states.'.$row->state)]);
            }
            if (($there = self::standingFor($row->line, $row->piece)) !== null) {
                throw new ClaimException('there', ['no' => $there->number()]);
            }

            $paid = $row->paid();
            $row->forceFill(['state' => $paid > 0 ? LaundryClaim::AGREED : LaundryClaim::OPEN, 'reason' => null, 'closed_at' => null, 'decided_by' => $userId, 'decided_at' => now()])->save();
            $paid > 0 && self::follow($row);
            self::log($row, 'reopened', $business, []);

            return $row;
        });
    }

    /**
     * The piece turned up. $back: what was paid for it comes back (its vouchers are reversed); else the customer keeps it.
     *
     * @throws ClaimException state|\Throwable
     */
    public static function found(LaundryClaim $claim, bool $back, string $userId): LaundryClaim
    {
        return self::within($claim, function (LaundryClaim $row, LaundryOrder $order, Business $business) use ($back, $userId) {
            if (! in_array($row->state, LaundryClaim::STANDING, true)) {
                throw new ClaimException('state', ['state' => __('laundry_claims.states.'.$row->state)]);
            }

            $paid = $row->paid();

            if ($back || $paid === 0) {
                foreach ($row->payments->filter->stands() as $payment) {
                    Vouchers::reverse($payment->voucher, (string) __('laundry_claims.notes.found', ['no' => $row->no], 'bn'), $userId);
                }

                self::takeBackLetOff($row->refresh(), $userId, false);
            }

            $row->forceFill(['state' => LaundryClaim::FOUND, 'decided_by' => $userId, 'decided_at' => now(), 'closed_at' => now()])->save();
            self::log($row, 'found', $business, ['back' => $back && $paid > 0 ? 'yes' : 'no']);
            // M43.03: it can go on with the work, or to the customer.
            $row->piece?->state === LaundryPiece::MISSING && $order->state !== LaundryOrder::CANCELLED && \App\Modules\LaundryWork\Support\Work::found($row->piece, $userId);

            return $row;
        });
    }

    /** The state after money came or went. Inside a transaction. */
    public static function follow(LaundryClaim $claim): void
    {
        if (! in_array($claim->state, [LaundryClaim::AGREED, LaundryClaim::SETTLED], true)) {
            return;
        }

        $claim->load('payments.voucher');
        $done = $claim->left() === 0;
        $claim->forceFill(['state' => $done ? LaundryClaim::SETTLED : LaundryClaim::AGREED, 'closed_at' => $done ? ($claim->closed_at ?? now()) : null])->save();
    }

    /** The return that let the washing off was reversed (ClaimKeeper): it is asked for again. */
    public static function returnUndone(LaundryClaim $claim): void
    {
        $claim->forceFill(['letoff_paisa' => 0, 'letoff_how' => null, 'letoff_voucher_id' => null])->save();
    }

    // ------------------------------------------------------------- reading

    /** The claim that stands for a piece, or for clothes of a line by weight. */
    public static function standingFor(LaundryLine $line, ?LaundryPiece $piece): ?LaundryClaim
    {
        return LaundryClaim::query()->withoutGlobalScope('business')->whereIn('state', LaundryClaim::STANDING)
            ->when($piece !== null, fn ($q) => $q->where('piece_id', $piece->getKey()), fn ($q) => $q->whereNull('piece_id')->where('line_id', $line->getKey()))->first();
    }

    /** All claims of an order, the newest first (for the pages of the order and the work). @return Collection<int, LaundryClaim> */
    public static function ofOrder(LaundryOrder $order): Collection
    {
        return LaundryClaim::query()->withoutGlobalScope('business')->where('order_id', $order->getKey())->with(['piece', 'line'])->orderByDesc('no')->get();
    }

    /** What the washing of one piece cost (of clothes by weight: the whole line). */
    public static function workPaisa(LaundryLine $line): int
    {
        return $line->unit === LaundryWork::KG ? $line->amount_paisa : Num::mulDiv($line->amount_paisa, 1, max(1, $line->pieces));
    }

    public static function query(Business $business): Builder
    {
        return LaundryClaim::query()->withoutGlobalScope('business')->where('laundry_claims.business_id', $business->getKey());
    }

    // -------------------------------------------------------------- inside

    /** The charge for washing is let off, the cleanest way there is. */
    private static function letOff(LaundryClaim $claim, LaundryOrder $order, Business $business, string $userId): void
    {
        $line = $claim->line;
        $bill = Bills::standing($order);

        if ($bill === null) {
            $order->state === LaundryOrder::CANCELLED || $claim->forceFill(['letoff_how' => LaundryClaim::BEFORE_BILL, 'letoff_paisa' => self::workPaisa($line)])->save();

            return;
        }

        $billed = LaundryBillLine::query()->withoutGlobalScope('business')->where('laundry_bill_id', $bill->getKey())->where('order_line_id', $line->getKey())->with('voucherLine')->first();

        if ($billed === null) {
            return; // it was not on the bill
        }

        $sold = $billed->voucherLine;
        $single = $claim->piece_id !== null && Num::parse((string) $sold->qty, Num::QTY) === $line->pieces * 1000 && $line->unit !== LaundryWork::KG;
        $left = Num::parse((string) $sold->qty, Num::QTY) - (int) (SalesBook::returned([(string) $sold->getKey()])[(string) $sold->getKey()]['qty'] ?? 0);

        if ($single && $bill->party_id !== null && $left >= 1000) {
            $back = SalesService::createReturn($business, $bill->voucher, ['voucher_date' => Bills::today(), 'return_reason' => __('laundry_claims.notes.let_off', ['no' => $claim->no], 'bn'), 'lines' => [(string) $sold->getKey() => ['qty' => '1']], 'refunds' => []], $userId);
            $claim->forceFill(['letoff_how' => LaundryClaim::BY_RETURN, 'letoff_paisa' => (int) $back->total_paisa, 'letoff_voucher_id' => $back->getKey()])->save();

            return;
        }

        $whole = $billed->net_paisa + $billed->vat_paisa;
        $claim->forceFill(['letoff_how' => LaundryClaim::WITH_CLAIM, 'letoff_paisa' => $claim->piece_id === null ? $whole : Num::mulDiv($whole, 1, max(1, $line->pieces))])->save();
    }

    /** @throws ClaimException letoff_billed ($strict, when the bill was made without it already) */
    private static function takeBackLetOff(LaundryClaim $claim, string $userId, bool $strict): void
    {
        if ($claim->letoff_how === null) {
            return;
        }
        if ($claim->letoff_how === LaundryClaim::BEFORE_BILL && Bills::standing($claim->order) !== null) {
            if ($strict) {
                throw new ClaimException('letoff_billed', [], 'let_off');
            }

            return;
        }
        if ($claim->letoff_how === LaundryClaim::BY_RETURN && $claim->letoffVoucher?->isPosted()) {
            SalesService::reverseReturn($claim->letoffVoucher, (string) __('laundry_claims.notes.let_off_back', ['no' => $claim->no], 'bn'), $userId);
        }

        self::returnUndone($claim);
    }

    /** What goes on the account: the bill of this order first, then the oldest dues. @return list<array{voucher_id: string, number: string, amount_paisa: int}> */
    private static function setAgainst(Business $business, LaundryOrder $order, int $credit): array
    {
        $sale = (string) Bills::standing($order)?->voucher_id;
        $open = collect(SalesBook::openSales((string) $business->getKey(), (string) $order->party_id))->sortBy(fn ($r) => (string) $r['sale']->getKey() === $sale ? 0 : 1);
        $out = [];

        foreach ($open as ['sale' => $one, 'open' => $sum]) {
            if (($take = min($credit, $sum)) > 0) {
                $out[] = ['voucher_id' => (string) $one->getKey(), 'number' => (string) $one->number, 'amount_paisa' => $take];
                $credit -= $take;
            }
        }

        return $out;
    }

    private static function within(LaundryClaim $claim, \Closure $do): mixed
    {
        return DB::transaction(function () use ($claim, $do) {
            $order = self::lockOrder((string) $claim->order_id);
            $row = LaundryClaim::query()->withoutGlobalScope('business')->lockForUpdate()->findOrFail($claim->getKey());
            $done = $do($row->load(['payments.voucher', 'line', 'piece', 'letoffVoucher', 'order']), $order, Business::query()->findOrFail($row->business_id));
            $claim->setRawAttributes($row->refresh()->getAttributes(), true);

            return $done;
        });
    }

    private static function lockOrder(string $id): LaundryOrder
    {
        return LaundryOrder::query()->withoutGlobalScope('business')->lockForUpdate()->findOrFail($id);
    }

    /** @param array<string, string> $values @param array<mixed> $changes */
    private static function log(LaundryClaim $claim, string $what, Business $business, array $values, array $changes = []): void
    {
        Audit::record('service.laundry.claim.'.$what, $claim, summary: __('laundry_claims.audit.'.$what, ['no' => (string) $claim->no] + $values, 'bn'), changes: $changes, business: $business);
    }
}
