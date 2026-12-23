<?php

namespace App\Modules\ConLabour\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\ConLabour\Support\Wages;
use App\Modules\ConLabour\Support\WorkerAdvances;
use App\Modules\ConProjects\Support\Projects;
use App\Modules\Labour\Support\WageBook;
use App\Modules\Ledger\Support\Money;
use App\Modules\PrintTemplates\Support\PrintLayout;
use App\Modules\Reports\Support\ReportAccess;
use App\Modules\Reports\Support\ReportExport;
use App\Modules\Reports\Support\ReportPeriod;
use App\Modules\Reports\Support\ReportRegistry;
use App\Support\Display;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/** M45.03 Wages of sites by person, site or month (?export=pdf|xlsx|csv), and the wage sheet of a week to print and sign. Added by hand (batch 28). */
class LabourReportController extends Controller
{
    use LabourPages;

    public const KEY = 'service.contractor.wages';

    public const BY = ['person', 'project', 'month'];

    public function report(Request $request): View|Response
    {
        $business = self::business();
        $by = in_array($request->query('by'), self::BY, true) ? (string) $request->query('by') : 'person';
        $project = $this->chosen($request);
        $period = ReportPeriod::fromRequest($request);
        $found = Wages::report($business, $this->operations($project), $period->from->toDateString(), $period->to->toDateString(), $by);
        $owed = $by === 'person' ? WageBook::shown((string) $business->getKey(), array_column($found, 'key')) : [];
        $advance = match ($by) {
            'person' => WorkerAdvances::left((string) $business->getKey(), array_column($found, 'key')),
            'project' => $this->siteAdvances($business, array_column($found, 'key')),
            default => [],
        };
        $money = ['day_paisa', 'overtime_paisa', 'job_paisa', 'total', ...($by === 'person' ? ['owed'] : []), ...($by !== 'month' ? ['advance'] : [])];
        $columns = array_map(fn (string $k) => ['key' => $k, 'label' => (string) __('con_labour.columns.'.($k === 'label' ? $by : $k)), 'money' => in_array($k, $money, true), 'numeric' => $k !== 'label'], ['label', 'days', 'hours', ...$money]);
        $text = fn (array $r) => ['label' => $r['label'], 'days' => Display::quantity($r['days']), 'hours' => Display::quantity($r['hours'])] + array_map(Money::show(...), array_intersect_key($r, array_flip($money)));
        $found = array_map(fn (array $r) => $r + ['owed' => max(0, $owed[$r['key']] ?? 0), 'advance' => $advance[$r['key']] ?? 0], $found);
        $rows = array_map($text, $found);
        $totals = $found === [] ? null : $text(['label' => (string) __('reports.total')] + collect(['days', 'hours', ...$money])->mapWithKeys(fn (string $k) => [$k => array_sum(array_column($found, $k))])->all());
        $entry = ReportRegistry::find(self::KEY);
        $format = $request->query('export');

        if (is_string($format) && $format !== '') {
            return ReportExport::respond($business, $request->user(), $entry, $period, $columns, $rows, $totals, $format, true, array_filter([(string) __('con_labour.fields.project_id') => $project?->name]));
        }

        return view('con_labour::report', ['entry' => $entry, 'columns' => $columns, 'rows' => $rows, 'totals' => $totals, 'by' => $by, 'period' => $period, 'project' => $project, 'projects' => Projects::seen($business)->with('party')->get()->mapWithKeys(fn ($p) => [(string) $p->getKey() => $p->label()])->all(), 'formats' => ReportAccess::exportFormats($business, $request->user(), $entry)]);
    }

    /** Left of the advances given for these sites. @param list<string> $operationIds @return array<string, int> by operation id */
    private function siteAdvances(\App\Models\Business $business, array $operationIds): array
    {
        $sites = \App\Modules\ConProjects\Models\ConProject::query()->whereIn('operation_id', $operationIds)->pluck('id', 'operation_id')->map(strval(...));
        $left = WorkerAdvances::bySite((string) $business->getKey(), $sites->values()->all());

        return $sites->map(fn (string $id) => $left[$id])->all();
    }

    /** One line for each person with the days of the week, the wage and a place to sign. */
    public function paper(Request $request): View
    {
        $business = self::business();
        [$from, $to] = $this->days($request);
        // A whole week has its days as columns; a longer time only the sums.
        $to = min($to, Carbon::parse($from)->addDays(61)->toDateString());
        $project = $this->chosen($request);
        $lines = Wages::sheet($business, $this->operations($project), $from, $to);
        $layout = PrintLayout::for($business, 'receipt', null, 'a4');
        $days = [];

        for ($d = Carbon::parse($from); count($days) < 8 && $d->toDateString() <= $to; $d->addDay()) {
            $days[] = $d->toDateString();
        }

        return view('con_labour::print.sheet', ['layout' => ['show_signature' => false] + $layout, 'paper' => 'a4', 'title' => __('con_labour.paper.title', [], $layout['language']), 'docNumber' => '', 'docDate' => Carbon::parse($from)->format('d/m/Y').' - '.Carbon::parse($to)->format('d/m/Y'),
            'project' => $project, 'lines' => $lines, 'owed' => WageBook::shown((string) $business->getKey(), array_column($lines, 'party_id')), 'advance' => WorkerAdvances::left((string) $business->getKey(), array_column($lines, 'party_id')), 'days' => count($days) > 7 ? [] : $days, 'from' => $from, 'to' => $to]);
    }
}
