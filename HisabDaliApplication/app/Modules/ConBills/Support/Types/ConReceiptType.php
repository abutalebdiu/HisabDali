<?php

namespace App\Modules\ConBills\Support\Types;

use App\Models\Voucher;
use App\Models\VoucherLine;
use App\Modules\ConBills\Support\ConBooks;
use App\Modules\Vouchers\Support\VoucherException;
use Illuminate\Support\Collection;

/**
 * WR · con_receipt (con_receipt.v1, M45.05): the client's money. One account
 * line says what it is for: Cr 1100 (a bill), 2190 (an advance), 1170
 * (retention given back) or 1175 (security given back). The payment lines
 * are the money and the set-offs, which close the sum as money does: 1180,
 * 1185 or 5996 VAT and tax taken off, 1170 kept back, 5994 other. The other
 * way round (batch 29) only for an advance that goes back to the client:
 * Dr 2190 / Cr money. [To confirm with the accountant.] Added by hand (batch 28).
 */
final class ConReceiptType extends ConType
{
    /** An advance goes back: the money goes out. */
    private bool $goesOut = false;

    /** What may be set off, by what the money is for. */
    private const SET_OFFS = [
        ConBooks::DUE => [ConBooks::APART['vat'], ConBooks::APART['tax'], ConBooks::TAKEN, ConBooks::RETENTION, ConBooks::OTHER],
        ConBooks::ADVANCE => [ConBooks::APART['vat'], ConBooks::APART['tax'], ConBooks::TAKEN],
        ConBooks::RETENTION => [ConBooks::APART['vat'], ConBooks::APART['tax'], ConBooks::TAKEN],
        ConBooks::SECURITY => [],
    ];

    public function key(): string
    {
        return 'con_receipt';
    }

    /** The one account line is the whole sum. */
    public function subtotalMode(): string
    {
        return 'all_lines';
    }

    protected function accounts(): array
    {
        return array_fill_keys(array_map('strval', array_keys(self::SET_OFFS)), 'credit');
    }

    protected function moneySide(): ?string
    {
        return $this->goesOut ? 'credit' : 'debit';
    }

    public function ledgerLines(Voucher $voucher, Collection $lines): array
    {
        $this->goesOut = $this->ofKind($lines, VoucherLine::ACCOUNT)->first()?->side === 'debit';

        return parent::ledgerLines($voucher, $lines);
    }

    public function check(Voucher $voucher, Collection $lines): void
    {
        $this->requireKinds($lines, [VoucherLine::ACCOUNT => [1, 1], VoucherLine::PAYMENT => [1, 6]]);
        $this->requirePositive($lines);
        $this->projectOf($voucher);
        $for = $this->ofKind($lines, VoucherLine::ACCOUNT)->first();
        $code = (string) $this->account($voucher, $for->account_id)->code;

        if ($for->side === 'debit') {
            $this->checkGoesOut($voucher, $lines, $code);

            return;
        }

        if ($for->side !== 'credit' || ! isset(self::SET_OFFS[$code])) {
            throw new VoucherException('account_not_allowed', __('vouchers.errors.account_not_allowed'));
        }

        foreach ($this->ofKind($lines, VoucherLine::PAYMENT) as $line) {
            if (! in_array((string) $this->account($voucher, $line->account_id)->code, self::SET_OFFS[$code], true)) {
                $this->paymentAccount($voucher, $line->account_id);
            }
        }

        if ((int) $this->ofKind($lines, VoucherLine::PAYMENT)->sum('amount_paisa') !== (int) $for->amount_paisa) {
            throw new VoucherException('con_sides', __('con_bills.errors.voucher_sides'));
        }
    }

    /** Only an advance, all of it in money of one account. */
    private function checkGoesOut(Voucher $voucher, Collection $lines, string $code): void
    {
        $this->requireKinds($lines, [VoucherLine::ACCOUNT => [1, 1], VoucherLine::PAYMENT => [1, 1]]);
        $code === ConBooks::ADVANCE || throw new VoucherException('account_not_allowed', __('vouchers.errors.account_not_allowed'));
        $money = $this->ofKind($lines, VoucherLine::PAYMENT)->first();
        $this->paymentAccount($voucher, $money->account_id);
        (int) $money->amount_paisa === (int) $this->ofKind($lines, VoucherLine::ACCOUNT)->first()->amount_paisa || throw new VoucherException('con_sides', __('con_bills.errors.voucher_sides'));
    }
}
