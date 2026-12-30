<?php

namespace App\Modules\RestBills\Support;

use App\Models\Business;
use App\Models\Voucher;
use App\Modules\RestBills\Models\RestBill;
use App\Modules\RestOrders\Models\RestOrder;
use App\Modules\RestOrders\Support\Orders;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;

/** M82.05 The list of bills and what waits for one. Reads only. Added by hand (batch 46). */
final class BillList
{
    /** Bills of a day, or those whose number has these words. */
    public static function page(Business $business, string $day, string $words): LengthAwarePaginator
    {
        $like = '%'.addcslashes(mb_strtolower($words), '\\%_').'%';

        return Bills::query($business)->with(['voucher.party:id,name', 'voucher.lines' => fn ($q) => $q->withoutGlobalScope('business')->where('line_kind', 'payment')->with(['account' => fn ($q) => $q->withoutGlobalScope('business')->select('id', 'name_bn', 'name_en')]), 'waiter:id,name'])
            ->when($words === '', fn ($q) => $q->where('day', $day), fn ($q) => $q->whereHas('voucher', fn ($v) => $v->whereRaw('lower(number) like ?', [$like])))
            ->orderByDesc('day')->orderByDesc('created_at')->paginate(40)->withQueryString();
    }

    /** @return array{bills: int, total: int, owed: int} of the bills that stand */
    public static function sums(Business $business, string $day): array
    {
        $row = Bills::query($business)->where('rest_bills.day', $day)->where('rest_bills.stands', true)->join('vouchers as v', 'v.id', '=', 'rest_bills.voucher_id')->toBase()->selectRaw('count(*) as n, coalesce(sum(v.total_paisa), 0) as total, coalesce(sum(v.due_paisa), 0) as due')->first();

        return ['bills' => (int) $row->n, 'total' => (int) $row->total, 'owed' => (int) $row->due];
    }

    /** What came back of these sales. @param list<string> $saleIds @return array<string, int> paisa by sale id */
    public static function returned(array $saleIds): array
    {
        return $saleIds === [] ? [] : Voucher::query()->withoutGlobalScope('business')->where('voucher_type', 'sale_return')->where('status', Voucher::POSTED)->whereIn('ref_voucher_id', $saleIds)->groupBy('ref_voucher_id')->selectRaw('ref_voucher_id, sum(total_paisa) as n')->pluck('n', 'ref_voucher_id')->map(fn ($n) => (int) $n)->all();
    }

    /** Orders with food that is on no bill yet, the oldest first. @return Collection<int, RestOrder> */
    public static function waiting(Business $business): Collection
    {
        return Orders::query($business)->open()->with(['lines', 'restTable', 'waiter:id,name'])->orderBy('opened_at')->limit(200)->get()->filter(fn (RestOrder $o) => $o->owedPaisa() > 0)->values();
    }

    /** How a bill was paid, in the language of the page. Needs voucher.lines (payments) with account. @return array<string, int> name => paisa */
    public static function payments(RestBill $bill): array
    {
        $en = app()->getLocale() === 'en';

        return $bill->voucher->lines->where('line_kind', 'payment')->groupBy(fn ($l) => (string) ($en ? ($l->account?->name_en ?: $l->account?->name_bn) : $l->account?->name_bn))->map(fn ($g) => (int) $g->sum('amount_paisa'))->all();
    }
}
