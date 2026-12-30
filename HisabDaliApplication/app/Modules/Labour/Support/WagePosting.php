<?php

namespace App\Modules\Labour\Support;

use App\Models\JournalEntry;
use App\Modules\Labour\Models\Attendance;
use App\Modules\Labour\Models\WagePayment;
use App\Modules\Ledger\Support\BooksLock;
use App\Modules\Ledger\Support\Posting;
use App\Modules\Ledger\Support\PostingException;
use App\Modules\Vouchers\Support\Vouchers;
use App\Support\Audit\Audit;
use Illuminate\Support\Facades\DB;

/**
 * The money side of M07.02, always through the Ledger's Posting service
 * (SRS BR-M07.02-01 [PROPOSED-G4]):
 *
 *     wage_bill.v1      Dr 5140 Wages (worker, cycle, plot) / Cr 2020 Wages payable (worker)
 *     wage_payment.v1   Dr 2020 Wages payable (worker)      / Cr the payment account
 *
 * A payment written on the farm's own page, and advances: WageMoney (M07.03).
 *
 * The bill's source is the attendance row (event "wage_bill_<revision>"),
 * the payment's source is the wage payment row (event "posted"). A change
 * of a posting field reverses the current bill (and a paid-now payment)
 * and posts the next revision, in the caller's transaction (OI-70).
 * Callers wrap every call in DB::transaction, so a PostingException rolls
 * the whole save back (FR-M07.02-16: all or none).
 */
class WagePosting
{
    /** Post the current wage bill of a row. Null when the wage is ৳0.00 (FR-M07.02-03). */
    public static function postBill(Attendance $row): ?JournalEntry
    {
        if ((int) $row->amount_paisa <= 0 || $row->isCancelled()) {
            return null;
        }

        $row->loadMissing('party');
        $accounts = LabourSettings::get('accounts');

        return Posting::post(
            business: $row->business_id,
            date: $row->worked_on->toDateString(),
            lines: [
                ['account' => $accounts['wages'], 'debit' => (int) $row->amount_paisa, 'party_id' => $row->party_id, 'operation_id' => $row->operation_id, 'asset_id' => $row->asset_id],
                ['account' => $accounts['wages_payable'], 'credit' => (int) $row->amount_paisa, 'party_id' => $row->party_id],
            ],
            source: $row,
            memo: self::memo(__('attendance.memo_bill', ['name' => $row->party?->name, 'work' => $row->work ?: __('attendance.farm_work_short', [], 'bn')], 'bn')),
            event: $row->billEvent(),
            rule: 'wage_bill.v1',
        );
    }

    /** Reverse the current wage bill of a row, if one was posted. */
    public static function reverseBill(Attendance $row, string $reason, ?int $revision = null): ?JournalEntry
    {
        $entry = Posting::find($row->business_id, $row, $row->billEvent($revision));

        if ($entry === null || $entry->isReversed()) {
            return null;
        }

        return Posting::reverse($entry, $reason);
    }

    /** Post a wage payment. */
    public static function postPayment(WagePayment $payment): ?JournalEntry
    {
        $payment->loadMissing('party');

        return Posting::post(
            business: $payment->business_id,
            date: $payment->paid_on->toDateString(),
            lines: [
                ['account' => LabourSettings::account('wages_payable'), 'debit' => (int) $payment->amount_paisa, 'party_id' => $payment->party_id],
                ['account' => $payment->account_id, 'credit' => (int) $payment->amount_paisa],
            ],
            source: $payment,
            memo: self::memo(__('wage_payments.memo', ['name' => $payment->party?->name], 'bn')),
            rule: 'wage_payment.v1',
        );
    }

    /** Reverse a posted payment and mark it reversed (FR-M07.02-15). */
    public static function reversePayment(WagePayment $payment, string $reason): void
    {
        // Batch 50 (M07.03): one with a voucher is taken back with it, and what came off the advance too.
        if ($payment->voucher_id !== null) {
            Vouchers::reverse($payment->voucher, $reason);
            $payment->refresh();

            return;
        }

        $entry = Posting::find($payment->business_id, $payment);

        if ($entry !== null && ! $entry->isReversed()) {
            Posting::reverse($entry, $reason);
        }

        $payment->forceFill([
            'status' => WagePayment::REVERSED,
            'reverse_reason' => $reason,
            'reversed_at' => now(),
            'reversed_by' => auth()->id(),
        ])->save();
    }

    /**
     * Save a new row with its bill and, if paid now, its payment
     * (FR-M07.02-02, -07). The row must be filled but not saved.
     */
    public static function create(Attendance $row): Attendance
    {
        $row->save();
        self::postBill($row);
        self::payNow($row);

        return $row;
    }

    /**
     * Apply an edit. When a posting field changed, the current bill and a
     * paid-now payment are reversed and the next revision is posted
     * (BR-M07.02-10); otherwise only the row is saved.
     *
     * @return array{replaced: bool, before: array<string, mixed>}
     */
    public static function update(Attendance $row, string $reason): array
    {
        $dirty = array_keys($row->getDirty());
        $before = array_intersect_key($row->getOriginal(), array_flip($dirty));
        $replace = array_intersect($dirty, Attendance::POSTING_FIELDS) !== [];

        if (! $replace) {
            $row->save();

            return ['replaced' => false, 'before' => $before];
        }

        // Reverse the stored revision, then post the next one.
        self::reverseBill($row, $reason, (int) $row->getRawOriginal('revision'));

        foreach ($row->payments()->where('status', WagePayment::POSTED)->get() as $payment) {
            self::reversePayment($payment, $reason);
        }

        $row->revision = (int) $row->getOriginal('revision') + 1;
        $row->save();
        self::postBill($row);
        self::payNow($row);

        return ['replaced' => true, 'before' => $before];
    }

    /** Cancel a row: reverse its bill and its paid-now payment (BR-M41.02-01, MSG-M07.02-14). */
    public static function cancel(Attendance $row, string $reason): void
    {
        self::reverseBill($row, $reason);

        foreach ($row->payments()->where('status', WagePayment::POSTED)->get() as $payment) {
            self::reversePayment($payment, $reason);
        }

        $row->forceFill(['status' => Attendance::CANCELLED, 'cancel_reason' => $reason, 'cancelled_at' => now()])->save();
    }

    /** The linked payment of a paid-now row (same worker, date and amount). */
    private static function payNow(Attendance $row): ?WagePayment
    {
        if (! $row->paid_now || (int) $row->amount_paisa <= 0 || ! $row->paid_account_id) {
            return null;
        }

        $payment = new WagePayment(['notes' => __('wage_payments.paid_with_row', [], 'bn')]);
        $payment->forceFill([
            'business_id' => $row->business_id,
            'party_id' => $row->party_id,
            'paid_on' => $row->worked_on->toDateString(),
            'amount_paisa' => (int) $row->amount_paisa,
            'account_id' => $row->paid_account_id,
            'attendance_id' => $row->getKey(),
            'created_by' => auth()->id(),
        ])->save();

        self::postPayment($payment);

        return $payment;
    }

    /**
     * Pay a worker without a voucher; a contractor's time of paying (M45) uses it. The farm's own page writes a voucher: WageMoney::pay() (batch 50). Online, more than
     * is owed is refused (FR-M07.02-09, MSG-M07.02-05): the worker's labour
     * row is locked first, so two payments at once see each other.
     *
     * @throws WageOverpaid
     */
    public static function pay(WagePayment $payment, bool $online = true): WagePayment
    {
        return DB::transaction(function () use ($payment, $online) {
            BooksLock::take((string) $payment->business_id); // batch 47: the business before the worker, as the pay of an employee has it
            \App\Modules\Labour\Models\Worker::query()->where('party_id', $payment->party_id)->lockForUpdate()->first();

            $owed = WageBook::owedTo($payment->business_id, $payment->party_id);

            if ($online && (int) $payment->amount_paisa > $owed) {
                throw new WageOverpaid(max(0, $owed));
            }

            $payment->save();
            self::postPayment($payment);

            Audit::record('agri.labor.wage.paid', $payment,
                summary: __('wage_payments.audit_paid', ['name' => $payment->party?->name, 'amount' => \App\Modules\Ledger\Support\Money::show((int) $payment->amount_paisa)], 'bn'),
                meta: ['amount_paisa' => (int) $payment->amount_paisa, 'account_id' => $payment->account_id]);

            return $payment;
        });
    }

    /** Text of a PostingException for the page. */
    public static function message(PostingException $e): string
    {
        return $e->message();
    }

    private static function memo(string $text): string
    {
        return mb_substr($text, 0, 250);
    }
}
