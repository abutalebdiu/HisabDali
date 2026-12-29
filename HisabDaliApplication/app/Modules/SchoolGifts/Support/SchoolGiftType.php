<?php

namespace App\Modules\SchoolGifts\Support;

use App\Models\Voucher;
use App\Models\VoucherLine;
use App\Modules\Vouchers\Support\BaseVoucherType;
use App\Modules\Vouchers\Support\VoucherException;
use Illuminate\Support\Collection;

/**
 * EN · school_gift (school_gift.v1, M73.05): money given to a school or
 * madrasa. One payment line; meta.kind says what it is:
 *
 *   Dr cash, bank or wallet / Cr 4971 donation, 4974 zakat and fitra or
 *   4983 grant, the giver on the income line.
 *
 * The fund of the header (lillah boarding, orphanage) stands on both lines.
 * Who gave how much is private: the change log does not say the sum.
 * [Accounts to be confirmed with the accountant.] Added by hand (batch 43).
 */
final class SchoolGiftType extends BaseVoucherType
{
    /** kind => account */
    public const ACCOUNTS = ['gift' => '4971', 'zakat' => '4974', 'grant' => '4983'];

    public function key(): string
    {
        return 'school_gift';
    }

    public function auditPrefix(): string
    {
        return 'education.school.gift';
    }

    public function auditsSum(): bool
    {
        return false;
    }

    /** The journal is open to more people than the gifts: words that were written with a gift stay out of it. */
    public function memo(Voucher $voucher): ?string
    {
        return __('vouchers.types.school_gift', [], 'bn').' '.$voucher->number;
    }

    public function check(Voucher $voucher, Collection $lines): void
    {
        $this->requireKinds($lines, [VoucherLine::PAYMENT => [1, 1]]);
        $this->requirePositive($lines);
        $this->paymentAccount($voucher, $lines->first()->account_id);
        $kind = $this->kind($voucher);

        // Everything has a giver, also the one without a name.
        if (! isset(self::ACCOUNTS[$kind]) || $voucher->party_id === null) {
            throw new VoucherException('school_gift_parts', __('school_gifts.errors.parts'));
        }
    }

    public function ledgerLines(Voucher $voucher, Collection $lines): array
    {
        $amount = (int) $lines->first()->amount_paisa;

        return [
            ['account' => $lines->first()->account_id, 'debit' => $amount, 'party_id' => null],
            ['account' => self::ACCOUNTS[$this->kind($voucher)], 'credit' => $amount, 'party_id' => $voucher->party_id],
        ];
    }

    private function kind(Voucher $voucher): string
    {
        return (string) (((array) $voucher->meta)['kind'] ?? '');
    }
}
