<?php

namespace App\Modules\EventCosts\Support;

use App\Models\Voucher;
use App\Models\VoucherLine;
use App\Modules\InputUse\Support\InputUseType;
use App\Modules\Stock\Support\Num;
use App\Modules\Vouchers\Support\VoucherException;
use Illuminate\Support\Collection;

/**
 * AZ · event_use (event_use.v1, M68.04): rice, oil, spices or anything else
 * out of the own stock used at an event. Stock and books move as in input_use
 * (M06.03): each line consume_out at the moving average; Dr 5957 (meta
 * expense_code) with the operation of the event / Cr the stock account of the
 * item. Made and taken back only through EventCosts. [To confirm with the
 * accountant, G4.] Added by hand (batch 40).
 */
final class EventUseType extends InputUseType
{
    public function key(): string
    {
        return 'event_use';
    }

    public function prefix(): string
    {
        return (string) (config('hisabdali.vouchers.prefixes.event_use') ?? 'AZ');
    }

    public function auditPrefix(): string
    {
        return 'service.events.cost.use';
    }

    public function memo(Voucher $voucher): ?string
    {
        $note = trim((string) $voucher->notes);

        return mb_substr(__('vouchers.types.event_use', [], 'bn').' '.$voucher->number.($note !== '' ? ': '.$note : ''), 0, 250);
    }

    public function check(Voucher $voucher, Collection $lines): void
    {
        $this->requireKinds($lines, [VoucherLine::ITEM => [1, 200]]);

        if (! $voucher->operation_id) {
            throw new VoucherException('operation_required', __('event_costs.errors.no_event'));
        }

        foreach ($lines as $line) {
            if (! $line->stock_location_id || Num::parse((string) $line->qty_base, Num::QTY) <= 0) {
                throw new VoucherException('bad_line', __('event_costs.errors.stock_line'));
            }
        }
    }
}
