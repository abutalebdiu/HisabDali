<?php

namespace App\Modules\TravelCosts\Support;

use App\Models\Business;
use App\Modules\TravelBookings\Models\TravelBooking;
use App\Modules\TravelBookings\Support\Payments;
use App\Modules\TravelCosts\Models\TravelCost;
use App\Modules\TravelCosts\Models\TravelCostPlan;
use App\Modules\TravelPackages\Models\TravelGroup;
use App\Support\BanglaInput;
use App\Support\Display;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * M44.05 What the groups of a travel agency earned. Income, charges, air
 * tickets sold beside the package and everything else that names the group
 * come from the ledger by its operation; a booking that is not income yet
 * counts with what was agreed, a cost paid ahead with what was paid. Once the
 * group has travelled all of it is what the books say. Writes nothing. Added
 * by hand (batch 28).
 */
final class Profit
{
    public const SHOW = ['open', 'over', 'cancelled', 'all'];

    /** The figures that can be added up over groups. */
    public const SUMS = ['people', 'income', 'waiting_income', 'kept', 'air', 'more', 'tickets', 'stay', 'other', 'lost', 'extra', 'cost', 'profit', 'planned', 'left', 'owed', 'held'];

    /**
     * In paisa, by group id:
     *
     *     people          who travel (waiting ones do not count)
     *     income          the bookings: income in the books (4955), else what is agreed
     *     waiting_income  the part of it that is only agreed
     *     kept            charges kept of cancelled bookings (4959)
     *     air             earned less lost on air tickets sold beside the package (null when $air is false: not counted then)
     *     more, extra     any other income and cost written on the group
     *     tickets, stay, other, lost   the costs by kind, and what was lost
     *     cost, profit    all costs, and what stays
     *     planned         the plan for so many people
     *     left, owed      still to come from customers, still to pay to suppliers
     *     held            paid for bookings that were cancelled since, and not given back
     *
     * @param  iterable<TravelGroup>  $groups  of one business
     * @return array<string, array<string, int|null>>
     */
    public static function of(iterable $groups, bool $air = true): array
    {
        $groups = collect($groups);

        if ($groups->isEmpty()) {
            return [];
        }

        $businessId = (string) $groups->first()->business_id;
        $ids = $groups->map(fn (TravelGroup $g) => (string) $g->getKey())->all();
        $costs = Costs::figures($groups);
        $books = self::books($businessId, $groups->map(fn (TravelGroup $g) => (string) $g->operation_id)->all());
        $plans = TravelCostPlan::query()->withoutGlobalScope('business')->whereIn('group_id', $ids)->get()->groupBy(fn (TravelCostPlan $p) => (string) $p->group_id);
        $bookings = TravelBooking::query()->withoutGlobalScope('business')->where('business_id', $businessId)->whereIn('group_id', $ids)->with('dues')->withCount('lines')->get();
        $money = Payments::ofMany($bookings);
        $bookings = $bookings->groupBy(fn (TravelBooking $b) => (string) $b->group_id);
        $out = [];

        foreach ($groups as $group) {
            $id = (string) $group->getKey();
            $book = $books[(string) $group->operation_id] ?? [];
            $take = function (string $code) use (&$book): int {
                $n = $book[$code] ?? 0;
                unset($book[$code]);

                return $n;
            };
            $mine = $bookings->get($id, new Collection);
            $seated = $mine->whereIn('state', TravelBooking::SEATED);
            $agreed = (int) $seated->filter(fn (TravelBooking $b) => ! $b->isIncome())->sum('total_paisa');
            $people = (int) $seated->sum('lines_count');
            $row = ['people' => $people, 'income' => $agreed + $take(Payments::INCOME), 'waiting_income' => $agreed, 'kept' => $take(Payments::KEPT), 'air' => $air ? $take('air') : null];
            unset($book['air']);

            // Before the journey the costs stand in 1160, by kind only in the rows; after it the books have them.
            foreach (Costs::ACCOUNTS as $kind => $code) {
                $row[$kind] = Costs::left($group) ? -$take($code) : $costs[$id]['kinds'][$kind] - $take($code);
            }

            $row['lost'] = -$take(Costs::LOST);
            $row += ['more' => (int) array_sum(array_filter($book, fn (int $n, $code) => str_starts_with((string) $code, '4'), ARRAY_FILTER_USE_BOTH)), 'extra' => -(int) array_sum(array_filter($book, fn (int $n, $code) => ! str_starts_with((string) $code, '4'), ARRAY_FILTER_USE_BOTH))];
            $row['cost'] = $row['tickets'] + $row['stay'] + $row['other'] + $row['lost'] + $row['extra'];
            $row['profit'] = $row['income'] + $row['kept'] + (int) $row['air'] + $row['more'] - $row['cost'];
            $row['planned'] = (int) $plans->get($id, new Collection)->sum(fn (TravelCostPlan $p) => $p->each_paisa * $people + $p->fixed_paisa);
            $row['left'] = (int) $seated->sum(fn (TravelBooking $b) => $money[(string) $b->getKey()]['left']);
            $row['held'] = (int) $mine->where('state', TravelBooking::CANCELLED)->sum(fn (TravelBooking $b) => $money[(string) $b->getKey()]['held']);
            $row['owed'] = $costs[$id]['owed'];
            $out[$id] = $row + ['bookings' => $seated->count()];
        }

        return $out;
    }

    /** Profit in percent of what the bookings come to; null without any. @param array<string, int|null> $row */
    public static function percent(array $row): ?string
    {
        return $row['income'] > 0 ? Display::number(rtrim(rtrim(number_format($row['profit'] * 100 / $row['income'], 1, '.', ''), '0'), '.')).'%' : null;
    }

    /** Profit for each traveller, whole paisa. @param array<string, int|null> $row */
    public static function each(array $row): ?int
    {
        return $row['people'] > 0 ? intdiv((int) $row['profit'], (int) $row['people']) : null;
    }

    /** @param iterable<array<string, int|null>> $rows @return array<string, int> */
    public static function sum(iterable $rows): array
    {
        $rows = collect($rows);

        return array_combine(self::SUMS, array_map(fn (string $k) => (int) $rows->sum($k), self::SUMS));
    }

    /** The list of groups. open: the next departure first; the others: the latest first. @return Builder<TravelGroup> */
    public static function groups(Business $business, string $show, ?string $packageId = null, string $search = ''): Builder
    {
        $states = match ($show) {
            'open' => [TravelGroup::PLANNED, TravelGroup::ACTIVE, TravelGroup::TRAVELLING], 'over' => [TravelGroup::COMPLETED], 'cancelled' => [TravelGroup::CANCELLED], default => TravelGroup::STATES
        };
        $like = fn (string $text) => '%'.addcslashes(mb_strtolower($text), '%_\\').'%';

        return TravelGroup::query()->withoutGlobalScope('business')->where('travel_groups.business_id', $business->getKey())->inState(...$states)->with(['operation', 'package'])
            ->when($packageId, fn (Builder $q) => $q->where('package_id', $packageId))
            ->when($search !== '', fn (Builder $q) => $q->where(fn (Builder $w) => $w->whereRaw('lower(travel_groups.name) like ?', [$like($search)])->orWhereHas('operation', fn (Builder $o) => $o->whereRaw('lower(code) like ?', [$like((string) BanglaInput::digits($search))]))))
            ->orderBy('departs_on', $show === 'open' ? 'asc' : 'desc')->orderBy('name')->orderBy('travel_groups.id');
    }

    /** Income less cost on each account of income and cost, by operation; lines of air tickets together under "air". @param list<string> $operationIds @return array<string, array<string, int>> */
    private static function books(string $businessId, array $operationIds): array
    {
        $out = [];

        foreach (DB::table('ledger_lines as l')->join('accounts as a', 'a.id', '=', 'l.account_id')->join('ledger_entries as e', 'e.id', '=', 'l.entry_id')->leftJoin('vouchers as v', 'v.id', '=', 'e.voucher_id')->where('l.business_id', $businessId)->whereIn('l.operation_id', $operationIds)
            ->whereIn('a.account_type', ['income', 'expense'])->where('l.is_closing', false)->groupByRaw('1, 2')
            ->selectRaw("l.operation_id, case when v.voucher_type in ('air_ticket', 'air_ticket_refund') then 'air' else a.code end as code, sum(l.credit) - sum(l.debit) as net")->get() as $r) {
            $out[(string) $r->operation_id][(string) $r->code] = (int) $r->net;
        }

        return $out;
    }

    /** Air tickets that name the group: how many were sold apart. */
    public static function airTickets(TravelGroup $group): int
    {
        return DB::table('air_tickets as t')->join('air_ticket_sales as s', 's.id', '=', 't.sale_id')->where('s.business_id', $group->business_id)->where('s.group_id', $group->getKey())->where('t.state', '<>', 'void')->count();
    }

    /** @return array<string, string> kind => words */
    public static function kinds(): array
    {
        return collect(TravelCost::KINDS)->mapWithKeys(fn (string $k) => [$k => (string) __('travel_costs.kinds.'.$k)])->all();
    }
}
