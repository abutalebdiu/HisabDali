<?php

namespace App\Modules\Loans\Support\Types;

use App\Models\Account;
use App\Models\Voucher;
use App\Models\VoucherLine;
use App\Modules\Loans\Models\Loan;
use App\Modules\Loans\Support\LoanSettings;
use App\Modules\Loans\Support\Loans;
use App\Modules\Vouchers\Support\BaseVoucherType;
use App\Modules\Vouchers\Support\VoucherException;
use Illuminate\Support\Collection;

/**
 * Shared rules of the four loan vouchers (SRS R1 Part 4b BR-M13.05-02,
 * Part 1 posting rules loan_*.v1). Added by hand.
 *
 * Line shape (the Loans service builds it; the app's sync sends the same):
 *  - one `account` line on the loan account (2100, 2110 or 1120) with the
 *    principal; it carries the loan's party and operation_id. It is what
 *    makes the voucher total, so total = paid = principal (+ interest on
 *    LC) and nothing is ever "due" on a loan voucher;
 *  - `payment` lines on active payment accounts: the money that moved;
 *  - `charge` lines: the fee kept by the lender (LR, 5210, paid from the
 *    loan account, FR-M13.05-03), interest paid (LP, 5210, paid from the
 *    payment account, FR-M13.05-06), a cost of receiving money (LC, 5220);
 *    charges are outside the voucher total (M13.12);
 *  - LC only: an `account` line on 4090 for interest or extra received.
 *    The SRS saves that as a linked income voucher (FR-M13.05-07); this
 *    build keeps it on the LC itself so one voucher and one reversal carry
 *    both (stand-in, written down in the batch report).
 *
 * The header carries operation_id = the loan's operation and party_id =
 * the loan's party; every ledger row names its own dimensions, so the
 * engine's header defaults never put the party on a cash line.
 */
abstract class LoanVoucherType extends BaseVoucherType
{
    /** Batch 30: what a member borrowed from an association stands in its books, never in the change log. */
    private bool $quiet = false;

    /** Batch 32 (M52.04): money lent or borrowed at home: the sum stays out of the change log. */
    private bool $atHome = false;

    /** Batch 42 (M72.03): money given ahead at a brick kiln: no sum in the change log, and a rule of its own for the same reason as a member's loan. */
    private bool $dadon = false;

    public function auditsSum(): bool
    {
        return ! $this->quiet && ! $this->atHome && ! $this->dadon;
    }

    /** Batch 30 (M49.03): a rule of its own for loans of members, so that the pages of the books can keep back who borrowed (SalaryVeil). */
    public function postingRule(Voucher $voucher): string
    {
        return ($this->quiet ? 'coop_' : ($this->dadon ? 'brick_' : '')).parent::postingRule($voucher);
    }

    /** "taken" types (LR, LP) or "given" types (LG, LC). */
    abstract protected function direction(): string;

    /** Side of the loan account: credit (LR, LC) or debit (LP, LG). */
    abstract protected function loanSide(): string;

    /** Line kinds allowed with [min, max] counts. @return array<string, array{0: int, 1: int}> */
    abstract protected function kinds(): array;

    /** Does this voucher take money off the loan (LP, LC)? */
    protected function paysDown(): bool
    {
        return ($this->loanSide() === 'debit') === ($this->direction() === 'taken');
    }

    public function auditPrefix(): string
    {
        return 'core.ledger.loan.'.$this->key();
    }

    public function check(Voucher $voucher, Collection $lines): void
    {
        $loan = $this->loanOf($voucher);
        $this->quiet = $loan->isMemberLoan();
        $this->atHome = $loan->isAtHome();
        $this->dadon = $loan->isDadon();
        $this->requireKinds($lines, $this->kinds());
        $this->requirePositive($lines);

        if ($loan->party_id !== $voucher->party_id) {
            throw new VoucherException('loan_party', __('loans.errors.party_mismatch'), ['field' => 'party_id']);
        }

        $loanAccount = $this->loanAccount($voucher, $loan);
        $principal = 0;
        $interest = 0;

        foreach ($this->ofKind($lines, VoucherLine::ACCOUNT) as $line) {
            $account = $this->account($voucher, $line->account_id);

            if ($account->getKey() === $loanAccount->getKey()) {
                $principal += (int) $line->amount_paisa;
            } elseif ($this->direction() === 'given' && $this->paysDown() && $account->code === LoanSettings::incomeAccount($loan)) {
                $interest += (int) $line->amount_paisa;
            } else {
                throw new VoucherException('account_not_allowed', __('loans.errors.account_not_allowed'));
            }
        }

        // Batch 42 (M72.03): the same whoever makes the voucher (the app's sync).
        if ($loan->isDadon() && $interest > 0) {
            throw new VoucherException('dadon_interest', __('brick_dadons.errors.no_interest'), ['field' => 'interest']);
        }

        $paid = 0;
        foreach ($this->ofKind($lines, VoucherLine::PAYMENT) as $line) {
            $this->paymentAccount($voucher, $line->account_id, $voucher->origin === 'web');
            $paid += (int) $line->amount_paisa;
        }

        if ($paid !== $principal + $interest) {
            throw new VoucherException('loan_lines_unbalanced', __('loans.errors.lines_unbalanced'));
        }

        $charges = 0;
        foreach ($this->ofKind($lines, VoucherLine::CHARGE) as $line) {
            $this->checkCharge($voucher, $loan, $loanAccount, $line);
            $charges += (int) $line->amount_paisa;
        }

        if ($principal + $interest + $charges <= 0) {
            throw new VoucherException('amount_required', __('loans.msg.amount_needed'), ['field' => 'principal']);
        }

        $this->checkLoanState($voucher, $loan, $principal);
    }

    /** A charge line's account and where it was paid from. */
    protected function checkCharge(Voucher $voucher, Loan $loan, Account $loanAccount, VoucherLine $line): void
    {
        $code = $this->account($voucher, $line->account_id)->code;
        $expected = $this->chargeAccountCode();

        if ($expected === null || $code !== $expected) {
            throw new VoucherException('account_not_allowed', __('loans.errors.account_not_allowed'));
        }

        $this->paymentAccount($voucher, $line->paid_from_account_id, $voucher->origin === 'web');
    }

    /** Account code a charge line must use, or null when the type has no charges. */
    protected function chargeAccountCode(): ?string
    {
        return null;
    }

    /**
     * Online, a settled loan takes no new voucher (MSG-M13.05-16) and a
     * principal above the balance is refused (MSG-M13.05-02); from the app's
     * sync both are kept and flagged (FR-M13.05-08, -10).
     */
    protected function checkLoanState(Voucher $voucher, Loan $loan, int $principal): void
    {
        $online = $voucher->origin === 'web';
        $flags = (array) ($voucher->flags ?? []);

        if ($loan->isSettled()) {
            if ($online) {
                throw new VoucherException('closed_operation', __('loans.msg.settled_new_loan', ['code' => $loan->code]));
            }
            $flags[] = 'closed_operation';
        }

        if ($this->paysDown() && $principal > 0) {
            $balance = Loans::balance($loan);

            if ($principal > $balance) {
                if ($online) {
                    throw new VoucherException('more_than_balance', __('loans.msg.more_than_balance', [
                        'code' => $loan->code,
                        'balance' => \App\Support\Display::money(max($balance, 0) / 100),
                    ]), ['field' => 'principal']);
                }
                $flags[] = 'overpaid';
            }
        }

        $voucher->flags = array_values(array_unique($flags));
    }

    public function ledgerLines(Voucher $voucher, Collection $lines): array
    {
        $loan = $this->loanOf($voucher);
        $loanAccount = $this->loanAccount($voucher, $loan);
        $op = $loan->operation_id;
        $none = ['party_id' => null, 'operation_id' => null, 'asset_id' => null];
        $moneyIn = $this->loanSide() === 'credit'; // LR, LC: money comes into a payment account
        $rows = [];
        $loanAmount = 0;
        $interestIncome = 0;

        foreach ($this->ofKind($lines, VoucherLine::ACCOUNT) as $line) {
            if ($line->account_id === $loanAccount->getKey()) {
                $loanAmount += (int) $line->amount_paisa;
            } else {
                $interestIncome += (int) $line->amount_paisa;
            }
        }

        foreach ($this->ofKind($lines, VoucherLine::PAYMENT) as $line) {
            $rows[] = ['account' => $line->account_id, $moneyIn ? 'debit' : 'credit' => (int) $line->amount_paisa, 'description' => $line->description] + $none;
        }

        foreach ($this->ofKind($lines, VoucherLine::CHARGE) as $line) {
            // Interest and charges carry the loan, never a crop cycle (FR-M13.05-18).
            $rows[] = ['account' => $line->account_id, 'debit' => (int) $line->amount_paisa, 'description' => $line->description, 'party_id' => null, 'operation_id' => $op, 'asset_id' => null];

            if ($line->paid_from_account_id === $loanAccount->getKey()) {
                $loanAmount += (int) $line->amount_paisa; // fee kept by the lender: principal = received + fee
            } else {
                $rows[] = ['account' => $line->paid_from_account_id, 'credit' => (int) $line->amount_paisa] + $none;
            }
        }

        if ($loanAmount > 0) {
            $rows[] = ['account' => $loanAccount->getKey(), $this->loanSide() => $loanAmount, 'party_id' => $loan->party_id, 'operation_id' => $op, 'asset_id' => null];
        }

        if ($interestIncome > 0) {
            $rows[] = ['account' => LoanSettings::incomeAccount($loan), 'credit' => $interestIncome, 'party_id' => $loan->party_id, 'operation_id' => $op, 'asset_id' => null];
        }

        return $rows;
    }

    public function memo(Voucher $voucher): ?string
    {
        $loan = Loan::withoutGlobalScope('business')->where('operation_id', $voucher->operation_id)->first();
        $label = __('loans.voucher_types.'.$this->key(), [], 'bn');
        $note = trim((string) $voucher->notes);

        return mb_substr($label.' '.$voucher->number.($loan ? ' · '.$loan->code : '').($note !== '' ? ': '.$note : ''), 0, 250);
    }

    // ------------------------------------------------------------- helpers

    /** The loan the voucher is for: header operation_id, same business, right direction. */
    protected function loanOf(Voucher $voucher): Loan
    {
        $loan = $voucher->operation_id
            ? Loan::withoutGlobalScope('business')->where('business_id', $voucher->business_id)->where('operation_id', $voucher->operation_id)->first()
            : null;

        if (! $loan || LoanSettings::direction($loan->loan_kind) !== $this->direction()) {
            throw new VoucherException('loan_missing', __('loans.errors.loan_missing'), ['field' => 'operation_id']);
        }

        return $loan;
    }

    protected function loanAccount(Voucher $voucher, Loan $loan): Account
    {
        $account = Account::withoutGlobalScope('business')->where('business_id', $voucher->business_id)->where('code', $loan->accountCode())->first();

        if (! $account) {
            throw new VoucherException('account_missing', __('loans.errors.no_account', ['code' => $loan->accountCode()]));
        }

        return $account;
    }
}
