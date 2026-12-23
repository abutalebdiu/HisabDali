<?php

namespace App\Modules\PressStock\Support\Types;

use App\Models\Voucher;
use App\Models\VoucherLine;
use App\Modules\InputUse\Support\InputUseType;
use App\Modules\PressJobs\Models\PressJob;
use App\Modules\Stock\Support\Num;
use App\Modules\Vouchers\Support\VoucherException;
use Illuminate\Support\Collection;

/**
 * WU · press_use (press_use.v1, M46.04): paper and ink used on a printing
 * job. Stock and books move as in input_use (M06.03): each line consume_out
 * at the moving average; Dr 5966 with the job as operation / Cr the stock
 * account of the item. Made through Support\PaperUse; a reversal from the
 * general page is followed by UseKeeper. Added by hand (batch 29).
 */
final class PressUseType extends InputUseType
{
    public const COST = '5966';

    public function key(): string
    {
        return 'press_use';
    }

    public function prefix(): string
    {
        return (string) (config('hisabdali.vouchers.prefixes.press_use') ?? 'WU');
    }

    public function auditPrefix(): string
    {
        return 'service.press.stock.voucher';
    }

    public function memo(Voucher $voucher): ?string
    {
        $note = trim((string) $voucher->notes);

        return mb_substr(__('vouchers.types.press_use', [], 'bn').' '.$voucher->number.($note !== '' ? ': '.$note : ''), 0, 250);
    }

    public function check(Voucher $voucher, Collection $lines): void
    {
        $this->requireKinds($lines, [VoucherLine::ITEM => [1, 200]]);

        if (! $voucher->operation_id || ! PressJob::query()->withoutGlobalScope('business')->where('business_id', $voucher->business_id)->whereKey($voucher->operation_id)->exists()) {
            throw new VoucherException('operation_required', __('press_stock.errors.job_needed'));
        }

        foreach ($lines as $line) {
            if (! $line->stock_location_id || Num::parse((string) $line->qty_base, Num::QTY) <= 0 || data_get($line->meta, 'expense_code') !== self::COST) {
                throw new VoucherException('bad_line', __('press_stock.errors.bad_line'));
            }
        }
    }
}
