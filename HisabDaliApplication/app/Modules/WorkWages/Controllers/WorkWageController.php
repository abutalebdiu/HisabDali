<?php

namespace App\Modules\WorkWages\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Parties\Models\Party;
use App\Modules\Reports\Support\ReportPeriod;
use App\Modules\Reports\Support\ReportRegistry;
use App\Modules\TailorWages\Support\WagePeople;
use App\Modules\WorkWages\Models\WorkWagePayment;
use App\Modules\WorkWages\Models\WorkWageRun;
use App\Modules\WorkWages\Requests\WorkWageRequest;
use App\Modules\WorkWages\Support\People;
use App\Modules\WorkWages\Support\Reckon;
use App\Modules\WorkWages\Support\WageBook;
use App\Modules\WorkWages\Support\WageReport;
use App\Modules\WorkWages\Support\WageSettings;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/** M70.03, M71.03, M72.03 The people of a trade and what they earned: what waits for a reckoning, what is owed, the report. Added by hand (batch 42). */
class WorkWageController extends Controller
{
    use WagePages;

    public function index(): View
    {
        [$business, $trade] = [self::business(), self::trade()];
        $people = People::everybody($business, $trade);

        return self::page('index', [
            'people' => $people, 'owed' => WageBook::owed((string) $business->getKey(), $trade), 'plan' => Reckon::plan($business, $trade, WageBook::today()), 'hr' => People::paidInHr($business, $trade, $people->keys()->all()),
            'contracts' => People::contracts($business, $trade, $people->keys()->all()), 'since' => People::settings($business, $trade)['since'], 'pays' => $this->payments()->limit(10)->get(), 'mayRecord' => self::mayRecord(),
        ]);
    }

    public function person(Party $party): View
    {
        self::own($party);
        [$business, $trade, $id] = [self::business(), self::trade(), (string) $party->getKey()];
        // Somebody who never worked here has no page of wages.
        abort_unless(People::everybody($business, $trade)->has($id), 404);

        return self::page('person', [
            'party' => $party, 'owed' => WageBook::owedTo((string) $business->getKey(), $trade, $id), 'elsewhere' => WageBook::elsewhere((string) $business->getKey(), $trade, $id), 'plan' => Reckon::plan($business, $trade, WageBook::today(), $id)['people'][$id],
            'runs' => WorkWageRun::query()->where('trade', $trade)->where('party_id', $id)->orderByDesc('to_on')->orderByDesc('created_at')->limit((int) WageSettings::get('per_page'))->get(), 'pays' => $this->payments()->where('party_id', $id)->limit((int) WageSettings::get('per_page'))->get(),
            'mayUndo' => self::mayUndo(), 'salary' => WagePeople::withSalary($business, [$id]) !== [], 'here' => in_array($id, People::settings($business, $trade)['here'], true),
        ]);
    }

    public function add(WorkWageRequest $request): RedirectResponse
    {
        return $this->doing(function () use ($request) {
            $party = People::add(self::business(), $request->validated(), (string) $request->user()->getKey());

            return redirect()->to(self::to('index'))->with('success', __('work_wages.done.added', ['name' => $party->name]));
        });
    }

    /** "এখানেই দিই" although there is a salary, or no longer. */
    public function here(WorkWageRequest $request, Party $party): RedirectResponse
    {
        self::own($party);
        abort_unless(People::known(self::business(), self::trade(), (string) $party->getKey()) !== null, 404);
        People::here(self::business(), self::trade(), $party, $request->boolean('on'));

        return redirect()->to(self::to('person', $party))->with('success', __('ui.updated', ['item' => $party->name]));
    }

    public function since(WorkWageRequest $request): RedirectResponse
    {
        People::since(self::business(), self::trade(), $request->validated('since') ?: null);

        return redirect()->to(self::to('index'))->with('success', __('work_wages.done.since'));
    }

    /** ?by=person|good|step|month, ?export=pdf|xlsx|csv */
    public function report(Request $request): View|Response
    {
        [$business, $trade] = [self::business(), self::trade()];
        $period = ReportPeriod::fromRequest($request);
        $by = in_array($request->query('by'), WageReport::ways($trade), true) ? (string) $request->query('by') : WageReport::BY[0];
        $entry = ReportRegistry::find(WageReport::key($trade));
        $report = WageReport::report($business, $trade, $period, $by);
        $format = $request->query('export');

        if (is_string($format) && $format !== '' && $period->error === null) {
            return WageReport::respond($business, $request->user(), $entry, $period, $by, $report, $format);
        }

        return self::page('report', ['entry' => $entry, 'period' => $period, 'by' => $by, 'columns' => WageReport::columns($by), 'rows' => array_map(WageReport::cells(...), $report['rows']), 'totals' => $report['sums'] === null ? null : WageReport::cells(['name' => (string) __('reports.total')] + $report['sums'])]);
    }

    /** @return Builder<WorkWagePayment> */
    private function payments(): Builder
    {
        return WorkWagePayment::query()->where('trade', self::trade())->with(['party', 'voucher', 'account'])->orderByDesc('paid_on')->orderByDesc('created_at');
    }
}
