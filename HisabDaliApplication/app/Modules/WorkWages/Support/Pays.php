<?php

namespace App\Modules\WorkWages\Support;

use App\Models\Business;
use App\Models\VoucherLine;
use App\Modules\Ledger\Support\Money;
use App\Modules\Ledger\Support\SystemAccounts;
use App\Modules\Vouchers\Support\Vouchers;
use App\Modules\WorkWages\Models\WorkWagePayment;
use App\Support\Audit\Audit;
use App\Support\Display;
use Illuminate\Support\Collection;

/**
 * M70.03, M71.03, M72.03 The only writer of work_wage_payments: money given
 * to one person or to many, once for a form, all or nobody.
 *
 *     factory_wage_pay, furniture_wage_pay, brick_wage_pay: Dr 2020 the person (2010 a contractor) / Cr cash, bank or wallet
 *
 * More than is owed goes only after a yes: it is an advance, the person
 * stands below zero, and the next reckoning takes it off by itself. Undone
 * by taking the voucher back. Added by hand (batch 42).
 */
final class Pays
{
    /**
     * @param  array<string, int>  $sums  party id => paisa
     * @param  array{account_id: string, day: string, key: string, ahead?: bool, note?: ?string, contract?: bool, meta?: array<string, mixed>}  $form  contract: these are contractors (left out: read from what is written for each); meta: kept on the vouchers
     * @return Collection<int, WorkWagePayment>
     *
     * @throws WageException nobody_paid, person, ahead, in_hr, hr_off|\App\Modules\Vouchers\Support\VoucherException|\App\Modules\Ledger\Support\PostingException
     */
    public static function pay(Business $business, string $trade, array $sums, array $form, string $userId): Collection
    {
        return WageBook::locked($business, $trade, function () use ($business, $trade, $sums, $form, $userId) {
            [$id, $t] = [(string) $business->getKey(), Trades::get($trade)];
            $have = WorkWagePayment::query()->withoutGlobalScope('business')->where('business_id', $id)->where('trade', $trade)->where('form_key', $form['key'])->with(['party', 'voucher'])->get();

            if ($have->isNotEmpty()) {
                return $have;
            }

            $sums = array_change_key_case(array_filter($sums, fn (int $n) => $n > 0));
            $sums === [] && throw new WageException('nobody_paid', [], 'pay');
            ksort($sums);
            $ids = array_map(strval(...), array_keys($sums));
            $owed = WageBook::owed($id, $trade, $ids);
            $hr = People::paidInHr($business, $trade, $ids);
            $contracts = People::contracts($business, $trade, $ids);
            $done = collect();

            foreach ($sums as $partyId => $paisa) {
                $partyId = (string) $partyId;
                $party = People::find($business, $partyId) ?? throw new WageException('person', [], 'pay');
                $contract = $form['contract'] ?? isset($contracts[$partyId]);
                $ahead = max(0, $paisa - max(0, $owed[$partyId] ?? 0));

                if ($ahead > 0) {
                    // What is owed is paid also without HR; an advance to a worker is not.
                    $contract || People::needHr($business, 'pay.'.$partyId);
                    $contract && isset($form['contract']) || People::known($business, $trade, $partyId) !== null || throw new WageException('person', [], 'pay');
                    in_array($partyId, $hr, true) && throw new WageException('in_hr', ['name' => $party->name], 'pay.'.$partyId);
                    ($form['ahead'] ?? false) || throw new WageException('ahead', ['name' => $party->name, 'owed' => Money::show(max(0, $owed[$partyId] ?? 0)), 'more' => Money::show($ahead)], 'ahead');
                }

                $account = (string) SystemAccounts::ensure($business, $contract ? WageBook::OWED_CONTRACT : WageBook::OWED)->getKey();
                $voucher = Vouchers::create($business, $t['pay'], ['voucher_date' => $form['day'], 'party_id' => $partyId, 'notes' => $form['note'] ?? null, 'meta' => ($contract ? ['contract' => true] : []) + ($form['meta'] ?? []) ?: null], [
                    ['line_kind' => VoucherLine::ACCOUNT, 'account_id' => $account, 'side' => 'debit', 'amount_paisa' => $paisa],
                    ['line_kind' => VoucherLine::PAYMENT, 'account_id' => $form['account_id'], 'amount_paisa' => $paisa],
                ], $userId);
                $row = new WorkWagePayment;
                $row->forceFill(['business_id' => $id, 'trade' => $trade, 'party_id' => $partyId, 'contract' => $contract, 'voucher_id' => $voucher->getKey(), 'account_id' => $form['account_id'], 'amount_paisa' => $paisa, 'ahead_paisa' => min($ahead, $paisa), 'paid_on' => $form['day'], 'note' => $form['note'] ?? null, 'form_key' => $form['key'], 'created_by' => $userId])->save();
                $done->push($row->setRelation('party', $party)->setRelation('voucher', $voucher));
            }

            Audit::record($t['area'].'.wage.paid', $done->first(), summary: __('work_wages.audit.paid', ['n' => Display::number($done->count()), 'day' => $form['day']], 'bn'), business: $business);

            return $done;
        });
    }

    /** The money is back, and it is owed again. @throws WageException undone|\App\Modules\Vouchers\Support\VoucherException */
    public static function undo(WorkWagePayment $payment, string $reason, string $userId): void
    {
        WageBook::locked((string) $payment->business_id, $payment->trade, function () use ($payment, $reason, $userId) {
            $row = WorkWagePayment::query()->withoutGlobalScope('business')->lockForUpdate()->with(['voucher', 'party'])->findOrFail($payment->getKey());
            $row->stands() || throw new WageException('undone', [], 'reason');
            Vouchers::reverse($row->voucher, $reason, $userId);
            Audit::record(Trades::get($row->trade)['area'].'.wage.payment_undone', $row, summary: __('work_wages.audit.payment_undone', ['who' => $row->auditLabel()], 'bn'), meta: ['reason' => $reason], business: (string) $row->business_id);
        });
    }
}
