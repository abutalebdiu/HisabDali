<?php

namespace App\Modules\SmallGoods\Support;

use App\Models\Business;
use App\Models\Voucher;
use App\Modules\Items\Models\Item;
use App\Modules\Pos\Support\PosSettings;
use App\Support\Audit\Audit;
use Illuminate\Support\Facades\DB;

/**
 * M66.02 Before the common page of labels (M14.02) opens: how many came with
 * the last purchase, and a short code for a good that has none. Added by hand
 * (batch 39).
 */
final class SmallLabels
{
    /** Pieces that came with the last purchase of each, at most what one print takes; 1 where none was bought. @param list<string> $itemIds @return array<string, int> by item id */
    public static function came(Business $b, array $itemIds): array
    {
        $most = (int) PosSettings::get('labels.max_copies');
        $rows = $itemIds === [] ? [] : DB::table('voucher_lines as l')->join('vouchers as v', 'v.id', '=', 'l.voucher_id')->where('v.business_id', $b->getKey())->where('v.voucher_type', 'purchase')->where('v.status', Voucher::POSTED)->whereIn('l.item_id', $itemIds)
            ->groupBy('l.item_id', 'v.id', 'v.voucher_date', 'v.created_at')->orderBy('v.voucher_date')->orderBy('v.created_at')->orderBy('v.id')->selectRaw('l.item_id, sum(l.qty_base) as qty')->get();
        $out = array_fill_keys($itemIds, 1);

        foreach ($rows as $row) {
            $out[(string) $row->item_id] = max(1, min($most, (int) ceil((float) $row->qty)));
        }

        return $out;
    }

    /** A code "S00012" for each of these goods without one. @param list<string> $itemIds @return int how many were given one */
    public static function codes(Business $b, array $itemIds): int
    {
        return DB::transaction(function () use ($b, $itemIds) {
            Business::query()->whereKey($b->getKey())->lockForUpdate()->first();
            $of = fn () => Item::query()->withoutGlobalScope('business')->where('business_id', $b->getKey());
            $bare = $of()->whereIn('id', $itemIds)->where('status', Item::ACTIVE)->where(fn ($q) => $q->whereNull('code')->orWhere('code', ''))->orderBy('name')->orderBy('id')->get();

            if ($bare->isEmpty()) {
                return 0;
            }

            // Also codes of goods put away count: one of them may be taken into use again.
            $next = (int) $of()->whereRaw("code ~ '^S[0-9]{5,9}$'")->selectRaw('max(substr(code, 2)::bigint) as n')->value('n');

            foreach ($bare as $item) {
                $item->forceFill(['code' => 'S'.str_pad((string) ++$next, 5, '0', STR_PAD_LEFT)])->save();
            }

            Audit::record('commerce.book_shop.codes', null, summary: (string) __('small_goods.audit.codes', ['n' => $bare->count()], 'bn'), meta: ['items' => $bare->count()], business: $b);

            return $bare->count();
        });
    }
}
