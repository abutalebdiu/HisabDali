<?php

namespace App\Modules\Vouchers\Support\Types;

use App\Models\Account;
use App\Models\Voucher;
use App\Models\VoucherLine;
use App\Modules\Vouchers\Support\BaseVoucherType;
use App\Modules\Vouchers\Support\VoucherException;
use App\Modules\Vouchers\Support\VoucherSettings;
use Illuminate\Support\Collection;

/**
 * M13.08 Opening balance: what the business had and owed on the day it
 * starts its books (SRS R1 Part 4b FR-M13.08-02, -05, BR-M13.08-01, -03).
 *
 * Lines: account lines only, each with side debit or credit and its
 * amount (the difference real − book worked out by OpeningBalances). Item
 * lines stay with the stock opening of M09.01 (Stock module), so they are
 * refused here. Allowed accounts: payment accounts (credit only for a bank,
 * an overdraft) and the party accounts of vouchers.opening_party_codes
 * (1100, 1110, 2010, 2020) with their party; loan accounts (loan_given,
 * loan) only with the loan's operation_id (the loan form of M13.05).
 * One line per (account, party).
 *
 * Posting "opening_balance.v1": each line on its side with its party; the
 * net goes to 3030 (credit when the lines are more debit, debit otherwise).
 * Subtotal = Σ debit-side lines (FR-M13.08-07).
 */
class OpeningBalanceType extends BaseVoucherType
{
    public function key(): string
    {
        return 'opening_balance';
    }

    public function subtotalMode(): string
    {
        return 'debit_side';
    }

    public function auditPrefix(): string
    {
        return 'core.ledger.opening';
    }

    public function check(Voucher $voucher, Collection $lines): void
    {
        $this->requireKinds($lines, [VoucherLine::ACCOUNT => [1, (int) VoucherSettings::get('max_lines')]]);
        $this->requirePositive($lines);
        $seen = [];

        foreach ($lines as $line) {
            if (! in_array($line->side, ['debit', 'credit'], true)) {
                throw new VoucherException('bad_side', __('vouchers.errors.bad_side'));
            }

            $account = $this->account($voucher, $line->account_id);
            self::allowed($account, $line->side, $line->party_id, $line->operation_id);

            $key = $line->account_id.'|'.($line->party_id ?? '');
            if (isset($seen[$key])) {
                throw new VoucherException('duplicate_row', __('opening_balances.errors.duplicate_row'));
            }
            $seen[$key] = true;
        }
    }

    /** Refuse an account, side or party BR-M13.08-01 does not allow on an opening row. */
    public static function allowed(Account $account, string $side, ?string $partyId, ?string $operationId = null): void
    {
        if (! $account->isActive()) {
            throw new VoucherException('account_not_allowed', __('opening_balances.errors.account_not_allowed'));
        }

        if ($account->is_payment_account) {
            if ($side === 'credit' && $account->subtype !== 'bank') {
                throw new VoucherException('side_not_allowed', __('opening_balances.errors.side_not_allowed'));
            }

            return;
        }

        if (in_array($account->subtype, ['loan', 'loan_given'], true)) {
            if ($operationId === null) {
                throw new VoucherException('loan_via_m13_05', __('opening_balances.errors.loan_via_loans'));
            }
        } elseif (! in_array($account->code, (array) VoucherSettings::get('opening_party_codes'), true)) {
            throw new VoucherException('account_not_allowed', __('opening_balances.errors.account_not_allowed'));
        }

        if ($account->requires_party && $partyId === null) {
            throw new VoucherException('party_needed', __('opening_balances.errors.party_needed'));
        }
    }

    public function ledgerLines(Voucher $voucher, Collection $lines): array
    {
        $rows = [];
        $net = 0;

        foreach ($lines as $line) {
            $amount = (int) $line->amount_paisa;
            $rows[] = ['account' => $line->account_id, $line->side => $amount, 'party_id' => $line->party_id,
                'operation_id' => $line->operation_id, 'description' => $line->description];
            $net += $line->side === 'debit' ? $amount : -$amount;
        }

        if ($net !== 0) {
            $rows[] = ['account' => VoucherSettings::account('opening_equity'), $net > 0 ? 'credit' : 'debit' => abs($net)];
        }

        return $rows;
    }
}
