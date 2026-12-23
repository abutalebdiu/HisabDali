<?php

namespace App\Modules\CommerceReports\Support;

use App\Modules\OnlinePayments\Models\PaymentHold;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * M23.05 Money buyers paid a seller online (M18.04), and where each taka of
 * it is now:
 *
 *     paid = back to the buyer + commission kept + gateway fee + dues kept + sent to the seller + still held
 *
 * for every order and every sum of them. What is kept is known only once the
 * money is sent, so until then all of it that is left counts as held. Added
 * by hand (batch 16); reads only.
 */
final class SettlementFigures
{
    public const MONEY = ['paid', 'back', 'kept', 'fee', 'offset', 'sent', 'held'];

    private const DAY = "to_char((h.created_at at time zone 'UTC') at time zone 'Asia/Dhaka', 'YYYY-MM-DD')";

    /**
     * @param  string  $basis  paid: by the day the buyer paid; sent: only what was sent to the seller, by that day
     * @param  string|null  $payout  only the orders of one payout
     */
    public static function holds(string $businessId, CarbonImmutable $from, CarbonImmutable $to, string $basis, ?string $payout = null): Builder
    {
        $query = DB::table('payment_holds as h')->where('h.business_id', $businessId)->leftJoin('seller_orders as o', 'o.id', '=', 'h.seller_order_id')
            // Bills of services paid online (M81.09, batch 23).
            ->leftJoin('service_bills as sb', 'sb.id', '=', 'h.service_bill_id')->leftJoin('service_bookings as sk', 'sk.id', '=', 'sb.service_booking_id')
            ->leftJoin('seller_payouts as p', 'p.id', '=', 'h.payout_id')->when($payout, fn (Builder $q) => $q->where('h.payout_id', $payout));

        return $basis === 'sent'
            ? $query->where('h.state', PaymentHold::RELEASED)->whereBetween('h.sent_on', [$from->toDateString(), $to->toDateString()])
            : $query->where('h.created_at', '>=', CarbonImmutable::parse($from->toDateString(), 'Asia/Dhaka')->startOfDay()->utc())
                ->where('h.created_at', '<', CarbonImmutable::parse($to->toDateString(), 'Asia/Dhaka')->addDay()->startOfDay()->utc());
    }

    /**
     * @param  string  $by  order, payout, day or month; a payout needs the basis "sent"
     * @return list<array<string, mixed>> key, number, order_id or booking (its number), state, day, payout, reference, orders and the money, paisa
     */
    public static function grouped(Builder $holds, string $by, string $basis): array
    {
        $day = $basis === 'sent' ? 'h.sent_on::text' : self::DAY;
        $key = match ($by) {
            // Sent on its own, before payouts: each by its reference and day.
            'payout' => "coalesce(h.payout_id::text, concat('-', h.sent_on::text, '|', h.reference))",
            'day' => $day,
            'month' => "substr({$day}, 1, 7)",
            default => 'h.id::text',
        };

        return (clone $holds)->selectRaw($key.' as key, count(*) as orders, max(coalesce(o.number, sb.number)) as number, max(o.id::text) as order_id, max(sk.number) as booking, max(h.state) as state, '
            .'max('.$day.') as day, max(h.payout_id::text) as payout_id, max(p.number) as payout, max(h.reference) as reference, '.self::sums())
            ->groupByRaw($key)->get()->map(fn (object $r) => [
                'key' => (string) $r->key, 'orders' => (int) $r->orders, 'number' => $r->number, 'order_id' => $r->order_id, 'booking' => $r->booking, 'state' => (string) $r->state,
                'day' => (string) $r->day, 'payout_id' => $r->payout_id, 'payout' => $r->payout, 'reference' => (string) $r->reference,
            ] + self::money($r))->all();
    }

    /** @return array<string, int> */
    public static function total(Builder $holds): array
    {
        $row = (clone $holds)->selectRaw('count(*) as orders, '.self::sums())->first();

        return ['orders' => (int) $row->orders] + self::money($row);
    }

    /** Payouts here whose own sum is not what their orders got. Always none; the page says so. @return list<string> their numbers */
    public static function wrongPayouts(Builder $holds): array
    {
        $ids = (clone $holds)->whereNotNull('h.payout_id')->distinct()->pluck('h.payout_id');
        $sums = DB::table('payment_holds')->whereIn('payout_id', $ids)->where('state', PaymentHold::RELEASED)->groupBy('payout_id')->selectRaw('payout_id, sum(released_paisa) as paisa')->pluck('paisa', 'payout_id');

        return DB::table('seller_payouts')->whereIn('id', $ids)->orderBy('number')->get(['id', 'number', 'net_paisa'])
            ->filter(fn (object $p) => (int) $p->net_paisa !== (int) ($sums[$p->id] ?? 0))->pluck('number')->values()->all();
    }

    private static function sums(): string
    {
        $sent = "h.state = '".PaymentHold::RELEASED."'";
        $sum = fn (string $col, string $as) => "coalesce(sum(h.{$col}) filter (where {$sent}), 0) as {$as}";

        return implode(', ', [
            'coalesce(sum(h.amount_paisa), 0) as paid', 'coalesce(sum(h.refund_paisa), 0) as back', $sum('withheld_paisa', 'kept'), $sum('fee_paisa', 'fee'), $sum('offset_paisa', 'offset_dues'), $sum('released_paisa', 'sent'),
            "coalesce(sum(h.amount_paisa - h.refund_paisa) filter (where h.state = '".PaymentHold::HELD."'), 0) as held",
        ]);
    }

    /** @return array<string, int> */
    private static function money(object $r): array
    {
        $out = [];

        foreach (self::MONEY as $k) {
            $out[$k] = (int) $r->{$k === 'offset' ? 'offset_dues' : $k};
        }

        return $out;
    }
}
