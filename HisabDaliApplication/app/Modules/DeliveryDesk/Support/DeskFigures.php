<?php

namespace App\Modules\DeliveryDesk\Support;

use App\Modules\CodRemits\Support\CarriedMoney;
use App\Modules\Couriers\Models\Courier;
use App\Modules\Couriers\Models\Parcel;
use App\Modules\Couriers\Models\SellerCourier;
use App\Modules\SellerOrders\Models\SellerOrder;
use App\Support\BanglaInput;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * M24.09 How goods reach buyers over all sellers, for HisabDali: by way, by
 * courier company, by district, and what is stuck. It only reads. Counted
 * are the orders that left the seller within the days asked for; money still
 * with a courier is as it is now. Agents have AgentFigures. Added by hand
 * (batch 17).
 */
final class DeskFigures
{
    /**
     * Every way goods went.
     *
     * @return Collection<int, object{kind: string, sent: int, delivered: int, back: int, away: int, late: int, hours: ?float}>
     */
    public static function ways(string $from, string $to, ?string $district): Collection
    {
        return self::orders($from, $to, $district)->groupBy('o.carrier_kind')->selectRaw('o.carrier_kind as kind')->tap(self::sums(...))->get()->map(self::row(...))->sortByDesc('sent')->values();
    }

    /** The same by district of the buyer, the most first. @return Collection<int, object> */
    public static function districts(string $from, string $to, ?string $kind = null): Collection
    {
        return self::orders($from, $to, null)->when($kind !== null, fn (Builder $q) => $q->where('o.carrier_kind', $kind))->groupBy('o.buyer_district')->selectRaw('o.buyer_district as district')->tap(self::sums(...))->get()
            ->map(self::row(...))->sortBy([['sent', 'desc'], ['district', 'asc']])->values();
    }

    /**
     * Every company that is on or carried something: how its orders went,
     * what it still has of the sellers' money, and what is wrong now.
     *
     * @return Collection<int, object>
     */
    public static function couriers(string $from, string $to, ?string $district): Collection
    {
        $orders = self::orders($from, $to, $district)->join('parcels as p', fn ($j) => $j->on('p.seller_order_id', '=', 'o.id')->where('p.state', '!=', Parcel::CANCELLED))
            ->groupBy('p.courier_id')->selectRaw('p.courier_id')->tap(self::sums(...))->get()->map(self::row(...))->keyBy('courier_id');
        // Now, whatever the days asked for.
        $away = Parcel::query()->withoutGlobalScope('business')->toBase()->whereIn('state', Parcel::AWAY)->groupBy('courier_id')->selectRaw('courier_id, count(*) as n')->pluck('n', 'courier_id');
        $silent = Parcel::query()->withoutGlobalScope('business')->late()->toBase()->groupBy('courier_id')->selectRaw('courier_id, count(*) as n')->pluck('n', 'courier_id');
        $asked = Parcel::query()->withoutGlobalScope('business')->toBase()->where('state', Parcel::ASKED)->groupBy('courier_id')->selectRaw('courier_id, count(*) as n')->pluck('n', 'courier_id');
        $accounts = SellerCourier::query()->withoutGlobalScope('business')->toBase()->where('enabled', true)->groupBy('courier_id')->selectRaw('courier_id, count(*) as n, count(*) filter (where check_ok = false) as bad')->get()->keyBy('courier_id');
        $held = DB::query()->fromSub(CarriedMoney::query(), 'c')->join('parcels as p', fn ($j) => $j->on('p.seller_order_id', '=', 'c.order_id')->where('p.state', '!=', Parcel::CANCELLED))->where('c.kind', 'courier')
            ->groupBy('p.courier_id')->selectRaw('p.courier_id, sum(c."left") as paisa')->pluck('paisa', 'courier_id');

        return Courier::query()->orderBy('sort')->orderBy('name_bn')->get()->filter(fn (Courier $c) => $c->active || $orders->has($c->id) || isset($away[$c->id]))->map(fn (Courier $c) => (object) [
            'courier' => $c, 'sent' => $orders[$c->id]->sent ?? 0, 'delivered' => $orders[$c->id]->delivered ?? 0, 'back' => $orders[$c->id]->back ?? 0, 'hours' => $orders[$c->id]->hours ?? null,
            'away' => (int) ($away[$c->id] ?? 0), 'silent' => (int) ($silent[$c->id] ?? 0), 'asked' => (int) ($asked[$c->id] ?? 0), 'accounts' => (int) ($accounts[$c->id]->n ?? 0), 'bad_keys' => (int) ($accounts[$c->id]->bad ?? 0), 'held_paisa' => (int) ($held[$c->id] ?? 0),
        ])->values();
    }

    /** Parcels HisabDali may have to ask a courier about: no news, held, lost, without an answer. */
    public static function stuck(?string $courierId, ?string $district, string $search, int $perPage): LengthAwarePaginator
    {
        $digits = mb_strtolower((string) BanglaInput::digits(trim($search)));

        return Parcel::query()->withoutGlobalScope('business')->where(fn ($q) => $q->whereIn('state', [Parcel::ASKED, Parcel::HELD, Parcel::LOST])->orWhere(fn ($l) => $l->late()))
            // A lost one only until its order is settled.
            ->where(fn ($q) => $q->where('state', '!=', Parcel::LOST)->orWhereHas('order', fn ($o) => $o->where('state', SellerOrder::HANDED_OVER)))
            ->when($courierId, fn ($q) => $q->where('courier_id', $courierId))
            ->when($district, fn ($q) => $q->whereHas('order', fn ($o) => $o->where('buyer_district', $district)))
            ->when($digits !== '', fn ($q) => $q->where(fn ($w) => $w->whereRaw("lower(coalesce(consignment_no, '') || ' ' || coalesce(tracking_no, '')) like ?", ['%'.addcslashes($digits, '%_\\').'%'])
                ->orWhereHas('order', fn ($o) => $o->whereRaw('lower(number) like ?', ['%'.addcslashes($digits, '%_\\').'%']))
                ->orWhereHas('business', fn ($b) => $b->whereRaw('lower(name) like ?', ['%'.addcslashes(mb_strtolower(trim($search)), '%_\\').'%']))))
            ->with(['courier', 'order', 'business'])->orderBy('moved_at')->orderBy('id')->paginate($perPage)->withQueryString();
    }

    /** Money still with couriers whose company was typed by hand, so that the sums above are not taken for all of it. */
    public static function heldElsewhere(): int
    {
        return (int) DB::query()->fromSub(CarriedMoney::query(), 'c')->where('c.kind', 'courier')->whereNotExists(fn ($q) => $q->selectRaw('1')->from('parcels as p')->whereColumn('p.seller_order_id', 'c.order_id')->where('p.state', '!=', Parcel::CANCELLED))->sum('c.left');
    }

    // -------------------------------------------------------------- inside

    /** Orders that left the seller from the morning of the first day to the night of the last (Dhaka). */
    private static function orders(string $from, string $to, ?string $district): Builder
    {
        return DB::table('seller_orders as o')->whereNotNull('o.carrier_kind')->where('o.method', SellerOrder::DELIVERY)
            ->where('o.left_at', '>=', Carbon::parse($from, 'Asia/Dhaka')->startOfDay()->utc())->where('o.left_at', '<', Carbon::parse($to, 'Asia/Dhaka')->addDay()->startOfDay()->utc())
            ->when($district, fn (Builder $q) => $q->where('o.buyer_district', $district));
    }

    private static function sums(Builder $query): void
    {
        $query->selectRaw("count(*) as sent, count(*) filter (where o.state = 'delivered') as delivered, count(*) filter (where o.state = 'came_back') as back, count(*) filter (where o.state = 'handed_over') as away,
            count(*) filter (where o.state = 'handed_over' and o.deliver_by < ?) as late, avg(extract(epoch from (o.delivered_at - o.left_at)) / 3600) filter (where o.state = 'delivered') as hours", [now()]);
    }

    private static function row(object $r): object
    {
        foreach (['sent', 'delivered', 'back', 'away', 'late'] as $key) {
            $r->{$key} = (int) $r->{$key};
        }

        $r->hours = $r->hours === null ? null : round((float) $r->hours, 1);

        return $r;
    }

    /** Of those that are over, how many did not reach the buyer, whole percent; null while none is over. */
    public static function backPercent(object $row): ?int
    {
        $over = $row->delivered + $row->back;

        return $over === 0 ? null : (int) round($row->back * 100 / $over);
    }
}
