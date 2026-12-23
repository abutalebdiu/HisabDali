<?php

namespace App\Modules\ConLabour\Support;

use App\Models\Business;
use App\Modules\ConLabour\Models\ConAttendanceDetail;
use App\Modules\ConProjects\Models\ConProject;
use App\Modules\Labour\Models\Attendance;
use App\Modules\Labour\Support\WageBook;
use Illuminate\Support\Facades\DB;

/**
 * M45.03 Reading the wages of sites. What a site cost is read from the
 * ledger (5140 with the project). What is owed belongs to a person, not to a
 * site (2020 has no project): money given counts for the oldest work first,
 * so what is still owed is that of the last work, and by its site. Added by
 * hand (batch 28).
 */
final class Wages
{
    /** Wages of the project in the books, and what of them is still owed. @return array{wages: int, owed: int} */
    public static function figures(ConProject $project): array
    {
        return self::all((string) $project->business_id, [(string) $project->operation_id])[(string) $project->operation_id];
    }

    /** @param list<string> $operationIds @return array<string, array{wages: int, owed: int}> by operation id */
    public static function all(string $businessId, array $operationIds): array
    {
        $wages = DB::table('ledger_lines as l')->join('accounts as a', 'a.id', '=', 'l.account_id')->where('l.business_id', $businessId)->where('a.code', \App\Modules\Labour\Support\LabourSettings::account('wages'))->whereIn('l.operation_id', $operationIds)
            ->groupBy('l.operation_id')->selectRaw('l.operation_id, coalesce(sum(l.debit), 0) - coalesce(sum(l.credit), 0) as n')->pluck('n', 'operation_id');
        $rows = DB::table('labour_attendances')->where('business_id', $businessId)->whereIn('operation_id', $operationIds)->where('status', Attendance::DONE);
        $open = self::open($businessId, (clone $rows)->distinct()->pluck('party_id')->map(strval(...))->all());
        $owed = [];

        foreach ($open === [] ? [] : (clone $rows)->whereIn('id', array_keys($open))->pluck('operation_id', 'id') as $id => $operationId) {
            $owed[(string) $operationId] = ($owed[(string) $operationId] ?? 0) + $open[(string) $id];
        }

        return collect($operationIds)->mapWithKeys(fn (string $id) => [$id => ['wages' => (int) ($wages[$id] ?? 0), 'owed' => $owed[$id] ?? 0]])->all();
    }

    /**
     * Attendance rows of these people with something still owed: id => paisa,
     * the last work first, together never more than the person is owed.
     *
     * @param  list<string>  $partyIds
     * @return array<string, int>
     */
    public static function open(string $businessId, array $partyIds): array
    {
        $owed = array_filter(WageBook::shown($businessId, $partyIds), fn (int $v) => $v > 0);

        if ($owed === []) {
            return [];
        }

        $before = DB::table('labour_attendances')->where('business_id', $businessId)->where('status', Attendance::DONE)->where('amount_paisa', '>', 0)->whereIn('party_id', array_keys($owed))
            ->selectRaw('id, party_id, amount_paisa, coalesce(sum(amount_paisa) over (partition by party_id order by worked_on desc, created_at desc, id desc rows between unbounded preceding and 1 preceding), 0) as before');
        $case = implode(' ', array_fill(0, count($owed), 'when ?::uuid then ?::bigint'));
        $bind = collect($owed)->flatMap(fn (int $v, string $id) => [$id, $v])->all();

        return DB::query()->fromSub($before, 'r')->selectRaw("r.id, least(r.amount_paisa, (case r.party_id {$case} end) - r.before) as open", $bind)->whereRaw("r.before < (case r.party_id {$case} end)", $bind)
            ->pluck('open', 'id')->map(fn ($v) => (int) $v)->all();
    }

    /**
     * Wages of a time by person, site or month; the sums are those of the
     * ledger (5140) for these projects.
     *
     * @param  list<string>  $operationIds  projects that may be seen
     * @return list<array{key: string, label: string, days: float, hours: float, day_paisa: int, overtime_paisa: int, job_paisa: int, total: int}>
     */
    public static function report(Business $business, array $operationIds, string $from, string $to, string $by): array
    {
        $key = ['person' => 'a.party_id::text', 'project' => 'a.operation_id::text', 'month' => "to_char(a.worked_on, 'YYYY-MM')"][$by];
        $rows = DB::table('labour_attendances as a')->leftJoin('con_attendance_details as d', 'd.attendance_id', '=', 'a.id')->where('a.business_id', $business->getKey())->where('a.status', Attendance::DONE)->whereIn('a.operation_id', $operationIds)->whereBetween('a.worked_on', [$from, $to])
            ->groupByRaw($key)->selectRaw("{$key} as key, coalesce(sum(a.qty), 0) as days, coalesce(sum(d.overtime_hours), 0) as hours, coalesce(sum(a.amount_paisa), 0) as total,
                coalesce(sum(case when a.pay_basis = 'contract' then a.amount_paisa else 0 end), 0) as job, coalesce(sum(round(d.overtime_hours * d.overtime_rate_paisa)), 0) as overtime")->get();
        $names = match ($by) {
            'person' => DB::table('parties')->where('business_id', $business->getKey())->whereIn('id', $rows->pluck('key')->all())->pluck('name', 'id'),
            'project' => DB::table('operations')->where('business_id', $business->getKey())->whereIn('id', $rows->pluck('key')->all())->pluck('title', 'id'),
            default => collect(),
        };

        return $rows->map(fn (object $r) => ['key' => (string) $r->key, 'label' => $by === 'month' ? \Illuminate\Support\Carbon::parse($r->key.'-01')->locale(app()->getLocale())->translatedFormat('F Y') : (string) ($names[$r->key] ?? ''),
            'days' => (float) $r->days, 'hours' => (float) $r->hours, 'day_paisa' => (int) $r->total - (int) $r->job - (int) $r->overtime, 'overtime_paisa' => (int) $r->overtime, 'job_paisa' => (int) $r->job, 'total' => (int) $r->total])
            ->sortBy(fn (array $r) => $by === 'month' ? $r['key'] : $r['label'])->values()->all();
    }

    /**
     * The wage sheet of a time: one line for each person and trade with the
     * days worked, for paying at the site and signing.
     *
     * @param  list<string>  $operationIds
     * @return list<array{party_id: string, name: string, trade: string, by_day: array<string, float>, days: float, hours: float, job_paisa: int, total: int}>
     */
    public static function sheet(Business $business, array $operationIds, string $from, string $to): array
    {
        $rows = Attendance::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->done()->whereIn('operation_id', $operationIds)->whereBetween('worked_on', [$from, $to])->with('party')->orderBy('worked_on')->get();
        $details = Sheets::details($rows);
        $out = [];

        foreach ($rows as $row) {
            /** @var ConAttendanceDetail|null $detail */
            $detail = $details[(string) $row->getKey()] ?? null;
            $id = (string) $row->party_id;
            $day = $row->worked_on->toDateString();
            $line = $out[$id] ?? ['party_id' => $id, 'name' => (string) $row->party?->name, 'trades' => [], 'by_day' => [], 'days' => 0.0, 'hours' => 0.0, 'job_paisa' => 0, 'total' => 0];
            $detail?->trade !== null && $line['trades'][$detail->trade] = true;
            $line['by_day'][$day] = ($line['by_day'][$day] ?? 0) + (float) $row->qty;
            $line['days'] += (float) $row->qty;
            $line['hours'] += (float) ($detail?->overtime_hours ?? 0);
            $line['job_paisa'] += $row->pay_basis === 'contract' ? (int) $row->amount_paisa : 0;
            $line['total'] += (int) $row->amount_paisa;
            $out[$id] = $line;
        }

        return collect($out)->map(fn (array $l) => ['trade' => implode(', ', array_map(ConLabourSettings::tradeLabel(...), array_keys($l['trades'])))] + $l)->sortBy('name')->values()->all();
    }
}
