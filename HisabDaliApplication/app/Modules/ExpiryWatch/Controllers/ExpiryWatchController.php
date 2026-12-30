<?php

namespace App\Modules\ExpiryWatch\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\ExpiryWatch\Requests\ThrowAwayRequest;
use App\Modules\ExpiryWatch\Requests\WatchDaysRequest;
use App\Modules\ExpiryWatch\Support\Watch;
use App\Modules\ExpiryWatch\Support\WatchSettings;
use App\Modules\FeedGoods\Models\FeedGood;
use App\Modules\FeedGoods\Support\Goods;
use App\Modules\FeedGoods\Support\ShopWords;
use App\Modules\Reports\Support\ReportAccess;
use App\Modules\Reports\Support\ReportRegistry;
use App\Modules\Stock\Support\StockQty;
use App\Modules\Vouchers\Support\Vouchers;
use App\Support\Access\Access;
use App\Support\Access\CurrentBusiness;
use App\Support\Audit\Audit;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/** M60.04 "মেয়াদ ফুরাচ্ছে": the list, throwing a lot away, and the days a shop wants to hear before. Written by hand (batch 37): nothing is stored here, so no generator. */
class ExpiryWatchController extends Controller
{
    /** Who may see what goods cost, as on the pages of sales. */
    private const COST = 'core.ledger.account.view';

    public function index(Request $request): View|Response
    {
        $business = CurrentBusiness::get();
        $today = WatchSettings::today();
        $f = $this->filters($request);
        $counts = Watch::counts($business, $f, $today);
        // Without a choice: what is over, else the first tab that has something.
        $tab = in_array($request->query('tab'), Watch::tabs(), true) ? (string) $request->query('tab') : (string) (array_key_first(array_filter($counts)) ?? Watch::OVER);
        $companies = Goods::companies($business);
        $query = Watch::ordered(Watch::tab(Watch::query($business, $f), $tab, $today));
        $mayCost = Access::allows(self::COST);

        if (is_string($format = $request->query('export')) && $format !== '') {
            $lots = $query->get();

            return Watch::paper($business, $request->user(), $lots, $mayCost ? Watch::costs($lots) : null, $companies, array_filter([
                __('expiry_watch.which') => __('expiry_watch.tabs.'.($tab === Watch::OVER ? 'over' : 'within'), ['n' => \App\Support\Display::number((int) $tab)]),
                __('feed_goods.fields.kind') => $f['kind'] === '' ? null : __('feed_goods.options.kind.'.$f['kind']), __('feed_goods.fields.company_name') => $companies[$f['company']] ?? null,
            ]), $format);
        }

        $lots = $query->paginate((int) WatchSettings::get('per_page'))->withQueryString();

        return view('expiry_watch::expiry_watch.index', [
            'lots' => $lots, 'tab' => $tab, 'counts' => $counts, 'filters' => $f, 'companies' => $companies, 'today' => $today, 'costs' => $mayCost ? Watch::costs($lots->items()) : null, 'returns' => Watch::returns($lots->items()),
            'formats' => $lots->isEmpty() ? [] : ReportAccess::exportFormats($business, $request->user(), ReportRegistry::find(Watch::REPORT)),
        ]);
    }

    public function away(string $lot): View
    {
        $row = Watch::find(CurrentBusiness::get(), $lot);
        $stores = Watch::stores($row);
        abort_if($stores === [], 404);

        return view('expiry_watch::expiry_watch.away', ['lot' => $row, 'stores' => $stores, 'today' => WatchSettings::today(), 'formKey' => (string) Str::uuid()]);
    }

    public function throwAway(ThrowAwayRequest $request, string $lot): RedirectResponse
    {
        $business = CurrentBusiness::get();
        $row = Watch::find($business, $lot);

        try {
            $entry = Watch::throwAway($business, $row, $request->validated(), (string) $request->user()->getKey());
        } catch (\Throwable $e) {
            $message = Vouchers::message($e) ?? throw $e;

            return back()->withInput()->withErrors(['qty' => $message])->with('error', $message);
        }

        return redirect()->route('panel.stock.paper', $entry)->with('success', __('expiry_watch.away.done', ['item' => $row->item->name, 'lot' => $row->lot_no, 'qty' => StockQty::text($row->item, $request->validated('qty'), $business)]));
    }

    public function days(): View
    {
        return view('expiry_watch::expiry_watch.days', ['set' => WatchSettings::of(CurrentBusiness::get()), 'kinds' => ShopWords::kinds(FeedGood::EXPIRES)]);
    }

    public function saveDays(WatchDaysRequest $request): RedirectResponse
    {
        $business = CurrentBusiness::get();
        $before = WatchSettings::of($business);
        WatchSettings::save($business, $request->validated());
        Audit::record('commerce.feed_shop.expiry.days', $business, summary: (string) __('expiry_watch.audit.days', [], 'bn'), changes: ['expiry_watch' => [$before, WatchSettings::of($business)]], business: $business);

        return redirect()->route('panel.expiry_watch.index')->with('success', __('expiry_watch.days.saved'));
    }

    /** @return array{kind: string, company: string} */
    private function filters(Request $request): array
    {
        $text = fn (string $key) => is_string($request->query($key)) ? trim($request->query($key)) : '';

        return ['kind' => in_array($text('kind'), FeedGood::EXPIRES, true) ? $text('kind') : '', 'company' => mb_substr($text('company'), 0, 110)];
    }
}
