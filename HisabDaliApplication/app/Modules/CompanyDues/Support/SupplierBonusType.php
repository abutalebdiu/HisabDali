<?php

namespace App\Modules\CompanyDues\Support;

use App\Models\Voucher;
use App\Models\VoucherLine;
use App\Modules\Vouchers\Support\BaseVoucherType;
use App\Modules\Vouchers\Support\VoucherException;
use Illuminate\Support\Collection;

/**
 * KB · supplier_bonus (supplier_bonus.v1, M60.03): commission or a bonus a
 * company gives its dealer for what was bought, written off what the dealer
 * owes it. No money moves. A bonus paid in cash is an ordinary income.
 *
 *   Dr 2010 (company)     the dealer owes so much less (payment line)
 *   Cr 4993               commission and bonus of companies (account line)
 *
 * Only CompanyDues writes it. [To confirm with the accountant, G4: income, or
 * a lower cost of the goods.] Added by hand (batch 36).
 */
final class SupplierBonusType extends BaseVoucherType
{
    public const OWED = '2010';

    public const INCOME = '4993';

    public function key(): string
    {
        return 'supplier_bonus';
    }

    public function auditPrefix(): string
    {
        return 'core.purchase.supplier_bonus';
    }

    public function check(Voucher $voucher, Collection $lines): void
    {
        $this->requireKinds($lines, [VoucherLine::ACCOUNT => [1, 1], VoucherLine::PAYMENT => [1, 1]]);
        $this->requirePositive($lines);

        if ($voucher->party_id === null) {
            throw new VoucherException('party_required', __('company_dues.errors.party'), ['field' => 'party_id']);
        }

        [$income, $owed] = [$lines->firstWhere('line_kind', VoucherLine::ACCOUNT), $lines->firstWhere('line_kind', VoucherLine::PAYMENT)];

        if ($this->account($voucher, $income->account_id)->code !== self::INCOME || $this->account($voucher, $owed->account_id)->code !== self::OWED) {
            throw new VoucherException('account_not_allowed', __('vouchers.errors.account_not_allowed'));
        }
        if ((int) $income->amount_paisa !== (int) $owed->amount_paisa) {
            throw new VoucherException('total_mismatch', __('company_dues.errors.total'));
        }
    }

    public function ledgerLines(Voucher $voucher, Collection $lines): array
    {
        [$income, $owed] = [$lines->firstWhere('line_kind', VoucherLine::ACCOUNT), $lines->firstWhere('line_kind', VoucherLine::PAYMENT)];

        return [
            ['account' => $owed->account_id, 'debit' => (int) $owed->amount_paisa, 'party_id' => $voucher->party_id, 'asset_id' => null, 'operation_id' => null],
            ['account' => $income->account_id, 'credit' => (int) $income->amount_paisa, 'party_id' => null, 'asset_id' => null, 'operation_id' => null],
        ];
    }
}
