<?php

namespace App\Modules\RestDays\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Business;
use App\Modules\Ledger\Support\Money;
use App\Modules\Pos\Support\PosOutlets;
use App\Modules\Pos\Support\PosShifts;
use App\Modules\Reports\Support\ReportExport;
use App\Modules\Reports\Support\ReportPeriod;
use App\Modules\Reports\Support\ReportRegistry;
use App\Modules\RestBills\Support\BillList;
use App\Modules\RestDays\Support\DayBook;
use App\Modules\RestDays\Support\DaySheet;
use App\Support\Access\Access;
use App\Support\Access\CurrentBusiness;
use App\Support\Display;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/** M82.05 Close of the day of a restaurant: today at first, any day, a month day by day (?export=pdf|xlsx: of one day the sheet, else the days). No name of a guest. Added by hand (batch 46). */
class RestDayController extends Controller
{
    public function __invoke(Request $request): View|Response
    {
        $business = CurrentBusiness::get();
        assert($business instanceof Business);
        // ?day=2027-01-20 from the list of bills.
        $day = $request->query('day');
        $period = is_string($day) && ! $request->has('period') ? ReportPeriod::make('custom', $day, $day, 'today') : ReportPeriod::fromRequest($request, 'today');
        [$from, $until, $one] = [$period->from->toDateString(), $period->to->toDateString(), $period->isOneDay()];
        $found = DayBook::days($business, $from, $until);
        $total = DayBook::total($found);
        // On days without any pay there is nothing private in what is left.
        $seesLeft = DayBook::seesPay() || $total['pay'] === 0;
        $lists = [
            'kinds' => DayBook::byKind($business, $from, $until), 'waiters' => DayBook::byWaiter($business, $from, $until), 'places' => DayBook::places($business, $from, $until),
            'costs' => DayBook::costs($business, $from, $until), 'income' => DayBook::otherIncome($business, $from, $until),
        ];
        $sheet = DaySheet::parts($total, $lists, $seesLeft, DayBook::seesPay());
        $entry = ReportRegistry::find('service.restaurant.day');
        $format = $request->query('export');

        if ($one) {
            [$columns, $rows, $totals] = DaySheet::table($sheet);
        } else {
            $columns = DaySheet::columns($seesLeft, DayBook::seesPay());
            $text = fn (array $r) => ['label' => $r['label']] + collect($columns)->skip(1)->mapWithKeys(fn ($c) => [$c['key'] => $c['key'] === 'bills' ? Display::number($r['bills']) : Money::signed((int) $r[$c['key']])])->all();
            $rows = array_map(fn (array $r) => $text(['label' => Display::date(CarbonImmutable::parse((string) $r['day']))] + $r), $found);
            $totals = $found === [] ? null : $text(['label' => (string) __('reports.total')] + $total);
        }

        if (is_string($format) && $format !== '') {
            return ReportExport::respond($business, $request->user(), $entry, $period, $columns, $rows, $totals, $format, true);
        }

        $recipes = Access::allows('service.restaurant.recipe.view');
        $userId = (string) $request->user()->getKey();
        $waiting = $until === CarbonImmutable::now('Asia/Dhaka')->toDateString() ? BillList::waiting($business) : collect();

        return view('rest_days::index', $lists + [
            'entry' => $entry, 'period' => $period, 'one' => $one, 'total' => $total, 'sheet' => $sheet, 'columns' => $columns, 'rows' => $rows, 'totals' => $totals, 'seesLeft' => $seesLeft,
            'dishes' => DayBook::byDish($business, $from, $until, $recipes), 'recipes' => $recipes, 'hours' => $one ? DayBook::byHour($business, $from) : [],
            'waiting' => $waiting, 'waitingSum' => (int) $waiting->sum(fn ($o) => $o->owedPaisa()),
            'drawers' => ! Access::allows('commerce.pos.shift.view') ? collect() : PosOutlets::forUser($business, $userId)->map(fn ($o) => ['outlet' => $o, 'shift' => PosShifts::openAt($o)]),
        ]);
    }
}
