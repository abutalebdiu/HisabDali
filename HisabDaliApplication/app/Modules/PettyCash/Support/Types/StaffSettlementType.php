<?php

namespace App\Modules\PettyCash\Support\Types;

use App\Models\Account;
use App\Models\Voucher;
use App\Models\VoucherLine;
use App\Modules\IncomeExpense\Support\IncomeExpenseSettings;
use App\Modules\Ledger\Support\Money;
use App\Modules\PettyCash\Support\PettySettings;
use App\Modules\PettyCash\Support\StaffCash;
use App\Modules\Vouchers\Support\BaseVoucherType;
use App\Modules\Vouchers\Support\VoucherException;
use Illuminate\Support\Collection;

/**
 * M13.17 Staff settlement স্টাফের হিসাব মেলানো (key staff_settlement, prefix
 * SS), SRS R1 Part 7 §7.6: the staff member shows what an advance (SV,
 * ref_voucher_id) was spent on, gives back the change or is paid the extra.
 *
 * Lines (all line_kind account unless said):
 *   cost lines      an active expense heading, side debit, one per cost (0–50)
 *   return line     a payment account, side debit: money given back (0–1)
 *   settled line    1130, side credit, the staff party: what leaves the advance (1)
 *   extra line      line_kind payment on a payment account: extra paid to the staff (0–1)
 *
 * subtotal = costs + returned (debit side), paid = extra, so the voucher's
 * total − paid ("due") is exactly what left the advance. Checks
 * (BR-M13.17-01): the advance is a posted SV of the same party, settled on
 * or after its date; settled = costs + returned − extra; settled never
 * above what is still open on the advance (1130 never goes below 0);
 * returned only up to (open − costs); extra only when costs exceed what is
 * open, and then exactly the difference.
 *
 * Posting rule staff_settlement.v1, net form of BR-M13.17-01 (same
 * balances): Dr each heading, Dr the return account, Cr 1130 (party) the
 * settled amount, Cr the extra's payment account. Added by hand.
 */
class StaffSettlementType extends BaseVoucherType
{
    public function key(): string
    {
        return 'staff_settlement';
    }

    public function prefix(): string
    {
        return PettySettings::prefix($this->key());
    }

    public function subtotalMode(): string
    {
        return 'debit_side';
    }

    public function auditPrefix(): string
    {
        return 'core.ledger.staff.settlement';
    }

    public function memo(Voucher $voucher): ?string
    {
        $party = $voucher->party_id ? (string) $voucher->party()->withoutGlobalScope('business')->value('name') : '';
        $advance = $voucher->ref_voucher_id ? (string) Voucher::withoutGlobalScope('business')->whereKey($voucher->ref_voucher_id)->value('number') : '';

        return mb_substr(__('petty_cash.memo.settlement', ['number' => (string) $voucher->number, 'name' => $party, 'advance' => $advance], 'bn'), 0, 250);
    }

    public function check(Voucher $voucher, Collection $lines): void
    {
        $this->requireKinds($lines, [VoucherLine::ACCOUNT => [1, (int) PettySettings::get('settlement_lines_max') + 2], VoucherLine::PAYMENT => [0, 1]]);
        $this->requirePositive($lines);

        if ((int) $voucher->discount_paisa !== 0) {
            throw new VoucherException('discount_not_allowed', __('petty_cash.errors.no_discount'));
        }

        $advance = $voucher->ref_voucher_id
            ? Voucher::withoutGlobalScope('business')->where('business_id', $voucher->business_id)->whereKey($voucher->ref_voucher_id)->first()
            : null;

        if (! $advance || $advance->voucher_type !== 'staff_advance' || $advance->status !== Voucher::POSTED) {
            throw new VoucherException('advance_required', __('petty_cash.errors.advance_not_open'), ['field' => 'advance_id']);
        }

        if ((string) $voucher->party_id !== (string) $advance->party_id) {
            throw new VoucherException('party_mismatch', __('petty_cash.errors.party_mismatch'), ['field' => 'advance_id']);
        }

        if ($voucher->voucher_date->toDateString() < $advance->voucher_date->toDateString()) {
            throw new VoucherException('before_advance', __('petty_cash.errors.before_advance', ['date' => \App\Support\Display::date($advance->voucher_date)]), ['field' => 'settled_on']);
        }

        $advanceCode = (string) PettySettings::get('advance_account');
        $notOffered = IncomeExpenseSettings::codes('not_offered.expense');
        $accounts = Account::withoutGlobalScope('business')->where('business_id', $voucher->business_id)
            ->whereIn('id', $lines->pluck('account_id')->filter()->unique()->values()->all())
            ->get()->keyBy(fn (Account $a) => (string) $a->id);

        $costs = 0;
        $returned = 0;
        $returnLines = 0;
        $settledLines = $lines->filter(fn ($l) => $l->line_kind === VoucherLine::ACCOUNT && $accounts->get((string) $l->account_id)?->code === $advanceCode);

        if ($settledLines->count() !== 1 || $settledLines->first()->side !== 'credit') {
            throw new VoucherException('line_count', __('vouchers.errors.line_count'));
        }

        foreach ($this->ofKind($lines, VoucherLine::ACCOUNT) as $line) {
            $account = $accounts->get((string) $line->account_id);

            if ($account?->code === $advanceCode) {
                continue;
            }

            if ($line->side !== 'debit' || ! $account || ! $account->isActive()) {
                throw new VoucherException('account_not_allowed', __('vouchers.errors.account_not_allowed'));
            }

            if ($account->is_payment_account) {
                $returned += (int) $line->amount_paisa;
                $returnLines++;
            } elseif ($account->is_category && $account->account_type === 'expense' && ! in_array($account->code, $notOffered, true)) {
                $costs += (int) $line->amount_paisa;
            } else {
                throw new VoucherException('category_wrong_type', __('petty_cash.errors.not_expense', ['account' => $account->label()]), ['field' => 'lines']);
            }
        }

        $extraLines = $this->ofKind($lines, VoucherLine::PAYMENT);
        $extra = (int) $extraLines->sum('amount_paisa');

        foreach ($extraLines as $line) {
            $this->paymentAccount($voucher, $line->account_id);
        }

        if ($returnLines > 1 || ($returned > 0 && $extra > 0)) {
            throw new VoucherException('return_and_extra', __('petty_cash.errors.return_and_extra'), ['field' => 'returned_amount']);
        }

        $settled = (int) $settledLines->first()->amount_paisa;

        if ($settled !== $costs + $returned - $extra) {
            throw new VoucherException('total_mismatch', __('petty_cash.errors.settled_mismatch'));
        }

        $open = StaffCash::advanceOpen($advance);

        if ($returned > max(0, $open - $costs)) {
            throw new VoucherException('over_return', __('validation.max.numeric', ['attribute' => __('petty_cash.settle.returned_amount'), 'max' => Money::show(max(0, $open - $costs))]), ['field' => 'returned_amount']);
        }

        if ($extra > 0 && $extra !== $costs - $open) {
            throw new VoucherException('extra_mismatch', __('petty_cash.errors.extra_exact', ['amount' => Money::show(max(0, $costs - $open))]), ['field' => 'extra_paid']);
        }

        if ($settled > $open) {
            throw new VoucherException('over_settle', __('petty_cash.errors.above_open', ['amount' => Money::show($open)]), ['field' => 'extra_paid']);
        }
    }

    public function ledgerLines(Voucher $voucher, Collection $lines): array
    {
        $rows = [];
        // Batch 24 (M39.04): a trip and its vehicle belong to the costs only, not to money or to the advance.
        $none = ['operation_id' => null, 'asset_id' => null];
        $money = Account::withoutGlobalScope('business')->where('business_id', $voucher->business_id)->whereIn('id', $lines->pluck('account_id')->filter()->all())->where('is_payment_account', true)->pluck('id')->all();

        foreach ($this->ofKind($lines, VoucherLine::ACCOUNT) as $line) {
            $rows[] = $line->side === 'credit'
                ? ['account' => $line->account_id, 'credit' => (int) $line->amount_paisa, 'party_id' => $voucher->party_id] + $none
                : ['account' => $line->account_id, 'debit' => (int) $line->amount_paisa, 'description' => $line->description ? mb_substr((string) $line->description, 0, 200) : null] + (in_array($line->account_id, $money, true) ? $none : []);
        }

        foreach ($this->ofKind($lines, VoucherLine::PAYMENT) as $line) {
            $rows[] = ['account' => $line->account_id, 'credit' => (int) $line->amount_paisa] + $none;
        }

        return $rows;
    }
}
