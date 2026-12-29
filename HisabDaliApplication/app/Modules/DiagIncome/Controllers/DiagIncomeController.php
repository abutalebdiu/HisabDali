<?php

namespace App\Modules\DiagIncome\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Business;
use App\Modules\DiagIncome\Support\IncomeBook;
use App\Modules\Ledger\Support\Money;
use App\Modules\MosqueCosts\Support\Costs as Headings;
use App\Modules\Reports\Support\ReportExport;
use App\Modules\Reports\Support\ReportPeriod;
use App\Modules\Reports\Support\ReportRegistry;
use App\Support\Access\Access;
use App\Support\Access\CurrentBusiness;
use App\Support\Display;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/** M77.02 Income of a centre: today at first, any day, a month day by day (?export=pdf|xlsx). Without a name and without a number of a bill. Added by hand (batch 45). */
class DiagIncomeController extends Controller
{
    /** Buttons for the usual costs: the first heading that is there. */
    private const COSTS = ['rent' => ['5100'], 'power' => ['5110'], 'tea' => ['5170', '5290'], 'other' => ['5290']];

    private const COUNTS = ['bills', 'tests'];

    public function __invoke(Request $request): View|Response
    {
        $business = CurrentBusiness::get();
        assert($business instanceof Business);
        $period = ReportPeriod::fromRequest($request, 'today');
        [$from, $until] = [$period->from->toDateString(), $period->to->toDateString()];
        $found = IncomeBook::days($business, $from, $until);
        $total = IncomeBook::total($found);
        $columns = self::columns();
        $text = fn (array $r) => ['label' => $r['label']] + array_combine(self::keys(), array_map(fn (string $k) => in_array($k, self::COUNTS, true) ? Display::number($r[$k]) : Money::signed((int) $r[$k]), self::keys()));
        $rows = array_map(fn (array $r) => $text(['label' => Display::date(CarbonImmutable::parse((string) $r['day']))] + $r), $found);
        $totals = $found === [] ? null : $text(['label' => (string) __('reports.total')] + $total);
        $entry = ReportRegistry::find('health.diagnostic.income');
        $format = $request->query('export');

        if (is_string($format) && $format !== '') {
            return ReportExport::respond($business, $request->user(), $entry, $period, $columns, $rows, $totals, $format, true);
        }

        return view('diag_income::index', [
            'entry' => $entry, 'period' => $period, 'columns' => $columns, 'rows' => $rows, 'totals' => $totals, 'total' => $total, 'oneDay' => $period->isOneDay(),
            'seesPay' => IncomeBook::seesPay(), 'seesReferrers' => IncomeBook::seesReferrers(), 'seesLeft' => IncomeBook::seesLeft(),
            'tests' => IncomeBook::byTest($business, $from, $until), 'places' => IncomeBook::places($business, $from, $until), 'income' => IncomeBook::otherIncome($business, $from, $until), 'costs' => IncomeBook::costs($business, $from, $until),
            'costLinks' => self::costLinks($business), 'count' => Access::allows('core.ledger.cashbook.create') && Route::has('panel.cash_counts.create') ? route('panel.cash_counts.create') : null,
        ]);
    }

    /** @return list<string> */
    private static function keys(): array
    {
        return ['bills', 'tests', 'gross', 'less', 'owed', 'same', 'older', 'back', 'taken', 'income', 'reagents', ...(IncomeBook::seesReferrers() ? ['referrers'] : []), ...(IncomeBook::seesPay() ? ['pay'] : []), 'costs', ...(IncomeBook::seesLeft() ? ['left'] : [])];
    }

    /** @return list<array<string, mixed>> */
    private static function columns(): array
    {
        return [['key' => 'label', 'label' => (string) __('diag_income.columns.day')], ...array_map(fn (string $k) => ['key' => $k, 'label' => (string) __('diag_income.columns.'.$k), 'align' => 'right', 'numeric' => true] + (in_array($k, self::COUNTS, true) ? [] : ['money' => true]), self::keys())];
    }

    /** The common form of a cost, with the usual heading on it. @return array<string, string> words => address */
    private static function costLinks(Business $business): array
    {
        if (! Access::allows('core.ledger.expense.create') || ! Route::has('panel.expenses.create')) {
            return [];
        }

        return collect(self::COSTS)->mapWithKeys(fn (array $codes, string $k) => [(string) __('diag_income.cost.'.$k) => route('panel.expenses.create', array_filter(['category' => Headings::firstOf($business, $codes, [])]))])->all();
    }
}
