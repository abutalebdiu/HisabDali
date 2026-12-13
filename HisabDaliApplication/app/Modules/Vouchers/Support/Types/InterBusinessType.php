<?php

namespace App\Modules\Vouchers\Support\Types;

use App\Models\Voucher;
use App\Models\VoucherLine;
use App\Modules\Vouchers\Support\BaseVoucherType;
use App\Modules\Vouchers\Support\VoucherException;
use App\Modules\Vouchers\Support\VoucherSettings;
use Illuminate\Support\Collection;

/**
 * M13.09 Money between two businesses of the same owner (SRS R1 Part 4b
 * FR-M13.09-05 to -10, BR-M13.09-01). Always a pair: one voucher in each
 * business, the same pair_id, counterpart_business_id = the other business.
 * Made only by App\Modules\Vouchers\Support\InterBusiness::send(), which
 * checks the owner of both and writes both in one transaction.
 *
 * meta.direction "sent" (giving business) or "received". One payment line.
 * Posting "inter_business.v1": sent Dr 3040 / Cr payment account;
 * received Dr payment account / Cr 3040.
 */
class InterBusinessType extends BaseVoucherType
{
    public const DIRECTIONS = ['sent', 'received'];

    public function key(): string
    {
        return 'inter_business';
    }

    public function auditPrefix(): string
    {
        return 'core.ledger.inter_business';
    }

    public static function direction(Voucher $voucher): string
    {
        return (string) $voucher->metaValue('direction', '');
    }

    public function check(Voucher $voucher, Collection $lines): void
    {
        if (! in_array(self::direction($voucher), self::DIRECTIONS, true) || $voucher->pair_id === null || $voucher->counterpart_business_id === null) {
            throw new VoucherException('pair_required', __('owner_money.errors.pair_required'));
        }

        if ($voucher->counterpart_business_id === $voucher->business_id) {
            throw new VoucherException('same_business', __('owner_money.errors.same_business'), ['field' => 'counterpart_business_id']);
        }

        $this->requireKinds($lines, [VoucherLine::PAYMENT => [1, 1]]);
        $this->requirePositive($lines);
        $this->paymentAccount($voucher, $lines->first()->account_id);
    }

    public function ledgerLines(Voucher $voucher, Collection $lines): array
    {
        $line = $lines->first();
        $sent = self::direction($voucher) === 'sent';
        $amount = (int) $line->amount_paisa;

        return [
            ['account' => VoucherSettings::account('inter_business'), ($sent ? 'debit' : 'credit') => $amount],
            ['account' => $line->account_id, ($sent ? 'credit' : 'debit') => $amount],
        ];
    }
}
