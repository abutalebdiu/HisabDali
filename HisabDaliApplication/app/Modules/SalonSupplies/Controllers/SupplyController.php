<?php

namespace App\Modules\SalonSupplies\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Items\Models\Item;
use App\Modules\Reports\Support\ReportAccess;
use App\Modules\Reports\Support\ReportPeriod;
use App\Modules\Reports\Support\ReportRegistry;
use App\Modules\SalonServices\Models\SalonService;
use App\Modules\SalonServices\Models\SalonStaff;
use App\Modules\SalonServices\Support\SalonSettings;
use App\Modules\SalonServices\Support\Services;
use App\Modules\SalonServices\Support\Staff;
use App\Modules\SalonSupplies\Models\SalonUse;
use App\Modules\SalonSupplies\Models\ServiceSupply;
use App\Modules\SalonSupplies\Requests\ConfirmUseRequest;
use App\Modules\SalonSupplies\Requests\HandUseRequest;
use App\Modules\SalonSupplies\Requests\RecipeRequest;
use App\Modules\SalonSupplies\Requests\UndoUseRequest;
use App\Modules\SalonSupplies\Support\Recipes;
use App\Modules\SalonSupplies\Support\SupplyReport;
use App\Modules\SalonSupplies\Support\SupplySettings;
use App\Modules\SalonSupplies\Support\SupplySums;
use App\Modules\SalonSupplies\Support\Usage;
use App\Modules\Vouchers\Support\VoucherAccess;
use App\Support\Access\CurrentBusiness;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/** M42.05 Cosmetics used on customers: what waits for a yes, what was used, what a service takes, and the sums. Added by hand (batch 26). */
class SupplyController extends Controller
{
    use RefusesSupply;

    /** What waits (to confirm, or missing in the stock), then what was used lately. */
    public function index(Request $request): View
    {
        $show = in_array($request->query('show'), [SalonUse::ASK, SalonUse::SHORT, 'all'], true) ? (string) $request->query('show') : null;
        $counts = SalonUse::query()->toBase()->whereIn('state', [SalonUse::ASK, SalonUse::SHORT])->groupBy('state')->selectRaw('state, count(*) as n')->pluck('n', 'state');
        $show ??= ($counts[SalonUse::ASK] ?? 0) > 0 ? SalonUse::ASK : (($counts[SalonUse::SHORT] ?? 0) > 0 ? SalonUse::SHORT : 'all');
        $uses = SalonUse::query()->when($show !== 'all', fn ($q) => $q->where('state', $show))->with(['lines.item.baseUnit', 'lines.item.packUnit', 'lines.unit', 'lines.service', 'bill.voucher', 'bill.party'])
            ->orderBy('day', $show === 'all' ? 'desc' : 'asc')->orderBy('created_at', $show === 'all' ? 'desc' : 'asc')->paginate((int) SupplySettings::get('per_page'))->withQueryString();

        return view('salon_supplies::uses.index', ['uses' => $uses, 'show' => $show, 'counts' => $counts, 'mode' => SupplySettings::mode(CurrentBusiness::get()), 'any' => ServiceSupply::query()->exists()]);
    }

    public function show(SalonUse $use): View
    {
        return view('salon_supplies::uses.show', ['use' => $use->load(['lines.item.baseUnit', 'lines.item.packUnit', 'lines.unit', 'lines.service', 'lines.staff', 'lines.voucher', 'bill.voucher', 'bill.party'])]);
    }

    public function create(): View
    {
        $business = CurrentBusiness::get();
        $items = Recipes::items($business);

        return view('salon_supplies::uses.create', [
            'items' => $items->mapWithKeys(fn (Item $i) => [(string) $i->getKey() => $i->name])->all(), 'units' => Recipes::units($business, $items), 'rows' => (int) SupplySettings::get('hand_rows'), 'services' => Services::active($business)->mapWithKeys(fn (SalonService $s) => [(string) $s->getKey() => $s->label()])->all(),
            'staff' => Staff::active($business)->mapWithKeys(fn (SalonStaff $s) => [(string) $s->getKey() => $s->name])->all(), 'today' => Carbon::now('Asia/Dhaka')->toDateString(), 'formKey' => (string) Str::uuid(),
        ]);
    }

    public function store(HandUseRequest $request): RedirectResponse
    {
        return $this->doing(function () use ($request) {
            $use = Usage::hand(CurrentBusiness::get(), $request->details(), (string) $request->user()->getKey());

            return redirect()->route('panel.salon_supplies.show', $use)->with('success', __('salon_supplies.done.taken'));
        });
    }

    public function confirm(ConfirmUseRequest $request, SalonUse $use): RedirectResponse
    {
        return $this->doing(function () use ($request, $use) {
            Usage::confirm($use, $request->qtys(), (string) $request->user()->getKey());

            return $this->next($request, $use)->with($use->state === SalonUse::SHORT ? 'error' : 'success', __('salon_supplies.done.'.($use->state === SalonUse::SHORT ? 'short' : 'taken')));
        });
    }

    public function skip(Request $request, SalonUse $use): RedirectResponse
    {
        return $this->doing(function () use ($request, $use) {
            Usage::skip($use, (string) $request->user()->getKey());

            return $this->next($request, $use)->with('success', __('salon_supplies.done.skipped'));
        });
    }

    public function undo(UndoUseRequest $request, SalonUse $use): RedirectResponse
    {
        if (($no = VoucherAccess::stopTakeBack()) !== null) {
            return $no;
        }

        return $this->doing(function () use ($request, $use) {
            Usage::undo($use, (string) $request->validated('reason'), (string) $request->user()->getKey());

            return redirect()->route('panel.salon_supplies.show', $use)->with('success', __('salon_supplies.done.undone'));
        });
    }

    /** What each service takes on average. */
    public function services(): View
    {
        $business = CurrentBusiness::get();
        $services = Services::active($business);

        return view('salon_supplies::services.index', ['services' => $services, 'recipes' => Recipes::many($business, $services->map(fn (SalonService $s) => (string) $s->getKey())->all()), 'mode' => SupplySettings::mode($business)]);
    }

    public function edit(SalonService $salonService): View
    {
        $business = CurrentBusiness::get();
        $items = Recipes::items($business);
        $have = Recipes::of($salonService);
        $items = $items->merge($have->pluck('item')->filter())->unique('id')->values();

        return view('salon_supplies::services.edit', [
            'service' => $salonService, 'have' => $have->values(), 'items' => $items->mapWithKeys(fn (Item $i) => [(string) $i->getKey() => $i->name])->all(), 'units' => Recipes::units($business, $items),
            'rows' => min((int) SupplySettings::get('recipe_max'), max((int) SupplySettings::get('recipe_rows'), $have->count() + 2)),
        ]);
    }

    public function save(RecipeRequest $request, SalonService $salonService): RedirectResponse
    {
        return $this->doing(function () use ($request, $salonService) {
            Recipes::save($salonService, $request->rows(), (string) $request->user()->getKey());

            return redirect()->route('panel.salon_supplies.services')->with('success', __('salon_supplies.done.recipe', ['name' => $salonService->label()]));
        });
    }

    public function mode(Request $request): RedirectResponse
    {
        $data = $request->validate(['supplies' => ['required', 'in:'.implode(',', SupplySettings::MODES)]], attributes: ['supplies' => __('salon_supplies.mode.label')]);
        SalonSettings::save(CurrentBusiness::get(), $data);

        return redirect()->route('panel.salon_supplies.services')->with('success', __('salon_supplies.done.mode'));
    }

    public function report(Request $request): View|Response
    {
        $business = CurrentBusiness::get();
        $by = in_array($request->query('by'), SupplySums::BY, true) ? (string) $request->query('by') : 'item';
        $period = ReportPeriod::fromRequest($request, $by === 'month' ? 'this_year' : 'this_month');
        $money = SupplySettings::seesMoney();
        $table = SupplyReport::table($business, $by, $period->from->toDateString(), $period->to->toDateString());

        if (filled($format = $request->query('export')) && is_string($format)) {
            abort_unless(in_array($format, ['pdf', 'xlsx', 'csv'], true), 404);

            return SupplyReport::send($business, $request->user(), $period, $by, $table, $money, $format);
        }

        return view('salon_supplies::reports.index', [
            'by' => $by, 'period' => $period, 'table' => $table, 'columns' => SupplyReport::columns($by, $money), 'money' => $money,
            'formats' => $table['rows'] === [] ? [] : ReportAccess::exportFormats($business, $request->user(), ReportRegistry::find(SupplyReport::KEY)),
        ]);
    }

    /** From the page of the bill back to it, else to the list. */
    private function next(Request $request, SalonUse $use): RedirectResponse
    {
        return $request->input('from') === 'bill' && $use->salon_bill_id !== null ? redirect()->route('panel.salon_bills.show', $use->salon_bill_id) : redirect()->route('panel.salon_supplies.index');
    }
}
