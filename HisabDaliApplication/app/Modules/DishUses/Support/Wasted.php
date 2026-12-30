<?php

namespace App\Modules\DishUses\Support;

use App\Models\Business;
use App\Models\Voucher;
use App\Modules\DishUses\Models\RestUse;
use Illuminate\Support\Facades\DB;

/**
 * M82.03, M82.04 The raw material of food that was thrown away, and what the
 * material of a sale did cost: the two doors of this module for the pages of
 * waste, bills and the close of the day. Added by hand (batch 46).
 */
final class Wasted
{
    /** Thrown away goes to 5230, the account of spoilt goods. */
    public const ACCOUNT = '5230';

    /**
     * Food that was cooked and not sold: its raw material leaves the stock
     * (Dr 5230). Null when nothing left it: no dish has a recipe, cutting by
     * recipe is off, or the stock has none of it; what the stock does not have
     * waits as with a sale. A form sent twice ($formKey) does it once and gives
     * the same voucher. Take it back with undo() and the same key, since there
     * can be a waiting part without any voucher.
     *
     * @param  array<string, int|float|string>  $rows  item id of a size => plates
     */
    public static function write(Business $b, array $rows, string $day, string $reason, string $userId, ?string $formKey): ?Voucher
    {
        return Uses::waste($b, $rows, $day, $reason, $userId, $formKey);
    }

    /** The waste with this key was written wrongly: the material comes back, what waited is gone. Nothing happens when there is none. */
    public static function undo(Business $b, string $formKey, string $reason, string $userId): void
    {
        Uses::undoWaste($b, $formKey, $reason, $userId);
    }

    /** Raw material of these sales in paisa, by the id of the sale's voucher; a sale without any is not in the list. Only for pages of recipe.view or report.view. @param list<string> $saleVoucherIds @return array<string, int> */
    public static function cost(Business $b, array $saleVoucherIds): array
    {
        $out = [];

        foreach (array_chunk(array_values(array_unique($saleVoucherIds)), 1000) as $ids) {
            $out += DB::table('rest_use_lines as l')->join('rest_uses as u', 'u.id', '=', 'l.use_id')->where('u.business_id', $b->getKey())->where('u.state', 'stands')->where('u.kind', RestUse::SALE)
                ->where('l.state', 'taken')->whereIn('u.sale_voucher_id', $ids)->groupBy('u.sale_voucher_id')->selectRaw('u.sale_voucher_id as id, sum(l.cost_paisa) as paisa')->pluck('paisa', 'id')->map(fn ($v) => (int) $v)->all();
        }

        return $out;
    }
}
