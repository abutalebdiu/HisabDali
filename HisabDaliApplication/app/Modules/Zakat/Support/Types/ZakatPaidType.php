<?php

namespace App\Modules\Zakat\Support\Types;

use App\Models\Voucher;
use App\Models\VoucherLine;
use App\Modules\Vouchers\Support\BaseVoucherType;
use App\Modules\Vouchers\Support\VoucherException;
use App\Modules\Vouchers\Support\VoucherSettings;
use Illuminate\Support\Collection;

/**
 * ZK · zakat_paid (zakat_paid.v1, M13.19): zakat given out of the money of
 * the business. The owner gives it, so it is the owner's drawing and never
 * an expense.
 *
 *   Dr 3020 Owner drawings / Cr the money accounts
 *
 * [To confirm with the accountant, G4.] Added by hand (batch 26).
 */
final class ZakatPaidType extends BaseVoucherType
{
    public function key(): string
    {
        return 'zakat_paid';
    }

    public function auditPrefix(): string
    {
        return 'core.ledger.zakat_paid';
    }

    /** How much somebody gives is a private matter: the audit log says that a voucher was written, not the sum. */
    public function auditsSum(): bool
    {
        return false;
    }

    public function check(Voucher $voucher, Collection $lines): void
    {
        $this->requireKinds($lines, [VoucherLine::PAYMENT => [1, 10]]);
        $this->requirePositive($lines);

        if ($voucher->party_id !== null || $lines->contains(fn (VoucherLine $l) => $l->party_id !== null)) {
            throw new VoucherException('party_not_allowed', __('vouchers.errors.party_not_allowed'));
        }

        foreach ($lines as $line) {
            $this->paymentAccount($voucher, $line->account_id);
        }
    }

    public function ledgerLines(Voucher $voucher, Collection $lines): array
    {
        return [
            ['account' => VoucherSettings::account('owner_drawings'), 'debit' => (int) $voucher->paid_paisa],
            ...$lines->map(fn (VoucherLine $l) => ['account' => $l->account_id, 'credit' => (int) $l->amount_paisa])->values()->all(),
        ];
    }
}
