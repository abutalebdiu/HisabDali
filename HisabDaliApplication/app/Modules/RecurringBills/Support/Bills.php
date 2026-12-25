<?php

namespace App\Modules\RecurringBills\Support;

use App\Models\Account;
use App\Models\Business;
use App\Models\Voucher;
use App\Models\VoucherLine;
use App\Modules\IncomeExpense\Support\CategoryVouchers;
use App\Modules\Ledger\Support\ChartTemplates;
use App\Modules\Ledger\Support\Money;
use App\Modules\Parties\Models\Party;
use App\Modules\RecurringBills\Models\RecurringBill;
use App\Modules\RecurringBills\Models\RecurringBillRun;
use App\Modules\Vouchers\Support\Vouchers;
use App\Support\Audit\Audit;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * M13.13 Recurring expenses and bills (SRS R1 Part 7 §7.4). Added by hand.
 * The one way bill templates and their runs change:
 *
 *     $bill = Bills::save($business, null, $data, $userId);       // new template (PG-A70)
 *     Bills::save($business, $bill, $data, $userId);              // edit: future runs only (BR-M13.13-04)
 *     Bills::postBill($run, 1500000, $userId);                    // payable: EX voucher, due to the party on 2010
 *     Bills::pay($run, [...], $userId);                           // mark paid (PG-A71)
 *     Bills::skip($run, $userId);                                 // no bill this time
 *     Bills::sync($run);                                          // read paid and status again from the vouchers
 *
 * Money is only ever a voucher through the engine (Vouchers::create):
 *  - a `draft` run is paid by one ordinary `expense` (EX) voucher:
 *    Dr the bill's heading / Cr the payment account (BR-M13.13-02: nothing
 *    posts before the person saves it);
 *  - a `payable` run posts an `expense` voucher with no payment line, so the
 *    whole amount is due to the party on 2010 (made by the 06:00 job for a
 *    fixed amount, after the amount is typed for a variable one); marking
 *    it paid posts a `supplier_payment` (SP) voucher Dr 2010 / Cr the
 *    payment account, ref_voucher_id = the EX voucher and
 *    meta.recurring_bill_run_id = the run, so the EX cannot be reversed while
 *    a payment of it stands, and the purchase pages keep working.
 */
final class Bills
{
    /**
     * Make or change a template. $data is in paisa (RecurringBillRequest::serviceData).
     * Changing a template never touches runs already made (BR-M13.13-04).
     */
    public static function save(Business $business, ?RecurringBill $bill, array $data, ?string $userId): RecurringBill
    {
        return DB::transaction(function () use ($business, $bill, $data, $userId) {
            $new = $bill === null;
            $bill ??= new RecurringBill;
            $before = $new ? [] : $bill->only(self::AUDITED);

            $bill->forceFill([
                'business_id' => $business->getKey(),
                'name' => $data['name'],
                'bill_kind' => $data['bill_kind'],
                'expense_account_id' => $data['expense_account_id'],
                'party_id' => $data['party_id'] ?? null,
                'frequency' => $data['frequency'],
                'interval_days' => $data['frequency'] === 'every_n_days' ? (int) $data['interval_days'] : null,
                'day_of_month' => $data['frequency'] !== 'every_n_days' ? (int) $data['day_of_month'] : null,
                'month_of_year' => $data['frequency'] === 'yearly' ? (int) $data['month_of_year'] : null,
                'starts_on' => $data['starts_on'],
                'ends_on' => $data['ends_on'] ?? null,
                'amount_kind' => $data['amount_kind'],
                'amount_paisa' => $data['amount_kind'] === 'fixed' ? (int) $data['amount_paisa'] : null,
                'estimated_paisa' => $data['amount_kind'] === 'variable' ? ($data['estimated_paisa'] ?? null) : null,
                'due_after_days' => (int) $data['due_after_days'],
                'remind_before_days' => (int) $data['remind_before_days'],
                'auto_create' => $data['auto_create'],
                // Batch 34 (M56.01): kept as it is by the page of M13.13, which does not ask for it.
                'ahead_days' => (int) ($data['ahead_days'] ?? $bill->ahead_days ?? 0),
                'payment_account_id' => $data['payment_account_id'] ?? null,
                // Batch 34 (M55.04): the house of a landlord; a page that does not ask for it leaves it.
                'asset_id' => array_key_exists('asset_id', $data) ? $data['asset_id'] : $bill->asset_id,
                'active' => (bool) ($data['active'] ?? true),
            ]);

            if ($new) {
                $bill->forceFill(['created_by' => $userId, 'version' => 1]);
                if (! empty($data['client_uuid'])) {
                    $bill->client_uuid = strtolower((string) $data['client_uuid']);
                }
            } else {
                $bill->version = (int) $bill->version + 1;
            }

            $bill->save();

            Audit::record($new ? 'core.ledger.bill.created' : 'core.ledger.bill.updated', $bill,
                summary: __($new ? 'recurring_bills.audit.created' : 'recurring_bills.audit.updated', ['name' => $bill->name], 'bn'),
                changes: $new ? [] : ['before' => $before, 'after' => $bill->only(self::AUDITED)],
                business: $business);

            return $bill;
        });
    }

    /** Columns shown in the change log. */
    private const AUDITED = ['name', 'bill_kind', 'expense_account_id', 'party_id', 'frequency', 'interval_days', 'day_of_month', 'month_of_year',
        'starts_on', 'ends_on', 'amount_kind', 'amount_paisa', 'estimated_paisa', 'due_after_days', 'remind_before_days', 'auto_create', 'payment_account_id', 'active'];

    /**
     * Payable run: post its bill, an `expense` voucher with the whole amount
     * due to the party on 2010 (BR-M13.13-02). For a variable bill, after the
     * person typed the amount; the 06:00 job calls this for fixed amounts.
     */
    public static function postBill(RecurringBillRun $run, int $amountPaisa, ?string $userId, string $origin = 'web'): Voucher
    {
        return DB::transaction(function () use ($run, $amountPaisa, $userId, $origin) {
            $run = self::lock($run);
            $bill = $run->bill;

            if (! $run->isPayable() || ! $run->isOpen()) {
                throw new BillException('recurring_bills.errors.run_status', [], 'amount');
            }
            if ($run->hasPostedBill()) {
                throw new BillException('recurring_bills.errors.bill_already_posted', ['number' => $run->billVoucher->number], 'amount');
            }
            if (! $bill->party_id) {
                throw new BillException('recurring_bills.msg.need_party', [], 'party_id');
            }
            if ($amountPaisa <= 0) {
                throw new BillException('recurring_bills.errors.amount', [], 'amount');
            }

            $business = Business::query()->findOrFail($run->business_id);
            $voucher = CategoryVouchers::record($business, 'expense', [
                'voucher_date' => $run->bill_date->toDateString(),
                'party_id' => $bill->party_id,
                'asset_id' => $bill->asset_id,
                'notes' => self::note($run),
                'lines' => [['account_id' => $bill->expense_account_id, 'amount_paisa' => $amountPaisa, 'description' => $run->name]],
                'payments' => [],
            ], $userId, $origin);

            self::tagVoucher($voucher, $run);

            $run->forceFill(['amount_paisa' => $amountPaisa, 'bill_voucher_id' => $voucher->getKey()])->save();

            return $voucher;
        });
    }

    /**
     * Mark a run paid (PG-A71). $data: amount_paisa, paid_on, payment_account_id, note.
     * A draft run: one EX voucher. A payable run: the bill first if it is not
     * posted yet (variable amount: the amount paid), then an SP voucher of at
     * most what is still due. Returns the voucher that moved the money.
     */
    public static function pay(RecurringBillRun $run, array $data, ?string $userId, string $origin = 'web'): Voucher
    {
        return DB::transaction(function () use ($run, $data, $userId, $origin) {
            $run = self::lock($run);
            self::sync($run);
            $bill = $run->bill;
            $amount = (int) $data['amount_paisa'];
            $paidOn = (string) $data['paid_on'];

            if (! $run->isOpen()) {
                // SRS edge case "Paid twice": VALIDATION_FAILED, rule run_status.
                throw new BillException('recurring_bills.errors.run_status', [], 'amount');
            }
            if ($amount <= 0) {
                throw new BillException('recurring_bills.errors.amount', [], 'amount');
            }
            if ($paidOn < $run->firstPayDay()) {
                throw new BillException('recurring_bills.errors.paid_before_bill', ['date' => \App\Support\Display::date(\Carbon\CarbonImmutable::parse($run->firstPayDay()))], 'paid_on');
            }

            $business = Business::query()->findOrFail($run->business_id);
            $note = ($data['note'] ?? '') !== '' ? (string) $data['note'] : self::note($run);

            if (! $run->isPayable()) {
                $voucher = CategoryVouchers::record($business, 'expense', [
                    'voucher_date' => $paidOn,
                    'party_id' => $bill->party_id,
                    'asset_id' => $bill->asset_id,
                    'notes' => $note,
                    'lines' => [['account_id' => $bill->expense_account_id, 'amount_paisa' => $amount, 'description' => $run->name]],
                    'payments' => [['account_id' => $data['payment_account_id'], 'amount_paisa' => $amount]],
                ], $userId, $origin);
                self::tagVoucher($voucher, $run);

                // A draft run is settled by its one expense: the amount paid is the bill (the planned amount stays in meta).
                $meta = (array) $run->meta;
                $meta['planned_paisa'] ??= $run->amount_paisa;
                $run->forceFill(['paid_voucher_id' => $voucher->getKey(), 'amount_paisa' => $amount, 'meta' => $meta])->save();
            } else {
                if (! $run->hasPostedBill()) {
                    self::postBill($run, $run->amount_paisa ?? $amount, $userId, $origin);
                    $run->refresh();
                }

                $open = (int) $run->amount_paisa - self::paidOnPayable($run);
                if ($amount > $open) {
                    throw new BillException('recurring_bills.errors.above_due', ['due' => Money::show(max(0, $open))], 'amount');
                }

                $payable = Account::withoutGlobalScope('business')->where('business_id', $run->business_id)
                    ->where('code', (string) BillSettings::get('payable_account'))->value('id');

                $voucher = Vouchers::create($business, 'supplier_payment', [
                    'voucher_date' => $paidOn,
                    'party_id' => $bill->party_id,
                    'ref_voucher_id' => $run->bill_voucher_id,
                    'notes' => $note,
                    'meta' => [
                        'recurring_bill_run_id' => (string) $run->getKey(),
                        'allocations' => [['voucher_id' => (string) $run->bill_voucher_id, 'number' => (string) $run->billVoucher?->number, 'amount_paisa' => $amount]],
                    ],
                ], [
                    ['line_kind' => VoucherLine::ACCOUNT, 'account_id' => (string) $payable, 'amount_paisa' => $amount, 'side' => 'debit', 'party_id' => $bill->party_id],
                    ['line_kind' => VoucherLine::PAYMENT, 'account_id' => (string) $data['payment_account_id'], 'amount_paisa' => $amount, 'side' => 'credit'],
                ], $userId, $origin);
            }

            self::sync($run, $paidOn);

            Audit::record('core.ledger.bill.paid', $run,
                summary: __('recurring_bills.audit.paid', ['name' => $run->name, 'amount' => Money::show($amount), 'number' => $voucher->number], 'bn'),
                meta: ['voucher_id' => $voucher->getKey(), 'amount_paisa' => $amount, 'status' => $run->status],
                business: $business);

            return $voucher;
        });
    }

    /** "এবার বিল নেই": close an open run that has no posted voucher. */
    public static function skip(RecurringBillRun $run, ?string $userId): RecurringBillRun
    {
        return DB::transaction(function () use ($run, $userId) {
            $run = self::lock($run);
            self::sync($run);

            if (! $run->isOpen() || $run->hasPostedBill() || (int) $run->paid_paisa > 0) {
                throw new BillException('recurring_bills.errors.cannot_skip', [], 'amount');
            }

            $run->forceFill(['status' => RecurringBillRun::SKIPPED, 'skipped_at' => now(), 'skipped_by' => $userId])->save();

            Audit::record('core.ledger.bill.skipped', $run,
                summary: __('recurring_bills.audit.skipped', ['name' => $run->optionLabel()], 'bn'),
                business: $run->business_id);

            return $run;
        });
    }

    /**
     * Read paid_paisa and the status of a run again from its posted vouchers
     * (a reversal on the voucher page opens it again). Skipped runs stay
     * skipped. Saves only when something changed.
     */
    public static function sync(RecurringBillRun $run, ?string $paidOn = null, ?string $today = null): RecurringBillRun
    {
        if ($run->status === RecurringBillRun::SKIPPED) {
            return $run;
        }

        $today ??= BillSettings::today();

        if ($run->isPayable()) {
            if ($run->bill_voucher_id !== null && ! $run->billVoucher()->first()?->isPosted()) {
                // The bill was reversed: the run waits for a new bill (fixed amounts keep their amount).
                $run->bill_voucher_id = null;
                $run->unsetRelation('billVoucher');
            }
            $paid = $run->bill_voucher_id ? self::paidOnPayable($run) : 0;
        } else {
            $voucher = $run->paid_voucher_id ? $run->paidVoucher()->first() : null;
            $paid = $voucher && $voucher->isPosted() ? (int) $voucher->total_paisa : 0;
        }

        $full = $run->amount_paisa !== null && $paid >= (int) $run->amount_paisa;
        $status = $full ? RecurringBillRun::PAID
            : ($run->last_date->toDateString() < $today ? RecurringBillRun::OVERDUE : RecurringBillRun::DUE);

        $run->paid_paisa = $paid;
        $run->status = $status;
        if ($status === RecurringBillRun::PAID) {
            $run->paid_on ??= $paidOn ?? $today;
        } else {
            $run->paid_on = null;
        }
        if ($status === RecurringBillRun::OVERDUE && $run->overdue_at === null) {
            $run->overdue_at = now();
        }

        if ($run->isDirty()) {
            $run->save();
        }

        return $run;
    }

    /** Σ posted SP vouchers of a payable run. */
    public static function paidOnPayable(RecurringBillRun $run): int
    {
        return (int) Voucher::withoutGlobalScope('business')
            ->where('business_id', $run->business_id)
            ->ofType('supplier_payment')->posted()
            ->where('meta->recurring_bill_run_id', (string) $run->getKey())
            ->sum('total_paisa');
    }

    /** Every voucher of a run (bill, payments, the draft's expense), newest first. */
    public static function vouchers(RecurringBillRun $run): Collection
    {
        return Voucher::withoutGlobalScope('business')
            ->where('business_id', $run->business_id)
            ->where(fn ($q) => $q->where('meta->recurring_bill_run_id', (string) $run->getKey())
                ->orWhereIn('id', array_filter([$run->bill_voucher_id, $run->paid_voucher_id])))
            ->orderByDesc('voucher_date')->orderByDesc('created_at')->get();
    }

    /** The heading a new bill of this kind starts with, for this business's chart; null when it has none. */
    public static function defaultAccountId(Business $business, string $kind): ?string
    {
        $template = Account::withoutGlobalScope('business')->where('business_id', $business->getKey())
            ->whereNotNull('template_key')->value('template_key') ?? ChartTemplates::templateFor($business->type ?? null);
        $code = BillSettings::defaultAccountCode((string) $template, $kind);

        $id = Account::withoutGlobalScope('business')->where('business_id', $business->getKey())
            ->where('code', $code)->where('status', Account::ACTIVE)->where('account_type', 'expense')->value('id');

        return $id ? (string) $id : null;
    }

    /** Pickers of the template form. */
    public static function pickers(): array
    {
        $roles = (array) BillSettings::get('party_roles');

        return [
            'accounts' => Account::query()->pickable()->headings('expense')->get()
                ->mapWithKeys(fn (Account $a) => [(string) $a->id => $a->optionLabel()])->all(),
            'payments' => \App\Modules\Cashbook\Support\MoneyAccounts::options(),
            'parties' => Party::query()->pickable()
                ->whereHas('roles', fn ($q) => $q->whereIn('role_key', $roles))
                ->orderBy('name')->get()
                ->mapWithKeys(fn (Party $p) => [(string) $p->id => $p->name])->all(),
            // Batch 34 (M55.04): the houses of a landlord; nobody else is asked.
            'houses' => ($b = \App\Support\Access\CurrentBusiness::get())?->type === 'landlord' ? \App\Modules\Properties\Support\Houses::options($b) : [],
        ];
    }

    /** Voucher note: "নিয়মিত বিল: দোকান ভাড়া (০৫/০১/২০২৭)". */
    private static function note(RecurringBillRun $run): string
    {
        return mb_substr(__('recurring_bills.memo', ['name' => $run->name, 'date' => \App\Support\Display::date($run->bill_date)], 'bn'), 0, 200);
    }

    /** Remember the run on the voucher (meta.recurring_bill_run_id), so the voucher page and sync find it. */
    private static function tagVoucher(Voucher $voucher, RecurringBillRun $run): void
    {
        $meta = (array) $voucher->meta;
        $meta['recurring_bill_run_id'] = (string) $run->getKey();
        $voucher->forceFill(['meta' => $meta])->save();
    }

    private static function lock(RecurringBillRun $run): RecurringBillRun
    {
        /** @var RecurringBillRun $locked */
        $locked = RecurringBillRun::withoutGlobalScope('business')->whereKey($run->getKey())->lockForUpdate()->firstOrFail();

        return $locked->setRelation('bill', RecurringBill::withoutGlobalScope('business')->findOrFail($locked->recurring_bill_id));
    }
}
