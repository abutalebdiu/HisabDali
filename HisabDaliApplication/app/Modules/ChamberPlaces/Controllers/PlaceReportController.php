<?php

namespace App\Modules\ChamberPlaces\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\ChamberIncome\Support\IncomeBook;
use App\Modules\ChamberPatients\Controllers\ChamberPages;
use App\Modules\ChamberPlaces\Support\PlaceBook;
use App\Modules\ChamberPlaces\Support\Places;
use App\Modules\Ledger\Support\Money;
use App\Modules\Reports\Support\ReportExport;
use App\Modules\Reports\Support\ReportPeriod;
use App\Modules\Reports\Support\ReportRegistry;
use App\Support\Access\Access;
use App\Support\Display;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/** M76.04 Accounts by chamber for a month, some days or a year (?export=pdf|xlsx). No name and no serial. Added by hand (batch 45). */
class PlaceReportController extends Controller
{
    use ChamberPages;

    public function __invoke(Request $request): View|Response|RedirectResponse
    {
        $business = self::business();

        // With one chamber the page of the income says it all.
        if (! Places::on($business)) {
            return redirect()->route('panel.chamber_income.index', ['period' => 'this_month'])->with('success', __('chamber_places.report.one'));
        }

        $period = ReportPeriod::fromRequest($request, 'this_month');
        $entry = ReportRegistry::find('health.chamber.places');
        ['columns' => $names, 'lines' => $lines] = PlaceBook::of($business, $period->from->toDateString(), $period->to->toDateString());
        $show = fn (array $line, int $n) => $line['money'] ? Money::signed($n) : Display::number($n);
        // A key of its own for each column: names of chambers are his words.
        $columns = [['key' => 'label', 'label' => (string) __('chamber_places.report.line')], ...array_map(fn (string $id, string $name) => ['key' => 'c_'.$id, 'label' => $name, 'align' => 'right', 'plain' => true], array_map(strval(...), array_keys($names)), $names), ['key' => 'total', 'label' => (string) __('chamber_places.report.sum'), 'align' => 'right', 'plain' => true]];
        $rows = array_map(function (array $l) use ($show) {
            $row = ['label' => $l['label']];

            foreach ($l['values'] as $id => $n) {
                $row['c_'.$id] = $show($l, $n);
            }

            return $row + ['total' => $show($l, $l['total'])];
        }, $lines);
        $format = $request->query('export');

        if (is_string($format) && $format !== '') {
            return ReportExport::respond($business, $request->user(), $entry, $period, $columns, $rows, null, $format, true);
        }

        $mayCost = Access::allows('core.ledger.expense.create') && Route::has('panel.expenses.create');

        return view('chamber_places::report', [
            'entry' => $entry, 'period' => $period, 'columns' => $columns, 'rows' => $rows, 'names' => $names, 'seesPay' => IncomeBook::seesPay(), 'none' => isset($names[IncomeBook::NONE]),
            // The big figures of each chamber; the whole table stands below.
            'cards' => array_values(array_filter($lines, fn (array $l) => in_array($l['key'], ['patients', 'fees', 'costs', 'pay', 'left'], true))), 'show' => $show,
            'costLinks' => $mayCost ? Places::active($business)->map(fn ($p) => route('panel.expenses.create', ['operation' => $p->operation_id]))->all() : [],
        ]);
    }
}
