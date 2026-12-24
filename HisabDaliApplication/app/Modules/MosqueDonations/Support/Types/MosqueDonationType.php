<?php

namespace App\Modules\MosqueDonations\Support\Types;

use App\Models\Voucher;
use App\Models\VoucherLine;
use App\Modules\MosqueDonations\Models\MosqueDonation;
use App\Modules\Vouchers\Support\BaseVoucherType;
use App\Modules\Vouchers\Support\VoucherException;
use Illuminate\Support\Collection;

/**
 * MD · mosque_donation (mosque_donation.v1, M48.02): money given to a mosque.
 * One payment line; meta.kind says what it is:
 *
 *   Dr cash, bank or wallet / Cr 4971 gift, 4972 subscription, 4973 box or
 *   4974 zakat and fitra, the giver on the income line (none for a box).
 *
 * Fund and project of the header stand on both lines. Who gave how much is
 * private: the change log does not say the sum. [Accounts to be confirmed
 * with the accountant.] Added by hand (batch 30).
 */
final class MosqueDonationType extends BaseVoucherType
{
    public function key(): string
    {
        return 'mosque_donation';
    }

    public function auditPrefix(): string
    {
        return 'community.mosque.donation';
    }

    public function auditsSum(): bool
    {
        return false;
    }

    /** The journal is open to more people than the gifts: words that were written with a gift stay out of it. */
    public function memo(Voucher $voucher): ?string
    {
        return __('vouchers.types.mosque_donation', [], 'bn').' '.$voucher->number;
    }

    public function check(Voucher $voucher, Collection $lines): void
    {
        $this->requireKinds($lines, [VoucherLine::PAYMENT => [1, 1]]);
        $this->requirePositive($lines);
        $this->paymentAccount($voucher, $lines->first()->account_id);
        $kind = $this->kind($voucher);

        // A box has no giver, everything else has one (also the one without a name).
        if (! isset(MosqueDonation::ACCOUNTS[$kind]) || ($kind === MosqueDonation::BOX) !== ($voucher->party_id === null)) {
            throw new VoucherException('mosque_donation_parts', __('mosque_donations.errors.parts'));
        }
    }

    public function ledgerLines(Voucher $voucher, Collection $lines): array
    {
        $amount = (int) $lines->first()->amount_paisa;

        return [
            ['account' => $lines->first()->account_id, 'debit' => $amount, 'party_id' => null],
            ['account' => MosqueDonation::ACCOUNTS[$this->kind($voucher)], 'credit' => $amount, 'party_id' => $voucher->party_id],
        ];
    }

    private function kind(Voucher $voucher): string
    {
        return (string) (((array) $voucher->meta)['kind'] ?? '');
    }
}
