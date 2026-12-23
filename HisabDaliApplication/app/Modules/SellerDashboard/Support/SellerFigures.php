<?php

namespace App\Modules\SellerDashboard\Support;

use App\Models\Business;
use App\Modules\Commission\Models\SellerLedgerEntry as Entry;
use App\Modules\Commission\Support\SellerLedger;
use App\Modules\Complaints\Models\Complaint;
use App\Modules\OrderChanges\Models\OrderChange;
use App\Modules\OrderReturns\Models\OrderReturn;
use App\Modules\SellerOrders\Models\SellerOrder;
use App\Modules\Stock\Support\Num;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as Rows;
use Illuminate\Support\Facades\DB;

/**
 * M15.07 A seller's online orders in figures, for the dashboard and its CSV.
 * Only what the server already keeps, added up; nothing is written here.
 *
 *  - an order counts on the day it was placed, a sale on the day the buyer
 *    got the goods, a return on the day the goods were back, commission on
 *    the day it was written in the account with HisabDali;
 *  - what stays = goods + delivery charge - returned - commission, its VAT
 *    and tax. VAT the buyer paid on top belongs to the government and is
 *    shown apart. What the goods cost the seller is in the profit report;
 *  - an order waiting for its online payment is never counted (forSeller).
 *
 * Days are days in Dhaka. Added by hand (batch 15).
 */
final class SellerFigures
{
    public const BY = ['day', 'week', 'month'];

    private const NONE = ['orders' => 0, 'sold' => 0, 'goods' => 0, 'vat' => 0, 'delivery' => 0, 'returned' => 0, 'commission' => 0, 'commission_vat' => 0, 'tax' => 0];

    /**
     * What waits for the seller now; the pages they go to are the view's.
     *
     * @return array{new: int, to_pack: int, to_hand: int, to_fetch: int, late: int, unpaid: int, returns: int, changes: int, complaints: int}
     */
    public static function todo(Business $business): array
    {
        $open = self::orders($business)->whereIn('state', [...SellerOrder::OPEN, SellerOrder::HANDED_OVER])
            ->get(['id', 'business_id', 'state', 'method', 'placed_at', 'ready_by', 'deliver_by']);
        $n = fn (string $state, ?string $method = null) => $open->where('state', $state)->when($method !== null, fn ($c) => $c->where('method', $method))->count();

        return [
            'new' => $n(SellerOrder::NEW),
            'to_pack' => $n(SellerOrder::ACCEPTED),
            'to_hand' => $n(SellerOrder::PACKED, SellerOrder::DELIVERY),
            'to_fetch' => $n(SellerOrder::PACKED, SellerOrder::PICKUP),
            'late' => $open->filter(fn (SellerOrder $o) => $o->isLate())->count(),
            'unpaid' => self::orders($business)->where('state', SellerOrder::DELIVERED)->where('payment_state', SellerOrder::DUE)->count(),
            'returns' => OrderReturn::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->whereIn('state', OrderReturn::OPEN)->count(),
            'changes' => OrderChange::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('state', OrderChange::ASKED)->count(),
            'complaints' => Complaint::query()->ofSeller($business)->whereNull('service_booking_id')->where('state', Complaint::OPEN)->where('waits_on', Complaint::SELLER)->count(),
        ];
    }

    /**
     * Everything of a time, one row for each day, week or month of it, the empty ones too.
     *
     * @return list<array<string, mixed>> from, to (Y-m-d) and the figures in paisa
     */
    public static function series(Business $business, CarbonImmutable $from, CarbonImmutable $to, string $by): array
    {
        $days = self::byDay($business, $from, $to);
        $out = [];

        for ($start = $from; $start <= $to; $start = $end->addDay()) {
            // A week starts on Saturday, as on the other reports.
            $end = match ($by) {
                'month' => $start->endOfMonth()->startOfDay(),
                'week' => $start->addDays(6 - ($start->dayOfWeek + 1) % 7),
                default => $start,
            };
            $end = $end > $to ? $to : $end;
            $row = self::NONE;

            foreach ($days as $day => $figures) {
                if ($day >= $start->toDateString() && $day <= $end->toDateString()) {
                    foreach ($figures as $key => $value) {
                        $row[$key] += $value;
                    }
                }
            }

            $out[] = ['from' => $start->toDateString(), 'to' => $end->toDateString()] + self::finish($row);
        }

        return $out;
    }

    /** The same, all together. @return array<string, int> */
    public static function total(Business $business, CarbonImmutable $from, CarbonImmutable $to): array
    {
        $sum = self::NONE;

        foreach (self::byDay($business, $from, $to) as $figures) {
            foreach ($figures as $key => $value) {
                $sum[$key] += $value;
            }
        }

        return self::finish($sum) + ['average' => $sum['sold'] > 0 ? intdiv($sum['goods'], $sum['sold']) : 0];
    }

    /** The time before to compare with: the same days of the month before, else as many days right before. @return array{0: CarbonImmutable, 1: CarbonImmutable} */
    public static function before(CarbonImmutable $from, CarbonImmutable $to): array
    {
        if ($from->day === 1 && $from->isSameMonth($to, true)) {
            $start = $from->subMonthNoOverflow();

            return [$start, $to->isLastOfMonth() ? $start->endOfMonth()->startOfDay() : $start->setDay(min($to->day, $start->daysInMonth))];
        }

        $end = $from->subDay();

        return [$end->subDays((int) $from->diffInDays($to)), $end];
    }

    /** How the orders that ended in this time ended. @return array{taken: int, not_taken: int, refused: int, cancelled: int, timed_out: int, percent: ?int} */
    public static function ended(Business $business, CarbonImmutable $from, CarbonImmutable $to): array
    {
        $rows = self::between(self::orders($business)->toBase(), 'closed_at', $from, $to)->whereIn('state', [...SellerOrder::SOLD, ...SellerOrder::LOST])
            ->selectRaw("count(*) filter (where state in ('delivered', 'picked_up')) as taken")
            ->selectRaw("count(*) filter (where state = 'came_back') as not_taken")
            ->selectRaw("count(*) filter (where state = 'refused' or (state = 'cancelled' and closed_by = 'seller')) as refused")
            ->selectRaw("count(*) filter (where state = 'cancelled' and closed_by = 'buyer') as cancelled")
            ->selectRaw("count(*) filter (where state = 'cancelled' and closed_by = 'system') as timed_out")->first();
        $out = array_map(fn (string $key) => (int) $rows->{$key}, array_combine($keys = ['taken', 'not_taken', 'refused', 'cancelled', 'timed_out'], $keys));
        $all = array_sum($out);

        return $out + ['percent' => $all > 0 ? (int) round($out['taken'] * 100 / $all) : null];
    }

    /** Sold for the most money first. @return list<array{name: string, listing_id: ?string, qty: string, unit: string, orders: int, paisa: int}> */
    public static function products(Business $business, CarbonImmutable $from, CarbonImmutable $to): array
    {
        return self::between(self::orders($business)->toBase(), 'seller_orders.delivered_at', $from, $to)->whereIn('seller_orders.state', SellerOrder::SOLD)
            ->join('seller_order_lines as l', 'l.seller_order_id', '=', 'seller_orders.id')->where('l.qty', '>', 0)
            ->groupBy('l.online_listing_id', 'l.unit_label')
            ->selectRaw('l.online_listing_id, l.unit_label, max(l.name) as name, sum(l.qty) as qty, count(distinct seller_orders.id) as orders, sum(l.amount_paisa) as paisa')
            ->orderByDesc('paisa')->orderBy('name')->limit((int) config('hisabdali.seller_dashboard.products', 5))->get()
            ->map(fn ($r) => [
                'name' => (string) $r->name, 'listing_id' => $r->online_listing_id === null ? null : (string) $r->online_listing_id, 'qty' => Num::format(Num::parse((string) $r->qty, Num::QTY), 3),
                'unit' => (string) $r->unit_label, 'orders' => (int) $r->orders, 'paisa' => (int) $r->paisa,
            ])->all();
    }

    /** What the seller owes HisabDali now, paisa; below zero = paid too much. */
    public static function dues(Business $business): int
    {
        return (int) SellerLedger::account($business)->balance_paisa;
    }

    // -------------------------------------------------------------- inside

    /** @return array<string, array<string, int>> Y-m-d => figures, only days with something */
    private static function byDay(Business $business, CarbonImmutable $from, CarbonImmutable $to): array
    {
        $out = [];
        $put = function ($rows) use (&$out) {
            foreach ($rows as $row) {
                $day = (string) $row->day;

                foreach (array_diff_key((array) $row, ['day' => true]) as $key => $value) {
                    $out[$day][$key] = ($out[$day][$key] ?? 0) + (int) $value;
                }
            }
        };

        $put(self::between(self::orders($business)->toBase(), 'placed_at', $from, $to)->selectRaw(self::day('placed_at').' as day, count(*) as orders')->groupByRaw('1')->get());
        $put(self::between(self::orders($business)->toBase(), 'delivered_at', $from, $to)->whereIn('state', SellerOrder::SOLD)
            ->selectRaw(self::day('delivered_at').' as day, count(*) as sold, sum(items_paisa) as goods, sum(vat_paisa) as vat, sum(delivery_paisa) as delivery')->groupByRaw('1')->get());
        $put(self::between(DB::table('order_returns as r')->join('order_return_lines as rl', 'rl.order_return_id', '=', 'r.id')->where('r.business_id', $business->getKey())->where('r.state', OrderReturn::DONE), 'r.closed_at', $from, $to)
            ->selectRaw(self::day('r.closed_at').' as day, coalesce(sum(rl.amount_paisa), 0) as returned')->groupByRaw('1')->get());
        $put(DB::table('seller_ledger_entries')->where('business_id', $business->getKey())->whereBetween('entry_on', [$from->toDateString(), $to->toDateString()])
            // The shop's own: what comes from bills of services (batch 23) stands on their page.
            ->whereNull('service_bill_id')
            ->selectRaw('entry_on::text as day')
            ->selectRaw('coalesce(sum(amount_paisa) filter (where kind in (?, ?)), 0) as commission', [Entry::COMMISSION, Entry::COMMISSION_BACK])
            ->selectRaw('coalesce(sum(amount_paisa) filter (where kind in (?, ?)), 0) as commission_vat', [Entry::VAT, Entry::VAT_BACK])
            ->selectRaw('coalesce(sum(amount_paisa) filter (where kind in (?, ?)), 0) as tax', [Entry::TAX, Entry::TAX_BACK])
            ->groupBy('entry_on')->get());

        return $out;
    }

    /** @param array<string, int> $row */
    private static function finish(array $row): array
    {
        return $row + ['stays' => $row['goods'] + $row['delivery'] - $row['returned'] - $row['commission'] - $row['commission_vat'] - $row['tax']];
    }

    private static function orders(Business $business): Builder
    {
        return SellerOrder::query()->withoutGlobalScope('business')->where('seller_orders.business_id', $business->getKey())->forSeller();
    }

    /** From the first moment of one day to the last of another, in Dhaka. */
    private static function between(Rows $query, string $column, CarbonImmutable $from, CarbonImmutable $to): Rows
    {
        return $query->where($column, '>=', self::utc($from))->where($column, '<', self::utc($to->addDay()));
    }

    private static function utc(CarbonImmutable $day): string
    {
        return CarbonImmutable::parse($day->toDateString(), 'Asia/Dhaka')->utc()->toDateTimeString();
    }

    private static function day(string $column): string
    {
        return "((({$column} at time zone 'UTC') at time zone 'Asia/Dhaka')::date)::text";
    }
}
