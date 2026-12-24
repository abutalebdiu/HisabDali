<?php

namespace App\Modules\Family\Support\Types;

use App\Models\Voucher;
use App\Models\VoucherLine;
use App\Modules\Family\Support\FamilyCosts;
use App\Modules\Vouchers\Support\BaseVoucherType;
use Illuminate\Support\Collection;

/**
 * FG · family_give (family_give.v1, M53.02): a member puts money into the
 * common purse:
 *
 *   Dr cash, bank or wallet of the family / Cr 4988 given by members.
 *
 * Who gave stands in family_marks (paid_by). Added by hand (batch 32).
 */
final class FamilyGiveType extends BaseVoucherType
{
    public function key(): string
    {
        return 'family_give';
    }

    public function auditPrefix(): string
    {
        return 'home.family.give';
    }

    public function auditsSum(): bool
    {
        return false;
    }

    public function check(Voucher $voucher, Collection $lines): void
    {
        $this->requireKinds($lines, [VoucherLine::PAYMENT => [1, 1]]);
        $this->requirePositive($lines);
        $this->paymentAccount($voucher, $lines->first()->account_id);
    }

    public function ledgerLines(Voucher $voucher, Collection $lines): array
    {
        $amount = (int) $lines->first()->amount_paisa;

        return [
            ['account' => $lines->first()->account_id, 'debit' => $amount, 'party_id' => null],
            ['account' => FamilyCosts::GIVEN, 'credit' => $amount, 'party_id' => null],
        ];
    }
}
