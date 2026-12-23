<?php

namespace App\Modules\TravelBookings\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Business;
use App\Modules\Ledger\Support\Money;
use App\Modules\Reports\Support\ReportAccess;
use App\Modules\Reports\Support\ReportExport;
use App\Modules\Reports\Support\ReportPeriod;
use App\Modules\Reports\Support\ReportRegistry;
use App\Modules\TravelBookings\Support\BookingList;
use App\Modules\TravelBookings\Support\BookingSettings;
use App\Modules\TravelBookings\Support\BookingWords;
use App\Modules\TravelBookings\Support\DueList;
use App\Modules\TravelPackages\Models\TravelGroup;
use App\Support\Access\Access;
use App\Support\Access\CurrentBusiness;
use App\Support\Display;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/** M44.03 All instalments (/panel/travel_payments), bookings by group and money expected by month; ?export=pdf|xlsx|csv on the last two. Added by hand (batch 27). */
class BookingReportController extends Controller
{
    private const STATES = ['late', 'today', 'soon', 'ahead'];

    public function payments(Request $request): View
    {
        $business = self::business();
        $group = $request->query('group');
        $group = is_string($group) && Str::isUuid($group) ? TravelGroup::query()->find($group) : null;
        $state = in_array($request->query('state'), self::STATES, true) ? (string) $request->query('state') : null;
        $all = DueList::open($business, $group === null ? null : (string) $group->getKey());
        $rows = $state === null ? $all : array_values(array_filter($all, fn (array $r) => $r['state'] === $state));
        $per = (int) BookingSettings::get('payments_per_page');
        $page = max(1, (int) $request->query('page', 1));

        return view('travel_bookings::payments', [
            'rows' => new LengthAwarePaginator(array_slice($rows, ($page - 1) * $per, $per), count($rows), $per, $page, ['path' => $request->url(), 'query' => $request->query()]), 'sums' => DueList::sums($all), 'state' => $state, 'group' => $group,
            'groups' => BookingList::groups($business), 'call' => Access::allows('service.travel.booking.manage') || Access::allows('service.travel.money.receive'), 'take' => Access::allows('service.travel.money.receive'),
        ]);
    }

    public function groups(Request $request): View|Response
    {
        $past = $request->boolean('past');
        $found = DueList::byGroup(self::business(), $past);
        $n = fn (int $v) => Display::number($v);
        $row = fn (array $r) => ['bookings' => $n($r['bookings']), 'people' => $n($r['people']), 'waiting' => $n($r['waiting']), 'cancelled' => $n($r['cancelled']), 'total' => Money::show($r['total']), 'paid' => Money::show($r['paid']), 'left' => Money::show($r['left']), 'held' => Money::show($r['held'])];
        $rows = array_map(fn (array $r) => ['group' => $r['group']->label(), 'state' => $r['group']->stateLabel()] + $row($r), $found);
        $keys = ['bookings', 'people', 'waiting', 'cancelled', 'total', 'paid', 'left', 'held'];

        return $this->report($request, DueList::REPORT_GROUPS, ['group', 'state', ...$keys], ['total', 'paid', 'left', 'held'], $rows, $found === [] ? null : $row(array_combine($keys, array_map(fn (string $k) => (int) array_sum(array_column($found, $k)), $keys))), 'group',
            ['past' => $past, 'links' => array_map(fn (array $r) => route('panel.travel_bookings.index', ['group' => $r['group']->getKey()]), $found)]);
    }

    public function months(Request $request): View|Response
    {
        $found = DueList::byMonth(self::business());
        $rows = array_map(fn (array $r) => ['month' => BookingWords::month($r['month']), 'n' => Display::number($r['n']), 'left' => Money::show($r['paisa'])], $found);

        return $this->report($request, DueList::REPORT_MONTHS, ['month', 'n', 'left'], ['left'], $rows, ['n' => Display::number((int) array_sum(array_column($found, 'n'))), 'left' => Money::show((int) array_sum(array_column($found, 'paisa')))], 'month', ['past' => null, 'links' => []]);
    }

    /**
     * @param  list<string>  $keys
     * @param  list<string>  $sums  keys of money
     * @param  list<array<string, string>>  $rows
     * @param  array<string, string>|null  $totals
     * @param  array<string, mixed>  $more
     */
    private function report(Request $request, string $key, array $keys, array $sums, array $rows, ?array $totals, string $first, array $more): View|Response
    {
        $business = self::business();
        $entry = ReportRegistry::find($key);
        // How it stands today; there is no time to choose.
        $period = ReportPeriod::make('today');
        $columns = array_map(fn (string $k) => ['key' => $k, 'label' => (string) __('travel_bookings.columns.'.$k), 'money' => in_array($k, $sums, true), 'numeric' => ! in_array($k, ['group', 'state', 'month'], true)], $keys);
        $totals = $totals === null ? null : [$first => (string) __('reports.total')] + $totals;
        $format = $request->query('export');

        if (is_string($format) && $format !== '') {
            return ReportExport::respond($business, $request->user(), $entry, $period, $columns, $rows, $totals, $format, true);
        }

        return view('travel_bookings::report', ['entry' => $entry, 'columns' => $columns, 'rows' => $rows, 'totals' => $totals, 'formats' => ReportAccess::exportFormats($business, $request->user(), $entry), 'key' => $key] + $more);
    }

    private static function business(): Business
    {
        $business = CurrentBusiness::get();
        assert($business instanceof Business);

        return $business;
    }
}
