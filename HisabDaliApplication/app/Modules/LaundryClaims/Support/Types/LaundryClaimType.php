<?php

namespace App\Modules\LaundryClaims\Support\Types;

use App\Models\Voucher;
use App\Models\VoucherLine;
use App\Modules\Vouchers\Support\BaseVoucherType;
use App\Modules\Vouchers\Support\VoucherException;
use Illuminate\Support\Collection;

/**
 * LM · laundry_claim (laundry_claim.v1, M43.05): what a laundry pays for
 * clothes that cannot be found or were spoilt:
 *
 *   Dr 5991 / Cr money; what is not paid in money: Cr 1100 of the customer
 *   (less is owed, or it counts for the next bill).
 *
 * [To confirm with the accountant, G4.] Added by hand (batch 27).
 */
final class LaundryClaimType extends BaseVoucherType
{
    public const COST = '5991';

    public const DUE = '1100';

    public function key(): string
    {
        return 'laundry_claim';
    }

    public function auditPrefix(): string
    {
        return 'service.laundry.claim_payment';
    }

    public function check(Voucher $voucher, Collection $lines): void
    {
        $this->requireKinds($lines, [VoucherLine::ACCOUNT => [1, 1], VoucherLine::PAYMENT => [0, 10]]);
        $this->requirePositive($lines);
        $cost = $this->ofKind($lines, VoucherLine::ACCOUNT)->first();

        if ($this->account($voucher, $cost->account_id)->code !== self::COST || $cost->side !== 'debit') {
            throw new VoucherException('account_not_allowed', __('vouchers.errors.account_not_allowed'));
        }

        foreach ($this->ofKind($lines, VoucherLine::PAYMENT) as $line) {
            $this->paymentAccount($voucher, $line->account_id);
        }

        if ($this->rest($lines) > 0 && $voucher->party_id === null) {
            throw new VoucherException('laundry_party', __('laundry_claims.errors.credit_party'));
        }
    }

    public function ledgerLines(Voucher $voucher, Collection $lines): array
    {
        $rows = $lines->map(fn (VoucherLine $l) => ['account' => $l->account_id, $l->line_kind === VoucherLine::PAYMENT ? 'credit' : 'debit' => (int) $l->amount_paisa, 'party_id' => null, 'asset_id' => null, 'operation_id' => null])->values()->all();

        if (($rest = $this->rest($lines)) > 0) {
            $rows[] = ['account' => self::DUE, 'credit' => $rest, 'party_id' => $voucher->party_id, 'asset_id' => null, 'operation_id' => null];
        }

        return $rows;
    }

    /** What is not paid in money (never below zero: the engine refuses more money than the sum). */
    private function rest(Collection $lines): int
    {
        return (int) $this->ofKind($lines, VoucherLine::ACCOUNT)->sum('amount_paisa') - (int) $this->ofKind($lines, VoucherLine::PAYMENT)->sum('amount_paisa');
    }
}
