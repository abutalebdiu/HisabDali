<?php

namespace App\Modules\Serials\Support;

use App\Models\Voucher;
use App\Modules\Serials\Models\SerialMove;

/** M63.01 The numbers that stand under the lines of a memo, a receipt or a return, as they were on that day. Added by hand (batch 38). */
final class LineNumbers
{
    /** @return array<string, list<string>> by voucher line */
    public static function of(?Voucher $v): array
    {
        if ($v === null || ! in_array($v->voucher_type, ['sale', 'sale_return', 'purchase_return'], true)) {
            return [];
        }

        return SerialMove::query()->withoutGlobalScope('business')->where('voucher_id', $v->getKey())->whereNull('undone_at')->whereNotNull('voucher_line_id')->orderBy('id')->toBase()->get(['voucher_line_id', 'number'])
            ->groupBy('voucher_line_id')->map(fn ($of) => $of->pluck('number')->all())->all();
    }
}
