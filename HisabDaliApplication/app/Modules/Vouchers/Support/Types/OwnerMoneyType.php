<?php

namespace App\Modules\Vouchers\Support\Types;

use App\Models\Voucher;
use App\Models\VoucherLine;
use App\Modules\Vouchers\Support\BaseVoucherType;
use App\Modules\Vouchers\Support\VoucherException;
use App\Modules\Vouchers\Support\VoucherSettings;
use Illuminate\Support\Collection;

/**
 * M13.09 Owner money: the owner puts own money in (meta.direction "in",
 * SRS owner_contribution, number OC-…) or takes money out for the family
 * (meta.direction "out", SRS owner_drawing, number OD-…). One type key
 * owner_money in this build, so both share one list and one screen.
 *
 * Lines: one or more payment lines on active payment accounts. No party,
 * no other lines. Total = paid = Σ payment lines.
 *
 * Posting "owner_contribution.v1": Dr payment account(s) / Cr 3010;
 * "owner_drawing.v1": Dr 3020 / Cr payment account(s). Never in profit.
 */
class OwnerMoneyType extends BaseVoucherType
{
    public const DIRECTIONS = ['in', 'out'];

    public function key(): string
    {
        return 'owner_money';
    }

    public function numberPrefix(Voucher $voucher): string
    {
        return (string) (VoucherSettings::get('owner_money_prefixes.'.self::direction($voucher)) ?? $this->prefix());
    }

    public function postingRule(Voucher $voucher): string
    {
        return self::direction($voucher) === 'in' ? 'owner_contribution.v1' : 'owner_drawing.v1';
    }

    public function auditPrefix(): string
    {
        return 'core.ledger.owner_money';
    }

    public static function direction(Voucher $voucher): string
    {
        return (string) $voucher->metaValue('direction', '');
    }

    public function check(Voucher $voucher, Collection $lines): void
    {
        if (! in_array(self::direction($voucher), self::DIRECTIONS, true)) {
            throw new VoucherException('direction_required', __('owner_money.errors.direction'), ['field' => 'direction']);
        }

        $this->requireKinds($lines, [VoucherLine::PAYMENT => [1, 10]]);
        $this->requirePositive($lines);

        if ($voucher->party_id !== null || $lines->contains(fn ($l) => $l->party_id !== null)) {
            throw new VoucherException('party_not_allowed', __('vouchers.errors.party_not_allowed'));
        }

        foreach ($lines as $line) {
            $this->paymentAccount($voucher, $line->account_id);
        }
    }

    public function ledgerLines(Voucher $voucher, Collection $lines): array
    {
        $in = self::direction($voucher) === 'in';
        $rows = [];

        foreach ($lines as $line) {
            $rows[] = ['account' => $line->account_id, ($in ? 'debit' : 'credit') => (int) $line->amount_paisa];
        }

        $rows[] = ['account' => VoucherSettings::account($in ? 'owner_capital' : 'owner_drawings'), ($in ? 'credit' : 'debit') => (int) $voucher->paid_paisa];

        return $rows;
    }
}
