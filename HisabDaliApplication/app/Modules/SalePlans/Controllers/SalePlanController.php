<?php

namespace App\Modules\SalePlans\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Voucher;
use App\Modules\Ledger\Support\Money;
use App\Modules\PrintTemplates\Support\PrintLayout;
use App\Modules\Reports\Support\ReportPeriod;
use App\Modules\Reports\Support\ReportRegistry;
use App\Modules\SalePlans\Models\SalePlan;
use App\Modules\SalePlans\Requests\SalePlanRequest;
use App\Modules\SalePlans\Support\PlanMoney;
use App\Modules\SalePlans\Support\PlanReport;
use App\Modules\SalePlans\Support\PlanSettings;
use App\Modules\SalePlans\Support\PlanShop;
use App\Modules\SalePlans\Support\SalePlans;
use App\Modules\Sales\Support\SalesBook;
use App\Modules\UsedPhones\Controllers\PhoneShopPages;
use App\Modules\UsedPhones\Controllers\UsedExchangeController;
use App\Modules\UsedPhones\Support\PhoneShopException;
use App\Support\Access\Access;
use App\Support\BanglaInput;
use App\Support\Display;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/** M63.05 Selling by instalments: what is due, a new plan (its days are shown before anything is written), one plan with its money, change, card, receipt and figures. Written by hand: a plan is a process on a sale, not a list with a form (batch 38). */
class SalePlanController extends Controller
{
    use PhoneShopPages;

    private const TABS = ['due', 'soon', 'active', 'done'];

    /** ?tab=due|soon|active|done, ?q=a customer or a number of a sale */
    public function index(Request $request): View
    {
        $b = self::business();
        $words = mb_substr(trim(is_string($request->query('q')) ? (string) $request->query('q') : ''), 0, 60);
        $tab = in_array($request->query('tab'), self::TABS, true) ? (string) $request->query('tab') : self::TABS[0];
        $active = SalePlans::query($b)->where('state', SalePlan::ACTIVE)->with(['sale', 'rows', 'party:id,name'])->get();
        $money = PlanMoney::of($active);
        $of = fn (array $states) => $active->filter(fn (SalePlan $p) => in_array($money[(string) $p->getKey()]['next']['state'] ?? null, $states, true));
        $sums = ['late' => (int) array_sum(array_column($money, 'late')), 'open' => (int) array_sum(array_column($money, 'open')), 'today' => (int) collect($money)->sum(fn (array $m) => collect($m['rows'])->where('state', 'today')->sum('left')), 'soon' => (int) collect($money)->sum(fn (array $m) => collect($m['rows'])->where('state', 'soon')->sum('left'))];

        if ($words !== '') {
            $like = '%'.addcslashes(mb_strtolower($words), '%_\\').'%';
            $latin = '%'.addcslashes(mb_strtolower((string) BanglaInput::digits($words)), '%_\\').'%';
            $plans = SalePlans::query($b)->where(fn ($q) => $q->whereHas('party', fn ($p) => $p->whereRaw('lower(name) like ?', [$like]))->orWhereHas('sale', fn ($s) => $s->whereRaw('lower(number) like ?', [$latin])))->with(['sale', 'rows', 'party:id,name'])->latest()->limit(100)->get();
        } else {
            $plans = match ($tab) {
                'due' => $of(['late', 'today']), 'soon' => $of(['soon']), 'active' => $active, default => SalePlans::query($b)->whereIn('state', [SalePlan::DONE, SalePlan::ENDED])->with(['sale', 'rows', 'party:id,name'])->latest('updated_at')->limit(100)->get()
            };
        }

        $money = PlanMoney::of($plans);
        $plans = $words === '' && $tab === 'done' ? $plans : $plans->sortBy(fn (SalePlan $p) => $money[(string) $p->getKey()]['next']['due_on'] ?? '9999')->values();

        return view('sale_plans::index', ['plans' => $plans, 'money' => $money, 'sums' => $sums, 'words' => $words, 'tab' => $tab, 'tabs' => self::TABS]);
    }

    /** ?sale=… for a credit sale that is there already, ?item=… for goods out of a list (batch 42: the showroom of a furniture workshop) */
    public function create(Request $request): View|RedirectResponse
    {
        $b = self::business();
        $sale = null;
        $id = old('sale_id', $request->query('sale'));

        if (is_string($id) && $id !== '') {
            $sale = Str::isUuid($id) ? Voucher::query()->where('voucher_type', 'sale')->where('status', Voucher::POSTED)->whereNotNull('party_id')->with('party:id,name')->find($id) : null;
            $sale ?? abort(404);

            if (($there = SalePlans::query($b)->where('voucher_id', $sale->getKey())->first()) !== null) {
                return redirect()->route('panel.sale_plans.show', $there);
            }
        }

        return view('sale_plans::create', ['sale' => $sale, 'open' => $sale === null ? null : SalesBook::openOn($sale), 'people' => self::people(), 'goods' => $sale !== null ? [] : (PlanShop::phones($b) ? UsedExchangeController::goods() : PlanShop::goods($b)), 'phones' => PlanShop::phones($b), 'item' => is_string($request->query('item')) && Str::isUuid($request->query('item')) ? $request->query('item') : null, 'accounts' => SalesBook::paymentAccounts($b), 'cash' => (string) SalesBook::cashAccountId($b), 'key' => self::key(),
            'rows' => self::typedRows(), 'first' => CarbonImmutable::parse(PlanSettings::today())->addMonthNoOverflow()->toDateString(), 'lines' => (int) PlanSettings::get('lines')]);
    }

    /** "Show the days" brings the rows on the page; only what was seen is written. */
    public function store(SalePlanRequest $request): RedirectResponse
    {
        return $this->doing(function () use ($request) {
            $data = $request->details();

            if ($request->boolean('show') || $data['rows'] === []) {
                filled($data['count'] ?? null) || throw new PhoneShopException('sale_plans.count', [], 'count');
                filled($data['first_on'] ?? null) || throw new PhoneShopException('sale_plans.first_on', [], 'first_on');
                $rows = PlanMoney::rows(SalePlans::left(self::business(), $data), (int) $data['count'], ($data['freq'] ?? null) === 'weekly' ? 'weekly' : 'monthly', (string) $data['first_on']);

                return redirect()->to(url()->previous(route('panel.sale_plans.create')).'#rows')->withInput(['rows' => array_map(fn (array $r) => ['due_on' => $r['due_on'], 'amount' => self::taka($r['paisa'])], $rows)] + $request->except(['show', 'rows']));
            }

            $plan = SalePlans::make(self::business(), $data, (string) $request->user()->getKey());

            return redirect()->route('panel.sale_plans.show', $plan)->with('success', __('sale_plans.done.created'));
        });
    }

    public function show(SalePlan $salePlan): View
    {
        $b = self::business();
        $plan = $salePlan->load(['sale', 'rows', 'party:id,name', 'guarantor:id,name', 'changes.user:id,name']);
        $money = PlanMoney::of([$plan])[(string) $plan->getKey()];

        return view('sale_plans::show', ['plan' => $plan, 'money' => $money, 'goods' => self::sold($plan), 'papers' => self::papers($plan), 'text' => self::text($plan, $money), 'accounts' => SalesBook::paymentAccounts($b), 'cash' => (string) SalesBook::cashAccountId($b), 'key' => self::key(), 'people' => self::people('guarantor.party_id')]);
    }

    public function pay(SalePlanRequest $request, SalePlan $salePlan): RedirectResponse
    {
        return $this->doing(function () use ($request, $salePlan) {
            $v = $request->validated();
            $paper = SalePlans::take(self::business(), $salePlan, ['form_key' => $v['form_key'], 'paisa' => Money::toPaisa((string) $v['amount']), 'account_id' => $v['account_id'] ?? null], (string) $request->user()->getKey());

            return redirect()->route('panel.sale_plans.show', $salePlan)->with('success', __('sale_plans.done.paid', ['sum' => Money::show((int) $paper->total_paisa)]));
        });
    }

    public function edit(SalePlan $salePlan): View|RedirectResponse
    {
        if ($salePlan->state !== SalePlan::ACTIVE) {
            return redirect()->route('panel.sale_plans.show', $salePlan)->with('error', __('sale_plans.errors.not_active'));
        }

        $money = PlanMoney::of([$salePlan->load(['sale', 'rows', 'party:id,name'])])[(string) $salePlan->getKey()];
        $rows = is_array(old('rows')) ? self::typedRows() : array_values(array_map(fn (array $r) => ['due_on' => $r['due_on'], 'amount' => self::taka($r['left'])], array_filter($money['rows'], fn (array $r) => $r['left'] > 0)));

        return view('sale_plans::edit', ['plan' => $salePlan, 'money' => $money, 'rows' => $rows]);
    }

    public function update(SalePlanRequest $request, SalePlan $salePlan): RedirectResponse
    {
        return $this->doing(function () use ($request, $salePlan) {
            SalePlans::change(self::business(), $salePlan, $request->details()['rows'], (string) $request->validated('word'), (string) $request->user()->getKey());

            return redirect()->route('panel.sale_plans.show', $salePlan)->with('success', __('sale_plans.done.changed'));
        });
    }

    public function details(SalePlanRequest $request, SalePlan $salePlan): RedirectResponse
    {
        return $this->doing(function () use ($request, $salePlan) {
            SalePlans::details(self::business(), $salePlan, $request->validated());

            return redirect()->route('panel.sale_plans.show', $salePlan)->with('success', __('sale_plans.done.details'));
        });
    }

    /** What the customer takes home: days, sums, paid, left; no mobile. */
    public function card(Request $request, SalePlan $salePlan): View
    {
        $plan = $salePlan->load(['sale', 'rows', 'party:id,name']);
        $layout = PrintLayout::for(self::business(), 'receipt', null, $paper = self::size($request));

        return view('sale_plans::card', ['layout' => $layout, 'paper' => $paper, 'title' => __('sale_plans.card.title', [], $layout['language']), 'docNumber' => (string) $plan->sale->number, 'docDate' => PrintLayout::num($layout, $plan->sale->voucher_date->format('d-m-Y')), 'plan' => $plan, 'money' => PlanMoney::of([$plan])[(string) $plan->getKey()], 'goods' => self::sold($plan)]);
    }

    /** The receipt of money taken, with what is left now. */
    public function receipt(Request $request, SalePlan $salePlan, string $collection): View
    {
        $plan = $salePlan->load(['sale', 'rows', 'party:id,name']);
        $paper = self::papers($plan)->first(fn (array $p) => (string) $p['voucher']->getKey() === $collection) ?? abort(404);
        $layout = PrintLayout::for(self::business(), 'receipt', null, $size = self::size($request));

        return view('sale_plans::receipt', ['layout' => $layout, 'paper' => $size, 'title' => __('sale_plans.receipt.title', [], $layout['language']), 'docNumber' => (string) $paper['voucher']->number, 'docDate' => PrintLayout::num($layout, $paper['voucher']->voucher_date->format('d-m-Y')), 'plan' => $plan, 'money' => PlanMoney::of([$plan])[(string) $plan->getKey()], 'taken' => $paper]);
    }

    /** ?by=sale|customer|month, ?export=pdf|xlsx|csv */
    public function report(Request $request): View|Response
    {
        $b = self::business();
        $period = ReportPeriod::fromRequest($request);
        $by = in_array($request->query('by'), PlanReport::BY, true) ? (string) $request->query('by') : PlanReport::BY[0];
        $entry = ReportRegistry::find(PlanShop::phones($b) && Access::allows('commerce.phone_shop.plan.view') ? PlanReport::REPORT : PlanReport::FURNITURE);
        $report = PlanReport::report($b, $period, $by);
        $format = $request->query('export');

        if (is_string($format) && $format !== '' && $period->error === null) {
            return PlanReport::respond($b, $request->user(), $entry, $period, $by, $report, $format);
        }

        return view('sale_plans::report', ['entry' => $entry, 'period' => $period, 'by' => $by, 'columns' => PlanReport::columns($by), 'rows' => array_map(PlanReport::cells(...), $report['rows']), 'totals' => $report['rows'] === [] ? null : PlanReport::cells($report['sums'])]);
    }

    // ------------------------------------------------------------------ helpers

    /** Rows of the form that came back. @return list<array{due_on: string, amount: string}> */
    private static function typedRows(): array
    {
        return array_values(array_map(fn ($r) => ['due_on' => is_string($r['due_on'] ?? null) ? $r['due_on'] : '', 'amount' => is_scalar($r['amount'] ?? null) ? (string) $r['amount'] : ''], array_filter(is_array(old('rows')) ? old('rows') : [], 'is_array')));
    }

    private static function taka(int $paisa): string
    {
        return $paisa % 100 === 0 ? (string) intdiv($paisa, 100) : Money::toTaka($paisa);
    }

    private static function size(Request $request): string
    {
        return in_array($request->query('paper'), ['a4', 'a5', 'thermal80'], true) ? (string) $request->query('paper') : 'a5';
    }

    /** Names of what was sold. */
    private static function sold(SalePlan $plan): string
    {
        return SalesBook::lines($plan->sale, 'item')->map(fn ($l) => $l->description.((float) $l->qty === 1.0 ? '' : ' × '.Display::quantity($l->qty)))->implode(', ');
    }

    /** Money set against the sale, the latest first. @return \Illuminate\Support\Collection<int, array{voucher: Voucher, paisa: int}> */
    private static function papers(SalePlan $plan): Collection
    {
        return Voucher::query()->where('party_id', $plan->party_id)->whereIn('voucher_type', SalesBook::CLOSERS)->whereRaw("meta->'allocations' @> ?::jsonb", [json_encode([['voucher_id' => (string) $plan->voucher_id]])])->orderByDesc('voucher_date')->orderByDesc('created_at')->get()
            ->map(fn (Voucher $v) => ['voucher' => $v, 'paisa' => (int) collect((array) $v->metaValue('allocations', []))->where('voucher_id', (string) $plan->voucher_id)->sum('amount_paisa')]);
    }

    /** To copy into a message; no mobile. @param array<string, mixed> $money */
    private static function text(SalePlan $plan, array $money): string
    {
        $lines = [self::business()->name, __('sale_plans.card.of', ['number' => (string) $plan->sale->number])];

        foreach ($money['rows'] as $r) {
            $lines[] = Display::number($r['no']).'. '.Display::date(CarbonImmutable::parse($r['due_on'])).': '.Money::show($r['amount']).($r['left'] === 0 ? ' ('.__('sale_plans.row_states.paid').')' : ($r['paid'] > 0 ? ' ('.__('sale_plans.left', ['sum' => Money::show($r['left'])]).')' : ''));
        }

        return implode("\n", [...$lines, __('sale_plans.figures.paid').': '.Money::show($money['paid']).', '.__('sale_plans.figures.open').': '.Money::show($money['open'])]);
    }
}
