<?php

namespace App\Modules\SiteDeliveries\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\BuildGoods\Support\BuildException;
use App\Modules\BuildGoods\Support\BuildSettings;
use App\Modules\BuildGoods\Support\GoodsChoices;
use App\Modules\Challans\Models\Challan;
use App\Modules\Challans\Support\ChallanException;
use App\Modules\Challans\Support\Challans;
use App\Modules\Challans\Support\ChallanSettings;
use App\Modules\Parties\Models\Party;
use App\Modules\Purchases\Support\Suppliers;
use App\Modules\Quotations\Support\Bridges;
use App\Modules\Reports\Support\ModuleSwitch;
use App\Modules\Reports\Support\ReportAccess;
use App\Modules\Reports\Support\ReportPeriod;
use App\Modules\Reports\Support\ReportRegistry;
use App\Modules\Sales\Support\SalesBook;
use App\Modules\Sales\Support\SalesForms;
use App\Modules\SiteCredits\Support\SiteException;
use App\Modules\SiteCredits\Support\Sites;
use App\Modules\SiteCredits\Support\SiteSales;
use App\Modules\SiteDeliveries\Requests\HireRequest;
use App\Modules\SiteDeliveries\Requests\SiteDeliveryRequest;
use App\Modules\SiteDeliveries\Requests\StraightRequest;
use App\Modules\SiteDeliveries\Support\Deliveries;
use App\Modules\SiteDeliveries\Support\DeliveryBook;
use App\Modules\SiteDeliveries\Support\DeliveryException;
use App\Modules\SiteDeliveries\Support\DeliveryReport;
use App\Support\Access\Access;
use App\Support\Access\CurrentBusiness;
use App\Support\Display;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/**
 * M64.03 Deliveries to sites: the list of the day, goods of a sale on a
 * vehicle, straight from the company, one delivery with its steps, the hire,
 * the slip and the report. A process, so written by hand (batch 38).
 */
class SiteDeliveryController extends Controller
{
    public function index(Request $request): View
    {
        $b = CurrentBusiness::get();
        $show = in_array($request->query('show'), DeliveryBook::SHOWS, true) ? $request->query('show') : 'today';
        $site = is_string($request->query('site')) && Str::isUuid($request->query('site')) ? Sites::query($b)->with('party')->find($request->query('site')) : null;

        return view('site_deliveries::index', ['deliveries' => DeliveryBook::list($b, $show, $site === null ? null : (string) $site->id)->paginate((int) BuildSettings::get('per_page'))->withQueryString(), 'show' => $show, 'site' => $site, 'today' => Sites::today(), 'any' => Deliveries::query($b)->exists(), 'mayManage' => $this->mayManage(), 'trips' => ModuleSwitch::on($b, 'M39') && Route::has('panel.trips.index')]);
    }

    public function create(Request $request): View
    {
        $b = CurrentBusiness::get();
        $id = is_string($request->query('sale')) ? $request->query('sale') : '';
        $sale = Str::isUuid($id) ? SalesBook::find((string) $b->getKey(), $id, 'sale') : null;

        if ($sale === null || ! $sale->isPosted() || $sale->party_id === null) {
            return view('site_deliveries::pick', ['sales' => DeliveryBook::sales($b)]);
        }

        try {
            $lines = array_values(array_filter(Challans::source($b, Challan::FROM_SALE, $id)['lines'], fn (array $l) => $l['left'] > 0));
        } catch (ChallanException $e) {
            return view('site_deliveries::pick', ['sales' => DeliveryBook::sales($b), 'why' => $e->userMessage()]);
        }

        $services = \App\Modules\Items\Models\Item::query()->whereIn('id', array_column($lines, 'item_id'))->where('item_type', 'service')->pluck('id')->map(strval(...))->flip();

        return view('site_deliveries::create', $this->forms() + ['sale' => $sale->load('party'), 'site' => SiteSales::siteOf($id), 'sites' => Sites::options($b, (string) $sale->party_id), 'lines' => array_values(array_filter($lines, fn (array $l) => ! $services->has($l['item_id'])))]);
    }

    public function store(SiteDeliveryRequest $request): RedirectResponse
    {
        return $this->doing(function () use ($request) {
            $d = Deliveries::create(CurrentBusiness::get(), (string) $request->validated('sale'), $request->validated(), (string) $request->user()->getKey());

            return redirect()->route('panel.site_deliveries.show', $d->id)->with('success', __('site_deliveries.done.created', ['number' => $d->challan->number]));
        });
    }

    /** Straight from the company: the form. */
    public function straight(Request $request): View
    {
        $b = CurrentBusiness::get();

        return view('site_deliveries::straight', $this->forms() + ['sites' => Sites::options($b), 'site' => is_string($request->query('site')) ? $request->query('site') : null, 'choices' => GoodsChoices::all($b), 'lines' => (int) BuildSettings::get('lines'), 'suppliers' => collect(Suppliers::options())->collapse()->all()]);
    }

    public function storeStraight(StraightRequest $request): RedirectResponse
    {
        return $this->doing(function () use ($request) {
            $d = Deliveries::straight(CurrentBusiness::get(), $request->validated(), (string) $request->user()->getKey());

            return redirect()->route('panel.site_deliveries.show', $d->id)->with('success', __('site_deliveries.done.straight', ['number' => $d->challan->number]));
        });
    }

    public function show(string $delivery): View
    {
        $b = CurrentBusiness::get();
        $d = Deliveries::find($b, $delivery);

        return view('site_deliveries::show', $this->forms() + ['d' => $d, 'lines' => $this->lines($d), 'mayManage' => $this->mayManage(), 'mayMoney' => $this->mayManage() && Access::allows('core.ledger.expense.create'), 'late' => $d->isRunning() && $d->day->toDateString() < Sites::today()]);
    }

    public function update(SiteDeliveryRequest $request, string $delivery): RedirectResponse
    {
        return $this->step($delivery, 'updated', fn ($b, $d) => Deliveries::change($b, $d, $request->validated(), (string) $request->user()->getKey()));
    }

    public function leave(string $delivery): RedirectResponse
    {
        return $this->step($delivery, 'left', fn ($b, $d) => Deliveries::leave($b, $d));
    }

    public function arrive(Request $request, string $delivery): RedirectResponse
    {
        $v = $request->validate(['received_by' => ['nullable', 'string', 'max:'.(int) ChallanSettings::get('name_max')], 'proof' => ['nullable', 'file', 'mimes:'.implode(',', (array) ChallanSettings::get('proof_mimes')), 'max:'.(int) ChallanSettings::get('proof_max_kb')]], [], ['received_by' => __('challans.received_by'), 'proof' => __('challans.proof')]);

        return $this->step($delivery, 'arrived', fn ($b, $d) => Deliveries::arrive($b, $d, $v['received_by'] ?? null, $request->file('proof'), (string) $request->user()->getKey()));
    }

    public function cancel(Request $request, string $delivery): RedirectResponse
    {
        $why = $this->why($request);

        return $this->step($delivery, 'cancelled', function ($b, $d) use ($why, $request) {
            Deliveries::mayUndo($d, (string) $request->user()->getKey()) || throw new DeliveryException('may_not');
            Deliveries::cancel($b, $d, $why, (string) $request->user()->getKey());
        });
    }

    public function hire(HireRequest $request, string $delivery): RedirectResponse
    {
        return $this->step($delivery, 'hire', fn ($b, $d) => Deliveries::hire($b, $d, $request->validated(), (string) $request->user()->getKey()));
    }

    public function unhire(Request $request, string $delivery): RedirectResponse
    {
        $why = $this->why($request);

        return $this->step($delivery, 'unhired', function ($b, $d) use ($why, $request) {
            Deliveries::mayUndo($d, (string) $request->user()->getKey()) || throw new DeliveryException('may_not');
            Deliveries::unhire($b, $d, $why, (string) $request->user()->getKey());
        });
    }

    /** The slip for the driver: goods and place, never a price; the mobile of the customer only when whoever may see it asks for it. */
    public function slip(Request $request, string $delivery): View
    {
        $b = CurrentBusiness::get();
        $d = Deliveries::find($b, $delivery);
        $layout = Bridges::layout($b, 'challan', in_array($request->query('paper'), ['a4', 'a5', 'thermal80'], true) ? $request->query('paper') : null);
        App::setLocale($lang = (string) $layout['language']);

        return view('site_deliveries::print.slip', ['d' => $d, 'lines' => $this->lines($d), 'layout' => $layout, 'lang' => $lang, 'title' => __('site_deliveries.slip.title', [], $lang), 'docNumber' => Bridges::num($layout, (string) $d->challan->number), 'docDate' => Bridges::num($layout, $d->day->format('d-m-Y')),
            'mobile' => $request->query('mobile') === '1' && Access::allows('core.party.party.view') ? $d->site->party?->mobile : null]);
    }

    public function report(Request $request): View|Response
    {
        $b = CurrentBusiness::get();
        $p = ReportPeriod::fromRequest($request);
        $site = is_string($request->query('site')) && Str::isUuid($request->query('site')) ? Sites::query($b)->find($request->query('site')) : null;
        $f = DeliveryBook::figures($b, $p->from->toDateString(), $p->to->toDateString(), $site === null ? null : (string) $site->id);

        if (is_string($format = $request->query('export')) && $format !== '') {
            return DeliveryReport::respond($b, $request->user(), $p, $f, array_filter([__('site_credits.site') => $site?->name]), $format);
        }

        return view('site_deliveries::report', ['period' => $p, 'f' => $f, 'site' => $site, 'formats' => $f['n'] === 0 ? [] : ReportAccess::exportFormats($b, $request->user(), ReportRegistry::find(DeliveryReport::KEY))]);
    }

    // ------------------------------------------------------------------ steps

    /** Each line of the challan with its weight beside it. @return list<array{name: string, qty: string, beside: string}> */
    private function lines(\App\Modules\SiteDeliveries\Models\SiteDelivery $d): array
    {
        $of = SalesBook::lines($d->sale, 'item')->load('item.baseUnit')->keyBy(fn ($l) => (string) $l->id);

        return $d->challan->lines->map(fn ($l) => ['name' => (string) $l->description, 'qty' => Display::quantity($l->qty).' '.$l->unitLabel(app()->getLocale()), 'beside' => DeliveryBook::beside($l, $of->get((string) $l->source_line_id))])->values()->all();
    }

    /** What the forms of vehicle and hire need. @return array<string, mixed> */
    private function forms(): array
    {
        $b = CurrentBusiness::get();

        return ['accounts' => SalesBook::paymentAccounts($b), 'cash' => SalesBook::cashAccountId($b), 'today' => Sites::today(), 'formKey' => (string) Str::uuid7(), 'mayParty' => Access::allows('core.party.party.create'), 'mayHire' => Access::allows('core.ledger.expense.create'),
            'parties' => Party::query()->pickable()->orderBy('name')->limit(500)->pluck('name', 'id')->all()];
    }

    private function why(Request $request): string
    {
        return trim((string) $request->validate(['reason' => ['required', 'string', 'min:5', 'max:200']], [], ['reason' => __('site_deliveries.fields.reason')])['reason']);
    }

    private function mayManage(): bool
    {
        return Access::allows('commerce.hardware.delivery.manage');
    }

    private function step(string $delivery, string $done, Closure $do): RedirectResponse
    {
        return $this->doing(function () use ($delivery, $done, $do) {
            $b = CurrentBusiness::get();
            $d = Deliveries::find($b, $delivery);
            $do($b, $d);

            return redirect()->route('panel.site_deliveries.show', $d->id)->with('success', __('site_deliveries.done.'.$done, ['number' => $d->challan->number]));
        });
    }

    private function doing(Closure $do): RedirectResponse
    {
        try {
            return $do();
        } catch (DeliveryException|SiteException|BuildException $e) {
            return back()->withInput()->withErrors([$e->field => $e->userMessage()])->with('error', $e->userMessage());
        } catch (ChallanException $e) {
            return back()->withInput()->with('error', $e->userMessage());
        } catch (\Throwable $e) {
            return SalesForms::refused($e);
        }
    }
}
