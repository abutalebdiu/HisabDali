<?php

namespace App\Modules\BakerWages\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\BakeBatches\Models\BakeBatch;
use App\Modules\BakerWages\Models\BakerWagePayment;
use App\Modules\BakerWages\Models\BakerWageRun;
use App\Modules\BakerWages\Requests\BakerWageRequest;
use App\Modules\BakerWages\Support\Makers;
use App\Modules\BakerWages\Support\Reckon;
use App\Modules\BakerWages\Support\WageBook;
use App\Modules\BakerWages\Support\WageReport;
use App\Modules\BakerWages\Support\WageSettings;
use App\Modules\BakerWages\Support\Work;
use App\Modules\Parties\Models\Party;
use App\Modules\Reports\Support\ReportPeriod;
use App\Modules\Reports\Support\ReportRegistry;
use App\Modules\TailorWages\Support\WagePeople;
use App\Support\Display;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/** M67.05 The makers and what they earned: what waits for a reckoning, what is owed, who made which batch, the report. Added by hand (batch 40). */
class BakerWageController extends Controller
{
    use WagePages;

    public function index(): View
    {
        $business = self::business();
        $people = Makers::all($business);

        return view('baker_wages::index', [
            'people' => $people, 'owed' => WageBook::owed((string) $business->getKey()), 'plan' => Reckon::plan($business, WageBook::today()), 'hr' => Makers::paidInHr($business, $people->keys()->all()), 'hrOn' => Makers::hrOn($business), 'nobody' => Work::nobody($business), 'names' => Makers::options($business),
            'manage' => self::mayManage(), 'since' => Makers::settings($business)['since'], 'pays' => $this->payments()->limit(10)->get(),
        ]);
    }

    public function person(Party $party): View
    {
        self::own($party);
        $business = self::business();
        $id = (string) $party->getKey();
        // Somebody who never worked here has no page of wages.
        abort_unless(Makers::all($business)->has($id), 404);

        return view('baker_wages::person', [
            'party' => $party, 'owed' => WageBook::owedTo((string) $business->getKey(), $id), 'elsewhere' => WageBook::elsewhere((string) $business->getKey(), $id), 'plan' => Reckon::plan($business, WageBook::today(), $id)['people'][$id],
            'runs' => BakerWageRun::query()->where('party_id', $id)->orderByDesc('to_on')->orderByDesc('created_at')->limit((int) WageSettings::get('per_page'))->get(), 'pays' => $this->payments()->where('party_id', $id)->limit((int) WageSettings::get('per_page'))->get(),
            'manage' => self::mayManage(), 'mayUndo' => self::mayUndo(), 'hrOn' => Makers::hrOn($business), 'salary' => WagePeople::withSalary($business, [$id]) !== [], 'here' => in_array($id, Makers::settings($business)['here'], true),
        ]);
    }

    public function add(BakerWageRequest $request): RedirectResponse
    {
        return $this->doing(function () use ($request) {
            $party = Makers::add(self::business(), $request->validated());

            return redirect()->route('panel.baker_wages.index')->with('success', __('baker_wages.done.added', ['name' => $party->name]));
        });
    }

    /** "এখানেই দিই" although he has a salary, or no longer. */
    public function here(BakerWageRequest $request, Party $party): RedirectResponse
    {
        self::own($party);
        Makers::here(self::business(), $party, $request->boolean('on'));

        return redirect()->route('panel.baker_wages.person', $party)->with('success', __('ui.updated', ['item' => $party->name]));
    }

    public function since(BakerWageRequest $request): RedirectResponse
    {
        Makers::since(self::business(), $request->validated('since') ?: null);

        return redirect()->route('panel.baker_wages.index')->with('success', __('baker_wages.done.since'));
    }

    /** Batches without a maker get theirs, many at once. */
    public function give(BakerWageRequest $request): RedirectResponse
    {
        return $this->doing(function () use ($request) {
            $n = Work::give(self::business(), (string) $request->validated('party_id'), array_values((array) $request->validated('batches')));

            return back()->with('success', __('baker_wages.done.given', ['n' => Display::number($n)]));
        });
    }

    /** Who made one batch, and with which shares. */
    public function batch(BakeBatch $bakeBatch): View
    {
        self::own($bakeBatch);
        $business = self::business();
        $shares = Work::shares($bakeBatch);
        $names = Makers::options($business) + Party::query()->whereIn('id', array_keys($shares))->pluck('name', 'id')->all();

        return view('baker_wages::batch', ['batch' => $bakeBatch->load('item.baseUnit'), 'shares' => $shares, 'paid' => Work::reckoned($bakeBatch), 'names' => $names, 'hrOn' => Makers::hrOn($business), 'rows' => min((int) WageSettings::get('makers_max'), max(3, count($shares) + 1))]);
    }

    public function divide(BakerWageRequest $request, BakeBatch $bakeBatch): RedirectResponse
    {
        self::own($bakeBatch);

        return $this->doing(function () use ($request, $bakeBatch) {
            Work::divide(self::business(), $bakeBatch, $request->makers());

            return redirect()->route('panel.baker_wages.batch', $bakeBatch)->with('success', __('baker_wages.done.divided'));
        });
    }

    /** ?by=month|good|maker, ?export=pdf|xlsx|csv */
    public function report(Request $request): View|Response
    {
        $business = self::business();
        $period = ReportPeriod::fromRequest($request);
        $by = in_array($request->query('by'), WageReport::BY, true) ? (string) $request->query('by') : WageReport::BY[0];
        $entry = ReportRegistry::find(WageReport::REPORT);
        $report = WageReport::report($business, $period, $by);
        $format = $request->query('export');

        if (is_string($format) && $format !== '' && $period->error === null) {
            return WageReport::respond($business, $request->user(), $entry, $period, $by, $report, $format);
        }

        return view('baker_wages::report', ['entry' => $entry, 'period' => $period, 'by' => $by, 'columns' => WageReport::columns($by), 'rows' => array_map(WageReport::cells(...), $report['rows']), 'totals' => $report['sums'] === null ? null : WageReport::cells(['name' => (string) __('reports.total')] + $report['sums'])]);
    }

    /** @return Builder<BakerWagePayment> */
    private function payments(): Builder
    {
        return BakerWagePayment::query()->with(['party', 'voucher', 'account'])->orderByDesc('paid_on')->orderByDesc('created_at');
    }
}
