<?php

namespace App\Modules\CommerceReports\Support;

use App\Modules\Cod\Models\CodRecord;
use App\Modules\SellerOrders\Models\SellerOrder;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * M23.05 Money paid when the goods arrive (M18.01) and who has it, by the day
 * the goods left the store:
 *
 *     to_take = received + carried + owed + waiting
 *
 * What is not here yet is what the page of that money says too: goods sent
 * back after delivery are taken off. An order whose goods came back has no
 * money; it is only counted. Added by hand (batch 16); reads only.
 */
final class DoorMoneyFigures
{
    public const MONEY = ['to_take', 'received', 'carried', 'owed', 'waiting'];

    /**
     * One row for each order, the newest first.
     *
     * @return list<array<string, mixed>> id, number, day, month, carrier (key), carrier_kind, name, state and the money, paisa
     */
    public static function each(string $businessId, CarbonImmutable $from, CarbonImmutable $to, ?string $carrier = null): array
    {
        $day = 'coalesce(o.left_at, o.delivered_at, c.since)';
        $rows = DB::table('cod_records as c')->join('seller_orders as o', 'o.id', '=', 'c.seller_order_id')->where('c.business_id', $businessId)
            ->whereRaw($day.' >= ?', [CarbonImmutable::parse($from->toDateString(), 'Asia/Dhaka')->startOfDay()->utc()])
            ->whereRaw($day.' < ?', [CarbonImmutable::parse($to->toDateString(), 'Asia/Dhaka')->addDay()->startOfDay()->utc()])
            ->selectRaw("o.id, o.number, o.method, o.total_paisa, o.payment_state, o.sale_voucher_id, c.state, c.amount_paisa, c.received_paisa, c.holder_name, c.carrier_kind, to_char(({$day} at time zone 'UTC') at time zone 'Asia/Dhaka', 'YYYY-MM-DD') as day")
            ->orderByRaw($day.' desc')->orderByDesc('o.number')->get();

        $out = DB::table('vouchers')->where('business_id', $businessId)->where('voucher_type', 'sale_return')->where('status', 'posted')
            ->whereIn('ref_voucher_id', $rows->whereIn('state', [CodRecord::CARRIED, CodRecord::OWED])->pluck('sale_voucher_id')->filter()->values())
            ->groupBy('ref_voucher_id')->selectRaw('ref_voucher_id, sum(total_paisa) as paisa')->pluck('paisa', 'ref_voucher_id');

        $rows = $rows->map(function (object $r) use ($out) {
            // The same as SellerOrders::leftToPay, without asking the books once for each order.
            $left = $r->payment_state === SellerOrder::PAID ? 0 : max(0, (int) $r->total_paisa - (int) ($out[$r->sale_voucher_id] ?? 0));
            $money = [
                'received' => $r->state === CodRecord::RECEIVED ? (int) $r->received_paisa : 0,
                'carried' => $r->state === CodRecord::CARRIED ? $left : 0,
                'owed' => $r->state === CodRecord::OWED ? $left : 0,
                'waiting' => $r->state === CodRecord::WAITING ? (int) $r->amount_paisa : 0,
            ];
            $kind = $r->method === SellerOrder::PICKUP ? 'pickup' : ($r->carrier_kind ?: 'other');
            $name = $kind === 'pickup' ? '' : trim((string) $r->holder_name);

            return [
                'id' => (string) $r->id, 'number' => (string) $r->number, 'day' => (string) $r->day, 'month' => substr((string) $r->day, 0, 7), 'state' => (string) $r->state,
                'carrier' => $name === '' ? $kind : 'n:'.mb_strtolower($name), 'carrier_kind' => $kind, 'name' => $name, 'orders' => 1, 'came_back' => $r->state === CodRecord::NOTHING ? 1 : 0,
                'to_take' => array_sum($money),
            ] + $money;
        });

        return $rows->when($carrier !== null, fn ($c) => $c->where('carrier', $carrier))->values()->all();
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @param  string  $by  carrier or month
     * @return list<array<string, mixed>>
     */
    public static function grouped(array $rows, string $by): array
    {
        return collect($rows)->groupBy($by)->map(fn ($g) => ['key' => (string) $g->first()[$by], 'carrier_kind' => $g->first()['carrier_kind'], 'name' => $g->first()['name']]
            + OrderFigures::add($g->all(), ['orders', 'came_back', ...self::MONEY]))->values()->all();
    }
}
