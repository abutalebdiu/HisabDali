<?php

namespace App\Modules\GearHires\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\EventBookings\Controllers\RefusesEvent;
use App\Modules\EventGears\Support\Gears;
use App\Modules\EventGears\Support\GearSettings;
use App\Modules\GearHires\Models\GearHire;
use App\Modules\GearHires\Requests\GearHireRequest;
use App\Modules\GearHires\Requests\HireStepRequest;
use App\Modules\GearHires\Support\HireList;
use App\Modules\GearHires\Support\HireMoney;
use App\Modules\GearHires\Support\HireReport;
use App\Modules\GearHires\Support\Hires;
use App\Modules\Ledger\Support\Money;
use App\Modules\Parties\Models\Party;
use App\Modules\PrintTemplates\Support\PrintLayout;
use App\Modules\Reports\Support\ReportPeriod;
use App\Modules\Reports\Support\ReportRegistry;
use App\Modules\Sales\Support\SalesBook;
use App\Modules\SalonPackages\Support\Buyers;
use App\Modules\TailorMeasures\Support\Customers;
use App\Support\Access\Access;
use App\Support\Access\CurrentBusiness;
use App\Support\BanglaInput;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/**
 * M68.05 Things lent for rent: lists, a new hire from the telephone, given
 * out, come back, charges, money, bill, calling off, paper to sign, report.
 * The list and the plain fields started from hisab:crud gear_hires; the rest
 * is a process and written by hand (batch 41).
 */
class GearHireController extends Controller
{
    use RefusesEvent;

    /** ?tab=promised|out|late|owes|give|back|cancelled, ?q=… */
    public function index(Request $request): View
    {
        $business = CurrentBusiness::get();
        $words = $this->words($request);
        $tab = in_array($request->query('tab'), HireList::TABS, true) ? (string) $request->query('tab') : HireList::TABS[0];
        $hires = ($words !== '' ? Hires::search($business, $words)->orderByDesc('out_on')->orderByDesc('id') : HireList::query($business, $tab))->with(['party', 'operation', 'lines'])->paginate((int) GearSettings::get('per_page'))->withQueryString();

        return view('gear_hires::index', ['hires' => $hires, 'money' => HireMoney::figuresOf($business, $hires->items()), 'words' => $words, 'tab' => $tab, 'tabs' => HireList::TABS, 'late' => HireList::query($business, 'late')->count()]);
    }

    /** All hires of one customer, and what stands between him and the business for them. */
    public function party(string $party): View
    {
        $business = CurrentBusiness::get();

        return view('gear_hires::party', HireList::ofParty($business, Customers::find($business, $party)));
    }

    /** ?out=2027-02-24&back=2027-02-26 the days first, so that the page can say how many are free; ?party=… a customer, ?q=… to look for one */
    public function create(Request $request): View
    {
        $business = CurrentBusiness::get();
        [$out, $back] = [$this->day(old('out_on', $request->query('out'))), $this->day(old('back_on', $request->query('back')))];
        $right = $out !== null && $back !== null && $back >= $out && CarbonImmutable::parse($out)->diffInDays(CarbonImmutable::parse($back)) <= (int) GearSettings::get('days_max');
        $id = old('party_id', $request->query('party'));
        $party = Str::isUuid($id) ? Party::query()->where('status', Party::ACTIVE)->find($id) : null;
        $words = $this->words($request);
        $number = preg_match('/^\D*\d[\d\s+\-]{9,}$/', (string) BanglaInput::digits($words)) === 1;

        return view('gear_hires::create', ['out' => $out, 'back' => $back, 'ready' => $right, 'gears' => Gears::all($business), 'free' => $right ? Gears::free($business, $out, $back) : [], 'days' => $right ? max(1, (int) CarbonImmutable::parse($out)->diffInDays(CarbonImmutable::parse($back))) : 1,
            'party' => $party, 'words' => $words, 'found' => $words === '' ? null : Buyers::search($business, $words)->mapWithKeys(fn (Party $p) => [(string) $p->getKey() => Buyers::shown($p)])->all(), 'name' => $number ? null : $words, 'mobile' => $number ? $words : null,
            'hire' => null, 'own' => Access::allows('service.events.hire.manage')] + $this->accounts());
    }

    public function store(GearHireRequest $request): Response
    {
        return $this->doing(function () use ($request) {
            $hire = Hires::create(CurrentBusiness::get(), $request->details(), (string) $request->user()->getKey());

            return redirect()->route('panel.gear_hires.show', $hire)->with('success', __('gear_hires.done.created'));
        });
    }

    public function show(GearHire $gearHire): View
    {
        $hire = $gearHire->load(['operation', 'party', 'lines', 'backs.creator:id,name', 'creator:id,name']);

        return view('gear_hires::show', ['hire' => $hire, 'money' => HireMoney::figures($hire), 'papers' => HireMoney::papers($hire), 'today' => GearSettings::today()] + $this->accounts());
    }

    public function edit(GearHire $gearHire): View|RedirectResponse
    {
        if (! $gearHire->isOpen()) {
            return redirect()->route('panel.gear_hires.show', $gearHire)->with('error', __('gear_hires.errors.state', ['state' => $gearHire->stateLabel()]));
        }

        $business = CurrentBusiness::get();
        $hire = $gearHire->load(['operation', 'party', 'lines.gear']);
        $gears = Gears::all($business)->concat($hire->lines->pluck('gear'))->unique('id');

        return view('gear_hires::edit', ['hire' => $hire, 'gears' => $gears, 'free' => Gears::free($business, $hire->out_on->toDateString(), $hire->back_on->toDateString(), (string) $hire->getKey()), 'days' => $hire->days, 'own' => Access::allows('service.events.hire.manage')]);
    }

    public function update(GearHireRequest $request, GearHire $gearHire): Response
    {
        return $this->doing(function () use ($request, $gearHire) {
            Hires::change($gearHire, $request->details(), (string) $request->user()->getKey());

            return $this->to($gearHire, 'changed');
        });
    }

    public function giveForm(GearHire $gearHire): View|RedirectResponse
    {
        return $gearHire->state === GearHire::PROMISED ? view('gear_hires::give', ['hire' => $gearHire->load(['operation', 'party', 'lines']), 'today' => GearSettings::today(), 'key' => $this->key()]) : redirect()->route('panel.gear_hires.show', $gearHire);
    }

    public function give(HireStepRequest $request, GearHire $gearHire): Response
    {
        return $this->doing(function () use ($request, $gearHire) {
            $v = $request->validated();
            Hires::giveOut($gearHire, array_map(fn ($n) => (int) $n, (array) ($v['counts'] ?? [])), $v['gone_on'] ?? GearSettings::today(), (string) $request->user()->getKey());

            return $this->to($gearHire, 'given');
        });
    }

    public function notGiven(Request $request, GearHire $gearHire): Response
    {
        return $this->doing(function () use ($request, $gearHire) {
            Hires::undoOut($gearHire, (string) $request->user()->getKey());

            return $this->to($gearHire, 'not_given');
        });
    }

    public function came(HireStepRequest $request, GearHire $gearHire): Response
    {
        return $this->doing(function () use ($request, $gearHire) {
            $v = $request->validated();
            Hires::comeBack($gearHire, (array) ($v['came'] ?? []), ! empty($v['rest']), $v['day'] ?? GearSettings::today(), $v['words'] ?? null, $v['form_key'], (string) $request->user()->getKey());

            return $this->to($gearHire, 'came');
        }, route('panel.gear_hires.show', $gearHire));
    }

    public function notCame(Request $request, GearHire $gearHire): Response
    {
        return $this->doing(function () use ($request, $gearHire) {
            Hires::undoBack($gearHire, (string) $request->user()->getKey());

            return $this->to($gearHire, 'not_came');
        });
    }

    public function pay(HireStepRequest $request, GearHire $gearHire): Response
    {
        return $this->doing(function () use ($request, $gearHire) {
            $voucher = HireMoney::take($gearHire, $request->values(), (string) $request->user()->getKey());

            return $this->to($gearHire, 'paid', ['sum' => Money::show((int) $voucher->total_paisa)]);
        });
    }

    public function deposit(HireStepRequest $request, GearHire $gearHire): Response
    {
        return $this->doing(function () use ($request, $gearHire) {
            HireMoney::takeDeposit($gearHire, ['amount' => $request->validated('deposit')] + $request->validated(), (string) $request->user()->getKey());

            return $this->to($gearHire, 'deposit');
        });
    }

    /** Charges for days late and broken things, then the whole sum, the deposit and what goes back, then the bill. */
    public function billForm(GearHire $gearHire): View|RedirectResponse
    {
        $hire = $gearHire->load(['operation', 'party', 'lines']);

        if ($hire->state !== GearHire::OUT || ! $hire->isSettled()) {
            return redirect()->route('panel.gear_hires.show', $hire);
        }

        $money = HireMoney::figures($hire);

        return view('gear_hires::bill', ['hire' => $hire, 'money' => $money, 'seen' => HireMoney::seen($money), 'lines' => HireMoney::billLines($hire), 'late' => Hires::wasLate($hire), 'today' => GearSettings::today()] + $this->accounts());
    }

    public function charge(HireStepRequest $request, GearHire $gearHire): Response
    {
        return $this->doing(function () use ($request, $gearHire) {
            $v = $request->values();
            Hires::charge($gearHire, $v['late_paisa'], $v['damages_paisa'], (string) $request->user()->getKey());

            return redirect()->route('panel.gear_hires.bill', $gearHire)->with('success', __('gear_hires.done.charged'));
        });
    }

    public function bill(HireStepRequest $request, GearHire $gearHire): Response
    {
        return $this->doing(function () use ($request, $gearHire) {
            HireMoney::bill($gearHire, $request->values(), (string) $request->user()->getKey());

            return $this->to($gearHire, 'billed');
        });
    }

    public function unbill(HireStepRequest $request, GearHire $gearHire): Response
    {
        return $this->doing(function () use ($request, $gearHire) {
            HireMoney::undoBill($gearHire, (string) $request->validated('reason'), (string) $request->user()->getKey());

            return $this->to($gearHire, 'unbilled');
        });
    }

    public function depositBack(HireStepRequest $request, GearHire $gearHire): Response
    {
        return $this->doing(function () use ($request, $gearHire) {
            HireMoney::settleDeposit($gearHire, $request->validated('account_id'), (string) $request->user()->getKey());

            return $this->to($gearHire, 'deposit_back');
        });
    }

    /** Money that is over: given back, or kept. */
    public function settle(HireStepRequest $request, GearHire $gearHire): Response
    {
        return $this->doing(function () use ($request, $gearHire) {
            $v = $request->values();
            HireMoney::settleOver($gearHire, $v['back_paisa'], ! empty($v['stay']), $v['account_id'] ?? null, (string) $request->user()->getKey(), $v['form_key']);

            return $this->to($gearHire, empty($v['stay']) ? 'back' : 'kept');
        });
    }

    public function cancelForm(GearHire $gearHire): View|RedirectResponse
    {
        return $gearHire->state === GearHire::PROMISED ? view('gear_hires::cancel', ['hire' => $gearHire->load(['operation', 'party', 'lines']), 'money' => HireMoney::figures($gearHire)] + $this->accounts()) : redirect()->route('panel.gear_hires.show', $gearHire);
    }

    public function cancel(HireStepRequest $request, GearHire $gearHire): Response
    {
        return $this->doing(function () use ($request, $gearHire) {
            HireMoney::callOff($gearHire, $request->values(), (string) $request->user()->getKey());

            return $this->to($gearHire, 'cancelled');
        });
    }

    /** Paper to sign when the things go: numbers, days, rent and deposit; no mobile. */
    public function sheet(GearHire $gearHire): View
    {
        // The paper has its own two lines to sign.
        $layout = ['show_signature' => false] + PrintLayout::for(CurrentBusiness::get(), 'invoice', null, 'a4');
        $hire = $gearHire->load(['operation', 'party', 'lines']);

        return view('gear_hires::sheet', ['layout' => $layout, 'paper' => 'a4', 'title' => __('gear_hires.sheet.title', [], $layout['language']), 'docNumber' => $hire->code(), 'docDate' => PrintLayout::num($layout, ($hire->gone_on ?? $hire->out_on)->format('d-m-Y')), 'hire' => $hire, 'money' => HireMoney::figures($hire)]);
    }

    /** ?by=month|gear, ?export=pdf|xlsx|csv */
    public function report(Request $request): View|Response
    {
        $business = CurrentBusiness::get();
        $period = ReportPeriod::fromRequest($request);
        $by = in_array($request->query('by'), HireReport::BY, true) ? (string) $request->query('by') : HireReport::BY[0];
        $entry = ReportRegistry::find(HireReport::REPORT);
        $report = HireReport::report($business, $period, $by);
        $format = $request->query('export');

        if (is_string($format) && $format !== '' && $period->error === null) {
            return HireReport::respond($business, $request->user(), $entry, $period, $by, $report, $format);
        }

        return view('gear_hires::report', ['entry' => $entry, 'period' => $period, 'by' => $by, 'columns' => HireReport::columns($by), 'rows' => array_map(HireReport::cells(...), $report['rows']), 'totals' => $report['sums'] === null ? null : HireReport::cells($report['sums'])]);
    }

    private function to(GearHire $hire, string $done, array $values = []): RedirectResponse
    {
        return redirect()->route('panel.gear_hires.show', $hire)->with('success', __('gear_hires.done.'.$done, $values));
    }

    /** @return array<string, mixed> */
    private function accounts(): array
    {
        $business = CurrentBusiness::get();

        return ['accounts' => SalesBook::paymentAccounts($business), 'cash' => (string) SalesBook::cashAccountId($business), 'key' => $this->key()];
    }

    private function day(mixed $value): ?string
    {
        return is_string($value) && preg_match('/^(20\d\d)-(\d\d)-(\d\d)$/', $value, $m) === 1 && checkdate((int) $m[2], (int) $m[3], (int) $m[1]) ? $value : null;
    }

    private function words(Request $request): string
    {
        return mb_substr(trim(is_string($request->query('q')) ? (string) $request->query('q') : ''), 0, 60);
    }
}
