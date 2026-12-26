<?php

namespace App\Modules\SiteCredits\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Voucher;
use App\Modules\BuildGoods\Support\BuildSettings;
use App\Modules\BuildGoods\Support\GoodsChoices;
use App\Modules\FarmerCredits\Support\FarmerBook;
use App\Modules\Ledger\Support\Money;
use App\Modules\Parties\Models\Party;
use App\Modules\Reports\Support\ReportAccess;
use App\Modules\Reports\Support\ReportPeriod;
use App\Modules\Reports\Support\ReportRegistry;
use App\Modules\Sales\Support\SalesBook;
use App\Modules\SiteCredits\Models\CustomerSite;
use App\Modules\SiteCredits\Models\SiteSale;
use App\Modules\SiteCredits\Requests\SiteGoodsRequest;
use App\Modules\SiteCredits\Requests\SiteMoneyRequest;
use App\Modules\SiteCredits\Support\SiteBook;
use App\Modules\SiteCredits\Support\SiteReport;
use App\Modules\SiteCredits\Support\Sites;
use App\Modules\SiteCredits\Support\SiteSales;
use App\Support\Access\Access;
use App\Support\Access\CurrentBusiness;
use App\Support\Display;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/**
 * M64.02 Dues by site: who owes for which site, one customer with all sites,
 * one site with goods, money and statement, goods and money for it. The sums
 * come out of the books (SiteBook). Added by hand (batch 38).
 */
class SiteCreditController extends Controller
{
    use RefusesSite;

    public function index(Request $request): View|Response
    {
        $b = CurrentBusiness::get();
        $q = is_string($request->query('q')) ? mb_substr(trim($request->query('q')), 0, 100) : '';
        $all = $request->query('all') === '1';
        $customers = SiteBook::customers($b, $q, $all);

        if (is_string($format = $request->query('export')) && $format !== '') {
            return SiteReport::dues($b, $request->user(), $customers, array_filter([__('ui.search') => $q]), $format);
        }

        return view('site_credits::index', ['customers' => $customers, 'q' => $q, 'all' => $all, 'any' => Sites::query($b)->exists(), 'total' => array_sum(array_map(fn (array $c) => max(0, $c['owed']), $customers)), 'mayManage' => $this->mayManage(), 'formats' => $customers === [] ? [] : $this->formats(SiteReport::DUES, $request)]);
    }

    /** From the list of reports: whose statement? The same list with closed sites too. */
    public function statements(): RedirectResponse
    {
        return redirect()->route('panel.site_credits.index', ['all' => 1]);
    }

    /** One customer: all sites, what is for no site, everything by day. */
    public function customer(Request $request, string $party): View|Response
    {
        $b = CurrentBusiness::get();
        $row = Str::isUuid($party) ? Party::query()->find($party) : null;
        $row !== null || abort(404);
        $of = SiteBook::customers($b, all: true, partyId: $party)[0] ?? ['party' => $row, 'owed' => SalesBook::receivable((string) $b->getKey(), $party), 'none' => SalesBook::receivable((string) $b->getKey(), $party), 'sites' => []];
        $rows = FarmerBook::statement($b, $party);
        $names = $this->siteNames($rows, $party);

        if (is_string($format = $request->query('export')) && $format !== '') {
            return SiteReport::statement($b, $request->user(), $row->name, null, array_map(fn (array $r) => $r + ['site' => $names[$r['voucher_id']] ?? ''], $rows), $of['owed'], $format);
        }

        $manage = $this->mayManage();

        return view('site_credits::customer', ['party' => $row, 'of' => $of, 'rows' => array_reverse($rows), 'names' => $names, 'untied' => $manage && $of['sites'] !== [] ? SiteSales::untied($b, $party) : collect(), 'loose' => $manage && $of['sites'] !== [] ? SiteSales::loose($b, $party) : [],
            'open' => Sites::options($b, $party), 'mayManage' => $manage, 'maySms' => Access::allows('core.party.reminder.create'), 'message' => $this->message($b->name, $of), 'formats' => $rows === [] ? [] : $this->formats(SiteReport::STATEMENT, $request)]);
    }

    public function show(Request $request, string $site): View|Response
    {
        $b = CurrentBusiness::get();
        $row = Sites::find($b, $site);
        $rows = SiteBook::statement($b, $row);
        $of = SiteBook::figures($b, collect([$row]))[$site];

        if (is_string($format = $request->query('export')) && $format !== '') {
            return SiteReport::statement($b, $request->user(), $row->party->name, $row->name, $rows, $of['left'], $format);
        }

        $manage = $this->mayManage();

        return view('site_credits::show', ['site' => $row, 'party' => $row->party, 'of' => $of, 'rows' => array_reverse($rows), 'goods' => SiteBook::goods($b, $site), 'mayManage' => $manage, 'mayGive' => $row->isOpen() && $manage && Access::allows('core.sales.sale.create'),
            'mayTake' => $of['left'] > 0 && Access::allows('core.sales.collection.create'), 'maySms' => Access::allows('core.party.reminder.create'), 'message' => $this->ofSite($b->name, $row, $of), 'formats' => $rows === [] ? [] : $this->formats(SiteReport::STATEMENT, $request),
            'accounts' => SalesBook::paymentAccounts($b), 'cash' => SalesBook::cashAccountId($b), 'today' => Sites::today(), 'formKey' => (string) Str::uuid7()]);
    }

    /** Goods for a site: the form. */
    public function give(string $site): View
    {
        $b = CurrentBusiness::get();
        $row = Sites::find($b, $site);

        return view('site_credits::give', ['site' => $row, 'choices' => GoodsChoices::all($b), 'lines' => (int) BuildSettings::get('lines'), 'accounts' => SalesBook::paymentAccounts($b), 'cash' => SalesBook::cashAccountId($b), 'left' => SiteBook::figures($b, collect([$row]))[$site]['left'], 'today' => Sites::today(), 'formKey' => (string) Str::uuid7(), 'mayOver' => $this->mayManage()]);
    }

    public function storeGive(SiteGoodsRequest $request, string $site): RedirectResponse
    {
        return $this->doing(function () use ($request, $site) {
            $b = CurrentBusiness::get();
            $sale = SiteSales::give($b, Sites::find($b, $site), $request->validated(), (string) $request->user()->getKey());

            // The goods have to go there too: straight on to the delivery.
            return $request->boolean('deliver') && Access::allows('commerce.hardware.delivery.manage')
                ? redirect()->route('panel.site_deliveries.create', ['sale' => $sale->id])->with('success', __('site_credits.give.done', ['number' => $sale->number]))
                : redirect()->route('panel.site_credits.show', $site)->with('success', __('site_credits.give.done', ['number' => $sale->number]));
        });
    }

    public function take(SiteMoneyRequest $request, string $site): RedirectResponse
    {
        return $this->doing(function () use ($request, $site) {
            $b = CurrentBusiness::get();
            $paid = SiteSales::take($b, Sites::find($b, $site), $request->validated(), (string) $request->user()->getKey());

            return redirect()->route('panel.site_credits.show', $site)->with('success', __('site_credits.take.done', ['number' => $paid->number, 'sum' => Money::show((int) $paid->total_paisa)]));
        });
    }

    /** Sales of the counter that were for this site. */
    public function tie(Request $request): RedirectResponse
    {
        $v = $request->validate(['site_id' => ['required', 'uuid'], 'sales' => ['required', 'array', 'max:60'], 'sales.*' => ['uuid']], ['sales.required' => __('site_credits.errors.sales')], ['site_id' => __('site_credits.site'), 'sales' => __('site_credits.untied.title')]);

        return $this->doing(function () use ($request, $v) {
            $b = CurrentBusiness::get();
            $n = SiteSales::tie($b, Sites::find($b, $v['site_id']), $v['sales'], (string) $request->user()->getKey());

            return back()->with('success', __('site_credits.untied.done', ['n' => Display::number($n)]));
        });
    }

    public function untie(string $site, string $voucher): RedirectResponse
    {
        return $this->doing(function () use ($site, $voucher) {
            $b = CurrentBusiness::get();
            SiteSales::untie($b, Sites::find($b, $site), $voucher);

            return back()->with('success', __('site_credits.untied.off'));
        });
    }

    /** Money that was for no site. */
    public function assign(Request $request): RedirectResponse
    {
        $v = $request->validate(['site_id' => ['required', 'uuid'], 'money' => ['required', 'uuid']], [], ['site_id' => __('site_credits.site')]);

        return $this->doing(function () use ($v) {
            $b = CurrentBusiness::get();
            $sum = SiteSales::assign($b, $site = Sites::find($b, $v['site_id']), $v['money']);

            return back()->with('success', __('site_credits.loose.done', ['sum' => Money::show($sum), 'name' => $site->name]));
        });
    }

    /** Goods and money by site and month. */
    public function report(Request $request): View|Response
    {
        $b = CurrentBusiness::get();
        $p = ReportPeriod::fromRequest($request);
        $parties = Sites::query($b)->with('party')->get()->pluck('party.name', 'party_id')->filter()->sort()->all();
        $party = is_string($request->query('party')) && isset($parties[$request->query('party')]) ? $request->query('party') : '';
        $months = SiteBook::months($b, $p->from->toDateString(), $p->to->toDateString(), $party);

        if (is_string($format = $request->query('export')) && $format !== '') {
            return SiteReport::months($b, $request->user(), $p, $months, array_filter([__('site_credits.customer') => $parties[$party] ?? null]), $format);
        }

        return view('site_credits::report', ['period' => $p, 'months' => $months, 'parties' => $parties, 'party' => $party, 'formats' => $months['rows'] === [] ? [] : $this->formats(SiteReport::MONTHS, $request)]);
    }

    private function mayManage(): bool
    {
        return Access::allows('commerce.hardware.site.manage');
    }

    /** @return list<string> */
    private function formats(string $key, Request $request): array
    {
        return ReportAccess::exportFormats(CurrentBusiness::get(), $request->user(), ReportRegistry::find($key));
    }

    /** Site of each paper on the statement of a customer. @param list<array<string, mixed>> $rows @return array<string, string> */
    private function siteNames(array $rows, string $party): array
    {
        $ids = array_values(array_unique(array_filter(array_column($rows, 'voucher_id'))));
        $sales = SiteSale::query()->whereIn('customer_site_id', Sites::query(CurrentBusiness::get())->where('party_id', $party)->select('id'))->with('site')->get(['id', 'customer_site_id', 'voucher_id'])->mapWithKeys(fn ($s) => [(string) $s->voucher_id => (string) $s->site?->name]);
        $out = [];

        foreach (Voucher::query()->whereIn('id', $ids)->get(['id', 'voucher_type', 'ref_voucher_id', 'meta']) as $v) {
            $of = $v->voucher_type === 'sale' ? [(string) $v->id] : ($v->voucher_type === 'sale_return' ? [(string) $v->ref_voucher_id] : array_map(strval(...), array_column((array) $v->metaValue('allocations', []), 'voucher_id')));
            $out[(string) $v->id] = collect($of)->map(fn (string $id) => $sales->get($id))->filter()->unique()->implode(', ');
        }

        return $out;
    }

    /** What to copy for the customer: only the own account. @param array<string, mixed> $of */
    private function message(string $shop, array $of): string
    {
        $lines = [$shop];

        foreach ($of['sites'] as $r) {
            $r['of']['left'] > 0 && $lines[] = __('site_credits.message.site', ['name' => $r['site']->name, 'goods' => Money::show($r['of']['goods']), 'paid' => Money::show($r['of']['paid']), 'left' => Money::show($r['of']['left'])]);
        }

        $of['none'] !== 0 && $of['sites'] !== [] && $lines[] = __('site_credits.message.'.($of['none'] > 0 ? 'none' : 'ahead_none'), ['sum' => Money::show(abs($of['none']))]);
        $lines[] = __('site_credits.message.'.($of['owed'] < 0 ? 'ahead' : 'total'), ['sum' => Money::show(abs($of['owed']))]);

        return implode("\n", $lines);
    }

    /** @param array<string, mixed> $of */
    private function ofSite(string $shop, CustomerSite $site, array $of): string
    {
        return implode("\n", [$shop, __('site_credits.message.site', ['name' => $site->name, 'goods' => Money::show($of['goods']), 'paid' => Money::show($of['paid']), 'left' => Money::show($of['left'])])]);
    }
}
