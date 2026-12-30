<?php

namespace App\Modules\GarageReports\Support;

use App\Models\Business;
use App\Models\Voucher;
use App\Modules\GarageBills\Models\GarageBill;
use App\Modules\GarageBills\Models\GarageBillLine;
use App\Modules\GarageJobs\Models\GarageJob;
use App\Modules\GarageMechanics\Support\Commission;
use App\Modules\SchoolCosts\Support\CostFigures;
use App\Support\Access\Access;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * M84.03 What a garage earned and spent.
 *
 *  - sums(): the days of the period out of the ledger: labour, parts, what
 *    came back, cost of parts of the shop (5010) and of parts from outside
 *    (5944), pay of mechanics and staff, other costs, what is left. All
 *    accounts of income and expense stand in one of them, so the last line is
 *    the profit of the books.
 *  - jobs(): each job that was billed in the period with all it brought and
 *    cost on whatever day (a part may be bought in the month before), its
 *    commission as the rules count it, reckoned or not.
 *  - kinds() the same by kind of vehicle; works() labour by name.
 *
 * Pay of people is there only for who may see it (seesPay()); others see
 * neither it nor what is left. It only reads. Added by hand (batch 47).
 */
final class GarageBook
{
    public const LABOUR = '4010';

    public const PARTS = '4020';

    private const BACK = '4900';

    private const OWN = '5010';

    private const OUTSIDE = '5944';

    public const SUMS = ['labour', 'parts', 'other_in', 'back', 'own', 'outside', 'pay', 'other_out', 'left'];

    /** Which way a sum counts in what is left. */
    public const SIGNS = ['labour' => 1, 'parts' => 1, 'other_in' => 1, 'back' => -1, 'own' => -1, 'outside' => -1, 'pay' => -1, 'other_out' => -1];

    public const JOB = ['labour', 'parts', 'own', 'outside', 'other', 'commission', 'left'];

    public static function seesPay(): bool
    {
        return Access::allows('service.garage.wage.view') && Access::allows('hr.salary.view');
    }

    /** @return array<string, int> SUMS in paisa, with discount (given on the bills, already out of the income) and counted (commission of the days that is not reckoned yet) */
    public static function sums(Business $b, string $from, string $until): array
    {
        $is = fn (string $code) => "a.code = '".$code."'";
        $pay = "a.code in ('".implode("','", CostFigures::PAY)."')";
        $named = fn (array $codes) => "a.code not in ('".implode("','", $codes)."')";
        $row = self::lines($b)->whereBetween('l.entry_date', [$from, $until])->selectRaw("
            coalesce(sum(case when {$is(self::LABOUR)} then l.credit - l.debit end), 0) as labour, coalesce(sum(case when {$is(self::PARTS)} then l.credit - l.debit end), 0) as parts, coalesce(sum(case when {$is(self::BACK)} then l.debit - l.credit end), 0) as back,
            coalesce(sum(case when a.account_type = 'income' and {$named([self::LABOUR, self::PARTS, self::BACK])} then l.credit - l.debit end), 0) as other_in,
            coalesce(sum(case when {$is(self::OWN)} then l.debit - l.credit end), 0) as own, coalesce(sum(case when {$is(self::OUTSIDE)} then l.debit - l.credit end), 0) as outside, coalesce(sum(case when a.account_type = 'expense' and {$pay} then l.debit - l.credit end), 0) as pay,
            coalesce(sum(case when a.account_type = 'expense' and {$named([self::OWN, self::OUTSIDE, ...CostFigures::PAY])} then l.debit - l.credit end), 0) as other_out")->first();
        $out = array_map(fn ($n) => (int) $n, (array) $row);
        $out['left'] = array_sum(array_map(fn (string $k) => self::SIGNS[$k] * $out[$k], array_keys(self::SIGNS)));
        $out['discount'] = (int) self::sales($b)->whereBetween('v.voucher_date', [$from, $until])->sum('vl.discount_paisa');
        $people = Commission::byMechanic($b, $from, $until);
        $out['counted'] = max(0, array_sum(array_column($people, 'commission_paisa')) - array_sum(array_column($people, 'reckoned_paisa')));

        return $out;
    }

    /**
     * Jobs with a bill of these days, the largest gain first.
     *
     * @return list<array<string, mixed>> job (GarageJob with vehicle), kind, day and JOB in paisa
     */
    public static function jobs(Business $b, string $from, string $until, int $most = 1000): array
    {
        $bills = GarageBill::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->where('state', GarageBill::OPEN)->whereBetween('given_on', [$from, $until])->with('job.vehicle')->orderByDesc('given_on')->orderByDesc('created_at')->limit($most)->get();

        if ($bills->isEmpty()) {
            return [];
        }

        $ids = $bills->pluck('job_id')->map(fn ($id) => (string) $id)->all();
        $books = self::lines($b)->whereIn('l.operation_id', $ids)->whereIn('a.account_type', ['income', 'expense'])->whereNotIn('a.code', CostFigures::PAY)->groupBy('l.operation_id')->selectRaw("l.operation_id as id,
            sum(case when a.code = '".self::LABOUR."' then l.credit - l.debit else 0 end) as labour, sum(case when a.account_type = 'income' and a.code <> '".self::LABOUR."' then l.credit - l.debit else 0 end) as parts,
            sum(case when a.code = '".self::OWN."' then l.debit - l.credit else 0 end) as own, sum(case when a.code = '".self::OUTSIDE."' then l.debit - l.credit else 0 end) as outside,
            sum(case when a.account_type = 'expense' and a.code not in ('".self::OWN."', '".self::OUTSIDE."') then l.debit - l.credit else 0 end) as other")->get()->keyBy('id');
        $people = Commission::byJob($b, $ids);

        return $bills->map(function (GarageBill $bill) use ($books, $people) {
            $id = (string) $bill->job_id;
            $row = array_map(fn (string $k) => (int) ($books[$id]->{$k} ?? 0), array_combine($keys = ['labour', 'parts', 'own', 'outside', 'other'], $keys)) + ['commission' => (int) ($people[$id]['commission_paisa'] ?? 0)];

            return ['job' => $bill->job, 'bill' => $bill, 'kind' => (string) $bill->job->vehicle?->kind, 'day' => $bill->given_on->toDateString()] + $row + ['left' => $row['labour'] + $row['parts'] - $row['own'] - $row['outside'] - $row['other'] - $row['commission']];
        })->sortByDesc('left')->values()->all();
    }

    /** The jobs by kind of vehicle. @param list<array<string, mixed>> $jobs @return list<array<string, mixed>> kind, count and JOB */
    public static function kinds(array $jobs): array
    {
        return collect($jobs)->groupBy('kind')->map(fn (Collection $all, string $kind) => ['kind' => $kind, 'count' => $all->count()] + collect(self::JOB)->mapWithKeys(fn (string $k) => [$k => (int) $all->sum($k)])->all())->sortByDesc('left')->values()->all();
    }

    /** Labour by the name of the work, the largest sum first. @return list<array{name: string, count: int, sum: int, free: int}> */
    public static function works(Business $b, string $from, string $until, int $most = 200): array
    {
        return DB::table('garage_bill_lines as x')->join('garage_bills as g', 'g.id', '=', 'x.bill_id')->where('g.business_id', $b->getKey())->where('g.state', GarageBill::OPEN)->whereBetween('g.given_on', [$from, $until])->where('x.kind', GarageBillLine::LABOUR)
            ->groupByRaw('lower(x.name)')->orderByRaw('sum(x.net_paisa) desc')->orderByRaw('min(x.name)')->limit($most)->selectRaw('min(x.name) as name, count(*) as n, sum(x.net_paisa) as paisa, count(*) filter (where x.free) as free')
            ->get()->map(fn (object $r) => ['name' => (string) $r->name, 'count' => (int) $r->n, 'sum' => (int) $r->paisa, 'free' => (int) $r->free])->all();
    }

    /** Work and commission by mechanic. @return list<array<string, mixed>> */
    public static function mechanics(Business $b, string $from, string $until): array
    {
        return array_values(Commission::byMechanic($b, $from, $until));
    }

    /** Vehicles in the garage now, those that are late, and those that are ready. @return array{here: int, late: int, ready: int} */
    public static function now(Business $b, string $today): array
    {
        $row = DB::table('garage_jobs')->where('business_id', $b->getKey())->whereIn('state', GarageJob::OPEN)
            ->selectRaw("count(*) as here, count(*) filter (where state = ?) as ready, count(*) filter (where state <> ? and promised_on < ?) as late", [GarageJob::READY, GarageJob::READY, $today])->first();

        return ['here' => (int) $row->here, 'ready' => (int) $row->ready, 'late' => (int) $row->late];
    }

    /** Money that came in on a day from customers, less what went back. */
    public static function taken(Business $b, string $day): int
    {
        return (int) self::lines($b)->join('vouchers as v', 'v.id', '=', 'e.voucher_id')->where('l.entry_date', $day)->where('a.is_payment_account', true)->whereIn('v.voucher_type', ['sale', 'collection', 'sale_return', 'advance_back'])->sum(DB::raw('l.debit - l.credit'));
    }

    // -------------------------------------------------------------- inside

    private static function lines(Business $b): Builder
    {
        return DB::table('ledger_lines as l')->join('accounts as a', 'a.id', '=', 'l.account_id')->join('ledger_entries as e', 'e.id', '=', 'l.entry_id')->where('l.business_id', $b->getKey())->where('l.is_closing', false);
    }

    private static function sales(Business $b): Builder
    {
        return DB::table('vouchers as v')->join('voucher_lines as vl', 'vl.voucher_id', '=', 'v.id')->where('v.business_id', $b->getKey())->where('v.voucher_type', 'sale')->where('v.status', Voucher::POSTED)->where('vl.line_kind', 'item');
    }
}
