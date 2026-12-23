<?php

namespace App\Modules\SalonCommission\Support;

use App\Models\Business;
use App\Models\Voucher;
use App\Modules\Budgets\Support\Months as MonthDays;
use App\Modules\SalonCommission\Models\CommissionChange;
use App\Modules\SalonCommission\Models\CommissionSheet;
use App\Modules\SalonServices\Models\SalonService;
use App\Modules\SalonServices\Models\SalonStaff;
use App\Modules\Stock\Support\Num;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * M42.04 The commission of a month that is not closed, worked out from the
 * bills that stand. Reads only; Support\Months keeps the result.
 *
 * Lines are those of bills of that month with a name on them. The first
 * month after the last closed one also takes in what came too late for its
 * own month: a line of a closed month that got its name afterwards (late),
 * and a bill or goods of a closed month that came back (back, a minus).
 * A return that is cancelled afterwards comes back the same way: a line
 * "back" below zero, so a plus, in the month that is open (batch 28).
 * Goods that came back before the month is closed count only for what stayed.
 *
 * Added by hand (batch 26).
 */
final class Reckon
{
    /**
     * @return array<string, array{staff: SalonStaff, lines: list<array<string, mixed>>, services: int, goods: int, back: int, changes: int, change_rows: Collection<int, CommissionChange>, carried: int, total: int}> by staff id, by name
     */
    public static function month(Business $business, string $month, ?string $staffId = null): array
    {
        [$first, $last] = [MonthDays::first($month), MonthDays::last($month)];
        $closed = Months::lastClosed($business);
        $lines = self::price($business, self::bills($business, $staffId)->whereBetween('b.day', [$first, $last])->get(), 'bill');

        if ($closed !== null && $month === MonthDays::add($closed, 1)) {
            $lines = [...self::price($business, self::bills($business, $staffId)->where('b.day', '<', $first)->where('b.day', '>=', MonthDays::first(Months::firstClosed($business)))->get(), 'late'), ...$lines, ...self::back($business, $staffId)];
            $carried = self::carried($business, $staffId);
        }

        $changes = CommissionChange::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('month', $month)->standing()->when($staffId, fn ($q) => $q->where('staff_id', $staffId))->with('creator:id,name')->orderBy('created_at')->get()->groupBy(fn (CommissionChange $c) => (string) $c->staff_id);
        $carried ??= [];
        $by = [];

        foreach ($lines as $line) {
            $by[$line['staff_id']][] = $line;
        }

        $ids = array_unique([...array_keys($by), ...$changes->keys()->all(), ...array_keys($carried)]);
        $out = [];

        foreach (SalonStaff::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->whereKey($ids)->with('employee')->get()->sortBy(fn (SalonStaff $s) => $s->name) as $staff) {
            $id = (string) $staff->getKey();
            $mine = $by[$id] ?? [];
            $sum = fn (bool $goods, array $kinds) => array_sum(array_map(fn (array $l) => $l['goods'] === $goods && in_array($l['kind'], $kinds, true) ? $l['amount_paisa'] : 0, $mine));
            [$services, $goods, $back] = [$sum(false, ['bill', 'late']), $sum(true, ['bill', 'late']), $sum(false, ['back']) + $sum(true, ['back'])];
            $rows = $changes[$id] ?? collect();
            $more = (int) $rows->sum('amount_paisa');
            $out[$id] = ['staff' => $staff, 'lines' => $mine, 'services' => $services, 'goods' => $goods, 'back' => $back, 'changes' => $more, 'change_rows' => $rows, 'carried' => $carried[$id] ?? 0, 'total' => $services + $goods - $back + $more - ($carried[$id] ?? 0)];
        }

        return $out;
    }

    /** Lines of bills that stand and that no closed month has taken in. */
    private static function bills(Business $business, ?string $staffId): Builder
    {
        return DB::table('salon_bill_lines as l')->join('salon_bills as b', 'b.id', '=', 'l.salon_bill_id')->join('vouchers as v', 'v.id', '=', 'b.voucher_id')
            ->where('b.business_id', $business->getKey())->where('b.state', 'open')->where('v.status', Voucher::POSTED)->whereNotNull('l.staff_id')->when($staffId, fn ($q) => $q->where('l.staff_id', $staffId))
            ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('salon_commission_lines as f')->whereColumn('f.salon_bill_line_id', 'l.id')->whereIn('f.kind', ['bill', 'late']))
            ->orderBy('b.day')->orderBy('v.number')->orderBy('l.line_no')
            ->select(['l.id', 'l.salon_bill_id', 'l.voucher_line_id', 'l.kind', 'l.service_id', 'l.staff_id', 'l.name', 'l.qty', 'l.net_paisa', 'b.day', 'v.number']);
    }

    /** @param Collection<int, object> $rows @return list<array<string, mixed>> */
    private static function price(Business $business, Collection $rows, string $kind): array
    {
        if ($rows->isEmpty()) {
            return [];
        }

        $rules = Rules::all($business);
        $services = SalonService::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->whereKey($rows->pluck('service_id')->filter()->unique()->all())->with('parts')->get()->keyBy(fn (SalonService $s) => (string) $s->getKey());
        $gone = self::returned($rows->pluck('voucher_line_id')->filter()->all());
        $out = [];

        foreach ($rows as $row) {
            $qty = Num::parse((string) $row->qty, Num::QTY);
            $left = max(0, $qty - ($gone[(string) $row->voucher_line_id] ?? 0));

            if ($left === 0) {
                continue;
            }

            $net = Rules::share((int) $row->net_paisa, $left, $qty);
            $goods = $row->kind === 'goods';
            $of = Rules::price($rules, (string) $row->staff_id, $goods ? null : ($services[(string) $row->service_id] ?? null), $net, $left, substr((string) $row->day, 0, 10));
            $out[] = [
                'kind' => $kind, 'staff_id' => (string) $row->staff_id, 'salon_bill_id' => (string) $row->salon_bill_id, 'salon_bill_line_id' => (string) $row->id, 'day' => substr((string) $row->day, 0, 10), 'bill_number' => (string) $row->number,
                'what' => mb_substr((string) $row->name, 0, 160), 'goods' => $goods, 'qty' => Num::format($left, Num::QTY), 'net_paisa' => $net, 'rules' => $of['rules'], 'amount_paisa' => $of['amount'],
            ];
        }

        return $out;
    }

    /** What closed months counted and came back since: the whole of a bill that was reversed, or the part of goods returned; below zero what is there again because a return was cancelled. @return list<array<string, mixed>> */
    private static function back(Business $business, ?string $staffId): array
    {
        $rows = DB::table('salon_commission_lines as f')->join('salon_commission_sheets as s', 's.id', '=', 'f.sheet_id')->join('salon_bills as b', 'b.id', '=', 'f.salon_bill_id')->join('salon_bill_lines as l', 'l.id', '=', 'f.salon_bill_line_id')->join('vouchers as v', 'v.id', '=', 'b.voucher_id')
            ->where('f.business_id', $business->getKey())->whereIn('f.kind', ['bill', 'late'])->where('f.amount_paisa', '>', 0)->when($staffId, fn ($q) => $q->where('s.staff_id', $staffId))
            ->where(fn ($q) => $q->where('b.state', 'reversed')->orWhere('v.status', '<>', Voucher::POSTED)->orWhereExists(fn ($e) => self::returns($e)->whereColumn('r.ref_line_id', 'l.voucher_line_id'))
                // A return was there when a month was closed: it may be cancelled since.
                ->orWhereColumn('f.qty', '<', 'l.qty')->orWhereExists(fn ($e) => $e->selectRaw('1')->from('salon_commission_lines as h')->whereColumn('h.salon_bill_line_id', 'f.salon_bill_line_id')->where('h.kind', 'back')))
            ->orderBy('f.day')->orderBy('f.id')->get(['f.*', 's.staff_id', 'b.state', 'v.status', 'l.qty as sold', 'l.voucher_line_id']);

        if ($rows->isEmpty()) {
            return [];
        }

        $before = DB::table('salon_commission_lines')->whereIn('salon_bill_line_id', $rows->pluck('salon_bill_line_id')->all())->where('kind', 'back')->groupBy('salon_bill_line_id')->selectRaw('salon_bill_line_id, sum(amount_paisa) as amount, sum(net_paisa) as net, sum(qty) as qty')->get()->keyBy('salon_bill_line_id');
        $gone = self::returned($rows->pluck('voucher_line_id')->filter()->all());
        $out = [];

        foreach ($rows as $row) {
            $had = $before[$row->salon_bill_line_id] ?? null;
            $counted = Num::parse((string) $row->qty, Num::QTY);
            $left = $row->state === 'reversed' || $row->status !== Voucher::POSTED ? 0 : max(0, Num::parse((string) $row->sold, Num::QTY) - ($gone[(string) $row->voucher_line_id] ?? 0));
            // All that is gone of what was counted (below zero: more is there than was counted), less what a closed month took off already.
            $lost = $counted - $left;
            $of = fn (int $paisa) => $lost < 0 ? -Rules::share($paisa, -$lost, $counted) : Rules::share($paisa, $lost, $counted);
            $amount = $of((int) $row->amount_paisa) - (int) ($had->amount ?? 0);

            if ($amount === 0) {
                continue;
            }

            $out[] = [
                'kind' => 'back', 'staff_id' => (string) $row->staff_id, 'salon_bill_id' => (string) $row->salon_bill_id, 'salon_bill_line_id' => (string) $row->salon_bill_line_id, 'day' => substr((string) $row->day, 0, 10), 'bill_number' => (string) $row->bill_number,
                'what' => (string) $row->what, 'goods' => (bool) $row->goods, 'qty' => Num::format($lost - ($had === null ? 0 : self::milli((string) $had->qty)), Num::QTY), 'net_paisa' => $of((int) $row->net_paisa) - (int) ($had->net ?? 0), 'rules' => (array) json_decode((string) $row->rules, true), 'amount_paisa' => $amount,
            ];
        }

        return $out;
    }

    /**
     * What the salary of the last closed month paid more (or less, below
     * zero) than its commission came to. A month below zero is paid as
     * nothing, so its minus goes on.
     *
     * @return array<string, int> staff id => paisa to take off
     */
    private static function carried(Business $business, ?string $staffId): array
    {
        $out = [];

        foreach (CommissionSheet::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->when($staffId, fn ($q) => $q->where('staff_id', $staffId))->orderByDesc('month')->get()->unique('staff_id') as $sheet) {
            if ($sheet->by !== CommissionSheet::SALARY) {
                continue;
            }

            $paid = Commission::inSalary((string) $sheet->employee_id, (string) $sheet->month) ?? max(0, $sheet->total_paisa);
            $paid === $sheet->total_paisa || $out[(string) $sheet->staff_id] = $paid - $sheet->total_paisa;
        }

        return $out;
    }

    /** Thousandths, below zero too. */
    private static function milli(string $qty): int
    {
        return str_starts_with($qty, '-') ? -Num::parse(substr($qty, 1), Num::QTY) : Num::parse($qty, Num::QTY);
    }

    /** Quantity that came back, by line of the sale. @param list<string> $lineIds @return array<string, int> thousandths */
    private static function returned(array $lineIds): array
    {
        return $lineIds === [] ? [] : self::returns(DB::query())->whereIn('r.ref_line_id', $lineIds)->groupBy('r.ref_line_id')->select('r.ref_line_id')->selectRaw('sum(r.qty) as qty')->pluck('qty', 'ref_line_id')->map(fn ($q) => Num::parse((string) $q, Num::QTY))->all();
    }

    private static function returns(Builder $query): Builder
    {
        return $query->from('voucher_lines as r')->join('vouchers as rv', 'rv.id', '=', 'r.voucher_id')->where('rv.voucher_type', 'sale_return')->where('rv.status', Voucher::POSTED);
    }
}
