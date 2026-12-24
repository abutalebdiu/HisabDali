<?php

namespace App\Modules\CommunityWorks\Support;

use App\Models\Business;
use App\Modules\CommunityWorks\Models\CommunityWork;
use App\Modules\CoreReports\Support\Fmt;
use Illuminate\Support\Facades\DB;

/**
 * M50.04, M51.03 What was given for and spent on each work between two days,
 * from the ledger, with a last row for everything on no work: so the sums are
 * those of the whole business. Added by hand (batch 31).
 */
final class WorkReport
{
    public const REPORTS = [Works::BUILDING => 'community.building.works', Works::PROGRAM => 'community.club.programs'];

    /** @return array{rows: list<array{id: ?string, name: string, state: string, budget: ?int, given: int, spent: int}>, given: int, spent: int} */
    public static function table(Business $business, string $type, string $from, string $to): array
    {
        $sums = DB::table('ledger_lines as l')->join('accounts as a', 'a.id', '=', 'l.account_id')->leftJoin('community_works as w', fn ($j) => $j->on('w.id', '=', 'l.operation_id')->where('w.type', $type))
            ->where('l.business_id', $business->getKey())->whereIn('a.account_type', ['income', 'expense'])->where('l.is_closing', false)->whereBetween('l.entry_date', [$from, $to])
            ->groupBy('w.id')->selectRaw("w.id, sum(case when a.account_type = 'income' then l.credit - l.debit else 0 end) as given, sum(case when a.account_type = 'expense' then l.debit - l.credit else 0 end) as spent")
            ->get()->keyBy(fn ($r) => (string) $r->id);
        $rows = Works::query($business, $type)->with('operation')->whereIn('community_works.id', $sums->keys()->filter()->values()->all())->orderBy('starts_on')->orderBy('name')->get()
            ->map(fn (CommunityWork $w) => ['id' => (string) $w->getKey(), 'name' => $w->name, 'state' => $w->stateLabel(), 'budget' => $w->budget_paisa, 'given' => (int) $sums[(string) $w->getKey()]->given, 'spent' => (int) $sums[(string) $w->getKey()]->spent])
            ->filter(fn (array $r) => $r['given'] !== 0 || $r['spent'] !== 0)->values()->all();
        $rest = $sums->get('');

        if ($rest !== null && ((int) $rest->given !== 0 || (int) $rest->spent !== 0)) {
            $rows[] = ['id' => null, 'name' => (string) __('community_works.types.'.$type.'.no_work'), 'state' => '', 'budget' => null, 'given' => (int) $rest->given, 'spent' => (int) $rest->spent];
        }

        return ['rows' => $rows, 'given' => array_sum(array_column($rows, 'given')), 'spent' => array_sum(array_column($rows, 'spent'))];
    }

    /** For the page and the files. @param array{rows: list<array<string, mixed>>, given: int, spent: int} $table @return array{columns: list<array<string, mixed>>, rows: list<array<string, mixed>>, totals: ?array<string, mixed>} */
    public static function sheet(array $table, string $type): array
    {
        $label = fn (string $key) => (string) __('community_works.report.columns.'.$key);
        $money = fn (string $key) => ['key' => $key, 'label' => $label($key), 'money' => true, 'align' => 'right'];

        return [
            'columns' => [['key' => 'name', 'label' => (string) __('community_works.types.'.$type.'.one')], ['key' => 'state', 'label' => $label('state')], $money('budget'), $money('given'), $money('spent')],
            'rows' => array_map(fn (array $r) => ['name' => $r['name'], 'state' => $r['state'], 'budget' => $r['budget'] === null ? '' : Fmt::money($r['budget']), 'given' => Fmt::money($r['given']), 'spent' => Fmt::money($r['spent'])], $table['rows']),
            'totals' => $table['rows'] === [] ? null : ['name' => (string) __('reports.total'), 'state' => '', 'budget' => '', 'given' => Fmt::money($table['given']), 'spent' => Fmt::money($table['spent'])],
        ];
    }
}
