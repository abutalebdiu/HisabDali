<?php

namespace App\Modules\GarageReports\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Business;
use App\Modules\GarageReports\Support\GarageBook;
use App\Modules\Ledger\Support\Money;
use App\Modules\Reports\Support\ReportExport;
use App\Modules\Reports\Support\ReportPeriod;
use App\Modules\Reports\Support\ReportRegistry;
use App\Support\Access\CurrentBusiness;
use App\Support\Display;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/** M84.03 Income and profit of a garage: the month out of the books, by kind of vehicle, by work, by mechanic, by job (?by=, ?export=pdf|xlsx). No name of a customer. Written by hand (batch 47): it only reads. */
class GarageReportController extends Controller
{
    public const BY = ['sum', 'job', 'kind', 'work', 'mechanic'];

    public function index(Request $request): View|Response
    {
        $business = CurrentBusiness::get();
        assert($business instanceof Business);
        $period = ReportPeriod::fromRequest($request);
        [$from, $until] = [$period->from->toDateString(), $period->to->toDateString()];
        $by = in_array($request->query('by'), self::BY, true) ? (string) $request->query('by') : self::BY[0];
        $pay = GarageBook::seesPay();
        $sums = $by === 'sum' ? GarageBook::sums($business, $from, $until) : null;
        [$columns, $rows, $totals] = $sums !== null ? $this->sum($sums, $pay) : $this->table($by, $business, $from, $until, $pay);
        $entry = ReportRegistry::find('service.garage.month');

        if (is_string($format = $request->query('export')) && $format !== '' && $period->error === null) {
            return ReportExport::respond($business, $request->user(), $entry, $period, $columns, array_map(fn (array $r) => array_diff_key($r, ['url' => 1]), $rows), $totals, $format, true, [(string) __('garage_report.by_word') => (string) __('garage_report.by.'.$by)]);
        }

        return view('garage_reports::index', ['entry' => $entry, 'period' => $period, 'by' => $by, 'columns' => $columns, 'rows' => $rows, 'totals' => $totals, 'sums' => $sums, 'pay' => $pay]);
    }

    /** The month as a list: what came in, what went out, what is left. @param array<string, int> $sums @return array{0: list<array<string, mixed>>, 1: list<array<string, string>>, 2: ?array<string, string>} */
    private function sum(array $sums, bool $pay): array
    {
        $rows = [];

        foreach (GarageBook::SIGNS as $key => $sign) {
            if (($key === 'pay' && ! $pay) || ($sums[$key] === 0 && in_array($key, ['other_in', 'back'], true))) {
                continue;
            }

            $rows[] = ['name' => (string) __('garage_report.sums.'.$key), 'sum' => Money::signed($sign * $sums[$key])];
        }

        return [$this->columns('sum', ['sum']), $rows, $pay ? ['name' => (string) __('garage_report.sums.left'), 'sum' => Money::signed($sums['left'])] : null];
    }

    /** @return array{0: list<array<string, mixed>>, 1: list<array<string, string>>, 2: ?array<string, string>} */
    private function table(string $by, Business $business, string $from, string $until, bool $pay): array
    {
        // Commission, and what is left after it, tell what somebody earned.
        $gain = $pay ? GarageBook::JOB : array_values(array_diff(GarageBook::JOB, ['commission', 'left']));
        [$found, $keys, $name] = match ($by) {
            'job' => [GarageBook::jobs($business, $from, $until), $gain, fn (array $r) => $r['job']->number().' · '.$r['job']->vehicle?->label()],
            'kind' => [GarageBook::kinds(GarageBook::jobs($business, $from, $until)), ['count', ...$gain], fn (array $r) => (string) __('garage_vehicles.options.kind.'.$r['kind'])],
            'work' => [GarageBook::works($business, $from, $until), ['count', 'free', 'sum'], fn (array $r) => $r['name']],
            default => [array_map(fn (array $r) => ['name' => $r['name'], 'count' => $r['works'], 'sum' => $r['labour_paisa'], 'commission' => $r['commission_paisa']], GarageBook::mechanics($business, $from, $until)), ['count', 'sum', ...($pay ? ['commission'] : [])], fn (array $r) => $r['name']],
        };
        $cell = fn (string $k, int $n) => in_array($k, ['count', 'free'], true) ? Display::number($n) : Money::signed($n);
        $rows = array_map(fn (array $r) => ['name' => $name($r)] + array_combine($keys, array_map(fn (string $k) => $cell($k, (int) $r[$k]), $keys)) + (isset($r['job']) ? ['url' => route('panel.garage_bills.show', $r['bill'])] : []), $found);
        $totals = $found === [] ? null : ['name' => (string) __('reports.total')] + array_combine($keys, array_map(fn (string $k) => $cell($k, (int) array_sum(array_column($found, $k))), $keys));

        return [$this->columns($by, $keys), $rows, $totals];
    }

    /** @param list<string> $keys @return list<array<string, mixed>> */
    private function columns(string $by, array $keys): array
    {
        return [['key' => 'name', 'label' => (string) __('garage_report.names.'.$by), 'plain' => true], ...array_map(fn (string $k) => ['key' => $k, 'label' => (string) __('garage_report.cols.'.$k), 'align' => 'right', 'numeric' => true] + (in_array($k, ['count', 'free'], true) ? [] : ['money' => true]), $keys)];
    }
}
