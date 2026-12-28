<?php

namespace App\Modules\TailorWages\Support;

use App\Models\Business;
use App\Models\VoucherLine;
use App\Modules\Ledger\Support\Money;
use App\Modules\Ledger\Support\SystemAccounts;
use App\Modules\TailorWages\Models\TailorWagePayment;
use App\Modules\Vouchers\Support\Vouchers;
use App\Support\Audit\Audit;
use App\Support\Display;
use Illuminate\Support\Collection;

/**
 * M62.04 The only writer of tailor_wage_payments: money given to one tailor or
 * to many, once for a form, all or nobody.
 *
 *     tailor_wage_pay: Dr 2020 the tailor / Cr cash, bank or wallet
 *
 * More than he is owed goes only after a yes: it is an advance, 2020 of him
 * stands below zero, and his next reckoning takes it off by itself. Undone by
 * taking the voucher back. Added by hand (batch 38).
 */
final class Pays
{
    /**
     * @param  array<string, int>  $sums  party id => paisa
     * @param  array{account_id: string, day: string, key: string, ahead: bool, note?: ?string}  $form
     * @return Collection<int, TailorWagePayment>
     *
     * @throws WageException nobody_paid, person, ahead, in_hr, hr_off|\App\Modules\Vouchers\Support\VoucherException|\App\Modules\Ledger\Support\PostingException
     */
    public static function pay(Business $business, array $sums, array $form, string $userId): Collection
    {
        return WageBook::locked($business, function () use ($business, $sums, $form, $userId) {
            $id = (string) $business->getKey();
            $have = TailorWagePayment::query()->withoutGlobalScope('business')->where('business_id', $id)->where('form_key', $form['key'])->with(['party', 'voucher'])->get();

            if ($have->isNotEmpty()) {
                return $have;
            }

            $sums = array_filter($sums, fn (int $n) => $n > 0);
            $sums === [] && throw new WageException('nobody_paid', [], 'pay');
            ksort($sums);
            $owed = WageBook::owed($id, array_map(strval(...), array_keys($sums)));
            $hr = WagePeople::paidInHr($business, array_map(strval(...), array_keys($sums)));
            $account = (string) SystemAccounts::ensure($business, WageBook::OWED)->getKey();
            $done = collect();

            foreach ($sums as $partyId => $paisa) {
                $partyId = (string) $partyId;
                $party = WagePeople::find($business, $partyId) ?? throw new WageException('person', [], 'pay');
                $ahead = max(0, $paisa - max(0, $owed[$partyId] ?? 0));

                if ($ahead > 0) {
                    WagePeople::needHr($business, 'pay.'.$partyId); // what is owed is paid also without HR, an advance is not
                    in_array($partyId, $hr, true) && throw new WageException('in_hr', ['name' => $party->name], 'pay.'.$partyId);
                    $form['ahead'] || throw new WageException('ahead', ['name' => $party->name, 'owed' => Money::show(max(0, $owed[$partyId] ?? 0)), 'more' => Money::show($ahead)], 'ahead');
                }

                $voucher = Vouchers::create($business, 'tailor_wage_pay', ['voucher_date' => $form['day'], 'party_id' => $partyId, 'notes' => $form['note'] ?? null], [
                    ['line_kind' => VoucherLine::ACCOUNT, 'account_id' => $account, 'side' => 'debit', 'amount_paisa' => $paisa],
                    ['line_kind' => VoucherLine::PAYMENT, 'account_id' => $form['account_id'], 'amount_paisa' => $paisa],
                ], $userId);
                $row = new TailorWagePayment;
                $row->forceFill(['business_id' => $id, 'party_id' => $partyId, 'voucher_id' => $voucher->getKey(), 'account_id' => $form['account_id'], 'amount_paisa' => $paisa, 'ahead_paisa' => min($ahead, $paisa), 'paid_on' => $form['day'], 'note' => $form['note'] ?? null, 'form_key' => $form['key'], 'created_by' => $userId])->save();
                $done->push($row->setRelation('party', $party)->setRelation('voucher', $voucher));
            }

            Audit::record('commerce.tailoring.wage.paid', $done->first(), summary: __('tailor_wages.audit.paid', ['n' => Display::number($done->count()), 'day' => $form['day']], 'bn'), business: $business);

            return $done;
        });
    }

    /** The money is back, and it is owed again. @throws WageException undone|\App\Modules\Vouchers\Support\VoucherException */
    public static function undo(TailorWagePayment $payment, string $reason, string $userId): void
    {
        WageBook::locked((string) $payment->business_id, function () use ($payment, $reason, $userId) {
            $row = TailorWagePayment::query()->withoutGlobalScope('business')->lockForUpdate()->with(['voucher', 'party'])->findOrFail($payment->getKey());
            $row->stands() || throw new WageException('undone', [], 'reason');
            Vouchers::reverse($row->voucher, $reason, $userId);
            Audit::record('commerce.tailoring.wage.payment_undone', $row, summary: __('tailor_wages.audit.payment_undone', ['who' => $row->auditLabel()], 'bn'), meta: ['reason' => $reason], business: (string) $row->business_id);
        });
    }
}
