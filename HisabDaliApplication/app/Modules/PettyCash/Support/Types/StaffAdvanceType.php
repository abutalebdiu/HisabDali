<?php

namespace App\Modules\PettyCash\Support\Types;

use App\Models\Voucher;
use App\Models\VoucherLine;
use App\Modules\PettyCash\Support\PettySettings;
use App\Modules\PettyCash\Support\StaffCash;
use App\Modules\Vouchers\Support\BaseVoucherType;
use App\Modules\Vouchers\Support\VoucherException;
use Illuminate\Support\Collection;

/**
 * M13.17 Staff advance স্টাফকে অগ্রিম (key staff_advance, prefix SV), SRS R1
 * Part 7 §7.6 and "What changes elsewhere": module core.ledger, party
 * required. Posting rule staff_advance.v1 (BR-M13.17-01):
 *
 *   Dr 1130 স্টাফের হাতে অগ্রিম, with the staff party   the amount
 *   Cr the from-account (petty cash, cash, bank ...)     the amount
 *
 * Lines: one account line on 1130 (side debit) and one payment line, both
 * the amount, so total = paid and due = 0. The purpose is the voucher's
 * notes. Register in config hisabdali.vouchers.types (batch report).
 * Added by hand.
 */
class StaffAdvanceType extends BaseVoucherType
{
    public function key(): string
    {
        return 'staff_advance';
    }

    public function prefix(): string
    {
        return PettySettings::prefix($this->key());
    }

    public function auditPrefix(): string
    {
        return 'core.ledger.staff.advance';
    }

    public function memo(Voucher $voucher): ?string
    {
        $party = $voucher->party_id ? (string) $voucher->party()->withoutGlobalScope('business')->value('name') : '';

        return mb_substr(__('petty_cash.memo.advance', ['number' => (string) $voucher->number, 'name' => $party, 'purpose' => (string) $voucher->notes], 'bn'), 0, 250);
    }

    public function check(Voucher $voucher, Collection $lines): void
    {
        $this->requireKinds($lines, [VoucherLine::ACCOUNT => [1, 1], VoucherLine::PAYMENT => [1, 1]]);
        $this->requirePositive($lines);

        if (! $voucher->party_id || StaffCash::staffParty((string) $voucher->business_id, (string) $voucher->party_id) === null) {
            throw new VoucherException('party_required', __('petty_cash.errors.not_staff'), ['field' => 'party_id']);
        }

        $advance = $this->ofKind($lines, VoucherLine::ACCOUNT)->first();
        $from = $this->ofKind($lines, VoucherLine::PAYMENT)->first();

        if ($this->account($voucher, $advance->account_id)->code !== (string) PettySettings::get('advance_account') || ($advance->side ?? 'debit') !== 'debit') {
            throw new VoucherException('account_not_allowed', __('vouchers.errors.account_not_allowed'));
        }

        $this->paymentAccount($voucher, $from->account_id);

        if ((int) $advance->amount_paisa !== (int) $from->amount_paisa) {
            throw new VoucherException('amounts_differ', __('vouchers.errors.amounts_differ'));
        }
    }

    public function ledgerLines(Voucher $voucher, Collection $lines): array
    {
        $advance = $this->ofKind($lines, VoucherLine::ACCOUNT)->first();
        $from = $this->ofKind($lines, VoucherLine::PAYMENT)->first();

        return [
            ['account' => $advance->account_id, 'debit' => (int) $advance->amount_paisa, 'party_id' => $voucher->party_id,
                'description' => mb_substr((string) $voucher->notes, 0, 200) ?: null, 'operation_id' => null, 'asset_id' => null],
            ['account' => $from->account_id, 'credit' => (int) $from->amount_paisa, 'operation_id' => null, 'asset_id' => null],
        ];
    }
}
