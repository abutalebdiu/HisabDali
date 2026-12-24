<?php

namespace App\Modules\Family\Support\Types;

use App\Models\Voucher;
use App\Models\VoucherLine;
use App\Modules\Family\Support\FamilyCosts;
use App\Modules\Vouchers\Support\BaseVoucherType;
use App\Modules\Vouchers\Support\VoucherException;
use Illuminate\Support\Collection;

/**
 * FA · family_cost (family_cost.v1, M53.02): a cost of the family that a
 * member paid from the own pocket. The family's cash does not move:
 *
 *   Dr heading of the cost / Cr 4988 given by members.
 *
 * Who paid and for whom stands in family_marks, not in the books. Added by
 * hand (batch 32).
 */
final class FamilyCostType extends BaseVoucherType
{
    public function key(): string
    {
        return 'family_cost';
    }

    public function auditPrefix(): string
    {
        return 'home.family.cost';
    }

    public function auditsSum(): bool
    {
        return false;
    }

    /** Paid at once, by a member: nothing stays owed. */
    public function paidOf(Voucher $voucher, Collection $lines): int
    {
        return (int) $lines->sum('amount_paisa');
    }

    public function check(Voucher $voucher, Collection $lines): void
    {
        $this->requireKinds($lines, [VoucherLine::ACCOUNT => [1, 50]]);
        $this->requirePositive($lines);

        foreach ($lines as $line) {
            $account = $this->account($voucher, $line->account_id);

            if ($account->account_type !== 'expense' || ! $account->isActive()) {
                throw new VoucherException('account_not_allowed', __('vouchers.errors.account_not_allowed'));
            }
        }
    }

    public function ledgerLines(Voucher $voucher, Collection $lines): array
    {
        $rows = $lines->map(fn (VoucherLine $line) => ['account' => $line->account_id, 'debit' => (int) $line->amount_paisa, 'party_id' => null, 'description' => $line->description])->values()->all();
        $rows[] = ['account' => FamilyCosts::GIVEN, 'credit' => (int) $lines->sum('amount_paisa'), 'party_id' => null];

        return $rows;
    }
}
