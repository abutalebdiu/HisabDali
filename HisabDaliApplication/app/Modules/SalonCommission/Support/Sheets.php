<?php

namespace App\Modules\SalonCommission\Support;

use App\Models\Business;
use App\Modules\SalonBills\Support\Bills;
use App\Modules\SalonCommission\Models\CommissionChange;
use App\Modules\SalonCommission\Models\CommissionLine;
use App\Modules\SalonCommission\Models\CommissionMonth;
use App\Modules\SalonCommission\Models\CommissionSheet;
use App\Modules\SalonServices\Models\SalonStaff;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * M42.04 A month as the pages, the print and the my-page show it, the same
 * shape whether it is closed (what was kept) or still open (worked out now).
 * Added by hand (batch 26).
 */
final class Sheets
{
    public static function closed(Business $business, string $month): ?CommissionMonth
    {
        return CommissionMonth::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->closed()->where('month', $month)->first();
    }

    /**
     * Everybody with something in this month.
     *
     * @return list<array{staff_id: string, name: string, by: string, count: int, net: int, services: int, goods: int, back: int, changes: int, carried: int, total: int, in_salary: ?int}>
     */
    public static function month(Business $business, string $month, ?CommissionMonth $closed, ?string $staffId = null): array
    {
        if ($closed !== null) {
            $sheets = $closed->sheets()->when($staffId, fn ($q) => $q->where('staff_id', $staffId))->get();
            $counts = CommissionLine::query()->withoutGlobalScope('business')->whereIn('sheet_id', $sheets->modelKeys())->whereIn('kind', ['bill', 'late'])->groupBy('sheet_id')->selectRaw('sheet_id, count(*) as n, sum(net_paisa) as net')->get()->keyBy('sheet_id');

            return $sheets->map(fn (CommissionSheet $s) => [
                'staff_id' => (string) $s->staff_id, 'name' => $s->name, 'by' => $s->by, 'count' => (int) ($counts[$s->getKey()]->n ?? 0), 'net' => (int) ($counts[$s->getKey()]->net ?? 0),
                'services' => $s->services_paisa, 'goods' => $s->goods_paisa, 'back' => $s->back_paisa, 'changes' => $s->changes_paisa, 'carried' => $s->carried_paisa, 'total' => $s->total_paisa,
                'in_salary' => $s->by === CommissionSheet::SALARY && $s->employee_id !== null ? Commission::inSalary((string) $s->employee_id, $month) : null,
            ])->values()->all();
        }

        $live = Reckon::month($business, $month, $staffId);
        $by = Commission::by($business, array_column($live, 'staff'), $month);

        return array_values(array_map(fn (array $s, string $id) => [
            'staff_id' => $id, 'name' => $s['staff']->name, 'by' => $by[$id], 'count' => count(array_filter($s['lines'], fn (array $l) => $l['kind'] !== 'back')), 'net' => array_sum(array_map(fn (array $l) => $l['kind'] === 'back' ? 0 : $l['net_paisa'], $s['lines'])),
            'services' => $s['services'], 'goods' => $s['goods'], 'back' => $s['back'], 'changes' => $s['changes'], 'carried' => $s['carried'], 'total' => $s['total'], 'in_salary' => null,
        ], $live, array_keys($live)));
    }

    /** The lines of one person, the same keys as Reckon::month(). @return list<array<string, mixed>> */
    public static function lines(Business $business, SalonStaff $staff, string $month, ?CommissionMonth $closed): array
    {
        if ($closed === null) {
            return Reckon::month($business, $month, (string) $staff->getKey())[(string) $staff->getKey()]['lines'] ?? [];
        }

        $sheet = $closed->sheets()->where('staff_id', $staff->getKey())->first();

        return $sheet === null ? [] : $sheet->lines()->get()->map(fn (CommissionLine $l) => ['day' => $l->day->toDateString()] + $l->only(['kind', 'salon_bill_id', 'bill_number', 'what', 'goods', 'qty', 'net_paisa', 'rules', 'amount_paisa']))->all();
    }

    /** @return Collection<int, CommissionChange> */
    public static function changes(SalonStaff $staff, string $month): Collection
    {
        return CommissionChange::query()->withoutGlobalScope('business')->where('staff_id', $staff->getKey())->where('month', $month)->standing()->with('creator:id,name')->orderBy('created_at')->get();
    }

    /** Services of the month that nobody's name is on (a sale at the plain counter counts as one): they give nobody a commission. */
    public static function nameless(Business $business, string $from, string $to): int
    {
        return DB::table('salon_bill_lines as l')->join('salon_bills as b', 'b.id', '=', 'l.salon_bill_id')->where('b.business_id', $business->getKey())->where('b.state', 'open')->whereBetween('b.day', [$from, $to])->where('l.kind', 'service')->whereNull('l.staff_id')->count()
            + Bills::withoutBill($business)->whereBetween('vouchers.voucher_date', [$from, $to])->count();
    }
}
