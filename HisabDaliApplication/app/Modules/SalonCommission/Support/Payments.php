<?php

namespace App\Modules\SalonCommission\Support;

use App\Models\Business;
use App\Models\Voucher;
use App\Models\VoucherLine;
use App\Modules\Ledger\Support\Money;
use App\Modules\Ledger\Support\PostingException;
use App\Modules\SalonCommission\Models\CommissionPayment;
use App\Modules\SalonCommission\Models\CommissionSheet;
use App\Modules\SalonServices\Models\SalonStaff;
use App\Modules\StaffMoney\Support\StaffBook;
use App\Modules\StaffMoney\Support\StaffHold;
use App\Modules\Vouchers\Support\VoucherException;
use App\Modules\Vouchers\Support\Vouchers;
use Illuminate\Support\Facades\DB;

/**
 * M42.04 The only writer of salon_commission_payments: money given of the
 * commission of closed months, for those who are not paid through Payroll.
 *
 *     salon_commission_paid: Dr 2020 Wages payable (person) / Cr cash, bank or wallet
 *
 * Nobody gets more than is open: the commission closed here less what was
 * given, and never more than the books owe that person. Undone by taking its
 * voucher back. Added by hand (batch 26).
 */
final class Payments
{
    /**
     * Commission still to be given, by staff id; what is below zero is taken off the next one.
     *
     * @param  list<string>|null  $staffIds
     * @return array<string, int>
     */
    public static function open(Business $business, ?array $staffIds = null): array
    {
        $id = (string) $business->getKey();
        $out = CommissionSheet::query()->withoutGlobalScope('business')->where('business_id', $id)->where('by', CommissionSheet::HERE)->when($staffIds !== null, fn ($q) => $q->whereIn('staff_id', $staffIds))->groupBy('staff_id')->selectRaw('staff_id, sum(total_paisa) as n')->pluck('n', 'staff_id')->map(fn ($n) => (int) $n)->all();

        foreach (CommissionPayment::query()->withoutGlobalScope('business')->where('business_id', $id)->standing()->when($staffIds !== null, fn ($q) => $q->whereIn('staff_id', $staffIds))->groupBy('staff_id')->selectRaw('staff_id, sum(amount_paisa) as n')->pluck('n', 'staff_id') as $staff => $n) {
            $out[$staff] = ($out[$staff] ?? 0) - (int) $n;
        }

        if ($out === []) {
            return [];
        }

        // The same account holds wages too: what was paid on another page is gone here as well.
        $party = SalonStaff::query()->withoutGlobalScope('business')->whereKey(array_keys($out))->pluck('party_id', 'id')->map(fn ($p) => (string) $p)->all();
        $books = StaffBook::owed($id, array_values($party));

        foreach ($out as $staff => $paisa) {
            $out[$staff] = $paisa <= 0 ? $paisa : max(0, min($paisa, $books[$party[$staff] ?? ''] ?? 0));
        }

        return $out;
    }

    /**
     * @param  array{account_id: string, day: string, key: string, note?: ?string}  $data
     *
     * @throws CommissionException|VoucherException|PostingException more_than_open
     */
    public static function pay(Business $business, SalonStaff $staff, int $paisa, array $data, string $userId): CommissionPayment
    {
        return DB::transaction(function () use ($business, $staff, $paisa, $data, $userId) {
            // Payroll pays out of the same account: wait for a payment that is being made there (StaffPayments).
            $staff->employee_id === null || StaffHold::people($business, [(string) $staff->employee_id]);
            Commission::lock($business);
            $have = CommissionPayment::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('form_key', $data['key'])->first();

            if ($have !== null) {
                return $have;
            }

            $open = max(0, self::open($business, [(string) $staff->getKey()])[(string) $staff->getKey()] ?? 0);

            if ($paisa <= 0 || $paisa > $open) {
                throw new CommissionException('more_than_open', ['name' => $staff->name, 'left' => Money::show($open)], 'amount');
            }

            $voucher = Vouchers::create($business, 'salon_commission_paid', ['voucher_date' => $data['day'], 'party_id' => (string) $staff->party_id, 'notes' => $data['note'] ?? null],
                [['line_kind' => VoucherLine::PAYMENT, 'account_id' => $data['account_id'], 'amount_paisa' => $paisa]], $userId);
            $row = new CommissionPayment;
            $row->forceFill(['business_id' => $business->getKey(), 'staff_id' => $staff->getKey(), 'party_id' => $staff->party_id, 'voucher_id' => $voucher->getKey(), 'amount_paisa' => $paisa, 'paid_on' => $data['day'], 'form_key' => $data['key'], 'created_by' => $userId])->save();

            return $row->setRelation('voucher', $voucher)->setRelation('staff', $staff);
        });
    }

    /** It was a mistake: the money is back, and it is owed again. */
    public static function undo(CommissionPayment $payment, string $reason, string $userId): void
    {
        DB::transaction(function () use ($payment, $reason, $userId) {
            Commission::lock(Business::query()->findOrFail($payment->business_id));
            Vouchers::reverse(Voucher::withoutGlobalScope('business')->findOrFail($payment->voucher_id), $reason, $userId);
        });
    }
}
