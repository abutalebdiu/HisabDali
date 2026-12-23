<?php

namespace App\Modules\Vouchers\Support;

use App\Models\Account;
use App\Models\Voucher;
use App\Models\VoucherLine;
use Illuminate\Support\Collection;

/**
 * Defaults for a voucher type: no extra checks, no stock, prefix from
 * VoucherSettings, posting rule "<key>.v1", subtotal over all item and
 * account lines. Small helpers for the checks most types need.
 *
 * Optional hooks the engine calls when present (override them here):
 *  - postingRule(Voucher): string           rule key stored on the entry
 *  - subtotalMode(): string                  'all_lines' or 'debit_side'
 *  - paidOf(Voucher, Collection $lines): int what of the total is paid, instead of the payment lines
 *  - numberPrefix(Voucher): string           prefix for this voucher (OC/OD of owner money)
 *  - auditPrefix(): string                   audit events <prefix>.created / .reversed
 *  - memo(Voucher): ?string                  entry description
 */
abstract class BaseVoucherType implements VoucherType
{
    abstract public function key(): string;

    public function prefix(): string
    {
        return VoucherSettings::prefix($this->key());
    }

    public function numberPrefix(Voucher $voucher): string
    {
        return $this->prefix();
    }

    public function check(Voucher $voucher, Collection $lines): void {}

    public function stockMoves(Voucher $voucher, Collection $lines): array
    {
        return [];
    }

    public function postingRule(Voucher $voucher): string
    {
        return $this->key().'.v1';
    }

    public function subtotalMode(): string
    {
        return 'all_lines';
    }

    public function auditPrefix(): string
    {
        return 'core.ledger.'.$this->key();
    }

    public function memo(Voucher $voucher): ?string
    {
        $label = __('vouchers.types.'.$this->key(), [], 'bn');
        $note = trim((string) $voucher->notes);

        return mb_substr($label.' '.$voucher->number.($note !== '' ? ': '.$note : ''), 0, 250);
    }

    // ------------------------------------------------------------- helpers

    /** Lines of one kind. */
    protected function ofKind(Collection $lines, string $kind): Collection
    {
        return $lines->where('line_kind', $kind)->values();
    }

    /** Refuse kinds the type does not allow, and counts outside [min, max]. @param array<string, array{0:int,1:int}> $allowed */
    protected function requireKinds(Collection $lines, array $allowed): void
    {
        foreach ($lines as $line) {
            if (! isset($allowed[$line->line_kind])) {
                throw new VoucherException('line_kind_not_allowed', __('vouchers.errors.line_kind_not_allowed'));
            }
        }

        foreach ($allowed as $kind => [$min, $max]) {
            $n = $lines->where('line_kind', $kind)->count();

            if ($n < $min || $n > $max) {
                throw new VoucherException('line_count', __('vouchers.errors.line_count'));
            }
        }
    }

    /** The business's account of a line, or a refusal. */
    protected function account(Voucher $voucher, ?string $accountId): Account
    {
        $account = $accountId ? Account::withoutGlobalScope('business')->where('business_id', $voucher->business_id)->find($accountId) : null;

        if (! $account) {
            throw new VoucherException('account_not_allowed', __('vouchers.errors.account_not_allowed'));
        }

        return $account;
    }

    /** An active payment account (cash, bank, wallet) of the business. */
    protected function paymentAccount(Voucher $voucher, ?string $accountId, bool $mustBeActive = true): Account
    {
        $account = $this->account($voucher, $accountId);

        if (! $account->is_payment_account || ($mustBeActive && ! $account->isActive())) {
            throw new VoucherException('not_payment_account', __('vouchers.errors.not_payment_account'));
        }

        return $account;
    }

    /** Every amount above zero. */
    protected function requirePositive(Collection $lines): void
    {
        foreach ($lines as $line) {
            if ((int) $line->amount_paisa <= 0) {
                throw new VoucherException('amount_required', __('vouchers.errors.amount_required'));
            }
        }
    }

    /** Charge lines: Dr the charge account / Cr where it was paid from (FR-M13.12-10), as Posting list rows. */
    protected function chargeRows(Collection $lines): array
    {
        $rows = [];

        foreach ($this->ofKind($lines, VoucherLine::CHARGE) as $line) {
            $rows[] = ['account' => $line->account_id, 'debit' => (int) $line->amount_paisa, 'description' => $line->description];
            $rows[] = ['account' => $line->paid_from_account_id, 'credit' => (int) $line->amount_paisa];
        }

        return $rows;
    }
}
