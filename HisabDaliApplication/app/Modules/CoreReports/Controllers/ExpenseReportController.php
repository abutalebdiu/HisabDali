<?php

namespace App\Modules\CoreReports\Controllers;

use App\Models\Asset;
use App\Models\Operation;
use App\Modules\CoreReports\Support\ExpenseReport;
use App\Modules\CoreReports\Support\Fmt;
use App\Modules\Parties\Models\Party;
use App\Modules\ProfitLoss\Support\ProfitService;
use App\Modules\ProfitLoss\Support\ProfitSettings;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/**
 * M23.02 RPT-09 খরচের রিপোর্ট (PG-A57 tab "খরচ", PG-W19). Added by hand.
 * The expense side of ProfitService; no money permission of its own
 * (Part 6a §6.2: money key "—"), so the view key is enough online.
 */
class ExpenseReportController extends CoreReportController
{
    protected function key(): string
    {
        return 'core.report.expense';
    }

    public function index(Request $request): Response|View
    {
        [$business, $user, $entry, $period, $money] = $this->open($request);
        $bid = (string) $business->getKey();
        $from = $period->from->toDateString();
        $to = $period->to->toDateString();
        $f = ExpenseReport::filters($request);

        $result = ProfitService::snapshot(fn () => ExpenseReport::build($bid, $from, $to, $f) + [
            'check' => ExpenseReport::check($bid, $from, $to, $f),
            'late' => ProfitService::lateEntries($bid, $from, $to),
            'left_out' => ExpenseReport::leavesOut($bid, $from, $to, $f['scope']),
        ]);

        $columns = ExpenseReport::columns($f['group_by'], $f['scope']);
        $first = $columns[0]['key'];

        return $this->respond($request, $business, $user, $entry, $period,
            $columns,
            ExpenseReport::present($result['rows'], $f, $this->query($request), $from, $to),
            [$first => __('core_reports.total_rows', ['n' => Fmt::count(count($result['rows']))]), 'lines' => Fmt::count(array_sum(array_column($result['rows'], 'lines'))), 'amount' => Fmt::money($result['total'])],
            $money,
            ExpenseReport::filterWords($f),
            'core_reports::reports.expense',
            [
                'f' => $f,
                'total' => $result['total'],
                'sections' => $result['sections'],
                'check' => $result['check'],
                'late' => $result['late'],
                'leftOut' => $result['left_out'],
                'empty' => $result['rows'] === [],
                'accountOptions' => array_map(fn ($a) => trim($a['code'].' '.$a['name']), ExpenseReport::accounts($bid, $f['scope'])),
                'cycles' => Operation::withoutGlobalScope('business')->where('business_id', $bid)
                    ->where('operation_type', (string) ProfitSettings::get('cycle_type'))->orderByDesc('starts_on')->limit(200)->get()
                    ->mapWithKeys(fn (Operation $o) => [(string) $o->id => $o->optionLabel()])->all(),
                'assets' => Asset::withoutGlobalScope('business')->where('business_id', $bid)->orderBy('code')->limit(300)->get()
                    ->mapWithKeys(fn (Asset $a) => [(string) $a->id => $a->label()])->all(),
                'parties' => Party::withoutGlobalScope('business')->where('business_id', $bid)->shown()->orderBy('name')->limit(500)->pluck('name', 'id')->all(),
            ]);
    }
}
