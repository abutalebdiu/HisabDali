<?php

namespace App\Modules\Warranties\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\PhoneGoods\Support\ShopSettings;
use App\Modules\Reports\Support\ReportPeriod;
use App\Modules\Reports\Support\ReportRegistry;
use App\Modules\Sales\Support\SalesForms;
use App\Modules\Serials\Support\Serials;
use App\Modules\TailorMeasures\Support\TailorException;
use App\Modules\Vouchers\Support\VoucherException;
use App\Modules\Warranties\Models\ServiceCenter;
use App\Modules\Warranties\Models\Warranty;
use App\Modules\Warranties\Models\WarrantyClaim;
use App\Modules\Warranties\Requests\ClaimRequest;
use App\Modules\Warranties\Support\ClaimReport;
use App\Modules\Warranties\Support\Claims;
use App\Modules\Warranties\Support\Warranties;
use App\Modules\Warranties\Support\WarrantyException;
use App\Support\Access\CurrentBusiness;
use App\Support\Display;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/** M63.02 Things customers brought under warranty: what is here, what is at a centre and how long, and their steps. Written by hand (batch 38): Claims does the work. */
class WarrantyClaimController extends Controller
{
    public const TABS = ['here', 'sent', 'late', 'back', 'done'];

    public function index(Request $request): View
    {
        $business = CurrentBusiness::get();
        $tab = in_array($request->query('state'), self::TABS, true) ? (string) $request->query('state') : '';
        $words = is_string($request->query('q')) ? mb_substr(trim($request->query('q')), 0, 60) : '';
        $rows = ($tab === 'late' ? Claims::late($business) : Claims::query($business)->when($tab !== '', fn ($q) => $q->where('state', $tab), fn ($q) => $q->when($words === '', fn ($w) => $w->where('state', '!=', WarrantyClaim::DONE))))
            ->when($words !== '', fn ($q) => $q->where(fn ($w) => $w->where('number', 'like', '%'.addcslashes((string) Serials::clean($words), '%_\\').'%')->orWhere('new_number', 'like', '%'.addcslashes((string) Serials::clean($words), '%_\\').'%')
                ->orWhereRaw('lower(thing) like ?', ['%'.addcslashes(mb_strtolower($words), '%_\\').'%'])->orWhereRaw('lower(job_no) like ?', ['%'.addcslashes(mb_strtolower($words), '%_\\').'%'])->orWhereHas('party', fn ($p) => $p->withoutGlobalScope('business')->whereRaw('lower(name) like ?', ['%'.addcslashes(mb_strtolower($words), '%_\\').'%']))))
            ->with(['party', 'center'])->orderByRaw("case state when 'back' then 0 when 'here' then 1 when 'sent' then 2 else 3 end")->orderByRaw('coalesce(sent_on, came_on)')->orderBy('no')->paginate((int) ShopSettings::get('per_page'))->withQueryString();
        $counts = Claims::query($business)->groupBy('state')->selectRaw('state, count(*) as n')->pluck('n', 'state')->all() + ['late' => Claims::late($business)->count()];

        return view('warranties::warranty_claims.index', ['rows' => $rows, 'tab' => $tab, 'q' => $words, 'counts' => $counts, 'late' => ShopSettings::of($business)['center_days']]);
    }

    public function create(Request $request): View
    {
        $business = CurrentBusiness::get();
        $number = is_string($request->query('number')) ? mb_substr(trim($request->query('number')), 0, 60) : '';
        $warranty = is_string($request->query('warranty')) && Str::isUuid($request->query('warranty')) ? Warranty::query()->with(['item', 'unit', 'sale.party', 'center'])->findOrFail($request->query('warranty')) : null;
        $unit = $warranty === null && $number !== '' ? Serials::find($business, $number) : null;

        if ($unit !== null) {
            $warranty = Warranty::query()->where('serial_unit_id', $unit->getKey())->where('state', Warranty::ACTIVE)->with(['item', 'unit', 'sale.party', 'center'])->latest('starts_on')->first();
        }

        return view('warranties::warranty_claims.create', ['warranty' => $warranty, 'number' => $number, 'unit' => $unit, 'parties' => SalesForms::partyOptions(), 'today' => Warranties::today(), 'key' => (string) Str::uuid()]);
    }

    public function store(ClaimRequest $request): RedirectResponse
    {
        return $this->doing(function () use ($request) {
            $claim = Claims::open(CurrentBusiness::get(), $request->validated(), (string) $request->user()->getKey());

            return redirect()->route('panel.warranty_claims.show', $claim)->with('success', __('warranty_claims.saved', ['n' => Display::number($claim->no)]));
        });
    }

    public function show(string $claim): View
    {
        return view('warranties::warranty_claims.show', ['claim' => $row = $this->find($claim)->load(['warranty.sale', 'unit.sale', 'item', 'party', 'center']), 'centers' => ServiceCenter::options((string) CurrentBusiness::id()), 'days' => Claims::daysAway($row), 'late' => ShopSettings::of(CurrentBusiness::get())['center_days'], 'today' => Warranties::today()]);
    }

    public function send(ClaimRequest $request, string $claim): RedirectResponse
    {
        return $this->stepped($claim, 'sent', fn (WarrantyClaim $c) => Claims::send(CurrentBusiness::get(), $c, $request->validated()));
    }

    public function back(ClaimRequest $request, string $claim): RedirectResponse
    {
        return $this->stepped($claim, 'back', fn (WarrantyClaim $c) => Claims::back(CurrentBusiness::get(), $c, $request->validated(), (string) $request->user()->getKey()));
    }

    public function hand(ClaimRequest $request, string $claim): RedirectResponse
    {
        return $this->stepped($claim, 'handed', fn (WarrantyClaim $c) => Claims::hand(CurrentBusiness::get(), $c, $request->validated('day')));
    }

    public function undo(string $claim): RedirectResponse
    {
        return $this->stepped($claim, 'undone', fn (WarrantyClaim $c) => Claims::undo(CurrentBusiness::get(), $c));
    }

    /** ?by=brand|center|result, ?export=pdf|xlsx|csv */
    public function report(Request $request): View|Response
    {
        $business = CurrentBusiness::get();
        $period = ReportPeriod::fromRequest($request);
        $by = in_array($request->query('by'), ClaimReport::BY, true) ? (string) $request->query('by') : ClaimReport::BY[0];
        $report = ClaimReport::of($business, $period, $by);
        $format = $request->query('export');

        if (is_string($format) && $format !== '' && $period->error === null) {
            return ClaimReport::respond($business, $request->user(), $period, $by, $report, $format);
        }

        return view('warranties::warranty_claims.report', ['entry' => ReportRegistry::find(ClaimReport::CLAIMS), 'period' => $period, 'by' => $by, 'columns' => ClaimReport::columns($by), 'rows' => array_map(ClaimReport::cells(...), $report['rows']), 'totals' => $report['sums'] === null ? null : ClaimReport::cells($report['sums'])]);
    }

    private function find(string $id): WarrantyClaim
    {
        return WarrantyClaim::query()->findOrFail($id);
    }

    private function stepped(string $claim, string $what, Closure $do): RedirectResponse
    {
        return $this->doing(function () use ($claim, $what, $do) {
            $do($this->find($claim));

            return redirect()->route('panel.warranty_claims.show', $claim)->with('success', __('warranty_claims.done.'.$what));
        });
    }

    private function doing(Closure $do): RedirectResponse
    {
        try {
            return $do();
        } catch (WarrantyException|TailorException $e) {
            return back()->withInput()->withErrors([$e->field => $e->userMessage()])->with('error', $e->userMessage());
        } catch (VoucherException $e) {
            return back()->withInput()->withErrors(['new_number' => $e->getMessage()])->with('error', $e->getMessage());
        }
    }
}
