<?php

namespace App\Modules\CoopSavings\Support\Types;

use App\Models\Voucher;
use App\Models\VoucherLine;
use App\Modules\CoopSavings\Support\Savings;
use App\Modules\Vouchers\Support\BaseVoucherType;
use App\Modules\Vouchers\Support\VoucherException;
use App\Modules\Vouchers\Support\VoucherSettings;
use Illuminate\Support\Collection;

/**
 * GS · coop_saving (coop_saving.v1, M49.02): savings of a member, with a fine
 * when one was paid.
 *
 *     Dr cash, bank or wallet / Cr 2200 the member, Cr 4978 fine
 *     savings from before HisabDali: Dr 3030 / Cr 2200 the member
 *
 * Every line is an account with its side. Added by hand (batch 30).
 */
class CoopSavingType extends BaseVoucherType
{
    public function key(): string
    {
        return 'coop_saving';
    }

    public function auditPrefix(): string
    {
        return 'community.association.'.$this->key();
    }

    /** What somebody saved stays out of the change log (Vouchers::create). */
    public function auditsSum(): bool
    {
        return false;
    }

    public function subtotalMode(): string
    {
        return 'debit_side';
    }

    public function paidOf(Voucher $voucher, Collection $lines): int
    {
        return (int) $lines->where('side', 'debit')->sum('amount_paisa');
    }

    /** @return array<string, string> account code => the side it stands on; money stands on the other one */
    protected function sides(): array
    {
        return [Savings::ACCOUNT => 'credit', Savings::FINES => 'credit', (string) VoucherSettings::get('accounts.opening_equity') => 'debit'];
    }

    protected function moneySide(): string
    {
        return 'debit';
    }

    public function check(Voucher $voucher, Collection $lines): void
    {
        $this->requireKinds($lines, [VoucherLine::ACCOUNT => [2, 5]]);
        $this->requirePositive($lines);
        $wrong = $voucher->party_id === null || $lines->where('side', $this->moneySide())->count() !== 1
            || (int) $lines->where('side', 'debit')->sum('amount_paisa') !== (int) $lines->where('side', 'credit')->sum('amount_paisa');

        if ($wrong) {
            throw new VoucherException('coop_saving_parts', __('coop_savings.errors.voucher_parts'));
        }

        foreach ($lines as $line) {
            $account = $this->account($voucher, $line->account_id);

            if ($account->is_payment_account && $line->side === $this->moneySide()) {
                $this->paymentAccount($voucher, $line->account_id);
            } elseif (($this->sides()[(string) $account->code] ?? null) !== $line->side) {
                throw new VoucherException('account_not_allowed', __('vouchers.errors.account_not_allowed'));
            }
        }
    }

    public function ledgerLines(Voucher $voucher, Collection $lines): array
    {
        return $lines->map(fn (VoucherLine $line) => ['account' => $line->account_id, $line->side => (int) $line->amount_paisa, 'operation_id' => null, 'asset_id' => null, 'description' => $line->description,
            // The fine names the member too, so that the passbook can show it.
            'party_id' => array_key_exists((string) $this->account($voucher, $line->account_id)->code, [Savings::ACCOUNT => 1, Savings::FINES => 1]) ? $voucher->party_id : null])->values()->all();
    }
}
