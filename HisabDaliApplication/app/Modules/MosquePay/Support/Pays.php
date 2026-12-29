<?php

namespace App\Modules\MosquePay\Support;

use App\Models\Business;
use App\Models\VoucherLine;
use App\Modules\Funds\Models\Fund;
use App\Modules\Funds\Support\Funds;
use App\Modules\Ledger\Support\Money;
use App\Modules\Ledger\Support\SystemAccounts;
use App\Modules\MosquePay\Models\MosquePayment;
use App\Modules\MosquePay\Models\MosquePayRun;
use App\Modules\Vouchers\Support\Vouchers;
use App\Support\Audit\Audit;
use App\Support\Display;
use Illuminate\Support\Facades\DB;

/**
 * M48.03 The only writer of mosque_pay_runs and mosque_payments: money given
 * to one or to all of them, all or nobody, once for a form.
 *
 *     mosque_wage_pay, school_wage_pay: Dr 2020 the person / Cr cash, bank or wallet, out of a fund
 *
 * Nobody gets more than is owed for months written here: money before the
 * month is written is lent (M23), since the advances of M79 are for its
 * employees only. Out of a fund for zakat only after a yes. What was owed
 * when M79 was switched on can still be given. Undone by taking the voucher
 * back. Added by hand (batch 30).
 */
final class Pays
{
    /**
     * @param  array<string, int>  $sums  staff id => paisa
     * @param  array{account_id: string, day: string, key: string, fund_id?: ?string, zakat_yes?: bool, reference?: ?string, note?: ?string}  $form
     *
     * @throws PayException|\App\Modules\Vouchers\Support\VoucherException|\App\Modules\Ledger\Support\PostingException nobody_paid, person, more_than_owed, zakat_yes, fund, fund_short
     */
    public static function pay(Business $business, array $sums, array $form, string $userId): MosquePayRun
    {
        return DB::transaction(function () use ($business, $sums, $form, $userId) {
            $id = (string) $business->getKey();
            DB::select('select pg_advisory_xact_lock(hashtext(?))', ['mosque_pay.pay.'.$id.'.'.$form['key']]);

            if (($old = MosquePayRun::query()->withoutGlobalScope('business')->where('business_id', $id)->where('form_key', $form['key'])->first()) !== null) {
                return $old;
            }

            $sums = array_filter($sums, fn (int $v) => $v > 0);
            $sums === [] && throw new PayException('nobody_paid', [], 'pay');
            $fundId = blank($form['fund_id'] ?? null) ? null : (string) $form['fund_id'];
            $fundId === null || array_key_exists($fundId, Funds::options($business)) || throw new PayException('fund', [], 'fund_id');
            $zakat = $fundId !== null && Fund::query()->withoutGlobalScope('business')->whereKey($fundId)->value('kind') === Fund::ZAKAT;
            $zakat && ! ($form['zakat_yes'] ?? false) && throw new PayException('zakat_yes', [], 'zakat_yes');
            // All of them first, by id: two payments to many never wait for each other the wrong way round.
            $people = MosquePay::staff($id)->whereIn('id', array_keys($sums))->with('party')->orderBy('id')->lockForUpdate()->get();
            $people->count() === count($sums) || throw new PayException('person', [], 'pay');
            $owed = MosquePay::balances($id, $people);

            $run = new MosquePayRun;
            $run->forceFill(['business_id' => $id, 'paid_on' => $form['day'], 'account_id' => $form['account_id'], 'fund_id' => $fundId, 'reference' => $form['reference'] ?? null, 'note' => $form['note'] ?? null, 'form_key' => $form['key'], 'created_by' => $userId])->save();
            $account = (string) SystemAccounts::ensure($business, MosquePay::OWED)->getKey();

            foreach ($people as $staff) {
                $key = (string) $staff->getKey();
                $sums[$key] > $owed[$key]['owed'] && throw new PayException('more_than_owed', ['name' => $staff->name(), 'owed' => Money::show($owed[$key]['owed'])], 'pay.'.$key);
                $voucher = Vouchers::create($business, PayHouses::get(PayHouses::of($business))['pay'], [
                    'voucher_date' => $form['day'], 'party_id' => (string) $staff->party_id, 'fund_id' => $fundId, 'notes' => mb_substr(implode(', ', array_filter([$form['reference'] ?? null, $form['note'] ?? null])), 0, 200) ?: null, 'meta' => ['mosque_staff_id' => $key],
                ], [
                    ['line_kind' => VoucherLine::ACCOUNT, 'account_id' => $account, 'side' => 'debit', 'amount_paisa' => $sums[$key], 'operation_id' => PayHouses::operation($staff)],
                    ['line_kind' => VoucherLine::PAYMENT, 'account_id' => $form['account_id'], 'amount_paisa' => $sums[$key]],
                ], $userId);
                (new MosquePayment)->forceFill(['business_id' => $id, 'run_id' => $run->getKey(), 'staff_id' => $key, 'amount_paisa' => $sums[$key], 'voucher_id' => $voucher->getKey()])->save();
            }

            Audit::record(PayHouses::key($business, 'paid'), $run, summary: PayHouses::words($business, 'audit.paid', ['count' => Display::number($people->count()), 'date' => Display::date($run->paid_on)], 'bn'), meta: array_filter(['zakat_yes' => $zakat]), business: $id);

            return $run;
        });
    }

    /** One payment was a mistake: the money is back in the account and owed again. @throws PayException|\App\Modules\Vouchers\Support\VoucherException undone */
    public static function undo(MosquePayment $payment, string $reason, string $userId): void
    {
        DB::transaction(function () use ($payment, $reason, $userId) {
            $staff = Staff::lock($payment->staff);
            $payment->refresh()->load('voucher');
            $payment->stands() || throw new PayException('undone');
            Vouchers::reverse($payment->voucher, $reason, $userId);
            Audit::record(PayHouses::key(Business::query()->findOrFail($payment->business_id), 'payment_undone'), $payment, summary: PayHouses::say('audit.payment_undone', ['name' => $staff->name()], 'bn'), meta: ['reason' => $reason], business: (string) $payment->business_id);
        });
    }

    /** All that still stands of one time of paying. */
    public static function undoAll(MosquePayRun $run, string $reason, string $userId): int
    {
        return DB::transaction(function () use ($run, $reason, $userId) {
            MosquePayRun::query()->withoutGlobalScope('business')->whereKey($run->getKey())->lockForUpdate()->firstOrFail();
            $left = $run->payments()->standing()->with('staff')->orderBy('staff_id')->get();
            $left->isEmpty() && throw new PayException('undone');
            $left->each(fn (MosquePayment $p) => self::undo($p, $reason, $userId));

            return $left->count();
        });
    }
}
