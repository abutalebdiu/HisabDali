<?php

namespace App\Modules\RestWaste\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Business;
use App\Models\Unit;
use App\Modules\Items\Models\Item;
use App\Modules\Reports\Support\ReportPeriod;
use App\Modules\Reports\Support\ReportRegistry;
use App\Modules\RestMarket\Support\MarketSettings;
use App\Modules\RestMarket\Support\Things;
use App\Modules\RestWaste\Models\RestWaste;
use App\Modules\RestWaste\Requests\WasteRequest;
use App\Modules\RestWaste\Support\Waste;
use App\Modules\RestWaste\Support\WasteException;
use App\Modules\RestWaste\Support\WasteReport;
use App\Modules\Sales\Support\SalesForms;
use App\Support\Access\Access;
use App\Support\Access\CurrentBusiness;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/** M82.04 "নষ্ট খাবার": what was thrown away, the form, taking a row back, the report. Added by hand (batch 46): one form writes rows of two kinds with a paper behind each, so none of the generator fits. */
class RestWasteController extends Controller
{
    public function index(Request $request): View
    {
        $b = self::business();
        $period = ReportPeriod::fromRequest($request);
        [$from, $to] = [$period->from->toDateString(), $period->to->toDateString()];
        $sees = Waste::seesCost();
        $rows = Waste::query($b)->whereBetween('rest_wastes.day', [$from, $to])->with(['item.baseUnit', 'item.packUnit', 'dishUse', 'entry', 'creator:id,name'])->select('rest_wastes.*')->when($sees, fn ($q) => $q->selectRaw(RestWaste::costSql().' as cost'))->orderByDesc('rest_wastes.day')->orderByDesc('rest_wastes.created_at')->orderBy('rest_wastes.line_no')->paginate((int) MarketSettings::get('per_page'))->withQueryString();

        return view('rest_waste::index', ['rows' => $rows, 'period' => $period, 'sums' => $sees ? Waste::sums($b, $from, $to) : null, 'often' => WasteReport::often($b, $from, $to), 'record' => Access::allows('service.restaurant.market.record')]);
    }

    public function create(): View
    {
        $b = self::business();
        $things = Things::all($b);

        return view('rest_waste::create', [
            'dishes' => Waste::cooked($b), 'things' => $things->mapWithKeys(fn (Item $i) => [(string) $i->getKey() => $i->name.' ('.$i->unitSymbol().')'])->all(), 'units' => Things::units($things)->mapWithKeys(fn (Unit $u) => [(string) $u->getKey() => app()->getLocale() === 'en' ? $u->name_en : $u->name_bn])->all(),
            'dishRows' => is_array(old('dishes')) ? old('dishes') : [], 'goodRows' => is_array(old('goods')) ? old('goods') : [], 'today' => MarketSettings::today(), 'key' => is_string(old('form_key')) ? old('form_key') : (string) Str::uuid(),
        ]);
    }

    public function store(WasteRequest $request): RedirectResponse
    {
        return $this->doing(function () use ($request) {
            Waste::write(self::business(), $request->validated(), (string) $request->user()->getKey());

            return redirect()->route('panel.rest_waste.index')->with('success', __('rest_waste.done.saved'));
        });
    }

    public function undo(WasteRequest $request, string $waste): RedirectResponse
    {
        $row = Waste::find(self::business(), $waste);

        return $this->doing(function () use ($request, $row) {
            Waste::undo($row, (string) $request->validated('why'), (string) $request->user()->getKey());

            return redirect()->route('panel.rest_waste.index')->with('success', __('rest_waste.done.undone'));
        });
    }

    /** ?by=day|thing|reason, ?export=pdf|xlsx|csv */
    public function report(Request $request): View|Response
    {
        $b = self::business();
        $period = ReportPeriod::fromRequest($request);
        $by = in_array($request->query('by'), WasteReport::BY, true) ? (string) $request->query('by') : WasteReport::BY[0];
        $entry = ReportRegistry::find(WasteReport::REPORT);
        $report = WasteReport::report($b, $period, $by);
        $format = $request->query('export');

        if (is_string($format) && $format !== '' && $period->error === null) {
            return WasteReport::respond($b, $request->user(), $entry, $period, $by, $report, $format);
        }

        return view('rest_waste::report', ['entry' => $entry, 'period' => $period, 'by' => $by, 'sees' => Waste::seesCost()] + $report);
    }

    // ------------------------------------------------------------------ steps

    /** Does it, or goes back to the form with the words of a refusal. @param Closure(): RedirectResponse $do */
    private function doing(Closure $do): RedirectResponse
    {
        try {
            return $do();
        } catch (WasteException $e) {
            return back()->withInput()->withErrors([$e->field === 'reason' && $e->reason === 'gone' ? 'form' : $e->field => $e->userMessage()]);
        } catch (\Throwable $e) {
            return SalesForms::refused($e);
        }
    }

    private static function business(): Business
    {
        $b = CurrentBusiness::get();
        assert($b instanceof Business);

        return $b;
    }
}
