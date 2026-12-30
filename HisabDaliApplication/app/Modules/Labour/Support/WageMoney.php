<?php

namespace App\Modules\Labour\Support;

use App\Models\Business;
use App\Models\Voucher;
use App\Models\VoucherLine;
use App\Modules\ConLabour\Support\WorkerAdvances;
use App\Modules\Labour\Models\WagePayment;
use App\Modules\Labour\Models\Worker;
use App\Modules\Ledger\Support\BooksLock;
use App\Modules\Ledger\Support\Money;
use App\Modules\Vouchers\Support\Vouchers;
use App\Support\Display;
use Illuminate\Support\Facades\DB;

/**
 * M07.03 The only writer of money between the farm and a worker:
 *
 *     give()   WA  Dr 1110 (worker) / Cr cash, bank or wallet
 *     back()   AR  Dr cash, bank or wallet / Cr 1110 (worker)
 *     pay()    WP  Dr 2020 (worker) / Cr the money, Cr 1110 (worker) what is taken off;
 *              more than is owed becomes a WA in the same save, after a yes
 *     settle() WP  with nothing but what is taken off
 *
 * What is out is the balance of 1110, never stored. So it is one figure with
 * an opening balance and with the advances of a contractor (M45). An employee
 * (M79) has his advances with his salary (StaffMoney\Support\Advances): none
 * is given, taken off or shown here. A farm worker who becomes one keeps what
 * he has out; it is given a plan there (Advances::adopt).
 *
 * Locks: the business, then the worker (BooksLock). The same form sent twice
 * is known by its key, the client_uuid of the voucher. Added by hand (batch 50).
 */
final class WageMoney
{
    /** Voucher types this class writes. */
    public const TYPES = ['wage_advance', 'advance_return', 'wage_payment'];

    /**
     * Out as an advance, for everybody who is no employee: only more than nothing.
     *
     * @param  list<string>|null  $partyIds
     * @return array<string, int> party id => paisa
     */
    public static function out(string $businessId, ?array $partyIds = null, ?string $asOf = null): array
    {
        return WorkerAdvances::left($businessId, $partyIds, $asOf);
    }

    public static function outOf(Worker $worker, ?string $asOf = null): int
    {
        return self::out((string) $worker->business_id, [(string) $worker->party_id], $asOf)[(string) $worker->party_id] ?? 0;
    }

    /** Has he his advances with his salary (M79)? */
    public static function isEmployee(Worker $worker): bool
    {
        return WorkerAdvances::employees((string) $worker->business_id, [(string) $worker->party_id]) !== [];
    }

    /** So many days of his wage, or null while that is no more than the farm's limit, or no daily wage is known (FR-M07.03-02). */
    public static function days(Worker $worker, int $paisa): ?int
    {
        $rate = (int) $worker->daily_rate_paisa;

        return $rate > 0 && $paisa > $rate * (int) LabourSettings::get('advance_warn_days') ? intdiv($paisa, $rate) : null;
    }

    /**
     * Money before the work.
     *
     * @param  array{amount: int, account_id: string, day: string, key: string, note?: ?string, owed_seen?: ?string, large_seen?: ?string}  $data
     *
     * @throws WageMoneyException|\App\Modules\Vouchers\Support\VoucherException|\App\Modules\Ledger\Support\PostingException
     */
    public static function give(Worker $worker, array $data): Voucher
    {
        return self::hold($worker, $data['key'], $data['amount'], fn (Voucher $old) => $old, function (Worker $worker) use ($data) {
            self::mayGive($worker);

            // Two things are said first; the advance is right either way (FR-M07.03-02).
            $owed = self::owed($worker);
            $asks = $owed > 0 && ($data['owed_seen'] ?? null) !== ($seen = self::seen($worker, $owed)) ? ['owed_first' => ['owed_seen' => $seen]] : [];
            $days = self::days($worker, $data['amount']);
            $days !== null && ($data['large_seen'] ?? null) !== ($seen = self::seen($worker, $data['amount'])) && $asks['large'] = ['large_seen' => $seen];

            if ($asks !== []) {
                throw new WageMoneyException(implode('_and_', array_keys($asks)), ['name' => $worker->name(), 'owed' => Money::show($owed), 'days' => Display::number((int) $days)], 'amount', array_merge(...array_values($asks))
                    + array_filter(['owed_seen' => $data['owed_seen'] ?? null, 'large_seen' => $data['large_seen'] ?? null]));
            }

            return self::advance($worker, $data, $data['key']);
        });
    }

    /** What a yes brings back: whose and how much. */
    public static function seen(Worker $worker, int $paisa): string
    {
        return $worker->party_id.':'.$paisa;
    }

    /**
     * Money of an advance comes back.
     *
     * @param  array{amount: int, account_id: string, day: string, key: string, note?: ?string}  $data
     *
     * @throws WageMoneyException|\App\Modules\Vouchers\Support\VoucherException|\App\Modules\Ledger\Support\PostingException
     */
    public static function back(Worker $worker, array $data): Voucher
    {
        return self::hold($worker, $data['key'], $data['amount'], fn (Voucher $old) => $old, function (Worker $worker) use ($data) {
            self::mustBeOut($worker, $data['amount'], $data['day'], 'return_too_much', 'amount');

            return self::voucher($worker, 'advance_return', $data, [self::line($data['account_id'], $data['amount'])], $data['key']);
        });
    }

    /**
     * Wages are given: money, something off his advance, or both.
     *
     * @param  array{amount: int, deduct: int, account_id: ?string, day: string, key: string, note?: ?string, extra_ok?: ?string, may_advance?: bool}  $data
     * @return array{payment: ?WagePayment, advance: ?Voucher}
     *
     * @throws WageMoneyException|WageOverpaid|\App\Modules\Vouchers\Support\VoucherException|\App\Modules\Ledger\Support\PostingException
     */
    public static function pay(Worker $worker, array $data): array
    {
        $again = fn (Voucher $old) => ['payment' => self::paymentOf($old), 'advance' => $old->voucher_type === 'wage_advance' ? $old : null];

        return self::hold($worker, $data['key'], $data['amount'] + $data['deduct'], $again, function (Worker $worker) use ($data) {
            ['amount' => $money, 'deduct' => $deduct] = $data;
            $money + $deduct > 0 || throw new WageMoneyException('nothing', [], 'amount');
            $money === 0 || $data['account_id'] !== null || throw new WageMoneyException('account', [], 'account_id');
            $owed = self::owed($worker);

            if ($deduct > 0) {
                self::isEmployee($worker) && throw new WageMoneyException('is_employee', ['name' => $worker->name()], 'deduct_advance');
                $deduct <= $owed || throw new WageMoneyException('deduct_too_much', ['advance' => Money::show(self::outOf($worker)), 'owed' => Money::show($owed)], 'deduct_advance');
                self::mustBeOut($worker, $deduct, $data['day'], 'deduct_too_much', 'deduct_advance');
            }

            $extra = max(0, $money + $deduct - $owed);

            if ($extra > 0) {
                // The deduction is lowered first; nobody gets an advance while one is taken off (FR-M07.03-06).
                $deduct > 0 && throw new WageMoneyException('deduct_and_extra', ['name' => $worker->name(), 'owed' => Money::show($owed)], 'amount');

                if (! ($data['may_advance'] ?? false) || $worker->isArchived() || self::isEmployee($worker)) {
                    throw new WageOverpaid($owed);
                }

                if (($data['extra_ok'] ?? null) !== ($seen = self::seen($worker, $extra))) {
                    $days = self::days($worker, $extra);
                    throw new WageMoneyException(($owed > 0 ? 'excess' : 'excess_all').($days === null ? '' : '_large'), ['name' => $worker->name(), 'owed' => Money::show($owed), 'extra' => Money::show($extra), 'days' => Display::number((int) $days)], 'amount', ['extra_ok' => $seen]);
                }

                $money = $owed;
            }

            $payment = $money + $deduct > 0 ? self::payment($worker, ['amount' => $money] + $data, $deduct) : null;

            return ['payment' => $payment, 'advance' => $extra > 0 ? self::advance($worker, ['amount' => $extra] + $data, $payment === null ? $data['key'] : null, $payment) : null];
        });
    }

    /** What "set them off" would take off now. */
    public static function settleSum(Worker $worker): int
    {
        return max(0, min(self::outOf($worker), self::owed($worker)));
    }

    /**
     * The advance and the wages owed are set off; no money changes hands.
     *
     * @throws WageMoneyException settle_changed (it is another sum than the one he read)
     */
    public static function settle(Worker $worker, int $seen, string $day, string $key): WagePayment
    {
        return self::hold($worker, $key, $seen, fn (Voucher $old) => self::paymentOf($old) ?? throw new WageMoneyException('nothing'), function (Worker $worker) use ($seen, $day, $key) {
            $sum = self::settleSum($worker);
            $sum > 0 || throw new WageMoneyException('nothing_to_settle', ['name' => $worker->name()]);
            $sum === $seen || throw new WageMoneyException('settle_changed');
            self::mustBeOut($worker, $sum, $day, 'deduct_too_much', 'amount');

            return self::payment($worker, ['amount' => 0, 'account_id' => null, 'day' => $day, 'key' => $key], $sum);
        });
    }

    // ------------------------------------------------------------------ steps

    /**
     * Inside one transaction: the business, the worker, and whether this form was already sent. A form that was sent, and
     * comes back (the browser's way back) for somebody else or with another sum, is not told "done" for what is not written.
     *
     * @template T
     *
     * @param  \Closure(Voucher): T  $again
     * @param  \Closure(Worker): T  $do
     * @return T
     *
     * @throws WageMoneyException form_used
     */
    private static function hold(Worker $worker, string $key, int $sum, \Closure $again, \Closure $do): mixed
    {
        return DB::transaction(function () use ($worker, $key, $sum, $again, $do) {
            $id = (string) $worker->business_id;
            BooksLock::take($id);
            $old = Voucher::query()->withoutGlobalScope('business')->where('business_id', $id)->where('client_uuid', strtolower($key))->whereIn('voucher_type', self::TYPES)->first();

            if ($old !== null && ((string) $old->party_id !== (string) $worker->party_id || ! $old->isPosted() || self::sumOf($old) !== $sum)) {
                throw new WageMoneyException('form_used');
            }

            return $old !== null ? $again($old) : $do(Worker::query()->withoutGlobalScope('business')->whereKey($worker->getKey())->with('party')->lockForUpdate()->firstOrFail());
        }, BooksLock::ATTEMPTS);
    }

    /** All that one form wrote: a payment with the advance its extra became. */
    private static function sumOf(Voucher $voucher): int
    {
        $payment = $voucher->voucher_type === 'wage_payment' ? self::paymentOf($voucher)?->getKey() : null;

        return (int) $voucher->total_paisa + ($payment === null ? 0 : (int) Voucher::query()->withoutGlobalScope('business')->where('business_id', $voucher->business_id)->where('voucher_type', 'wage_advance')->where('meta->with_payment', (string) $payment)->sum('total_paisa'));
    }

    /** What may be told is owed to him; an employee's salary is not the farm's to pay out here unless the reader may see it. */
    private static function owed(Worker $worker): int
    {
        return max(0, WageBook::shown((string) $worker->business_id, [(string) $worker->party_id])[(string) $worker->party_id] ?? 0);
    }

    /** @throws WageMoneyException is_employee, worker_left */
    private static function mayGive(Worker $worker): void
    {
        self::isEmployee($worker) && throw new WageMoneyException('is_employee', ['name' => $worker->name()], 'party_id');
        $worker->isArchived() && throw new WageMoneyException('worker_left', ['name' => $worker->name()], 'party_id');
    }

    /** Out now, and out on that day already. @throws WageMoneyException */
    private static function mustBeOut(Worker $worker, int $paisa, string $day, string $rule, string $field): void
    {
        self::isEmployee($worker) && throw new WageMoneyException('is_employee', ['name' => $worker->name()], 'party_id');
        [$now, $then] = [self::outOf($worker), self::outOf($worker, $day)];
        $paisa <= $now || throw new WageMoneyException($rule, ['name' => $worker->name(), 'advance' => Money::show($now), 'owed' => Money::show(self::owed($worker))], $field);
        $paisa <= $then || throw new WageMoneyException('not_out_yet', ['name' => $worker->name(), 'advance' => Money::show($then), 'date' => Display::date(\Illuminate\Support\Carbon::parse($day))], 'day');
    }

    /** @param array{amount: int, account_id: ?string, day: string, note?: ?string} $data */
    private static function advance(Worker $worker, array $data, ?string $key, ?WagePayment $with = null): Voucher
    {
        self::mayGive($worker);

        return self::voucher($worker, 'wage_advance', $data, [self::line((string) $data['account_id'], $data['amount'])], $key, $with === null ? [] : ['with_payment' => (string) $with->getKey()]);
    }

    /** @param array{amount: int, account_id: ?string, day: string, key: string, note?: ?string} $data */
    private static function payment(Worker $worker, array $data, int $deduct): WagePayment
    {
        $lines = $data['amount'] > 0 ? [self::line((string) $data['account_id'], $data['amount'])] : [];
        $deduct > 0 && $lines[] = self::line((string) WageBook::accountId((string) $worker->business_id, LabourSettings::account('advance')), $deduct) + ['party_id' => (string) $worker->party_id];
        $voucher = self::voucher($worker, 'wage_payment', $data, $lines, $data['key']);
        $row = new WagePayment(['notes' => $data['note'] ?? null]);
        $row->forceFill(['business_id' => $worker->business_id, 'party_id' => $worker->party_id, 'paid_on' => $data['day'], 'amount_paisa' => $data['amount'], 'deduct_paisa' => $deduct,
            'account_id' => $data['amount'] > 0 ? $data['account_id'] : null, 'voucher_id' => $voucher->getKey(), 'created_by' => auth()->id()])->save();

        return $row->setRelation('party', $worker->party);
    }

    /** @param array{day: string, note?: ?string} $data @param list<array<string, mixed>> $lines @param array<string, mixed> $meta */
    private static function voucher(Worker $worker, string $type, array $data, array $lines, ?string $key, array $meta = []): Voucher
    {
        return Vouchers::create(Business::query()->findOrFail($worker->business_id), $type, ['voucher_date' => $data['day'], 'party_id' => (string) $worker->party_id, 'notes' => $data['note'] ?? null, 'client_uuid' => $key, 'meta' => $meta], $lines);
    }

    /** @return array{line_kind: string, account_id: string, amount_paisa: int} */
    private static function line(string $accountId, int $paisa): array
    {
        return ['line_kind' => VoucherLine::PAYMENT, 'account_id' => $accountId, 'amount_paisa' => $paisa];
    }

    public static function paymentOf(Voucher $voucher): ?WagePayment
    {
        return WagePayment::query()->withoutGlobalScope('business')->where('voucher_id', $voucher->getKey())->with('party')->first();
    }
}
