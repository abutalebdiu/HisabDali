<?php

namespace App\Modules\FreeInvoices\Support\Types;

use App\Models\Voucher;
use App\Models\VoucherLine;
use App\Modules\FreeInvoices\Support\ClientBooks;
use App\Modules\Vouchers\Support\BaseVoucherType;
use App\Modules\Vouchers\Support\VoucherException;
use Illuminate\Support\Collection;

/**
 * M47.02 What the two vouchers of a freelancer's invoices share: the header
 * names the client, every line is an account with its side, both sides are
 * written out. 1100 and 2190 carry the client; every line but money, wallets
 * and tax the project it belongs to. Added by hand (batch 29).
 */
abstract class FreeType extends BaseVoucherType
{
    /** @return array<string, list<string>> account code => the sides it may stand on */
    abstract protected function accounts(): array;

    /** May cash, a bank or bKash stand here? */
    abstract protected function takesMoney(): bool;

    public function auditPrefix(): string
    {
        return 'service.freelance.'.$this->key();
    }

    public function subtotalMode(): string
    {
        return 'debit_side';
    }

    /** Money is an account line here, so the type says itself that nothing is left open. */
    public function paidOf(Voucher $voucher, Collection $lines): int
    {
        return (int) $lines->where('side', 'debit')->sum('amount_paisa');
    }

    public function check(Voucher $voucher, Collection $lines): void
    {
        $this->requireKinds($lines, [VoucherLine::ACCOUNT => [2, 400]]);
        $this->requirePositive($lines);

        if ($voucher->party_id === null) {
            throw new VoucherException('free_client', __('free_invoices.errors.voucher_client'));
        }

        foreach ($lines as $line) {
            $account = $this->account($voucher, $line->account_id);

            if ($account->is_payment_account) {
                $this->takesMoney() ? $this->paymentAccount($voucher, $line->account_id) : throw new VoucherException('account_not_allowed', __('vouchers.errors.account_not_allowed'));
            } elseif (! in_array($line->side, $this->accounts()[(string) $account->code] ?? [], true)) {
                throw new VoucherException('account_not_allowed', __('vouchers.errors.account_not_allowed'));
            }
        }

        if ((int) $lines->where('side', 'debit')->sum('amount_paisa') !== (int) $lines->where('side', 'credit')->sum('amount_paisa')) {
            throw new VoucherException('free_sides', __('free_invoices.errors.voucher_sides'));
        }
    }

    public function ledgerLines(Voucher $voucher, Collection $lines): array
    {
        return $lines->map(function (VoucherLine $line) use ($voucher) {
            $account = $this->account($voucher, $line->account_id);

            return ['account' => $line->account_id, $line->side => (int) $line->amount_paisa, 'asset_id' => null, 'party_id' => in_array((string) $account->code, ClientBooks::WITH_PARTY, true) ? $voucher->party_id : null,
                'operation_id' => $line->operation_id, 'description' => $line->description];
        })->values()->all();
    }
}
