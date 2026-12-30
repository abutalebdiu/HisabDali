<?php

namespace App\Modules\MedReturns\Support;

use App\Models\Voucher;
use App\Models\VoucherLine;
use App\Modules\InputUse\Support\InputUseType;
use App\Modules\Stock\Support\Num;
use App\Modules\Vouchers\Support\VoucherException;
use Illuminate\Support\Collection;

/**
 * RK · med_return (med_return.v1, M83.04): medicine given to its company to
 * be taken back or exchanged. It has left the shop and is not lost yet:
 *
 *   each line   purchase_return_out of the named lot at the moving average
 *   Dr 1195 the company (meta expense_code) / Cr the stock account of the item
 *
 * Only Returns writes it. [To confirm with the accountant, G4.] Added by hand
 * (batch 46).
 */
final class MedReturnType extends InputUseType
{
    public const WAITS = '1195';

    public function key(): string
    {
        return 'med_return';
    }

    public function prefix(): string
    {
        return (string) (config('hisabdali.vouchers.prefixes.med_return') ?? 'RK');
    }

    public function auditPrefix(): string
    {
        return 'commerce.pharmacy.return.given';
    }

    public function memo(Voucher $voucher): ?string
    {
        $note = trim((string) $voucher->notes);

        return mb_substr(__('vouchers.types.med_return', [], 'bn').' '.$voucher->number.($note !== '' ? ': '.$note : ''), 0, 250);
    }

    public function check(Voucher $voucher, Collection $lines): void
    {
        $this->requireKinds($lines, [VoucherLine::ITEM => [1, 200]]);

        if ($voucher->party_id === null) {
            throw new VoucherException('party_required', __('med_returns.errors.party'), ['field' => 'party_id']);
        }

        foreach ($lines as $line) {
            if (! $line->stock_location_id || blank(data_get($line->meta, 'lot_id')) || Num::parse((string) $line->qty_base, Num::QTY) <= 0) {
                throw new VoucherException('bad_line', __('med_returns.errors.stock_line'));
            }
        }
    }

    public function stockMoves(Voucher $voucher, Collection $lines): array
    {
        return array_map(fn (array $move) => ['type' => 'purchase_return_out'] + $move, parent::stockMoves($voucher, $lines));
    }

    public function ledgerLines(Voucher $voucher, Collection $lines): array
    {
        return array_map(fn (array $row) => $row['account'] === self::WAITS ? ['party_id' => $voucher->party_id] + $row : $row, parent::ledgerLines($voucher, $lines));
    }
}
