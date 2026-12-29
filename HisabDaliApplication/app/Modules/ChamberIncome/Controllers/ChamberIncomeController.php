<?php

namespace App\Modules\ChamberIncome\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Business;
use App\Modules\ChamberIncome\Support\IncomeBook;
use App\Modules\ChamberPlaces\Models\ChamberPlace;
use App\Modules\ChamberPlaces\Support\Here;
use App\Modules\ChamberPlaces\Support\Places;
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

/** M76.03 Income of a chamber: today at first, any day, a month day by day (?export=pdf|xlsx). Without a name and without a serial; of several chambers one or all. Added by hand (batch 44). */
class ChamberIncomeController extends Controller
{
    /** Buttons for the usual costs: the first heading that is there. */
    private const COSTS = ['rent' => ['5100'], 'power' => ['5110'], 'tea' => ['5170', '5290'], 'other' => ['5290']];

    public function __invoke(Request $request): View|Response
    {
        $business = CurrentBusiness::get();
        assert($business instanceof Business);
        $period = ReportPeriod::fromRequest($request, 'today');
        [$from, $until] = [$period->from->toDateString(), $period->to->toDateString()];
        $here = Here::look($request, $business);
        $place = $here === null ? null : (string) $here->getKey();
        $found = IncomeBook::days($business, $from, $until, $place);
        $total = IncomeBook::total($found);
        $columns = self::columns();
        $text = fn (array $r) => ['label' => $r['label']] + array_combine(self::keys(), array_map(fn (string $k) => in_array($k, ['patients', 'new', 'old', 'report', 'untaken', 'free'], true) ? Display::number($r[$k]) : self::sum((int) $r[$k]), self::keys()));
        $rows = array_map(fn (array $r) => $text(['label' => Display::date(CarbonImmutable::parse((string) $r['day']))] + $r), $found);
        $totals = $found === [] ? null : $text(['label' => (string) __('reports.total')] + $total);
        $entry = ReportRegistry::find('health.chamber.income');
        $format = $request->query('export');

        if (is_string($format) && $format !== '') {
            return ReportExport::respond($business, $request->user(), $entry, $period, $columns, $rows, $totals, $format, true, $here === null ? [] : [(string) __('chamber_places.fields.place') => $here->label()]);
        }

        return view('chamber_income::index', [
            'entry' => $entry, 'period' => $period, 'columns' => $columns, 'rows' => $rows, 'totals' => $totals, 'total' => $total, 'seesPay' => IncomeBook::seesPay(), 'oneDay' => $period->isOneDay(),
            'kinds' => IncomeBook::kinds($business, $from, $until, $place), 'places' => IncomeBook::places($business, $from, $until, $place), 'income' => IncomeBook::otherIncome($business, $from, $until, $place), 'costs' => IncomeBook::costs($business, $from, $until, $place),
            'place' => $here, 'several' => Places::on($business), 'costLinks' => self::costLinks($business, $here), 'count' => Access::allows('core.ledger.cashbook.create') && Route::has('panel.cash_counts.create') ? route('panel.cash_counts.create') : null,
        ]);
    }

    /** Taka with a minus where more went out than came in. */
    private static function sum(int $paisa): string
    {
        return Money::signed($paisa);
    }

    /** @return list<string> */
    private static function keys(): array
    {
        return ['patients', 'new', 'old', 'report', 'untaken', 'free', 'less', 'fees', 'income', 'costs', ...(IncomeBook::seesPay() ? ['pay', 'left'] : [])];
    }

    /** @return list<array<string, mixed>> */
    private static function columns(): array
    {
        return [['key' => 'label', 'label' => (string) __('chamber_income.columns.day')], ...array_map(fn (string $k) => ['key' => $k, 'label' => (string) __('chamber_income.columns.'.$k), 'align' => 'right', 'numeric' => true] + (in_array($k, ['less', 'fees', 'income', 'costs', 'pay', 'left'], true) ? ['money' => true] : []), self::keys())];
    }

    /** The common form of a cost, with the usual heading on it, and the chamber it is for. @return array<string, string> words => address */
    private static function costLinks(Business $business, ?ChamberPlace $place): array
    {
        if (! Access::allows('core.ledger.expense.create') || ! Route::has('panel.expenses.create')) {
            return [];
        }

        return collect(self::COSTS)->mapWithKeys(fn (array $codes, string $k) => [(string) __('chamber_income.cost.'.$k) => route('panel.expenses.create', array_filter(['category' => Headings::firstOf($business, $codes, []), 'operation' => $place?->isActive() ? $place->operation_id : null]))])->all();
    }
}
