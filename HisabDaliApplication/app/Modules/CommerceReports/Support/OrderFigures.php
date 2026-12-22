<?php

namespace App\Modules\CommerceReports\Support;

use App\Models\ProductCategory;
use App\Modules\OrderReturns\Models\OrderReturn;
use App\Modules\SellerOrders\Models\SellerOrder;
use App\Modules\Settings\ShopRules;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * M23.05 Online orders added up, for one seller or for all of them. Added by
 * hand (batch 16); reads only.
 *
 *  - an order counts on the day it was placed (Dhaka);
 *  - orders = never_paid + open + taken + called_off + came_back, always.
 *    never_paid is an online order whose money never came; a seller never
 *    sees one, so it is 0 there;
 *  - money (goods, vat, delivery, total) is of the orders the buyer took;
 *  - returned is what buyers got back for goods sent back later;
 *  - late: answered, made ready or delivered after its time, or that time is
 *    over and it still waits. A pickup is not late when the buyer is.
 */
final class OrderFigures
{
    public const COUNTS = ['orders', 'never_paid', 'open', 'taken', 'called_off', 'came_back', 'late'];

    public const MONEY = ['goods', 'vat', 'delivery', 'total', 'returned'];

    private const NEVER_PAID = "(o.payment_method <> 'cod' and o.paid_at is null)";

    private const DAY = "to_char((o.placed_at at time zone 'UTC') at time zone 'Asia/Dhaka', 'YYYY-MM-DD')";

    /**
     * The orders of a time, not grouped yet; table seller_orders as "o".
     *
     * @param  array{seller?: ?string, state?: ?string, district?: ?string, category?: ?string}  $f
     * @param  bool  $all  the admin sees the ones that were never paid too
     */
    public static function orders(CarbonImmutable $from, CarbonImmutable $to, array $f, bool $all = false): Builder
    {
        $start = CarbonImmutable::parse($from->toDateString(), 'Asia/Dhaka')->startOfDay()->utc();
        $end = CarbonImmutable::parse($to->toDateString(), 'Asia/Dhaka')->addDay()->startOfDay()->utc();

        return DB::table('seller_orders as o')->where('o.placed_at', '>=', $start)->where('o.placed_at', '<', $end)
            ->when(! $all, fn (Builder $q) => $q->whereRaw('not '.self::NEVER_PAID))
            ->tap(fn (Builder $q) => self::only($q, $f));
    }

    /** The filters on the orders "o". */
    public static function only(Builder $query, array $f): Builder
    {
        return $query
            ->when($f['seller'] ?? null, fn (Builder $q, string $v) => $q->where('o.business_id', $v))
            ->when($f['state'] ?? null, fn (Builder $q, string $v) => $q->where('o.state', $v))
            ->when($f['district'] ?? null, fn (Builder $q, string $v) => $q->where('o.buyer_district', $v))
            ->when($f['category'] ?? null, fn (Builder $q, string $v) => $q->whereExists(fn (Builder $l) => $l->from('seller_order_lines as fl')
                ->join('online_listings as fc', 'fc.id', '=', 'fl.online_listing_id')->whereColumn('fl.seller_order_id', 'o.id')->whereIn('fc.category_id', self::family($v))));
    }

    /**
     * One row for each day, month, state, district or seller.
     *
     * @param  string  $by  day, month, state, district or seller
     * @return list<array<string, mixed>> key and the figures, counts and paisa
     */
    public static function grouped(Builder $orders, string $by): array
    {
        $key = self::key($by);

        return (clone $orders)->leftJoinSub(self::returns(), 'r', 'r.seller_order_id', '=', 'o.id')
            ->selectRaw($key.' as key, '.self::sums())->groupByRaw($key)->get()->map(self::row(...))->all();
    }

    /** The same orders all together. @return array<string, int> */
    public static function total(Builder $orders): array
    {
        $row = self::row((clone $orders)->leftJoinSub(self::returns(), 'r', 'r.seller_order_id', '=', 'o.id')->selectRaw(self::sums())->first());
        unset($row['key']);

        return $row;
    }

    /** Every order by itself, the newest first. @return list<object> */
    public static function each(Builder $orders): array
    {
        return (clone $orders)->leftJoinSub(self::returns(), 'r', 'r.seller_order_id', '=', 'o.id')
            ->selectRaw('o.id, o.number, o.state, o.buyer_district, o.items_paisa, o.vat_paisa, o.delivery_paisa, o.total_paisa, coalesce(r.paisa, 0) as returned, '.self::DAY.' as day, '.self::late().' as late')
            ->orderByDesc('o.placed_at')->orderByDesc('o.number')->get()->all();
    }

    /**
     * By product or by category: these count the lines of the orders, since one order may have several products.
     *
     * @param  string  $by  product or category
     * @return list<array{key: string, name: string, unit: ?string, times: int, sold: int, qty: float, goods: int}>
     */
    public static function lines(Builder $orders, string $by): array
    {
        $taken = self::in(SellerOrder::SOLD);
        $lines = (clone $orders)->join('seller_order_lines as l', 'l.seller_order_id', '=', 'o.id');
        $sums = "count(*) as times, count(*) filter (where {$taken} and l.qty > 0) as sold, coalesce(sum(l.qty) filter (where {$taken}), 0) as qty, coalesce(sum(l.amount_paisa) filter (where {$taken}), 0) as goods";

        $rows = $by === 'category'
            ? $lines->leftJoin('online_listings as li', 'li.id', '=', 'l.online_listing_id')->selectRaw("li.category_id as key, '' as name, null as unit, {$sums}")->groupBy('li.category_id')->get()
            : $lines->selectRaw("concat(l.online_listing_id, '|', l.name, '|', l.unit_label) as key, l.name, l.unit_label as unit, {$sums}")->groupBy('l.online_listing_id', 'l.name', 'l.unit_label')->get();

        return $rows->map(fn (object $r) => ['key' => (string) $r->key, 'name' => (string) $r->name, 'unit' => $r->unit, 'times' => (int) $r->times, 'sold' => (int) $r->sold, 'qty' => (float) $r->qty, 'goods' => (int) $r->goods])
            ->sortBy([['goods', 'desc'], ['times', 'desc'], ['name', 'asc'], ['key', 'asc']])->values()->all();
    }

    /**
     * How fast sellers answer and send, and what part was refused or called off. The middle one of all times (median), so one
     * forgotten order does not hide how it usually goes.
     *
     * @param  string|null  $by  seller, or null for all together
     * @return list<array{key: string, orders: int, answered: int, answer: ?int, sent: int, send: ?int, late: int, refused: int, cancelled: int, came_back: int}> answer and send in minutes
     */
    public static function speed(Builder $orders, ?string $by): array
    {
        $minutes = fn (string $col) => "extract(epoch from (o.{$col} - o.placed_at)) / 60";
        $query = (clone $orders)->whereRaw('not '.self::NEVER_PAID);
        $sent = "o.left_at is not null and o.method = '".SellerOrder::DELIVERY."'";
        $key = $by === null ? "''" : self::key($by);

        return $query->selectRaw($key.' as key, count(*) as orders, count(o.accepted_at) as answered, '
                .'percentile_cont(0.5) within group (order by '.$minutes('accepted_at').') filter (where o.accepted_at is not null) as answer, '
                ."count(*) filter (where {$sent}) as sent, percentile_cont(0.5) within group (order by ".$minutes('left_at').") filter (where {$sent}) as send, "
                .'count(*) filter (where '.self::late().') as late, count(*) filter (where '.self::in([SellerOrder::REFUSED]).') as refused, '
                .'count(*) filter (where '.self::in([SellerOrder::CANCELLED]).') as cancelled, count(*) filter (where '.self::in([SellerOrder::CAME_BACK]).') as came_back')
            ->when($by !== null, fn (Builder $q) => $q->groupByRaw($key))->get()->map(fn (object $r) => [
                'key' => (string) $r->key, 'orders' => (int) $r->orders, 'answered' => (int) $r->answered, 'answer' => $r->answer === null ? null : (int) round((float) $r->answer),
                'sent' => (int) $r->sent, 'send' => $r->send === null ? null : (int) round((float) $r->send),
                'late' => (int) $r->late, 'refused' => (int) $r->refused, 'cancelled' => (int) $r->cancelled, 'came_back' => (int) $r->came_back,
            ])->all();
    }

    /** @param list<array<string, mixed>> $rows @param list<string> $keys @return array<string, int> */
    public static function add(array $rows, array $keys): array
    {
        return array_combine($keys, array_map(fn (string $k) => (int) array_sum(array_column($rows, $k)), $keys));
    }

    /** A category and the ones under it. @return list<string> */
    public static function family(string $category): array
    {
        return [$category, ...ProductCategory::query()->where('parent_id', $category)->pluck('id')->map(fn ($id) => (string) $id)->all()];
    }

    // -------------------------------------------------------------- inside

    private static function key(string $by): string
    {
        return match ($by) {
            'day' => self::DAY,
            'month' => 'substr('.self::DAY.', 1, 7)',
            'state' => 'o.state',
            'district' => "coalesce(o.buyer_district, '')",
            'seller' => 'o.business_id::text',
        };
    }

    private static function sums(): string
    {
        $never = self::NEVER_PAID;
        $taken = self::in(SellerOrder::SOLD);
        $n = fn (string $when, string $as) => "count(*) filter (where not {$never} and {$when}) as {$as}";
        $sum = fn (string $col, string $as) => "coalesce(sum({$col}) filter (where {$taken}), 0) as {$as}";

        return implode(', ', [
            'count(*) as orders', "count(*) filter (where {$never}) as never_paid", $n(self::in([...SellerOrder::OPEN, SellerOrder::HANDED_OVER]), 'open'), $n($taken, 'taken'),
            $n(self::in([SellerOrder::REFUSED, SellerOrder::CANCELLED]), 'called_off'), $n(self::in([SellerOrder::CAME_BACK]), 'came_back'), $n(self::late(), 'late'),
            $sum('o.items_paisa', 'goods'), $sum('o.vat_paisa', 'vat'), $sum('o.delivery_paisa', 'delivery'), $sum('o.total_paisa', 'total'), 'coalesce(sum(r.paisa), 0) as returned',
        ]);
    }

    /** Written from fixed words and the server's own clock only. */
    private static function late(): string
    {
        $now = "'".now()->utc()->format('Y-m-d H:i:s')."'::timestamp";
        $hours = (int) ShopRules::get('answer_hours');

        return "(coalesce(o.accepted_at, o.closed_at, {$now}) > o.placed_at + interval '{$hours} hours'"
            ." or (o.ready_by is not null and coalesce(o.packed_at, o.closed_at, {$now}) > o.ready_by)"
            ." or (o.method = '".SellerOrder::DELIVERY."' and o.deliver_by is not null and coalesce(o.delivered_at, o.closed_at, {$now}) > o.deliver_by))";
    }

    /** @param list<string> $states */
    private static function in(array $states): string
    {
        return "o.state in ('".implode("','", $states)."')";
    }

    private static function returns(): Builder
    {
        return DB::table('order_returns')->where('state', OrderReturn::DONE)->groupBy('seller_order_id')->selectRaw('seller_order_id, sum(refund_paisa) as paisa');
    }

    /** @return array<string, mixed> */
    private static function row(object $r): array
    {
        return ['key' => (string) ($r->key ?? '')] + array_map(fn (string $k) => (int) $r->{$k}, array_combine([...self::COUNTS, ...self::MONEY], [...self::COUNTS, ...self::MONEY]));
    }
}
