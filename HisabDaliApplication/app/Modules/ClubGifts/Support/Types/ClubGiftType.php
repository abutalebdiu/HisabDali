<?php

namespace App\Modules\ClubGifts\Support\Types;

use App\Models\Voucher;
use App\Models\VoucherLine;
use App\Modules\ClubGifts\Models\ClubGift;
use App\Modules\ClubGifts\Support\Foreign;
use App\Modules\ClubPeople\Support\ClubException;
use App\Modules\Vouchers\Support\BaseVoucherType;
use App\Modules\Vouchers\Support\VoucherException;
use Illuminate\Support\Collection;

/**
 * NC · club_gift (club_gift.v1, M51.01, M51.02): money given to a club, NGO
 * or trust. One payment line; meta.kind says what it is:
 *
 *   Dr cash, bank or wallet / Cr 4972 subscription, 4977 admission fee, 4971
 *   donation, 4983 grant or 4984 foreign grant, the giver on the income line.
 *
 * Money from abroad is refused here too while that part is shut or a paper is
 * missing (Support\Foreign), so no other door writes it; meta then holds the
 * approval of the project. Who gave how much is private: the change log does
 * not say the sum. [Accounts to be confirmed with the accountant.] Added by
 * hand (batch 31).
 */
final class ClubGiftType extends BaseVoucherType
{
    public function key(): string
    {
        return 'club_gift';
    }

    public function auditPrefix(): string
    {
        return 'community.club.gift';
    }

    public function auditsSum(): bool
    {
        return false;
    }

    /** The journal is open to more people than the gifts: words that were written with a gift stay out of it. */
    public function memo(Voucher $voucher): ?string
    {
        return __('vouchers.types.club_gift', [], 'bn').' '.$voucher->number;
    }

    public function check(Voucher $voucher, Collection $lines): void
    {
        $this->requireKinds($lines, [VoucherLine::PAYMENT => [1, 1]]);
        $this->requirePositive($lines);
        $this->paymentAccount($voucher, $lines->first()->account_id);

        if (! isset(ClubGift::ACCOUNTS[$this->kind($voucher)]) || $voucher->party_id === null) {
            throw new VoucherException('club_gift_parts', __('club_gifts.errors.parts'));
        }

        try {
            Foreign::guardVoucher($voucher, $this->kind($voucher), (string) $lines->first()->account_id);
        } catch (ClubException $e) {
            throw new VoucherException('club_gift_'.$e->reason, $e->userMessage(), ['field' => $e->field]);
        }
    }

    public function ledgerLines(Voucher $voucher, Collection $lines): array
    {
        $amount = (int) $lines->first()->amount_paisa;

        return [
            ['account' => $lines->first()->account_id, 'debit' => $amount, 'party_id' => null],
            ['account' => ClubGift::ACCOUNTS[$this->kind($voucher)], 'credit' => $amount, 'party_id' => $voucher->party_id],
        ];
    }

    private function kind(Voucher $voucher): string
    {
        return (string) (((array) $voucher->meta)['kind'] ?? '');
    }
}
