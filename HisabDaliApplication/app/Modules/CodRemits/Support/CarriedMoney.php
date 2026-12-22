<?php

namespace App\Modules\CodRemits\Support;

use App\Models\Business;
use App\Modules\Cod\Models\CodRecord;
use App\Modules\CodRemits\Models\CodRemit;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * M18.07 Which carrier still has how much money of which orders, and since
 * when. It follows cod_records (M18.01) and reads only; "left" is the same
 * figure as SellerOrders::leftToPay, worked out in the database for many
 * orders at once. One carrier = the kind and the name on the order, however
 * its letters were typed. Added by hand (batch 16).
 */
final class CarriedMoney
{
    /** The order's total less goods taken back and parts that came in already. */
    private const LEFT = "greatest(0, o.total_paisa - coalesce((select sum(v.total_paisa) from vouchers v where v.business_id = o.business_id and v.voucher_type = 'sale_return' and v.ref_voucher_id = o.sale_voucher_id and v.status = 'posted'), 0) - r.received_paisa)";

    public static function key(?string $name): string
    {
        return mb_strtolower(trim((string) preg_replace('/\s+/u', ' ', (string) $name)));
    }

    /** Each order whose money a carrier has: order_id, number, buyer_name, buyer_mobile, tracking_no, total, left, since, kind, name, holder. */
    public static function query(?Business $business = null): Builder
    {
        return DB::table('cod_records as r')->join('seller_orders as o', 'o.id', '=', 'r.seller_order_id')->where('r.state', CodRecord::CARRIED)
            ->when($business, fn (Builder $q) => $q->where('r.business_id', $business->getKey()))
            ->select(['o.id as order_id', 'r.business_id', 'o.number', 'o.buyer_name', 'o.buyer_mobile', 'o.tracking_no', 'o.total_paisa as total', 'r.since', 'r.received_paisa as part'])
            // The courier's other number of the same parcel (M19.04, batch 17).
            ->selectRaw("(select p.consignment_no from parcels p where p.seller_order_id = o.id and p.state <> 'cancelled' limit 1) as consignment_no")
            ->selectRaw("coalesce(r.carrier_kind, 'other') as kind, r.holder_name as name, r.holder_mobile as mobile, lower(btrim(regexp_replace(coalesce(r.holder_name, ''), '\\s+', ' ', 'g'))) as holder, ".self::LEFT.' as "left"')
            ->whereRaw(self::LEFT.' > 0');
    }

    /** The orders of one carrier, the oldest first. */
    public static function orders(Business $business, string $kind, ?string $name): Collection
    {
        return DB::query()->fromSub(self::query($business), 'c')->where('kind', $kind)->where('holder', self::key($name))->orderBy('since')->orderBy('number')->get()->map(self::row(...));
    }

    /**
     * Who has how much, the longest wait first.
     *
     * @return Collection<int, object{kind: string, name: ?string, mobile: ?string, n: int, paisa: int, since: CarbonImmutable, days: int, late_n: int, late_paisa: int}>
     */
    public static function holders(Business $business): Collection
    {
        return DB::query()->fromSub(self::query($business), 'c')->get()->map(self::row(...))->groupBy(fn ($r) => $r->kind.'|'.$r->holder)->map(fn (Collection $g) => (object) [
            'kind' => $g[0]->kind, 'name' => $g[0]->name, 'mobile' => $g->pluck('mobile')->filter()->first(), 'n' => $g->count(), 'paisa' => (int) $g->sum('left'), 'since' => $g->min('since'), 'days' => (int) $g->max('days'),
            'late_n' => $g->where('late', true)->count(), 'late_paisa' => (int) $g->where('late', true)->sum('left'),
        ])->sortBy('since')->values();
    }

    /**
     * For HisabDali: each carrier of each seller, without anything of the books.
     *
     * @return Collection<int, object>
     */
    public static function overview(string $search = ''): Collection
    {
        $short = self::shortOrders();

        return DB::query()->fromSub(self::query(), 'c')->join('businesses as b', 'b.id', '=', 'c.business_id')->select('c.*', 'b.name as seller')->get()->map(self::row(...))
            ->groupBy(fn ($r) => $r->business_id.'|'.$r->kind.'|'.$r->holder)->map(fn (Collection $g) => (object) [
                'seller' => $g[0]->seller, 'business_id' => $g[0]->business_id, 'kind' => $g[0]->kind, 'name' => $g[0]->name, 'mobile' => $g->pluck('mobile')->filter()->first(), 'n' => $g->count(), 'paisa' => (int) $g->sum('left'),
                'days' => (int) $g->max('days'), 'late_n' => $g->where('late', true)->count(), 'late_paisa' => (int) $g->where('late', true)->sum('left'),
                'short_n' => $g->filter(fn ($r) => isset($short[$r->order_id]))->count(), 'short_paisa' => (int) $g->filter(fn ($r) => isset($short[$r->order_id]))->sum('left'),
            ])
            ->filter(fn ($r) => $search === '' || str_contains(self::key($r->name.' '.$r->seller), self::key($search)))
            ->sortBy([['late_paisa', 'desc'], ['paisa', 'desc']])->values();
    }

    /** Orders a confirmed remit left short and that are not paid yet, with the last reason. @return array<string, string> order id => reason */
    public static function shortOrders(?Business $business = null): array
    {
        return DB::table('cod_remit_lines as l')->join('cod_remits as c', 'c.id', '=', 'l.cod_remit_id')->join('cod_records as r', 'r.seller_order_id', '=', 'l.seller_order_id')
            ->where('c.state', CodRemit::CONFIRMED)->where('r.state', CodRecord::CARRIED)->whereNotNull('l.reason')->when($business, fn ($q) => $q->where('c.business_id', $business->getKey()))
            ->orderBy('c.confirmed_at')->pluck('l.reason', 'l.seller_order_id')->all();
    }

    private static function row(object $r): object
    {
        $r->left = (int) $r->left;
        $r->total = (int) $r->total;
        $r->since = CarbonImmutable::parse($r->since);
        $r->days = (int) $r->since->diffInDays(now());
        $r->late = $r->days >= CodRemitSettings::lateDays($r->kind);

        return $r;
    }
}
